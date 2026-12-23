<?php
// 1.17.0: hidden URLs with clicks (Performance export), exceptions without parameters, weekly noindex check.

$site = 'https://www.ex.com';
$on   = array_merge( WPNL_Settings::defaults(), array( 'custom_rules' => "/brand/*\n?filter_*", 'exclude_rules' => '' ) );
wpnl_test_reset( $on );
delete_option( WPNL_Clicks::OPTION );
delete_option( WPNL_Watch::OPTION );

// ---- Reading the export ----------------------------------------------------------
$tmp = ( is_writable( sys_get_temp_dir() ) ? sys_get_temp_dir() : __DIR__ ) . '/wpnl-test-' . getmypid() . '.tmp';
file_put_contents( $tmp, "Top pages,Clicks,Impressions,CTR,Position\n$site/brand/samsung/,\"1,250\",9000,13.8%,3.1\n\"$site/shop/?filter_color=red,blue\",40,700,5.7%,8\n$site/product/a/#reviews,3,10,30%,1\n" );
$r = WPNL_Import::performance( $tmp );
check( 'performance: csv', array( array( "$site/brand/samsung/", 1250, 9000 ), array( "$site/shop/?filter_color=red,blue", 40, 700 ), array( "$site/product/a/#reviews", 3, 10 ) ) === $r['urls'] && '' === $r['from'] );
file_put_contents( $tmp, "Top pages,a,b,c,d,e,f,g,h\n$site/x/,5,9,100,200,1%,2%,3,4\n" );
check( 'performance: two periods compared', array( array( "$site/x/", 5, 100 ) ) === WPNL_Import::performance( $tmp )['urls'] );
file_put_contents( $tmp, "URL,Last crawled\n$site/x/,2026-12-01\n" );
check( 'performance: page indexing report is refused', null === WPNL_Import::performance( $tmp ) );
if ( class_exists( 'ZipArchive' ) ) {
	unlink( $tmp );
	$z = new ZipArchive();
	$z->open( $tmp, ZipArchive::CREATE );
	$n = static function ( array $v ) {
		return implode( '', array_map( static function ( $x ) { return "<c><v>$x</v></c>"; }, $v ) );
	};
	$h = '<row>' . str_repeat( '<c t="inlineStr"><is><t>h</t></is></c>', 5 ) . '</row>';
	$z->addFromString( 'xl/sharedStrings.xml', "<sst><si><t>$site/brand/samsung/</t></si><si><t>samsung phone</t></si><si><t>2026-10-01</t></si><si><t>2026-12-20</t></si></sst>" );
	$z->addFromString( 'xl/worksheets/sheet1.xml', "<sheetData>$h<row><c t=\"s\"><v>1</v></c>" . $n( array( 9, 90, 0.1, 2 ) ) . '</row></sheetData>' );
	$z->addFromString( 'xl/worksheets/sheet2.xml', "<sheetData>$h<row><c t=\"s\"><v>0</v></c>" . $n( array( 57, 812, 0.07, 4.2 ) ) . '</row></sheetData>' );
	$z->addFromString( 'xl/worksheets/sheet3.xml', "<sheetData>$h<row><c t=\"s\"><v>3</v></c>" . $n( array( 1, 2, 0.5, 1 ) ) . '</row><row><c t="s"><v>2</v></c>' . $n( array( 1, 2, 0.5, 1 ) ) . '</row></sheetData>' );
	$z->close();
	check( 'performance: excel with dates', array( 'urls' => array( array( "$site/brand/samsung/", 57, 812 ) ), 'from' => '2026-10-01', 'to' => '2026-12-20' ) === WPNL_Import::performance( $tmp ) );
	$unzip = new ReflectionMethod( 'WPNL_Import', 'unzip' );
	if ( PHP_VERSION_ID < 80100 ) {
		$unzip->setAccessible( true );
	}
	$memory = memory_get_usage();
	$files  = $unzip->invoke( null, $tmp );
	check( 'performance: a small file needs little memory', 4 === count( $files ) && memory_get_usage() - $memory < 1048576 );
	unset( $files );
	check( 'performance: not taken for a page indexing report', null === WPNL_Import::report( $tmp ) );
}
unlink( $tmp );

// ---- Comparing with the rules ----------------------------------------------------
$rep = array(
	'from' => '2026-10-01',
	'to'   => '2026-12-20',
	'urls' => array(
		array( "$site/", 500, 5000 ),
		array( "$site/shop/?filter_brand=lg", 40, 700 ),
		array( "$site/brand/samsung/", 50, 800 ),
		array( "$site/brand/samsung/#top", 7, 12 ),
		array( "$site/brand/none/", 0, 30 ),
		array( "$site/cart/", 4, 20 ),
		array( "$site/product/a/", 60, 900 ),
		array( 'https://other.com/brand/x/', 99, 100 ),
	),
);
check( 'clicks: only this site is remembered, parts of a page are added up', 6 === WPNL_Clicks::record( $rep ) );
check( 'clicks: nothing usable changes nothing', 0 === WPNL_Clicks::record( null ) && null !== WPNL_Clicks::get() );
$h = WPNL_Clicks::hidden( WPNL_Clicks::get() );
check( 'clicks: sums', 661 === $h['clicks'] && 101 === $h['hidden'] );
check( 'clicks: most clicks first, with the rule', array( array( "$site/brand/samsung/", 57, 812, '/brand/*' ), array( "$site/shop/?filter_brand=lg", 40, 700, '?filter_*' ) ) === array_values( $h['check'] ) );
check( 'clicks: cart is no alarm', array( "$site/cart/" ) === array_column( $h['usual'], 0 ) );

// Warning about new rules: only what they hide additionally.
set_transient( 'wpnl_guard_urls', array( "$site/" => 'Home page' ), 60 );
$list = array_column( WPNL_Guard::risky( array_merge( $on, array( 'custom_rules' => "/brand/*\n?filter_*\n/product/*" ) ) ), 'label', 'url' );
check( 'guard: page with clicks', isset( $list[ "$site/product/a/" ] ) && false !== strpos( $list[ "$site/product/a/" ], '60 clicks' ) );
check( 'guard: already hidden pages do not come again', ! isset( $list[ "$site/brand/samsung/" ] ) && array() === WPNL_Guard::risky( $on ) );

$static = new ReflectionProperty( 'WPNL_Guard', 'urls' ); // Leave nothing behind for the other tests.
if ( PHP_VERSION_ID < 80100 ) {
	$static->setAccessible( true );
}
$static->setValue( null, null );

// ---- Exceptions ------------------------------------------------------------------
check( 'exception: exact address', '/brand/samsung/?' === WPNL_Clicks::exception( "$site/brand/samsung/" ) && '/shop/?filter_brand=lg' === WPNL_Clicks::exception( "$site/shop/?filter_brand=lg" ) );
check( 'exception: Persian address is readable', '/برند/?' === WPNL_Clicks::exception( "$site/%D8%A8%D8%B1%D9%86%D8%AF/" ) );
check( 'exception: nothing that breaks the settings', '' === WPNL_Clicks::exception( "$site/a%0Ab/" ) && '' === WPNL_Clicks::exception( "$site/a%2541/" ) && '' === WPNL_Clicks::exception( "$site/%FF/" ) && '' === WPNL_Clicks::exception( "$site/?a=*" ) );
$cart = WPNL_Cleanup::key( "$site/cart/" );
check( 'exception: added', 2 === WPNL_Clicks::add_exceptions( array_merge( array_map( 'strval', array_keys( $h['check'] ) ), array( 'unknown' ) ) ) );
WPNL_Settings::flush();
WPNL_Rules::reset();
$m = static function ( $path ) use ( $site ) { return WPNL_Rules::instance()->matches( $site . $path ); };
check( 'exception: these pages are visible, everything else stays hidden', ! $m( '/brand/samsung/' ) && ! $m( '/shop/?filter_brand=lg' ) && $m( '/brand/lg/' ) && $m( '/brand/samsung/?orderby=price' ) && $m( '/shop/?filter_brand=lg&filter_color=red' ) );
check( 'exception: list is empty now', array() === WPNL_Clicks::hidden( WPNL_Clicks::get() )['check'] && 0 === WPNL_Clicks::add_exceptions( array_map( 'strval', array_keys( $h['check'] ) ) ) );
wpnl_test_reset( array( 'enabled' => 1, 'presets' => array(), 'custom_rules' => '/shop/?', 'exclude_rules' => '' ) );
check( 'exception: "?" at the end means nothing new in a normal rule', ! $m( '/shop/' ) );
WPNL_Clicks::forget();
check( 'clicks: deleted', null === WPNL_Clicks::get() && array() === WPNL_Clicks::visible() );

// ---- Files are no pages (1.17.1) --------------------------------------------------
$js = "$site/wp-includes/js/wp-emoji-release.min.js?ver=7.1";
wpnl_test_reset( array( 'enabled' => 1, 'noindex_header' => 1, 'presets' => array(), 'custom_rules' => '', 'exclude_rules' => '', 'other_params' => 1, 'allowed_params' => 'lang' ) );
check( 'files: other parameters leave them alone', ! $m( '/wp-includes/js/wp-emoji-release.min.js?ver=7.1' ) && ! $m( '/a/b.CSS?x=1' ) && $m( '/shop/?ver=7.1' ) && $m( '/?file=a.js' ) );
check( 'files: no rule is suggested', false === strpos( wp_json_encode( WPNL_Analyzer::suggest( array( $js ), true ) ), '?ver' ) );
wpnl_test_reset( array( 'enabled' => 1, 'noindex_header' => 1, 'presets' => array(), 'custom_rules' => '?ver', 'exclude_rules' => '' ) );
WPNL_Cleanup::clear();
check( 'files: an own rule still hides them, the clean-up leaves them out', $m( '/a.js?ver=1' ) && 1 === WPNL_Cleanup::add( array( $js, "$site/shop/?ver=1" ) ) );
$c                                    = WPNL_Cleanup::get();
$c['urls'][ WPNL_Cleanup::key( $js ) ] = $js; // From a clean-up started before 1.17.1.
update_option( WPNL_Cleanup::OPTION, $c, false );
$asked           = array();
$GLOBALS['http'] = static function ( $url ) use ( &$asked ) {
	$asked[] = $url;
	return array( 200, '<p>x</p>' );
};
update_option( WPNL_Watch::OPTION, array( 't' => 1, 'n' => 1, 'failed' => 0, 'bad' => array( $js ) ), false );
check( 'files: an old warning is gone', array() === WPNL_Watch::bad() );
check( 'files: never opened, not in the sitemap', WPNL_Watch::run( true ) && array( "$site/shop/?ver=1" ) === $asked && array( "$site/shop/?ver=1" ) === array_values( WPNL_Cleanup::pending( $c ) ) );

check( 'files: not counted in an older clean-up', 1 === count( WPNL_Cleanup::get()['urls'] ) && 1 === WPNL_Cleanup::status()['total'] );

// ---- Weekly check ----------------------------------------------------------------
wpnl_test_reset( $on + array( 'noindex_check' => 1 ) );
WPNL_Cleanup::clear();
delete_option( WPNL_Exports::OPTION );
check( 'watch: off by default', 0 === WPNL_Settings::defaults()['noindex_check'] );
$GLOBALS['opts'][ WPNL_OPTION ] = array_merge( $on, array( 'noindex_check' => 1 ) );
WPNL_Settings::flush();
check( 'watch: nothing to check', false === WPNL_Watch::run() && null === WPNL_Watch::get() );
$urls = array();
for ( $i = 0; $i < 12; $i++ ) {
	$urls[] = "$site/shop/?filter_color=c$i";
}
WPNL_Cleanup::add( array_merge( $urls, array( "$site/shop/?add-to-cart=5" ) ) );
$asked = array();
$page  = '<meta name="robots" content="noindex">';
$GLOBALS['http'] = static function ( $url ) use ( &$asked, &$page ) {
	$asked[] = $url;
	return array( 200, $page );
};
check( 'watch: five pages, fine', true === WPNL_Watch::run() && 5 === count( $asked ) && 5 === WPNL_Watch::get()['n'] && '' === WPNL_Watch::problem() && 'good' === WPNL_Health::noindex_test()['status'] );
check( 'watch: no address that does something', ! preg_grep( '~add-to-cart~', $asked ) );
$page = '<p>x</p>';
WPNL_Watch::run();
$bad = WPNL_Watch::bad();
check( 'watch: noindex is gone', 5 === count( $bad ) && false !== strpos( WPNL_Watch::problem(), '5 of 5' ) && 'recommended' === WPNL_Health::noindex_test()['status'] );
check( 'watch: weekly report and Site Health', false !== strpos( WPNL_Report::body(), '#wpnl-watch' ) && isset( WPNL_Health::tests( array() )['direct']['wpnl_noindex'] ) );
$page  = '<meta name="robots" content="noindex">';
$asked = array();
WPNL_Watch::run();
sort( $bad );
sort( $asked );
check( 'watch: the same pages first, then the warning goes', $bad === $asked && '' === WPNL_Watch::problem() );
$GLOBALS['http'] = static function () { return array( 503, '' ); };
WPNL_Watch::run();
check( 'watch: refused requests are no alarm', 5 === WPNL_Watch::get()['failed'] && 0 === WPNL_Watch::get()['n'] && '' === WPNL_Watch::problem() );
$GLOBALS['opts'][ WPNL_OPTION ]['noindex_check'] = 0;
WPNL_Settings::flush();
check( 'watch: switched off, only the button', false === WPNL_Watch::run() && true === WPNL_Watch::run( true ) && ! isset( WPNL_Health::tests( array() )['direct']['wpnl_noindex'] ) );
$GLOBALS['opts'][ WPNL_OPTION ]['dry_run'] = 1;
WPNL_Settings::flush();
check( 'watch: not in dry run', false === WPNL_Watch::run( true ) );
WPNL_Cleanup::clear();
delete_option( WPNL_Watch::OPTION );
unset( $GLOBALS['http'] );
