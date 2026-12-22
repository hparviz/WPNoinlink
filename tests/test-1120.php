<?php
// 1.12.0: Excel / zip import, clean-up of old URLs, server access log.

$tmp  = ( is_writable( sys_get_temp_dir() ) ? sys_get_temp_dir() : __DIR__ ) . '/wpnl-test-' . getmypid() . '.tmp';
$site = 'https://www.ex.com';
$use  = static function ( array $s = array() ) {
	wpnl_test_reset( array_merge( WPNL_Settings::defaults(), array( 'enabled' => 1, 'noindex_header' => 1, 'dry_run' => 0 ), $s ) );
	$GLOBALS['opts']['permalink_structure'] = '/%postname%/';
};
$use();

// Import.
file_put_contents( $tmp, "URL,Last crawled\n$site/shop/?orderby=price,2026-11-18\n" );
check( 'import: csv', array( "$site/shop/?orderby=price" ) === WPNL_Analyzer::extract_urls( WPNL_Import::text( $tmp ) ) );
if ( class_exists( 'ZipArchive' ) ) {
	$make = static function ( array $files ) use ( $tmp ) {
		@unlink( $tmp );
		$z = new ZipArchive();
		$z->open( $tmp, ZipArchive::CREATE );
		foreach ( $files as $n => $b ) {
			$z->addFromString( $n, $b );
		}
		$z->close();
	};
	$make( array( 'xl/sharedStrings.xml' => "<sst><si><t>URL</t></si><si><t xml:space=\"preserve\">$site/shop/?filter_color=red,blue&amp;orderby=price</t></si></sst>", 'xl/worksheets/sheet1.xml' => "<x:is><x:t>$site/shop/?min_price=1</x:t></x:is>", 'xl/styles.xml' => "<t>$site/no/</t>" ) );
	check( 'import: xlsx, comma and &amp; kept, other parts ignored', array( "$site/shop/?filter_color=red,blue&orderby=price", "$site/shop/?min_price=1" ) === WPNL_Analyzer::extract_urls( WPNL_Import::text( $tmp ) ) );
	$make( array( 'Table.csv' => "URL,Last crawled\n$site/a/?add-to-cart=1,2026-11-18\n", 'Chart.csv' => "Date,Pages\n2026-11-18,5\n", 'dir/evil.php' => "$site/no/" ) );
	check( 'import: zip of csv files', array( "$site/a/?add-to-cart=1" ) === WPNL_Analyzer::extract_urls( WPNL_Import::text( $tmp ) ) );
	$make( array( 'word/document.xml' => '<t>x</t>' ) );
	check( 'import: other archive', null === WPNL_Import::text( $tmp ) );
}
file_put_contents( $tmp, "PK\x03\x04broken" );
if ( class_exists( 'ZipArchive' ) ) {
	check( 'import: broken archive', null === WPNL_Import::text( $tmp ) );
}

file_put_contents( $tmp, "\x1f\x8b\x08\0\0$site/shop/?orderby=price\n" );
check( 'import: other binary file', null === WPNL_Import::text( $tmp ) );

// Clean-up.
check( 'cleanup: none at first', null === WPNL_Cleanup::get() && 0 === WPNL_Cleanup::mark( array( "$site/shop/?orderby=price" => time() ) ) );
check( 'cleanup: key ignores www, scheme and encoding', WPNL_Cleanup::key( 'http://ex.com/shop/?filter_x=%D8%B1' ) === WPNL_Cleanup::key( 'https://www.ex.com/shop/?filter_x=ر' ) && WPNL_Cleanup::key( "$site/a?b=1" ) !== WPNL_Cleanup::key( "$site/a?b=2" ) );
$n = WPNL_Cleanup::add( array( "$site/shop/?orderby=price", 'http://ex.com/shop/?orderby=price', "$site/shop/?filter_color=red,blue&orderby=date", "$site/shop/?add-to-cart=5", "$site/product/shoe/", 'https://other.com/?orderby=price' ) );
$c = WPNL_Cleanup::get();
check( 'cleanup: hidden URLs once, real pages and actions left out', 2 === $n && array( "$site/product/shoe/" ) === array_values( $c['skipped'] ) && 1 === count( $c['actions'] ) );
$token = $c['token'];
check( 'cleanup: a second export is added to the same sitemap', 3 === WPNL_Cleanup::add( array( "$site/shop/?min_price=1", "$site/shop/?orderby=price" ) ) && $token === WPNL_Cleanup::get()['token'] );
$c   = WPNL_Cleanup::get();
$xml = WPNL_Cleanup::xml( $c, WPNL_Cleanup::pending( $c ) );
check( 'cleanup: sitemap XML', 3 === substr_count( $xml, '<loc>' ) && false !== strpos( $xml, 'red,blue&amp;orderby=date' ) );
check( 'cleanup: sitemap address', 1 === preg_match( '~/noinlink-old-urls-[a-f0-9]{16}\.xml$~', WPNL_Cleanup::sitemap_url( $c ) ) );
check( 'cleanup: visit before the start does not count', 0 === WPNL_Cleanup::mark( array( "$site/shop/?orderby=price" => $c['t'] - 10 ) ) );
check( 'cleanup: visit counts once', 1 === WPNL_Cleanup::mark( array( 'https://ex.com/shop/?orderby=price' => time(), "$site/unknown/?orderby=1" => time() ) ) && 0 === WPNL_Cleanup::mark( array( "$site/shop/?orderby=price" => time() ) ) );
check( 'cleanup: visited URL leaves the sitemap', 2 === count( WPNL_Cleanup::pending( $c ) ) );
foreach ( array( 'dry_run' => array( 'dry_run' => 1 ), 'noindex' => array( 'noindex_header' => 0 ), 'disabled' => array( 'enabled' => 0 ) ) as $why => $set ) {
	$keep = $GLOBALS['opts'];
	$use( $set );
	$GLOBALS['opts'] += $keep;
	check( "cleanup: paused, $why", $why === WPNL_Cleanup::blocker() && 0 === WPNL_Cleanup::mark( array( "$site/shop/?min_price=1" => time() ) ) );
	$GLOBALS['opts'] = $keep;
	WPNL_Settings::flush();
}
$keep = $GLOBALS['opts'];
$use( array( 'exclude_rules' => '?min_price' ) );
$GLOBALS['opts'] += $keep;
check( 'cleanup: a URL that is visible again is not submitted', ! in_array( "$site/shop/?min_price=1", WPNL_Cleanup::pending( $c ), true ) );
WPNL_Cleanup::clear();
check( 'cleanup: deleted', null === WPNL_Cleanup::get() && array() === WPNL_Cleanup::seen() );

// Access log.
$use();
WPNL_Cleanup::add( array( "$site/shop/?orderby=price", "$site/shop/?orderby=date", "$site/shop/?orderby=rating" ) );
$bot  = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
$line = static function ( $path, $ip = '66.249.66.1', $status = 200, $ua = null, $pre = '', $time = null ) use ( $bot ) {
	return $pre . $ip . ' - - [' . gmdate( 'd/M/Y:H:i:s O', $time ?? time() + 5 ) . '] "GET ' . $path . ' HTTP/1.1" ' . $status . ' 1234 "-" "' . ( $ua ?? $bot ) . "\"\n";
};
$log = $line( '/shop/?orderby=price' )
	. $line( '/shop/?orderby=date', '2001:4860:4801:10::1', 304 )
	. $line( '/shop/?orderby=rating', '66.249.66.1', 200, null, '', time() - 86400 )
	. $line( '/product/shoe/' )
	. $line( '/shop/?filter_x=a.js' )
	. $line( '/a.css?ver=1' )
	. $line( '/shop/?brandx=1&add_to_quote=1', '66.249.66.2' )
	. $line( '/shop/?orderby=price', '66.249.66.1', 200, 'Mozilla/5.0 Chrome' )
	. $line( '/shop/?orderby=price', '66.249.66.1', 200, null, 'other.com ' )
	. $line( '/shop/?orderby=price', '66.249.66.1', 200, null, 'www.ex.com:443 ' )
	. "Googlebot nonsense\n";
file_put_contents( $tmp, $log );
$r = WPNL_Access_Log::analyze( $tmp );
check( 'log: numbers', 11 === $r['lines'] && 8 === $r['parsed'] && 1 === $r['assets'] && 7 === $r['pages'] && 5 === $r['hidden'] && $r['complete'] );
check( 'log: status codes', array( 200 => 6, 304 => 1 ) === $r['status'] );
check( 'log: only new visits with a full answer are ticked off', 1 === $r['ticked'] && 2 === count( WPNL_Cleanup::pending( WPNL_Cleanup::get() ) ) );
check( 'log: suggestions have no whole sections', ! in_array( 'section', array_column( $r['suggest']['items'], 'type' ), true ) );
if ( function_exists( 'gzencode' ) ) {
	// The first line of a .tar.gz follows the 512-byte tar header, the last one is followed by zeros.
	file_put_contents( $tmp, gzencode( str_pad( 'Dec-2026.log', 512, "\0" ) . $log . str_repeat( "\0", 1024 ) ) );
	$t = WPNL_Access_Log::analyze( $tmp );
	check( 'log: tar.gz gives the same numbers', $t['parsed'] === $r['parsed'] && $t['pages'] === $r['pages'] && $t['hidden'] === $r['hidden'] );
}
$big = str_repeat( $line( '/product/shoe/' ), 2100 );
file_put_contents( $tmp, $big );
$r = WPNL_Access_Log::analyze( $tmp, -1 );
check( 'log: stops at the time limit', false === $r['complete'] && 2000 === $r['lines'] );
check( 'log: missing file', null === @WPNL_Access_Log::analyze( $tmp . '-none' ) );
@unlink( $tmp );
