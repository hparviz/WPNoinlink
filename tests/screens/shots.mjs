// Takes the pictures of docs/ from the plugin as it is now, so that they never show an old version.
//   node tests/screens/shots.mjs            (Node 22+, Chrome, npm ci in tests/integration)
//   node tests/screens/shots.mjs <noinlink>  English pictures, banner and icon for .wordpress-org/, from the
//                                            unpacked dist/noinlink.zip of bin/build.sh
// docs/guide/*.webp ship with the plugin (guide.html), docs/images/*.webp are for README.md only.
// CHROME: path of Chrome; SHOTS_URL: a running Playground with seed.php applied, instead of an own one.
import { spawn } from 'node:child_process';
import { mkdtempSync, writeFileSync, readFileSync, mkdirSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, dirname, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const here = dirname( fileURLToPath( import.meta.url ) );
const root = join( here, '../..' );
const wporg = process.argv[ 2 ] ? resolve( process.argv[ 2 ] ) : ''; // Folder of the WordPress.org edition.
const tmp = mkdtempSync( join( tmpdir(), 'wpnl-shots-' ) );
const port = 9495;
const base = process.env.SHOTS_URL || `http://127.0.0.1:${ port }`;
const sleep = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );
const children = [];
const until = async ( what, fn, seconds ) => {
	for ( let i = 0; i < seconds * 4; i++ ) {
		const v = await fn();
		if ( v ) return v;
		await sleep( 250 );
	}
	throw new Error( `Timed out: ${ what }` );
};

async function playground() {
	const bp = JSON.parse( readFileSync( join( root, 'tests/integration/blueprint.json' ), 'utf8' ) );
	if ( wporg ) bp.steps = bp.steps.map( ( s ) => ( s.pluginPath ? { ...s, pluginPath: 'noinlink/noinlink.php' } : s ) );
	bp.steps = bp.steps.filter( ( s ) => s.step !== 'wp-cli' ).concat( [
		...( wporg ? [] : [ { step: 'setSiteLanguage', language: 'fa_IR' } ] ),
		{ step: 'runPHP', code: `<?php ${ wporg ? "define( 'WPNL_SHOTS_EN', true );" : '' } require '/wordpress/wp-content/wpnl-shots/seed.php';` },
		{ step: 'wp-cli', command: 'wp wpnl bgscan' },
	] );
	writeFileSync( join( tmp, 'bp.json' ), JSON.stringify( bp ) );
	const p = spawn( join( root, 'tests/integration/node_modules/.bin/wp-playground-cli' ), [ 'server', `--port=${ port }`, '--login', `--blueprint=${ tmp }/bp.json`, `--mount=${ wporg || root }:/wordpress/wp-content/plugins/${ wporg ? 'noinlink' : 'wpnoinlink' }`, `--mount=${ here }:/wordpress/wp-content/wpnl-shots` ] );
	children.push( p );
	let out = '';
	p.stdout.on( 'data', ( d ) => ( out += d ) );
	p.stderr.on( 'data', ( d ) => ( out += d ) );
	try {
		await until( 'Playground', () => {
			if ( p.exitCode !== null ) throw new Error( 'Playground stopped' );
			return out.includes( 'Ready!' );
		}, 300 );
	} catch ( e ) {
		console.error( out );
		throw e;
	}
}

async function chrome() {
	const bin = process.env.CHROME || ( process.platform === 'darwin' ? '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome' : 'google-chrome' );
	const p = spawn( bin, [ '--headless=new', '--remote-debugging-port=0', `--user-data-dir=${ tmp }/chrome`, '--no-first-run', '--hide-scrollbars', `--lang=${ wporg ? 'en-US' : 'fa' }`, 'about:blank' ] );
	children.push( p );
	let err = '';
	p.stderr.on( 'data', ( d ) => ( err += d ) );
	const ws = await until( 'Chrome', () => ( err.match( /ws:\/\/\S+/ ) || [] )[ 0 ], 30 );
	const list = await ( await fetch( `http://${ new URL( ws ).host }/json` ) ).json();
	const sock = new WebSocket( list.find( ( t ) => t.type === 'page' ).webSocketDebuggerUrl );
	await new Promise( ( r ) => ( sock.onopen = r ) );
	let id = 0;
	const wait = new Map();
	sock.onmessage = ( m ) => {
		const d = JSON.parse( m.data );
		if ( ! wait.has( d.id ) ) return;
		const [ ok, bad ] = wait.get( d.id );
		wait.delete( d.id );
		d.error ? bad( new Error( d.error.message ) ) : ok( d.result );
	};
	return ( method, params = {} ) => new Promise( ( ok, bad ) => {
		wait.set( ++id, [ ok, bad ] );
		sock.send( JSON.stringify( { id, method, params } ) );
	} );
}

let cdp;
const js = async ( expression ) => {
	const r = await cdp( 'Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true } );
	if ( r.exceptionDetails ) throw new Error( r.exceptionDetails.exception?.description || r.exceptionDetails.text );
	return r.result.value;
};
// Run something that loads a new page, and wait for that page.
const load = async ( start ) => {
	await js( 'window.wpnlOld = 1' );
	await start();
	await until( 'page', () => js( "!window.wpnlOld && document.readyState === 'complete'" ).catch( () => false ), 90 );
	await sleep( 400 );
};
const open = ( path ) => load( () => cdp( 'Page.navigate', { url: base + path } ) );

// Pins (orange frames with a number) and neutral addresses, then the picture of the elements together.
async function shot( file, selectors, { pins = [], pad = 12, crop = 0 } = {} ) {
	const clip = await js( `(() => {
		const all = ${ JSON.stringify( selectors ) }.map( ( s ) => { const e = document.querySelector( s ); if ( ! e ) throw new Error( 'Not found: ' + s ); return e; } );
		const st = document.createElement( 'style' );
		st.textContent = '${ selectors[ 0 ] === 'body' ? '' : '#wpadminbar{display:none!important}' }.wpnl-form .wpnl-actions{position:static!important}.wpnl-update p:has(code),.plugin-install-php .wrap>p,.plugin-install-php #screen-meta-links{display:none!important}.wpnl-ver,.notice:not(.wpnl-keep){display:none!important}*{caret-color:transparent!important;animation:none!important;transition:none!important}'
			+ '.shot-pin{position:absolute;z-index:99999;border:3px solid #ff9f1a;border-radius:8px;pointer-events:none;box-sizing:border-box}.shot-pin b{position:absolute;top:-15px;left:-15px;width:28px;height:28px;border-radius:50%;background:#ff9f1a;color:#fff;font:800 15px/28px sans-serif;text-align:center}';
		document.head.append( st );
		const swap = ( t ) => t.replaceAll( ${ JSON.stringify( base ) }, 'https://example.com' ).replaceAll( ${ JSON.stringify( new URL( base ).host ) }, 'example.com' );
		const w = document.createTreeWalker( document.body, NodeFilter.SHOW_TEXT );
		while ( w.nextNode() ) if ( /127\\.0\\.0\\.1/.test( w.currentNode.data ) ) w.currentNode.data = swap( w.currentNode.data );
		document.querySelectorAll( 'input[type=text],textarea' ).forEach( ( i ) => { i.value = swap( i.value ); i.placeholder = swap( i.placeholder ); } );
		const box = ( els ) => { const r = els.map( ( e ) => e.getBoundingClientRect() ); const x = Math.min( ...r.map( ( a ) => a.left ) ) + scrollX, y = Math.min( ...r.map( ( a ) => a.top ) ) + scrollY; return { x, y, width: Math.max( ...r.map( ( a ) => a.right ) ) + scrollX - x, height: Math.max( ...r.map( ( a ) => a.bottom ) ) + scrollY - y }; };
		${ JSON.stringify( pins ) }.forEach( ( s, i ) => {
			const e = document.querySelector( s ); if ( ! e ) throw new Error( 'Not found: ' + s );
			const b = box( [ e ] ), p = document.createElement( 'div' );
			p.className = 'shot-pin'; p.innerHTML = '<b>' + ( i + 1 ) + '</b>';
			p.style.cssText = 'left:' + ( b.x - 7 ) + 'px;top:' + ( b.y - 7 ) + 'px;width:' + ( b.width + 14 ) + 'px;height:' + ( b.height + 14 ) + 'px';
			document.documentElement.append( p );
		} );
		return box( all );
	})()` );
	const x = Math.max( 0, clip.x - pad ), y = Math.max( 0, clip.y - pad );
	const r = await cdp( 'Page.captureScreenshot', {
		...( wporg ? { format: 'png' } : { format: 'webp', quality: 72 } ), captureBeyondViewport: true,
		clip: { x, y, width: clip.width + 2 * pad, height: crop || clip.height + 2 * pad, scale: 1 },
	} );
	const data = Buffer.from( r.data, 'base64' );
	writeFileSync( join( root, wporg ? '.wordpress-org' : 'docs', file ), data );
	console.log( `${ file }  ${ Math.round( data.length / 1024 ) } KB` );
}

const page = '/wp-admin/options-general.php?page=wpnoinlink';
const has = ( input ) => `.wpnl-main .wpnl-card:has(${ input })`;
const field = ( name ) => `[name="wpnl_settings[${ name }]"]`;
const row = ( name ) => `label:has(> ${ field( name ) })`;

// Pictures of the plugin page on WordPress.org (captions: "Screenshots" in readme.txt).
async function directory() {
	mkdirSync( join( root, '.wordpress-org' ), { recursive: true } );
	await cdp( 'Emulation.setDeviceMetricsOverride', { width: 1240, height: 860, deviceScaleFactor: 1.5, mobile: false } );
	await open( page );
	await until( 'counter', () => js( "! /…/.test( document.querySelector( '.wpnl-hero-count' )?.innerText || '' )" ), 60 );
	await shot( 'screenshot-1.png', [ 'body' ], { pad: 0, crop: 860 } );
	await open( page );
	await shot( 'screenshot-2.png', [ has( field( 'presets][' ) ) ] );
	await open( page );
	await js( "(() => { const t = document.querySelector( '#wpnl_custom' ); t.value += '\\n/sample-page/'; t.dispatchEvent( new Event( 'input', { bubbles: true } ) ); })()" );
	await sleep( 1000 );
	await until( 'live preview', () => js( `(() => {
		if ( document.querySelector( '#wpnl-preview' ).classList.contains( 'is-loading' ) ) return false;
		if ( /[1-9]\\d* (of|\\/)/.test( document.querySelector( '#wpnl-preview-out' ).innerText ) ) return true;
		document.querySelector( '#wpnl-preview-run' ).click();
		return false;
	})()` ), 100 );
	await shot( 'screenshot-3.png', [ '#wpnl-preview' ] );
	const tools = `${ page }&tab=tools`;
	await open( tools );
	await js( "document.querySelectorAll( '.wpnl-export' )[ 0 ].remove(); document.querySelector( '#wpnl-exports details' ).open = false" );
	await shot( 'screenshot-4.png', [ '#wpnl-exports' ] );
	await shot( 'screenshot-5.png', [ '#wpnl-clicks' ] );
	await open( `${ page }&tab=crawl` );
	await shot( 'screenshot-6.png', [ '.wpnl-compare', '.wpnl-compare ~ .card' ] );

	for ( const [ source, name, width, height, suffix = '' ] of [ [ 'banner.html', 'banner', 1544, 500 ], [ 'banner.html', 'banner', 1544, 500, 'fa' ], [ 'icon.svg', 'icon', 256, 256 ] ] ) {
		await cdp( 'Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: false } );
		await load( () => cdp( 'Page.navigate', { url: pathToFileURL( join( here, source ) ).href + ( suffix && `?${ suffix }#${ suffix }` ) } ) ); // The query makes it a new page load.
		await js( 'document.fonts?.ready.then( () => 1 )' );
		for ( const scale of [ 1, 0.5 ] ) {
			const r = await cdp( 'Page.captureScreenshot', { format: 'png', clip: { x: 0, y: 0, width, height, scale } } );
			writeFileSync( join( root, '.wordpress-org', `${ name }-${ width * scale }x${ height * scale }${ suffix && '-fa_IR' }.png` ), Buffer.from( r.data, 'base64' ) );
		}
	}
}

async function run() {
	if ( ! process.env.SHOTS_URL ) await playground();
	cdp = await chrome();
	await cdp( 'Emulation.setDeviceMetricsOverride', { width: 1160, height: 860, deviceScaleFactor: 1.5, mobile: false } );
	mkdirSync( join( root, 'docs/guide' ), { recursive: true } );
	await open( '/' ); // Logs in.
	if ( wporg ) return directory();

	await open( '/wp-admin/plugin-install.php' );
	await js( "document.querySelector( '.upload-view-toggle' ).click()" );
	await sleep( 500 );
	await shot( 'guide/install.webp', [ '.wp-heading-inline', '.upload-view-toggle', '.upload-plugin' ], { pins: [ '.upload-view-toggle', '.upload-plugin input[type=file]', '#install-plugin-submit' ], pad: 20 } );
	await open( '/wp-admin/plugins.php' );
	await shot( 'images/04-plugins.webp', [ 'tr[data-slug="wpnoinlink"], tr[data-plugin^="wpnoinlink/"]' ] );

	await open( page );
	await shot( 'images/00-settings.webp', [ 'body' ], { pad: 0, crop: 860 } );
	await open( page );
	await shot( 'images/16-updates.webp', [ '.wpnl-side .wpnl-update:last-child' ] );
	await open( page );
	await shot( 'guide/presets.webp', [ '.wpnl-status', has( field( 'presets][' ) ) ], { pins: [ row( 'enabled' ), '.wpnl-presets' ] } );
	await open( page );
	await shot( 'guide/rules.webp', [ has( field( 'custom_rules' ) ) ] );
	await open( page );
	await shot( 'guide/output.webp', [ has( field( 'output_tag' ) ), has( field( 'noindex_header' ) ), has( field( 'remove_shortlink' ) ) ], { pins: [ '#wpnl_tag', row( 'debug_highlight' ), has( field( 'noindex_header' ) ) + ' .wpnl-switches', has( field( 'remove_shortlink' ) ) + ' .wpnl-switches' ] } );
	await open( page );
	await shot( 'guide/automation.webp', [ '.wpnl-automation' ] );

	await open( page );
	await js( "(() => { const t = document.querySelector( '#wpnl_custom' ); t.value += '\\n/shop*'; t.dispatchEvent( new Event( 'input', { bubbles: true } ) ); })()" );
	await sleep( 1000 );
	// On a slow machine the shop page can take longer than the preview waits: ask again.
	await until( 'live preview', () => js( `(() => {
		if ( document.querySelector( '#wpnl-preview' ).classList.contains( 'is-loading' ) ) return false;
		if ( document.querySelector( '#wpnl-preview-out' ).innerText.includes( '/shop*' ) ) return true;
		document.querySelector( '#wpnl-preview-run' ).click();
		return false;
	})()` ), 150 );
	await shot( 'guide/preview.webp', [ '#wpnl-preview' ] );

	for ( const [ name, path ] of [ [ 'test-yes', '/shop/?orderby=price' ], [ 'test-no', '/product/test-product/' ] ] ) {
		await open( `${ page }&wpnl_test=${ encodeURIComponent( base + path ) }` );
		await shot( `guide/${ name }.webp`, [ '.wpnl-tester' ] );
	}

	const tools = `${ page }&tab=tools`;
	await open( tools );
	const list = [];
	for ( const [ query, n ] of [ [ 'shop/?mode_view=', 620 ], [ 'shop/?tab_style=', 380 ], [ 'shop/?orderby=', 410 ], [ 'brand/', 133 ] ] ) {
		for ( let i = 0; i < n; i++ ) list.push( `${ base }/${ query }${ query.endsWith( '/' ) ? `b${ i }/` : i }` );
	}
	await load( () => js( `document.querySelector( '#wpnl-urls' ).value = ${ JSON.stringify( list.join( '\n' ) ) }; document.querySelector( '#wpnl-analyze-form' ).requestSubmit(); 1` ) );
	await shot( 'guide/analyzer.webp', [ '#wpnl-suggestions' ] );

	await open( tools );
	await shot( 'guide/cleanup.webp', [ '#wpnl-cleanup' ], { pins: [ '#wpnl-cleanup input[type=file]', '#wpnl-old-sitemap', '#wpnl-cleanup .wpnl-progress' ] } );
	await open( tools );
	await js( "document.querySelector( '#wpnl-check-old button' ).click()" );
	await until( 'check of old URLs', () => js( "! document.querySelector( '#wpnl-check-old button' ).disabled && document.querySelectorAll( '.wpnl-check-list li' ).length === 10" ), 150 );
	await js( "document.querySelectorAll( '.wpnl-check-list li:nth-child(n+4)' ).forEach( ( l ) => l.remove() )" );
	await shot( 'guide/check-old.webp', [ '#wpnl-check-old' ], { pad: 2 } );
	await open( tools );
	await js( "document.querySelectorAll( '.wpnl-export' )[ 0 ].remove(); document.querySelector( '#wpnl-exports details' ).open = false" );
	await shot( 'guide/exports.webp', [ '#wpnl-exports' ] );
	await shot( 'guide/clicks.webp', [ '#wpnl-clicks' ], { pins: [ '#wpnl-clicks input[type=file]', '#wpnl-clicks table', '#wpnl-clicks input[name=wpnl_keep]' ] } );
	await shot( 'guide/watch.webp', [ '#wpnl-watch' ] );
	await open( tools );
	await shot( 'guide/bgscan.webp', [ '#wpnl-bgscan' ] );

	// A server log with 2870 pages crawled by Googlebot.
	const paths = [ [ '/shop/?filter_color=', 730, 200 ], [ '/shop/?orderby=', 418, 200 ], [ '/product/p', 1642, 200 ], [ '/old-', 62, 301 ], [ '/gone-', 18, 404 ] ];
	const day = new Date( Date.now() - 864e5 ).toUTCString().split( ' ' );
	const lines = paths.flatMap( ( [ p, n, code ] ) => Array.from( { length: n }, ( _, i ) => `66.249.66.1 - - [${ day[ 1 ] }/${ day[ 2 ] }/${ day[ 3 ] }:10:00:00 +0000] "GET ${ p }${ i } HTTP/1.1" ${ code } 5 "-" "Mozilla/5.0 (compatible; Googlebot/2.1)"` ) );
	writeFileSync( join( tmp, 'site.log' ), lines.join( '\n' ) );
	await open( tools );
	const { root: doc } = await cdp( 'DOM.getDocument' );
	const { nodeId } = await cdp( 'DOM.querySelector', { nodeId: doc.nodeId, selector: '[name=wpnl_access_file]' } );
	await cdp( 'DOM.setFileInputFiles', { nodeId, files: [ join( tmp, 'site.log' ) ] } );
	await load( () => js( "document.querySelector( '[name=wpnl_access_file]' ).form.requestSubmit(); 1" ) );
	await shot( 'guide/access-log.webp', [ '#wpnl-access-log' ] );

	// This request comes through a CDN too.
	await cdp( 'Network.enable' );
	await cdp( 'Network.setExtraHTTPHeaders', { headers: { 'X-Real-IP': '198.51.100.24' } } );
	await open( `${ page }&tab=crawl` );
	await js( "document.querySelectorAll( '#wpnl-google p' ).forEach( ( p ) => { p.innerHTML = p.innerHTML.replaceAll( '127.0.0.1', '203.0.113.7' ); } ); document.querySelector( '#wpnl-ip-proxies' ).value = '203.0.113.7\\n203.0.113.12'" );
	await shot( 'guide/google-check.webp', [ '#wpnl-google' ], { pins: [ '#wpnl-google h2 + p', '#wpnl-google form p:nth-of-type(1)', '#wpnl-google form p:nth-of-type(2)' ], pad: 16 } );

	await open( `${ page }&tab=crawl` );
	await shot( 'guide/crawl.webp', [ '.wpnl-compare', '.wpnl-compare ~ .card' ] );
	await open( `${ page }&tab=crawl` );
	await shot( 'guide/crawl-suggest.webp', [ '#wpnl-crawl-suggestions' ] );
	await open( tools );
	await js( "document.querySelectorAll( '.wpnl-history-item:nth-of-type(n+4)' ).forEach( ( e ) => e.remove() )" );
	await shot( 'guide/history.webp', [ '#wpnl-history' ] );

	await open( tools );
	await shot( 'guide/support.webp', [ '#wpnl-support' ] );
	await open( tools );
	// Playground logs every visitor in by a redirect that a request without cookies never leaves.
	await js( "{ const f = window.fetch; window.fetch = ( u, o ) => f( u, { ...o, credentials: 'same-origin' } ); document.querySelector( '#wpnl-checkup-run' ).click(); } 1" );
	await until( 'site check', () => js( "document.querySelectorAll( '#wpnl-checkup-list > li' ).length > 4 && ! document.querySelector( '#wpnl-checkup-run' ).disabled" ), 150 );
	await shot( 'guide/checkup.webp', [ '#wpnl-checkup' ] );
	await open( `${ page }&tab=setup&step=2` );
	await until( 'setup', () => js( `(() => {
		if ( document.querySelector( '#wpnl-preview' ).classList.contains( 'is-loading' ) ) return false;
		if ( document.querySelector( '#wpnl-preview-out .hidden-now' ) ) return true;
		document.querySelector( '#wpnl-preview-run' ).click();
		return false;
	})()` ), 150 );
	await shot( 'guide/setup.webp', [ '#wpnl-setup' ] );

	// A shop with a known theme and plugins (see seed.php).
	await cdp( 'Network.setCookie', { url: base, name: 'shots_detect', value: '1' } );
	await open( page );
	await shot( 'guide/detected.webp', [ '.wpnl-detect' ] );
	await open( '/wp-admin/index.php' );
	await shot( 'guide/dashboard.webp', [ '#wpnl_dashboard' ] );
	await open( '/wp-admin/site-health.php' );
	const issues = "[ ...document.querySelectorAll( '#health-check-issues-recommended .health-check-accordion-heading' ) ].filter( ( h ) => /WPNoinlink/.test( h.textContent ) )";
	await until( 'Site Health', () => js( `${ issues }.length >= 2` ), 60 );
	await js( `(() => {
		const own = ${ issues };
		document.querySelectorAll( '#health-check-issues-recommended .health-check-accordion-heading' ).forEach( ( h ) => { if ( ! own.includes( h ) ) { h.nextElementSibling.remove(); h.remove(); } } );
		own.forEach( ( h ) => { if ( h.nextElementSibling.querySelector( 'form' ) ) h.querySelector( 'button' ).click(); } );
	})()` );
	await shot( 'guide/health.webp', [ '#health-check-issues-recommended .health-check-accordion' ] );
}

const watchdog = setTimeout( () => { console.error( 'Too slow, giving up.' ); stop( 1 ); }, 10 * 60e3 );
function stop( code ) {
	clearTimeout( watchdog );
	children.forEach( ( c ) => c.kill() );
	setTimeout( () => { try { rmSync( tmp, { recursive: true, force: true } ); } catch {} process.exit( code ); }, 1000 );
}
run().then( () => stop( 0 ), ( e ) => { console.error( e ); stop( 1 ); } );
