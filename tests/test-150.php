<?php
// 1.5.0: page each scanned link was found on, Site Health checks, dashboard widget rows,
// and the background scan run from WP-CLI (forced, with the lock reported).

$u = 'https://www.ex.com';

// ---- Page a link was found on ----------------------------------------------------

$site = static function ( $url ) use ( $u ) {
	if ( "$u/wp-sitemap.xml" === $url ) {
		return array( 200, "<urlset><url><loc>$u/a/</loc></url><url><loc>$u/b/</loc></url></urlset>" );
	}
	// Both pages link to the same sorting URL; only /b/ links to its own filter.
	$extra = "$u/b/" === $url ? '<a href="/shop/?filter_color=red">r</a>' : '';
	return array( 200, '<a href="/shop/?orderby=price">p</a>' . $extra );
};
wpnl_test_reset( array( 'bg_scan' => 1, 'presets' => array(), 'custom_rules' => '' ) );
$GLOBALS['transients'] = array();
$GLOBALS['http']       = $site;
WPNL_BgScan::start();
WPNL_BgScan::tick( 5, 20 );
check( 'source: first page kept', "$u/a/" === WPNL_BgScan::source( "$u/shop/?orderby=price" ) );
check( 'source: page of a later link', "$u/b/" === WPNL_BgScan::source( "$u/shop/?filter_color=red" ) );
check( 'source: unknown link', '' === WPNL_BgScan::source( "$u/nope/" ) );
$s                       = WPNL_BgScan::state();
$s['links']["$u/old/?x"] = 1; // Stored by 1.4.x.
update_option( WPNL_BgScan::OPTION, $s );
check( 'source: scan from 1.4.x', '' === WPNL_BgScan::source( "$u/old/?x" ) );
check( 'source: suggestions still use the links', null !== WPNL_BgScan::suggestions() );

// ---- WP-CLI: forced step, lock reported ------------------------------------------

wpnl_test_reset( array( 'bg_scan' => 0, 'presets' => array(), 'custom_rules' => '' ) );
$GLOBALS['transients'] = array();
$GLOBALS['http']       = $site;
WPNL_BgScan::start();
WPNL_BgScan::tick( 5, 20 );
check( 'cli: setting off, cron does nothing', 'running' === WPNL_BgScan::state()['status'] );
check( 'cli: forced step runs', true === WPNL_BgScan::tick( 5, 20, true ) && 'done' === WPNL_BgScan::state()['status'] );
WPNL_BgScan::start();
set_transient( 'wpnl_bgscan_lock', 1 );
check( 'cli: lock reported', false === WPNL_BgScan::tick( 5, 20, true ) );
delete_transient( 'wpnl_bgscan_lock' );

// ---- Site Health -----------------------------------------------------------------

wpnl_test_reset( array( 'enabled' => 0 ) );
$r = WPNL_Health::status_test();
check( 'health: off is reported', 'recommended' === $r['status'] && 'wpnl_status' === $r['test'] && false !== strpos( $r['actions'], 'page=wpnoinlink' ) );

wpnl_test_reset( array( 'enabled' => 1, 'dry_run' => 1 ) );
update_option( WPNL_Stats::DRY, array( 'since' => time() - 20 * DAY_IN_SECONDS ) );
check( 'health: old dry run', 'recommended' === WPNL_Health::status_test()['status'] );
update_option( WPNL_Stats::DRY, array( 'since' => time() - 2 * DAY_IN_SECONDS ) );
check( 'health: new dry run is fine', 'good' === WPNL_Health::status_test()['status'] );

wpnl_test_reset( array( 'enabled' => 1 ) );
$r = WPNL_Health::status_test();
check( 'health: active', 'good' === $r['status'] && '' === $r['actions'] && 'blue' === $r['badge']['color'] );

$r = WPNL_Health::detector_test( array( array( 'name' => 'Woodmart', 'missing' => array( '?filter_' ) ), array( 'name' => 'YITH', 'missing' => array() ) ) );
check( 'health: missing rules named', 'recommended' === $r['status'] && false !== strpos( $r['description'], 'Woodmart' ) && false === strpos( $r['description'], 'YITH' ) );
check( 'health: all rules active', 'good' === WPNL_Health::detector_test( array( array( 'name' => 'YITH', 'missing' => array() ) ) )['status'] );
check( 'health: nothing detected', 'good' === WPNL_Health::detector_test( array() )['status'] );

$r = WPNL_Health::robots_test( array( array( 'rule' => '?orderby', 'sample' => '/?orderby=1', 'disallow' => '/*?orderby' ) ) );
check( 'health: robots conflict', 'recommended' === $r['status'] && false !== strpos( $r['description'], '?orderby' ) );
check( 'health: robots fine', 'good' === WPNL_Health::robots_test( array() )['status'] );
check( 'health: no robots.txt', 'good' === WPNL_Health::robots_test( null )['status'] );

check( 'health: no sitemap', 'recommended' === WPNL_Health::sitemap_test( false )['status'] );
check( 'health: sitemap', 'good' === WPNL_Health::sitemap_test( true )['status'] );
$GLOBALS['http'] = static function ( $url ) use ( $u ) { return "$u/sitemap_index.xml" === $url ? array( 200, '' ) : array( 404, '' ); };
check( 'health: second sitemap name found', 'good' === WPNL_Health::sitemap_test()['status'] );
$GLOBALS['http'] = static function () { return new WP_Error( 'down' ); };
check( 'health: sitemap request fails', 'recommended' === WPNL_Health::sitemap_test()['status'] );

// Tests are added to match the settings.
wpnl_test_reset( array( 'enabled' => 1, 'robots_check' => 1, 'bg_scan' => 0 ) );
$t = WPNL_Health::tests( array() );
check( 'health: tests registered', isset( $t['direct']['wpnl_status'], $t['direct']['wpnl_detector'], $t['async']['wpnl_robots'] ) && ! isset( $t['async']['wpnl_sitemap'] ) );
wpnl_test_reset( array( 'enabled' => 0, 'robots_check' => 1, 'bg_scan' => 1 ) );
$t = WPNL_Health::tests( array() );
check( 'health: tests follow the settings', ! isset( $t['async']['wpnl_robots'] ) && isset( $t['async']['wpnl_sitemap'] ) );

// ---- Dashboard widget ------------------------------------------------------------

$data = array(
	'week'    => array( 'all' => 1200, 'matched' => 300 ),
	'compare' => array( 'change' => -42.4 ),
	'dry'     => null,
);
wpnl_test_reset( array( 'crawl_log' => 1 ) );
$rows = WPNL_Dashboard::rows( $data, array( 'hidden' => 37, 'total' => 210 ) );
check( 'dashboard: home count', '37 of 210' === ( $rows['Hidden links on the home page'] ?? '' ) );
check( 'dashboard: googlebot week', '1,200' === ( $rows['Googlebot requests in the last 7 days'] ?? '' ) && '300' === ( $rows['of them to hidden URLs'] ?? '' ) );
check( 'dashboard: change', '-42%' === ( $rows['Hidden-URL hits per day since the start'] ?? '' ) );
$data['compare'] = null;
$data['dry']     = array( 'links' => 55 );
wpnl_test_reset( array( 'crawl_log' => 0 ) );
$rows = WPNL_Dashboard::rows( $data, null );
check( 'dashboard: crawl log off, no count', array( 'Dry run: links that would have been hidden' => '55' ) === $rows );
