<?php
/**
 * Checks that need real WordPress (and WooCommerce): run by the test-only endpoint in
 * mu-plugins/wpnl-integration.php. Each check is [name, passed, detail].
 *
 * @package WPNoinlink
 */

/**
 * Save settings like the settings page does.
 *
 * @param array $changes Changes.
 */
function wpnl_it_set( array $changes ) {
	update_option( WPNL_OPTION, array_merge( WPNL_Settings::get(), $changes ) );
	WPNL_Settings::flush();
	WPNL_Rules::reset();
}

/**
 * Run one group of checks.
 *
 * @param string $group admin | params_on | params_off | bgscan.
 * @return array
 */
function wpnl_it_run( $group ) {
	$out = array();
	$ok  = static function ( $name, $cond, $detail = '' ) use ( &$out ) {
		$out[] = array( $name, (bool) $cond, $detail );
	};

	// "Hide all other parameters too": switched on, checked over HTTP by run.sh, switched off.
	if ( 'params_on' === $group || 'params_off' === $group ) {
		wpnl_it_set( array( 'other_params' => 'params_on' === $group ? 1 : 0 ) );
		$hidden = WPNL_Rules::instance()->matches( home_url( '/sample-page/?brandx=1' ) );
		$ok( $group . ': unknown parameter', ( 'params_on' === $group ) === $hidden );
		if ( 'params_on' === $group ) {
			$product = wc_get_products( array( 'limit' => 1 ) )[0];
			$ok( 'params_on: ?p= of a product stays', ! WPNL_Rules::instance()->matches( home_url( '/?p=' . $product->get_id() ) ) );
			$structure = get_option( 'permalink_structure' );
			update_option( 'permalink_structure', '' );
			WPNL_Rules::reset();
			$plain = home_url( '/?product=' . $product->get_slug() );
			$ok( 'params_on: plain permalinks keep products', ! WPNL_Rules::instance()->matches( $plain ), $plain );
			update_option( 'permalink_structure', $structure );
			WPNL_Rules::reset();
		}
		return $out;
	}

	if ( 'admin' === $group ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( 1 );
		$ok( 'plugin active', defined( 'WPNL_VERSION' ) && class_exists( 'WPNL_Health' ) && class_exists( 'WPNL_Dashboard' ), defined( 'WPNL_VERSION' ) ? WPNL_VERSION : '' );
		$ok( 'woocommerce active', class_exists( 'WooCommerce' ) );
		$ok( 'shop rule hides sorting', WPNL_Rules::instance()->matches( home_url( '/shop/?orderby=price' ) ) );
		$ok( 'normal page stays visible', ! WPNL_Rules::instance()->matches( home_url( '/sample-page/' ) ) );

		// Site Health, with the tests registered through the real filter.
		$tests = apply_filters( 'site_status_tests', array( 'direct' => array(), 'async' => array() ) );
		$ok( 'site health tests registered', isset( $tests['direct']['wpnl_status'], $tests['direct']['wpnl_detector'] ) );
		$ok( 'site health: active is good', 'good' === WPNL_Health::status_test()['status'] );
		wpnl_it_set( array( 'enabled' => 0 ) );
		$ok( 'site health: off is reported', 'recommended' === WPNL_Health::status_test()['status'] );
		wpnl_it_set( array( 'enabled' => 1, 'dry_run' => 1 ) );
		update_option( WPNL_Stats::DRY, array( 'since' => time() - 30 * DAY_IN_SECONDS ) );
		$ok( 'site health: old dry run is reported', 'recommended' === WPNL_Health::status_test()['status'] );
		wpnl_it_set( array( 'dry_run' => 0 ) );
		$ok( 'site health: detector check runs', in_array( WPNL_Health::detector_test()['status'], array( 'good', 'recommended' ), true ) );

		// Dashboard widget.
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		set_current_screen( 'dashboard' );
		do_action( 'wp_dashboard_setup' );
		global $wp_meta_boxes;
		$ok( 'dashboard widget added', isset( $wp_meta_boxes['dashboard']['normal']['core']['wpnl_dashboard'] ) );
		ob_start();
		WPNL_Dashboard::render();
		$html = ob_get_clean();
		$ok( 'dashboard widget renders', false !== strpos( $html, 'page=wpnoinlink&amp;tab=crawl' ) || false !== strpos( $html, 'page=wpnoinlink&#038;tab=crawl' ), substr( wp_strip_all_tags( $html ), 0, 120 ) );

		// Rule suggestions from Googlebot's crawl, with the real WordPress / WooCommerce query variables.
		$day = gmdate( 'Y-m-d' );
		$unc = array();
		foreach ( array( '/shop/?brandx=nike', '/shop/?brandx=puma', '/?product=test-product', '/?page_id=2', '/shop/?orderby=price' ) as $path ) {
			$unc = WPNL_Crawl_Log::track_uncovered( $unc, home_url( $path ), $day );
		}
		update_option( WPNL_Crawl_Log::OPTION, array( 'days' => array(), 'recent' => array(), 'uncovered' => $unc ), false );
		$sug = array_column( WPNL_Crawl_Log::suggestions(), 'count', 'rule' );
		$ok( 'crawl suggestions count uncovered parameter', isset( $sug['?brandx'] ) && 2 === $sug['?brandx'], wp_json_encode( $sug ) );
		$ok( 'crawl suggestions skip query variables', ! isset( $sug['?product'] ) && ! isset( $sug['?page_id'] ) && ! isset( $sug['?orderby'] ), wp_json_encode( $sug ) );
		$render = new ReflectionMethod( 'WPNL_Admin', 'render_crawl_suggestions' );
		if ( PHP_VERSION_ID < 80100 ) {
			$render->setAccessible( true );
		}
		ob_start();
		$render->invoke( WPNL_Admin::instance() );
		$card = ob_get_clean();
		$ok( 'crawl suggestions card lists the rule', false !== strpos( $card, 'value="?brandx"' ) && false !== strpos( $card, 'wpnl_add_rules' ), substr( wp_strip_all_tags( $card ), 0, 160 ) );
		delete_option( WPNL_Crawl_Log::OPTION );

		// Settings history: real option updates are recorded and can be undone.
		$ok( 'history records real changes', count( WPNL_History::get() ) >= 2 && 1 === (int) WPNL_History::get()[0]['user'], (string) count( WPNL_History::get() ) );
		$before = WPNL_Settings::get()['custom_rules'];
		wpnl_it_set( array( 'custom_rules' => $before . "\n?wpnl_it_rule" ) );
		$last = WPNL_History::get()[0];
		$ok( 'history shows the added rule', in_array( array( 'add', 'Rule added: ?wpnl_it_rule' ), WPNL_History::diff( $last['old'], $last['new'] ), true ) );
		$ok( 'history restore works', WPNL_History::restore( $last['t'] ) && $before === WPNL_Settings::get()['custom_rules'] && ! WPNL_Rules::instance()->matches( home_url( '/?wpnl_it_rule=1' ) ) );
		$ok( 'history records the restore', 'restore' === WPNL_History::get()[0]['source'] );
	}

	if ( 'bgscan' === $group ) {
		// The whole scan, through real HTTP requests to this site.
		WPNL_BgScan::reset();
		WPNL_BgScan::start();
		for ( $i = 0; $i < 40 && 'running' === WPNL_BgScan::state()['status']; $i++ ) {
			WPNL_BgScan::tick( 10, 60, true );
		}
		$s = WPNL_BgScan::state();
		$ok( 'bgscan finished', 'done' === $s['status'], $s['status'] . ' ' . $s['done'] . '/' . $s['total'] );
		$ok( 'bgscan read the sitemap', $s['total'] > 0 && ! $s['nomap'], 'total ' . $s['total'] );
		$ok( 'bgscan has no failed pages', 0 === (int) $s['failed'], 'failed ' . $s['failed'] );
		$leak = $s['leaks'][ home_url( '/shop/?orderby=popularity' ) ] ?? null;
		$ok( 'bgscan finds a hidden address outside links', $leak && 'span[data-url]' === $leak['w'] && false !== strpos( $leak['p'], '/links/' ), wp_json_encode( $s['leaks'] ) );
		$ok( 'bgscan keeps the source page', '' !== WPNL_BgScan::source( (string) array_key_first( $s['links'] ) ), (string) array_key_first( $s['links'] ) );
		$ok( 'bgscan sitemap check', 'good' === WPNL_Health::sitemap_test()['status'] );
		$ok( 'bgscan finished notice waits', WPNL_BgScan::unseen() );
		$rows = WPNL_BgScan::csv_rows();
		$ok( 'bgscan csv has every link', count( $rows ) === count( $s['links'] ) + 1, (string) count( $rows ) );
		WPNL_BgScan::mark_seen();
		$ok( 'bgscan notice dismissed', ! WPNL_BgScan::unseen() );

		// Monthly repeat: a month later the scan starts again by itself and finds nothing new.
		wpnl_it_set( array( 'bg_scan' => 1, 'bg_monthly' => 1 ) );
		$s              = WPNL_BgScan::state();
		$s['finished'] -= 31 * DAY_IN_SECONDS;
		update_option( WPNL_BgScan::OPTION, $s, false );
		$ok( 'bgscan monthly repeat starts', WPNL_BgScan::maybe_restart() && 1 === WPNL_BgScan::state()['auto'] );
		for ( $i = 0; $i < 40 && 'running' === WPNL_BgScan::state()['status']; $i++ ) {
			WPNL_BgScan::tick( 10, 60, true );
		}
		$s = WPNL_BgScan::state();
		$ok( 'bgscan repeat finished, nothing new', 'done' === $s['status'] && ! empty( $s['prev'] ) && array() === WPNL_BgScan::new_links(), count( WPNL_BgScan::new_links() ) . ' new' );
		wpnl_it_set( array( 'bg_monthly' => 0 ) );
	}
	return $out;
}
