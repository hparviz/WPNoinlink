<?php
// 1.15.0: low-power recognition, warnings, pace of the clean-up, check of old URLs.

$day = static function ( $ago ) {
	return gmdate( 'Y-m-d', time() - $ago * DAY_IN_SECONDS );
};
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
$_SERVER['REMOTE_ADDR']     = '66.249.66.1';
$ran = 0;
$cb  = static function () use ( &$ran ) {
	++$ran;
};
WPNL_Crawl_Log::check_google( $cb );
$first = $GLOBALS['opts'][ WPNL_Crawl_Log::SEEN_OPTION ];
$GLOBALS['opts'][ WPNL_Crawl_Log::SEEN_OPTION ]['last'] = 1000;
WPNL_Crawl_Log::check_google( $cb );
$GLOBALS['transients'] = array( 'wpnl_gbv_' . md5( '198.51.100.9' ) => '0' );
$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
WPNL_Crawl_Log::check_google( $cb );
check( 'low power: one write a day once Google is confirmed', 3 === $ran && time() - $first['last'] < 5 && array_merge( $first, array( 'last' => 1000 ) ) === $GLOBALS['opts'][ WPNL_Crawl_Log::SEEN_OPTION ] );
unset( $_SERVER['HTTP_USER_AGENT'], $_SERVER['REMOTE_ADDR'] );
$GLOBALS['transients'] = array();

$state = static function ( array $days, $last = null ) {
	$GLOBALS['opts'][ WPNL_Crawl_Log::SEEN_OPTION ] = array( 'days' => $days ) + ( null === $last ? array() : array( 'last' => $last ) );
	return WPNL_Crawl_Log::recognition();
};
$r = $state( array( $day( 6 ) => array( 1, 0 ), $day( 3 ) => array( 0, 4 ), $day( 0 ) => array( 0, 3 ) ), time() - 6 * DAY_IN_SECONDS );
check( 'recognition: lost after it worked', 'lost' === $r['state'] && $r['broken'] && 7 === $r['no'] && false !== strpos( WPNL_Crawl_Log::recognition_text( $r ), $day( 6 ) ) );
check( 'recognition: report, widget data and Site Health warn', '' !== WPNL_Report::data()['google'] && false !== strpos( WPNL_Report::body(), '#wpnl-google' ) && 'recommended' === WPNL_Health::google_test()['status'] );
$r = $state( array( $day( 2 ) => array( 1, 0 ), $day( 0 ) => array( 0, 90 ) ) );
check( 'recognition: two quiet days are no alarm', 'ok' === $r['state'] && ! $r['broken'] && $r['last'] <= time() && '' === WPNL_Report::data()['google'] );
$r = $state( array( $day( 9 ) => array( 1, 0 ), $day( 1 ) => array( 0, 4 ) ) );
check( 'recognition: a few fakes are no alarm', 'ok' === $r['state'] );
$r = $state( array( $day( 1 ) => array( 0, 9 ) ) );
check( 'recognition: never confirmed', 'hidden' === $r['state'] && $r['broken'] );
wpnl_test_reset( array( 'crawl_log' => 0 ) );
$state( array( $day( 1 ) => array( 0, 9 ) ) );
check( 'recognition: no warning when the log is off', '' === WPNL_Report::data()['google'] );

// Pace: 100 URLs, started 20 days ago.
wpnl_test_reset( array( 'enabled' => 1, 'noindex_header' => 1 ) );
$urls = array();
for ( $i = 0; $i < 100; $i++ ) {
	$urls[] = home_url( "/shop/?orderby=$i" );
}
WPNL_Cleanup::add( $urls );
$set = static function ( $ago ) {
	$GLOBALS['opts'][ WPNL_Cleanup::OPTION ]['t']     = time() - $ago * DAY_IN_SECONDS;
	$GLOBALS['opts'][ WPNL_Cleanup::OPTION ]['until'] = time() + ( 90 - $ago ) * DAY_IN_SECONDS;
};
$set( 20 );
$p = WPNL_Cleanup::pace( WPNL_Cleanup::get() );
check( 'pace: nothing seen, no estimate', 0 === $p['week'] && null === $p['need'] && ! $p['late'] && 100 === $p['left'] && 21 === count( $p['days'] ) );
WPNL_Cleanup::mark( array_fill_keys( array_slice( $urls, 0, 16 ), time() - 10 * DAY_IN_SECONDS ) );
WPNL_Cleanup::mark( array_fill_keys( array_slice( $urls, 16, 14 ), time() - 2 * DAY_IN_SECONDS ) );
$p = WPNL_Cleanup::pace( WPNL_Cleanup::get() );
check( 'pace: 14 in 7 days, 70 left', 14 === $p['week'] && 70 === $p['left'] && 35 === $p['need'] && ! $p['late'] && 16 === $p['days'][ $day( 10 ) ] && 14 === $p['days'][ $day( 2 ) ] );
$set( 70 );
$p = WPNL_Cleanup::pace( WPNL_Cleanup::get() );
check( 'pace: warns when the sitemap ends earlier', $p['late'] && 30 === count( $p['days'] ) );
$set( 2 );
check( 'pace: too early for an estimate', null === WPNL_Cleanup::pace( WPNL_Cleanup::get() )['need'] );
WPNL_Cleanup::clear();

// What Google needs to drop a URL.
$ok = static function ( ...$args ) {
	return WPNL_Cleanup::judge( ...$args )[0];
};
check( 'check: noindex header', $ok( 200, 'noindex, follow', '' ) && $ok( 200, 'max-snippet:5, googlebot: noindex', '' ) );
check( 'check: noindex meta', $ok( 200, '', '<head><meta name="viewport" content="x"><meta content="follow, noindex" name="robots"/>' ) && $ok( 200, '', "<META NAME='googlebot' CONTENT='none'>" ) );
check( 'check: other directives are no noindex', ! $ok( 200, 'max-image-preview:none', '' ) && ! $ok( 200, 'otherbot: noindex', '' ) && ! $ok( 200, '', '<meta name="robots" content="index, follow, max-image-preview:none"><meta name="description" content="noindex">' ) );
check( 'check: gone is fine', $ok( 404, '', '' ) && $ok( 410, '', '' ) );
check( 'check: redirect, refusal and error are not', ! $ok( 301, 'noindex', '', 'https://ex.com/' ) && ! $ok( 403, 'noindex', '' ) && ! $ok( 500, '', '' ) );
check( 'check: other spellings of the same address', WPNL_Cleanup::same_page( 'http://www.ex.com/shop?a=1', 'https://ex.com/shop/?a=1' ) && ! WPNL_Cleanup::same_page( 'https://ex.com/shop/?a=1', 'https://ex.com/shop/' ) && ! WPNL_Cleanup::same_page( 'https://ex.com/a/?a=1', 'https://other.com/a/?a=1' ) );
