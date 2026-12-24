<?php
// 1.18.0: three-step setup, information for support, names of page caches.

require_once WPNL_DIR . 'includes/class-wpnl-setup.php';
require_once WPNL_DIR . 'includes/class-wpnl-support.php';

$save = static function ( array $s ) {
	$old = get_option( WPNL_OPTION );
	update_option( WPNL_OPTION, $s );
	WPNL_History::record( $old, $s );
	WPNL_Settings::flush();
};

// When the setup opens by itself.
wpnl_test_reset( WPNL_Settings::defaults() );
delete_option( WPNL_Setup::OPTION );
delete_option( WPNL_History::OPTION );
check( 'setup: not on a site that had settings already', ! WPNL_Setup::pending() );
update_option( WPNL_Setup::OPTION, 1 );
check( 'setup: opens on a new site', WPNL_Setup::pending() );
WPNL_History::$source = 'setup';
$save( array_merge( WPNL_Settings::defaults(), array( 'custom_rules' => '?from_setup' ) ) );
check( 'setup: stays open after its own change', WPNL_Setup::pending() );
$save( array_merge( WPNL_Settings::defaults(), array( 'custom_rules' => '?by_hand' ) ) );
check( 'setup: closed once somebody changed the settings', ! WPNL_Setup::pending() );
delete_option( WPNL_History::OPTION );

// Its buttons.
update_option( WPNL_Setup::OPTION, 1 );
update_option( 'wpnl_welcome', 1 );
check( 'setup: skip leaves the settings alone', '' === WPNL_Setup::apply( 'skip' ) && ! WPNL_Setup::pending() && ! get_option( 'wpnl_welcome' ) && 0 === (int) WPNL_Settings::value( 'dry_run' ) );
check( 'setup: dry run', 'setup_dry' === WPNL_Setup::apply( 'dry' ) && 1 === WPNL_Settings::value( 'dry_run' ) && 1 === WPNL_Settings::value( 'enabled' ) );
$save( array_merge( WPNL_Settings::get(), array( 'enabled' => 0 ) ) );
check( 'setup: switch on', 'setup_on' === WPNL_Setup::apply( 'on' ) && 0 === WPNL_Settings::value( 'dry_run' ) && 1 === WPNL_Settings::value( 'enabled' ) );
check( 'setup: unknown button only closes it', '' === WPNL_Setup::apply( 'x' ) );
check( 'setup: history source is put back', 'settings' === WPNL_History::$source );

// Adding rules.
check( 'add rules: new and valid ones only', 1 === WPNL_Analyzer::add_rules( array( '?new_one', '?by_hand', 'two words', '# note' ), 'rules' ) && in_array( '?new_one', WPNL_Settings::lines( WPNL_Settings::value( 'custom_rules' ) ), true ) );
check( 'add rules: nothing new', 0 === WPNL_Analyzer::add_rules( array( '?new_one' ), 'rules' ) );

// Private data never gets into the text for support.
wpnl_test_reset( WPNL_Settings::defaults() );
update_option( WPNL_Cleanup::OPTION, array( 'urls' => array(), 'token' => '0123456789abcdef' ) );
$t = WPNL_Support::scrub( "a\n  regex:^https://www\\.ex\\.com/x\n  https://ex.com/y /noinlink-old-urls-0123456789abcdef.xml\n  me+shop@mail.example.org 203.0.113.7 203.0.113.0/24 2001:db8::1 2001:db8:0:1:2:3:4:5/64 203\\.0\\.113\\.9" );
foreach ( array( 'ex.com', 'ex\\.com', '0123456789abcdef', 'mail.example', 'shop@', '203', '2001', 'db8' ) as $private ) {
	check( 'support: removed ' . $private, false === strpos( $t, $private ), $t );
}
$keep = "PHP: 8.3.14\nWordPress: 7.1.2\n12:30 ?color /shop/*\nTheme: A 1.2.3";
check( 'support: versions, times and rules stay', WPNL_Support::scrub( $keep ) === $keep, WPNL_Support::scrub( $keep ) );

$changes = new ReflectionMethod( 'WPNL_Support', 'changes' );
if ( PHP_VERSION_ID < 80100 ) {
	$changes->setAccessible( true );
}
$d = WPNL_Settings::defaults();
check( 'support: recommended settings', array( 'none' => 'all as recommended' ) === $changes->invoke( null, $d ) );
$c = $changes->invoke( null, array_merge( $d, array( 'report_email' => 'me@ex.org', 'ip_proxies' => '203.0.113.7', 'dry_run' => 1, 'custom_rules' => "# call Sara\n?mine", 'presets' => array_merge( array_diff( $d['presets'], array( 'login' ) ), array( 'feeds' ) ) ) ) );
check( 'support: e-mail and CDN addresses only as set', 'set (left out here)' === $c['report_email'] && 'set (left out here)' === $c['ip_proxies'] );
check( 'support: changed settings', '1' === $c['dry_run'] && 'also on: feeds; off: login' === $c['presets'], json_encode( $c ) );
check( 'support: own rules without the notes', "\n  ?mine" === $c['custom_rules'] );
delete_option( WPNL_Cleanup::OPTION );

// Names of the caches without purging them.
$GLOBALS['actions']['litespeed_purge_all'] = 1;
$GLOBALS['fired'] = array();
check( 'cache: active names', array( 'LiteSpeed Cache' ) === WPNL_Cache::active() && ! $GLOBALS['fired'] );
unset( $GLOBALS['actions']['litespeed_purge_all'] );
wpnl_test_reset( WPNL_Settings::defaults() );
