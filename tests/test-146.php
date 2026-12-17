<?php
// 1.4.6: regression tests for the 1.4.4 background scan and the 1.4.5 language fixes.

// ---- Plugin language -------------------------------------------------------------

// Persian on a site in another language: the file is loaded for the current locale
// (no locale argument), otherwise WordPress 6.5+ never uses it (bug fixed in 1.4.5).
wpnl_test_reset( array( 'ui_language' => 'fa_IR' ) );
$GLOBALS['locale'] = 'en_US';
WPNL_I18n::load();
$load = array_values( array_filter( $GLOBALS['i18n'], static function ( $c ) { return 'load' === $c[0]; } ) );
check( 'i18n: persian file loaded once', 1 === count( $load ) );
check( 'i18n: persian file path', 'wpnoinlink' === $load[0][1] && substr( $load[0][2], -strlen( 'languages/wpnoinlink-fa_IR.mo' ) ) === 'languages/wpnoinlink-fa_IR.mo' );
check( 'i18n: loaded for the current locale', 3 === count( $load[0] ) );
check( 'i18n: earlier translations dropped first', array( 'unload', 'wpnoinlink', true ) === $GLOBALS['i18n'][0] );
check( 'i18n: bundled file exists', is_readable( $load[0][2] ) );

// English: nothing may load, also not just in time.
wpnl_test_reset( array( 'ui_language' => 'en_US' ) );
WPNL_I18n::load();
check( 'i18n: english unloads', array( array( 'unload', 'wpnoinlink' ) ) === $GLOBALS['i18n'] );
check( 'i18n: english blocks other files', true === WPNL_I18n::override( false, 'wpnoinlink' ) );
check( 'i18n: other plugins untouched', false === WPNL_I18n::override( false, 'woocommerce' ) );

// Same as WordPress: the bundled file when there is one for the locale.
wpnl_test_reset();
$GLOBALS['locale'] = 'fa_IR';
WPNL_I18n::load();
check( 'i18n: wordpress language, bundled file', 1 === count( $GLOBALS['i18n'] ) && 'load' === $GLOBALS['i18n'][0][0] );
$GLOBALS['i18n']   = array();
$GLOBALS['locale'] = 'de_DE';
WPNL_I18n::load();
check( 'i18n: wordpress language, no bundled file', array() === $GLOBALS['i18n'] );
check( 'i18n: no override', false === WPNL_I18n::override( false, 'wpnoinlink' ) );
$GLOBALS['locale'] = 'en_US';

// Block-editor strings follow the choice.
wpnl_test_reset( array( 'ui_language' => 'fa_IR' ) );
check( 'i18n: script file swapped', '/l/wpnoinlink-fa_IR-abc.json' === WPNL_I18n::script_file( '/l/wpnoinlink-de_DE-abc.json', 'h', 'wpnoinlink' ) );
check( 'i18n: other domains untouched', '/l/x-de_DE-abc.json' === WPNL_I18n::script_file( '/l/x-de_DE-abc.json', 'h', 'x' ) );
wpnl_test_reset( array( 'ui_language' => 'en_US' ) );
check( 'i18n: english has no script file', false === WPNL_I18n::script_file( '/l/wpnoinlink-fa_IR-abc.json', 'h', 'wpnoinlink' ) );

// ---- Background scan -------------------------------------------------------------

// A small site: index -> one sitemap with five pages. Page 3 fails, page 4 kills the request.
$site = static function ( $url ) {
	$u = 'https://www.ex.com';
	switch ( $url ) {
		case "$u/wp-sitemap.xml":
			return array( 200, "<sitemapindex><sitemap><loc>$u/wp-sitemap-posts-post-1.xml</loc></sitemap></sitemapindex>" );
		case "$u/wp-sitemap-posts-post-1.xml":
			$locs = '';
			foreach ( array( 'p1', 'p2', 'p3', 'p4', 'p5' ) as $p ) {
				$locs .= "<url><loc>$u/$p/</loc></url>";
			}
			return array( 200, "<urlset>$locs</urlset>" );
		case "$u/p3/":
			return new WP_Error( 'timeout' );
		case "$u/p4/":
			throw new RuntimeException( 'request died' );
	}
	$page = basename( $url );
	return array( 200, "<a href=\"/shop/?orderby=$page\">x</a><a href=\"/$page-next/\">y</a>" );
};

// Off when the setting is off.
wpnl_test_reset( array( 'bg_scan' => 0 ) );
WPNL_BgScan::start();
$GLOBALS['http'] = $site;
WPNL_BgScan::tick( 5, 20 );
check( 'bgscan: nothing while switched off', array() === $GLOBALS['requests'] );

// One step at a time: a running step holds the lock.
wpnl_test_reset( array( 'bg_scan' => 1, 'presets' => array(), 'custom_rules' => '' ) );
$GLOBALS['transients'] = array( 'wpnl_bgscan_lock' => 1 );
WPNL_BgScan::start();
$GLOBALS['http'] = $site;
WPNL_BgScan::tick( 5, 20 );
check( 'bgscan: locked step skipped', array() === $GLOBALS['requests'] );

// A request that dies mid-page: progress before it is kept, and the page is not tried again.
$GLOBALS['transients'] = array();
WPNL_BgScan::start();
$died = false;
try {
	WPNL_BgScan::tick( 5, 20 );
} catch ( RuntimeException $e ) {
	$died = true;
}
$s = WPNL_BgScan::state();
check( 'bgscan: request died on page 4', $died );
check( 'bgscan: sitemaps read and saved', 5 === $s['total'] && array() === $s['sitemaps'] );
check( 'bgscan: page 4 counted before the request', 4 === $s['done'] && 1 === $s['failed'] );
check( 'bgscan: page 4 not queued again', array( 'https://www.ex.com/p5/' ) === $s['queue'] );
check( 'bgscan: links of earlier pages kept', isset( $s['links']['https://www.ex.com/shop/?orderby=p1'] ) && isset( $s['links']['https://www.ex.com/shop/?orderby=p2'] ) );

// The next step (lock expired) finishes the scan.
$GLOBALS['transients'] = array();
WPNL_BgScan::tick( 5, 20 );
$s = WPNL_BgScan::state();
check( 'bgscan: finished', 'done' === $s['status'] && 5 === $s['done'] && 0 === $s['nomap'] );
check( 'bgscan: lock released', false === get_transient( 'wpnl_bgscan_lock' ) );
check( 'bgscan: suggestions from the links', '?orderby' === ( WPNL_BgScan::suggestions()['items'][0]['rule'] ?? '' ) );

// No time left: the step does nothing and leaves the queue for the next one.
WPNL_BgScan::start();
$GLOBALS['requests'] = array();
WPNL_BgScan::tick( 5, 0 );
$s = WPNL_BgScan::state();
check( 'bgscan: time budget respected', array() === $GLOBALS['requests'] && 'running' === $s['status'] );

// No sitemap at all: done, with a clear flag for the message.
$GLOBALS['http'] = static function () { return array( 404, '' ); };
WPNL_BgScan::start();
WPNL_BgScan::tick( 5, 20 );
$s = WPNL_BgScan::state();
check( 'bgscan: no sitemap', 'done' === $s['status'] && 1 === $s['nomap'] && 0 === $s['total'] );
