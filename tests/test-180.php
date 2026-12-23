<?php
// 1.8.0: hidden addresses outside links (leak finder) and settings history.

$u = 'https://www.ex.com';

// ---- Leak finder -------------------------------------------------------------------

wpnl_test_reset( array( 'enabled' => 1, 'presets' => array( 'wc_filters', 'search', 'feeds' ), 'custom_rules' => '', 'exclude_rules' => '' ) );
$html = '<html><head>'
	. '<link rel="next" href="/shop/?orderby=price">'
	. '<link rel="alternate" type="application/rss+xml" href="' . $u . '/feed/">'
	. '<link rel="stylesheet" href="/wp-content/x.css?ver=1">'
	. '<script type="application/ld+json">{"@type":"WebSite","potentialAction":{"target":"https:\/\/www.ex.com\/?s={search_term_string}"},"item":"https:\/\/www.ex.com\/shop\/?filter_color=blue"}</script>'
	. '<script>var wc = {"cart_url":"https:\/\/www.ex.com\/shop\/?orderby=rating"};</script>'
	. '</head><body>'
	. '<!-- <option value="/shop/?orderby=commented"> -->'
	. '<a href="/shop/?orderby=date">plain link</a>'
	. '<a data-wpnl="L3Nob3AvP29yZGVyYnk9cG9wdWxhcml0eQ==" role="link">converted</a>'
	. '<select><option value="/shop/?orderby=popularity">Popular</option><option value="menu_order">Default</option></select>'
	. '<div data-url="https://www.ex.com/shop/?filter_size=xl" data-items=\'[{"u":"https:\/\/www.ex.com\/shop\/?filter_brand=acme"}]\'></div>'
	. '<form method="post" action="/shop/?orderby=post"></form>'
	. '<form action="/shop/?orderby=get"></form>'
	. '<img src="/shop/?filter_img=1">'
	. '<iframe src="/shop/?filter_frame=1"></iframe>'
	. '<span data-x="https://other.com/?orderby=price"></span>'
	. '<div data-href="/about/"></div>'
	. '</body></html>';
$leaks = WPNL_Analyzer::leaks( $html, "$u/shop/" );
check( 'leak: link rel next', 'link[rel=next]' === ( $leaks[ "$u/shop/?orderby=price" ] ?? '' ) );
check( 'leak: feed link in head', 'link[rel=alternate]' === ( $leaks[ "$u/feed/" ] ?? '' ) );
check( 'leak: JSON-LD', 'JSON-LD' === ( $leaks[ "$u/shop/?filter_color=blue" ] ?? '' ) );
check( 'leak: option value', 'option[value]' === ( $leaks[ "$u/shop/?orderby=popularity" ] ?? '' ) );
check( 'leak: data attribute', 'div[data-url]' === ( $leaks[ "$u/shop/?filter_size=xl" ] ?? '' ) );
check( 'leak: JSON in a data attribute', 'div[data-items]' === ( $leaks[ "$u/shop/?filter_brand=acme" ] ?? '' ) );
check( 'leak: GET form', 'form[action]' === ( $leaks[ "$u/shop/?orderby=get" ] ?? '' ) );
check( 'leak: iframe src', 'iframe[src]' === ( $leaks[ "$u/shop/?filter_frame=1" ] ?? '' ) );
check( 'leak: not the plain links (they are links)', ! isset( $leaks[ "$u/shop/?orderby=date" ] ) );
check( 'leak: not plain scripts', ! isset( $leaks[ "$u/shop/?orderby=rating" ] ) );
check( 'leak: not comments', ! isset( $leaks[ "$u/shop/?orderby=commented" ] ) );
check( 'leak: not POST forms', ! isset( $leaks[ "$u/shop/?orderby=post" ] ) );
check( 'leak: not images', ! isset( $leaks[ "$u/shop/?filter_img=1" ] ) );
check( 'leak: not templates', ! isset( $leaks[ "$u/?s={search_term_string}" ] ) && ! array_filter( array_keys( $leaks ), static function ( $k ) { return false !== strpos( $k, 'search_term' ); } ) );
check( 'leak: not external or unmatched', ! isset( $leaks['https://other.com/?orderby=price'] ) && ! isset( $leaks[ "$u/about/" ] ) && ! isset( $leaks[ "$u/wp-content/x.css?ver=1" ] ) );
check( 'leak: not the converted link', ! isset( $leaks[ "$u/shop/?orderby=popularity" ] ) || 'option[value]' === $leaks[ "$u/shop/?orderby=popularity" ] );
check( 'leak: exact count', 8 === count( $leaks ) );
check( 'links: unchanged behaviour', array( "$u/shop/?orderby=date" ) === WPNL_Analyzer::links( $html, "$u/shop/" ) );

// Exceptions win: an excluded address is no leak.
wpnl_test_reset( array( 'enabled' => 1, 'presets' => array( 'wc_filters' ), 'custom_rules' => '', 'exclude_rules' => '?orderby=popularity' ) );
check( 'leak: exception respected', ! isset( WPNL_Analyzer::leaks( $html, "$u/shop/" )[ "$u/shop/?orderby=popularity" ] ) );

// Background scan stores them with the page.
wpnl_test_reset( array( 'bg_scan' => 1, 'presets' => array( 'wc_filters' ), 'custom_rules' => '' ) );
$GLOBALS['transients'] = array();
$GLOBALS['http']       = static function ( $url ) use ( $u ) {
	if ( "$u/wp-sitemap.xml" === $url ) {
		return array( 200, "<urlset><url><loc>$u/shop/</loc></url><url><loc>$u/c/</loc></url></urlset>" );
	}
	if ( "$u/shop/" === $url ) {
		return array( 200, '<select><option value="/shop/?orderby=price">p</option></select><a href="/c/">c</a>' );
	}
	if ( "$u/c/" === $url ) {
		return array( 200, '<select><option value="/shop/?orderby=price">p</option></select>' );
	}
	return array( 404, '' );
};
WPNL_BgScan::start();
WPNL_BgScan::tick( 5, 20 );
$s = WPNL_BgScan::state();
check( 'bgscan: leak stored once, with its first page', array( "$u/shop/?orderby=price" => array( 'p' => "$u/shop/", 'w' => 'option[value]' ) ) === $s['leaks'] );
check( 'bgscan: links still collected', isset( $s['links'][ "$u/c/" ] ) );
WPNL_BgScan::start();
check( 'bgscan: restart clears leaks', array() === WPNL_BgScan::state()['leaks'] );

// ---- Settings history --------------------------------------------------------------

wpnl_test_reset( array( 'enabled' => 1 ) );
$a = array_merge(
	WPNL_Settings::defaults(),
	array(
		'presets'       => array( 'wc_filters', 'login' ),
		'custom_rules'  => "# colour\n?color\n?size",
		'exclude_rules' => '',
	)
);
$b = array_merge(
	$a,
	array(
		'presets'       => array( 'wc_filters', 'feeds' ),
		'custom_rules'  => "# colour\n?color\n/product-tag/*",
		'exclude_rules' => '/shop/',
		'dry_run'       => 1,
		'output_tag'    => 'span',
		'adminbar'      => 0,
	)
);
$d     = WPNL_History::diff( $a, $b );
$texts = array_column( $d, 1 );
$has   = static function ( $needle ) use ( $texts ) {
	foreach ( $texts as $t ) {
		if ( false !== strpos( $t, $needle ) ) {
			return true;
		}
	}
	return false;
};
check( 'diff: preset on', $has( 'Ready-made rules on: Feed links' ) );
check( 'diff: preset off', $has( 'Ready-made rules off: Login' ) );
check( 'diff: rule added', in_array( 'Rule added: /product-tag/*', $texts, true ) );
check( 'diff: rule removed', in_array( 'Rule removed: ?size', $texts, true ) );
check( 'diff: comments ignored', ! $has( '# colour' ) && ! $has( '?color' ) );
check( 'diff: exception added', in_array( 'Exception added: /shop/', $texts, true ) );
check( 'diff: dry run named', in_array( 'Dry run switched on', $texts, true ) );
check( 'diff: other settings counted', in_array( '2 other settings changed', $texts, true ) );
check( 'diff: kinds', 'add' === $d[0][0] && 'remove' === $d[1][0] );
check( 'history: the rule reads left to right', 'قانون اضافه شد: <bdi dir="ltr">?color</bdi>' === WPNL_History::html( 'قانون اضافه شد: ?color' ) );
check( 'history: other lines stay plain text', 'a: b &lt;c&gt;' === WPNL_History::html( 'a: b <c>' ) );
check( 'diff: nothing for the same settings', array() === WPNL_History::diff( $a, $a ) );
check( 'diff: "1" equals 1', array() === WPNL_History::diff( $a, array_merge( $a, array( 'enabled' => '1' ) ) ) );

$GLOBALS['opts'] = array();
WPNL_History::record( array(), WPNL_Settings::defaults() );
check( 'history: install with defaults not recorded', array() === WPNL_History::get() );
WPNL_History::record( array(), $a );
$first = WPNL_History::get();
check( 'history: first save compared with the defaults', 1 === count( $first ) && WPNL_Settings::defaults() === $first[0]['old'] );
$GLOBALS['opts'] = array();
WPNL_History::record( $a, $a );
check( 'history: no change not recorded', array() === WPNL_History::get() );
WPNL_History::$source = 'import';
WPNL_History::record( $a, $b );
$h = WPNL_History::get();
check( 'history: change recorded', 1 === count( $h ) && $a === $h[0]['old'] && $b === $h[0]['new'] && 1 === $h[0]['user'] );
check( 'history: source kept and reset', 'import' === $h[0]['source'] && 'settings' === WPNL_History::$source );
check( 'history: source label', 'Settings imported' === WPNL_History::source_label( 'import' ) && 'Settings saved' === WPNL_History::source_label( 'nope' ) );

for ( $i = 0; $i < 12; $i++ ) {
	$x = array_merge( $a, array( 'custom_rules' => "?r$i" ) );
	$y = array_merge( $a, array( 'custom_rules' => '?r' . ( $i + 1 ) ) );
	WPNL_History::record( $x, $y );
}
$h = WPNL_History::get();
check( 'history: keeps the last 10, newest first', 10 === count( $h ) && '?r12' === $h[0]['new']['custom_rules'] );

// Restore: back to the version before a change.
$GLOBALS['opts'][ WPNL_OPTION ] = $b;
WPNL_Settings::flush();
check( 'history: unique time stamps', 10 === count( array_unique( array_column( $h, 't' ) ) ) );
check( 'restore: unknown version', false === WPNL_History::restore( 1 ) );
check( 'restore: known version', true === WPNL_History::restore( $h[3]['t'] ) );
check( 'restore: settings are the old version', '?r8' === WPNL_Settings::get()['custom_rules'] );
check( 'restore: source back to settings', 'settings' === WPNL_History::$source );
