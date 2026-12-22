<?php
// 1.14.0: Google behind a CDN, and who opened the temporary sitemap.

$bot = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

// Ranges and header names from the form.
list( $ok, $bad ) = WPNL_Crawl_Log::parse_ranges( "203.0.113.0/24, 198.51.100.7\n2001:db8::/32، 0.0.0.0/0 ::/0 10.0.0.0/33 1.2.3.4/x cdn.example 203.0.113.0/24" );
check( 'ip: valid ranges', array( '203.0.113.0/24', '198.51.100.7', '2001:db8::/32' ) === $ok );
check( 'ip: whole internet and nonsense refused', array( '0.0.0.0/0', '::/0', '10.0.0.0/33', '1.2.3.4/x', 'cdn.example' ) === $bad );
check( 'ip: header names', 'X-Real-IP' === WPNL_Crawl_Log::header_name( ' X-Real-IP ' ) && '' === WPNL_Crawl_Log::header_name( "X\nY" ) && '' === WPNL_Crawl_Log::header_name( array() ) );

// The visitor is the last address that is no known proxy; what stands before it can be forged.
$cdn = array( '203.0.113.0/24' );
check( 'ip: forwarded single', '66.249.66.1' === WPNL_Crawl_Log::forwarded_ip( '66.249.66.1', $cdn ) );
check( 'ip: forwarded chain through proxies', '66.249.66.1' === WPNL_Crawl_Log::forwarded_ip( '66.249.66.1, 203.0.113.5, 203.0.113.6', $cdn ) );
check( 'ip: forged first address is ignored', '198.51.100.9' === WPNL_Crawl_Log::forwarded_ip( '66.249.66.1, 198.51.100.9, 203.0.113.5', $cdn ) );
check( 'ip: ports and brackets', '66.249.66.1' === WPNL_Crawl_Log::forwarded_ip( '66.249.66.1:4711', $cdn ) && '2001:4860:4801::1' === WPNL_Crawl_Log::forwarded_ip( '[2001:4860:4801::1]:443', $cdn ) );
check( 'ip: other text is no address', '' === WPNL_Crawl_Log::forwarded_ip( 'unknown', $cdn ) && '' === WPNL_Crawl_Log::forwarded_ip( '', $cdn ) );

// Without settings the header is never believed; it is only used as a hint.
$_SERVER['HTTP_USER_AGENT'] = $bot;
$_SERVER['REMOTE_ADDR']     = '203.0.113.5';
$_SERVER['HTTP_X_REAL_IP']  = '66.249.66.1';
$_SERVER['HTTP_COOKIE']     = 'a=1';
$_SERVER['HTTP_HOST']       = '192.0.2.80:8080';
$GLOBALS['transients']      = array( 'wpnl_gbv_' . md5( '203.0.113.5' ) => '0' ); // DNS says: not Google.
check( 'ip: header alone is not trusted', '203.0.113.5' === WPNL_Crawl_Log::client_ip() && array( 'X-Real-Ip' => '66.249.66.1' ) === WPNL_Crawl_Log::address_headers() );
check( 'recognition: nothing yet', 'none' === WPNL_Crawl_Log::recognition()['state'] );
$ran = array();
$cb  = static function ( $ok ) use ( &$ran ) {
	$ran[] = $ok;
};
for ( $i = 0; $i < 4; $i++ ) {
	WPNL_Crawl_Log::check_google( $cb );
}
check( 'recognition: too few', 'few' === WPNL_Crawl_Log::recognition()['state'] && array( false, false, false, false ) === $ran );
WPNL_Crawl_Log::check_google( $cb );
$r = WPNL_Crawl_Log::recognition();
check( 'recognition: hidden, with the header and the CDN address', 'hidden' === $r['state'] && 5 === $r['no'] && 'X-Real-Ip' === $r['header'] && array( '203.0.113.5' ) === $r['proxies'] );
check( 'recognition: Site Health warns', 'recommended' === WPNL_Health::google_test()['status'] );
WPNL_Crawl_Log::check_google( $cb, false );
check( 'recognition: uncounted check', 5 === WPNL_Crawl_Log::recognition()['no'] );

// A fake Googlebot without such a header leaves no address behind.
unset( $_SERVER['HTTP_X_REAL_IP'] );
$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
$GLOBALS['transients'][ 'wpnl_gbv_' . md5( '198.51.100.9' ) ] = '0';
WPNL_Crawl_Log::check_google( $cb );
check( 'recognition: no visitor address is stored', false === strpos( serialize( $GLOBALS['opts'][ WPNL_Crawl_Log::SEEN_OPTION ] ), '198.51.100.9' ) );
$GLOBALS['opts'][ WPNL_Crawl_Log::SEEN_OPTION ]['days'][ gmdate( 'Y-m-d' ) ][1] = WPNL_Crawl_Log::SEEN_MAX;
WPNL_Crawl_Log::check_google( $cb );
check( 'recognition: daily limit', WPNL_Crawl_Log::SEEN_MAX === WPNL_Crawl_Log::recognition()['no'] );
$GLOBALS['opts'][ WPNL_Crawl_Log::SEEN_OPTION ]['days'] = array( gmdate( 'Y-m-d', time() - 20 * DAY_IN_SECONDS ) => array( 3, 9 ) );
check( 'recognition: old days do not count', 'none' === WPNL_Crawl_Log::recognition()['state'] );

// With the header and the CDN addresses set, Google is recognised, only through the CDN.
wpnl_test_reset( array( 'ip_header' => 'x-real-ip', 'ip_proxies' => '203.0.113.0/24' ) );
$_SERVER['HTTP_X_REAL_IP'] = '66.249.66.1';
$_SERVER['REMOTE_ADDR']    = '203.0.113.77';
$ran                       = array();
WPNL_Crawl_Log::check_google( $cb );
check( 'ip: Google through the CDN', '66.249.66.1' === WPNL_Crawl_Log::client_ip() && array( true ) === $ran && 'ok' === WPNL_Crawl_Log::recognition()['state'] );
$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
check( 'ip: same header from elsewhere is a fake', '198.51.100.9' === WPNL_Crawl_Log::client_ip() && ! WPNL_Crawl_Log::is_verified_google() );
$_SERVER['REMOTE_ADDR']    = '203.0.113.77';
$_SERVER['HTTP_X_REAL_IP'] = 'unknown';
check( 'ip: useless header value', '203.0.113.77' === WPNL_Crawl_Log::client_ip() );
unset( $_SERVER['HTTP_X_REAL_IP'], $_SERVER['HTTP_USER_AGENT'], $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_COOKIE'], $_SERVER['HTTP_HOST'] );
$GLOBALS['transients'] = array();

// Requests for the sitemap: 10 of Googlebot and 5 of others are kept, newest first.
wpnl_test_reset( array( 'enabled' => 1, 'noindex_header' => 1 ) );
$note = new ReflectionMethod( 'WPNL_Cleanup', 'note' );
if ( PHP_VERSION_ID < 80100 ) {
	$note->setAccessible( true );
}
$note->invoke( null, array( 't' => 1, 'w' => 'google', 'c' => 200, 'n' => 5, 'ms' => 800 ) );
for ( $i = 2; $i < 30; $i++ ) {
	$note->invoke( null, array( 't' => $i, 'w' => 'other', 'c' => 200, 'n' => 5, 'ms' => 800 ) );
}
$rows = WPNL_Cleanup::requests();
check( 'requests: others cannot push Google out', 6 === count( $rows ) && 29 === $rows[0]['t'] && 1 === $rows[5]['t'] );
for ( $i = 30; $i < 45; $i++ ) {
	$note->invoke( null, array( 't' => $i, 'w' => 'claim', 'c' => 200, 'n' => 5, 'ms' => 800 ) );
}
check( 'requests: at most 15', 15 === count( WPNL_Cleanup::requests() ) );
WPNL_Cleanup::add( array( home_url( '/shop/?orderby=price' ) ) );
$GLOBALS['opts'][ WPNL_Cleanup::OPTION ]['t'] = time() - 30 * DAY_IN_SECONDS;
check( 'status: read by someone who could not be confirmed', 'unproven' === WPNL_Cleanup::status()['state'] && '' !== WPNL_Cleanup::message( 'unproven' ) );
$GLOBALS['opts'][ WPNL_Cleanup::LOG ] = array();
check( 'status: not read at all', 'unread' === WPNL_Cleanup::status()['state'] );
WPNL_Cleanup::clear();
check( 'requests: deleted with the clean-up', array() === WPNL_Cleanup::requests() );
