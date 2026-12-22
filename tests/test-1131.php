<?php
// 1.13.1: Googlebot gets its answer before any DNS lookup.

$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
$GLOBALS['transients']      = array();
$GLOBALS['actions']         = array();
$ran  = 0;
$note = static function () use ( &$ran ) {
	++$ran;
};
foreach ( array( '66.249.66.1', '192.178.6.40', '2001:4860:4801:10::1' ) as $ip ) {
	$_SERVER['REMOTE_ADDR'] = $ip;
	WPNL_Crawl_Log::when_google( $note );
}
check( 'google: published addresses need no DNS', 3 === $ran && WPNL_Crawl_Log::is_verified_google() && array() === $GLOBALS['transients'] && empty( $GLOBALS['actions']['shutdown'] ) );
// An earlier failed lookup of a real address no longer hides Googlebot for a day.
$GLOBALS['transients'][ 'wpnl_gbv_' . md5( '66.249.66.1' ) ] = '0';
$_SERVER['REMOTE_ADDR'] = '66.249.66.1';
check( 'google: failed lookup in the cache is ignored', WPNL_Crawl_Log::is_verified_google() );

$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
WPNL_Crawl_Log::when_google( $note );
check( 'google: unknown address waits until the answer is sent', 3 === $ran && 1 === count( $GLOBALS['actions']['shutdown'] ) && ! isset( $GLOBALS['transients'][ 'wpnl_gbv_' . md5( '203.0.113.9' ) ] ) );
$GLOBALS['transients'][ 'wpnl_gbv_' . md5( '203.0.113.9' ) ] = '1'; // The lookup says yes.
$GLOBALS['actions']['shutdown'][0]();
check( 'google: and is counted afterwards', 4 === $ran );
$GLOBALS['transients'][ 'wpnl_gbv_' . md5( '203.0.113.9' ) ] = '0';
WPNL_Crawl_Log::when_google( $note );
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Chrome';
$_SERVER['REMOTE_ADDR']     = '66.249.66.1';
WPNL_Crawl_Log::when_google( $note );
check( 'google: fake Googlebot and browsers do nothing', 4 === $ran && 1 === count( $GLOBALS['actions']['shutdown'] ) );
unset( $_SERVER['HTTP_USER_AGENT'], $_SERVER['REMOTE_ADDR'] );
$GLOBALS['transients'] = array();
$GLOBALS['actions']    = array();
