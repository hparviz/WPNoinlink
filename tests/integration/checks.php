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
 * Texts that a tab of the settings page does not contain.
 *
 * @param string   $tab   Tab.
 * @param string[] $texts Texts.
 * @return string[]
 */
function wpnl_it_missing( $tab, array $texts ) {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	wp_set_current_user( 1 );
	$_GET['tab'] = $tab;
	ob_start();
	WPNL_Admin::instance()->render();
	$html = ob_get_clean();
	unset( $_GET['tab'] );
	return array_values(
		array_filter(
			$texts,
			static function ( $t ) use ( $html ) {
				return false === strpos( $html, $t );
			}
		)
	);
}

/**
 * Run one group of checks.
 *
 * @param string $group setup | admin | checkup | params_on | params_off | paged_on | paged_off | cleanup_on | ip_on | ip_off | cleanup_pause | cleanup_off | editions | bgscan.
 * @return array
 */
function wpnl_it_run( $group ) {
	$out = array();
	$ok  = static function ( $name, $cond, $detail = '' ) use ( &$out ) {
		$out[] = array( $name, (bool) $cond, $detail );
	};

	// The first group: settings as they are right after the activation.
	if ( 'setup' === $group ) {
		$ok( 'setup: waits on a new site', WPNL_Setup::pending() );
		$ok( 'setup: opens instead of the settings', ! wpnl_it_missing( 'settings', array( 'id="wpnl-setup"', 'value="skip"' ) ) && wpnl_it_missing( 'settings', array( 'id="wpnl_custom"' ) ) );
		$ok( 'setup: other tabs stay as they are', ! wpnl_it_missing( 'tools', array( 'id="wpnl-support-text"' ) ) );
		foreach ( array( 1 => 'aria-current', 2 => 'id="wpnl-preview-page"', 3 => 'value="dry"' ) as $step => $text ) {
			$_GET['step'] = $step;
			$ok( 'setup: step ' . $step, ! wpnl_it_missing( 'setup', array( $text ) ) );
		}
		unset( $_GET['step'] );
		$theme = static function () {
			return array( 'woocommerce-products-filter' => 'plugin' );
		};
		add_filter( 'wpnl_detected', $theme );
		$missing = WPNL_Detector::missing_rules();
		$ok( 'setup: step 1 suggests rules for a known plugin', $missing && ! wpnl_it_missing( 'setup', array( 'value="rules"', esc_html( $missing[0] ) ) ), wp_json_encode( $missing ) );
		$ok( 'setup: step 1 adds them and goes on', 'step' === WPNL_Setup::apply( 'rules' ) && ! WPNL_Detector::missing_rules() && in_array( $missing[0], WPNL_Settings::lines( get_option( WPNL_OPTION )['custom_rules'] ), true ) && WPNL_Setup::pending() );
		remove_filter( 'wpnl_detected', $theme );
		$ok( 'setup: dry run is saved', 'setup_dry' === WPNL_Setup::apply( 'dry' ) && 1 === (int) get_option( WPNL_OPTION )['dry_run'] && 'setup' === WPNL_History::get()[0]['source'] );
		$ok( 'setup: does not come back', ! WPNL_Setup::pending() && ! wpnl_it_missing( 'settings', array( 'id="wpnl_custom"', 'tab=setup' ) ) );
		$ok( 'setup: switched on', 'setup_on' === WPNL_Setup::apply( 'on' ) && 0 === (int) get_option( WPNL_OPTION )['dry_run'] );
		wpnl_install_site();
		$ok( 'setup: activating again does not bring it back', ! WPNL_Setup::pending() );

		wpnl_it_set( array( 'report_email' => 'someone@example.net' ) );
		$text = WPNL_Support::text();
		wpnl_it_set( array( 'report_email' => '' ) );
		$ok( 'support: versions', false !== strpos( $text, WPNL_VERSION ) && false !== strpos( $text, 'WordPress: ' . get_bloginfo( 'version' ) ) && false !== strpos( $text, 'WooCommerce: ' . WC_VERSION ), $text );
		$ok( 'support: nothing private', false === strpos( $text, 'someone@' ) && false === strpos( $text, (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) && false === strpos( $text, (string) get_option( 'admin_email' ) ) && false !== strpos( $text, 'report_email: set' ), $text );
		return $out;
	}

	// Site check: the pages of the list, opened by the server.
	if ( 'checkup' === $group ) {
		$pages = WPNL_Checkup::pages();
		$ok( 'checkup: pages', ! array_diff( array( 'home', 'shop', 'category', 'single1', 'sort', 'cart' ), array_keys( $pages ) ), implode( ' ', array_keys( $pages ) ) );
		$start = WPNL_Checkup::start( $pages );
		$ok( 'checkup: plugin is on', 'ok' === $start['site']['rows'][0][0] && count( $pages ) === count( $start['pages'] ), wp_json_encode( $start['site'] ) );
		foreach ( array( 'shop', 'single1', 'sort' ) as $key ) {
			$r = WPNL_Checkup::check( $key, $pages[ $key ] );
			$ok( 'checkup: ' . $key . ' has no problem', 'bad' !== $r['state'] && 'ok' === $r['rows'][0][0], wp_json_encode( $r ) );
		}
		$ok( 'checkup: noindex of the sorted shop seen', in_array( array( 'ok', __( 'Has noindex, as it should: Google does not show it.', 'wpnoinlink' ) ), $r['rows'], true ), wp_json_encode( $r ) );
		$sum = implode( ' ', WPNL_Checkup::summary() );
		$ok( 'checkup: in the support text, without an address', false !== strpos( WPNL_Support::text(), 'single1: ' ) && false === strpos( $sum, 'http://' ), $sum );
		$ok( 'checkup: card in the tools tab', ! wpnl_it_missing( 'tools', array( 'id="wpnl-checkup-run"' ) ) );
		// The robots.txt that WordPress and WooCommerce build, and one that blocks hidden URLs.
		$fix = WPNL_Robots_Fix::suggest( (string) WPNL_Robots::content( true ) );
		$ok( 'robots fix: real robots.txt', $fix && ! $fix['whole'] && false !== strpos( $fix['text'], 'Disallow: /wp-admin/' ), wp_json_encode( $fix ) );
		set_transient( 'wpnl_robots_txt', array( 'body' => "User-agent: *\nDisallow: /*?orderby=\nDisallow: /wp-admin/\n" ), HOUR_IN_SECONDS );
		$ok( 'robots fix: card in the tools tab', ! wpnl_it_missing( 'tools', array( 'id="wpnl-robots-text"', 'id="wpnl-robots-copy"' ) ) );
		$fix = WPNL_Robots_Fix::suggest( WPNL_Robots::content() );
		$ok( 'robots fix: blocking line out, sitemap in', false === strpos( $fix['text'], 'orderby' ) && false !== strpos( $fix['text'], 'Sitemap: ' ), $fix['text'] );
		$ok( 'robots mistakes: none in the real robots.txt', array() === WPNL_Robots_Fix::mistakes( (string) WPNL_Robots::content( true ) ), wp_json_encode( WPNL_Robots_Fix::mistakes( (string) WPNL_Robots::content() ) ) );
		set_transient( 'wpnl_robots_txt', array( 'body' => "Disallow: /tmp/\nUser-agent: *\nDisallow: /private/\n\nUser-agent: GPTBot\nAllow: /\n" ), HOUR_IN_SECONDS );
		$ok( 'robots mistakes: shown in the tools tab', ! wpnl_it_missing( 'tools', array( 'id="wpnl-robots-mistakes"', '1: Disallow: /tmp/', 'User-agent: GPTBot' ) ) );
		$h = WPNL_Health::robots_test();
		$ok( 'robots mistakes: in Site Health', 'recommended' === $h['status'] && false !== strpos( $h['description'], '/tmp/' ), wp_json_encode( $h ) );
		delete_transient( 'wpnl_robots_txt' );
	}

	// "Hide all other parameters too": switched on, checked over HTTP by run.sh, switched off.
	if ( 'params_on' === $group || 'params_off' === $group ) {
		wpnl_it_set( array( 'other_params' => 'params_on' === $group ? 1 : 0 ) );
		$hidden = WPNL_Rules::instance()->matches( home_url( '/sample-page/?brandx=1' ) );
		$ok( $group . ': unknown parameter', ( 'params_on' === $group ) === $hidden );
		if ( 'params_on' === $group ) {
			$product = wc_get_products( array( 'limit' => 1 ) )[0];
			$ok( 'params_on: ?p= of a product stays', ! WPNL_Rules::instance()->matches( home_url( '/?p=' . $product->get_id() ) ) );
			$link = $product->get_permalink();
			$html = '<a href="' . esc_url( add_query_arg( 'brandx', '1', $link ) ) . '">x</a>';
			$ok( 'params_on: variation of a product stays', ! WPNL_Rules::instance()->matches( add_query_arg( 'attribute_pa_size', 'm', $link ) ) );
			$lost = WPNL_Guard::hidden_products( $html, array( add_query_arg( 'brandx', '1', $link ) ) );
			$ok( 'params_on: hidden product reported', 1 === count( $lost ) && array( 'brandx' ) === $lost[0]['params'], wp_json_encode( $lost ) );
			$ok( 'params_on: not with a normal link', array() === WPNL_Guard::hidden_products( $html . '<a href="' . esc_url( $link ) . '">x</a>', array( add_query_arg( 'brandx', '1', $link ) ) ) );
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

	// On the front end like wp-cron.php, where the classes for the admin area are not loaded.
	if ( 'cron' === $group ) {
		$ok( 'cron: not in the admin area', ! is_admin() );
		wpnl_it_set( array( 'weekly_email' => 1, 'noindex_check' => 1 ) );
		$ok( 'cron: weekly noindex check is scheduled', (bool) wp_next_scheduled( WPNL_Watch::HOOK ) );
		WPNL_Cleanup::clear();
		WPNL_Cleanup::add( array( home_url( '/shop/?orderby=price' ), home_url( '/shop/?orderby=date' ) ) );
		do_action( WPNL_Watch::HOOK );
		$r = WPNL_Watch::get();
		$ok( 'cron: noindex check opens hidden URLs', $r && 2 === $r['n'] && ! $r['bad'], wp_json_encode( $r ) );
		$mail = '';
		add_filter(
			'pre_wp_mail',
			static function ( $sent, $atts ) use ( &$mail ) {
				$mail = $atts['message'];
				return true;
			},
			10,
			2
		);
		do_action( WPNL_Report::HOOK );
		$ok( 'cron: weekly report is sent', '' !== $mail );
		wpnl_it_set( array( 'weekly_email' => 0, 'noindex_check' => 0 ) );
		$ok( 'cron: switched off', ! wp_next_scheduled( WPNL_Watch::HOOK ) );
		WPNL_Cleanup::clear();
		return $out;
	}

	// Clean-up of old URLs: the sitemap and Googlebot's visit are checked over HTTP by run.sh.
	// noindex for pages 2 and later: switched on, checked over HTTP by run.sh, switched off.
	if ( 'paged_on' === $group ) {
		$p = new WC_Product_Simple();
		$p->set_name( 'Second product' );
		$p->set_status( 'publish' );
		$p->save();
		foreach ( array( 'One', 'Two' ) as $title ) {
			wp_insert_post( array( 'post_title' => $title, 'post_status' => 'publish', 'post_author' => 1, 'post_content' => 'x' ) );
		}
		update_option( 'posts_per_page', 1 );
		update_option( 'woocommerce_catalog_columns', 1 );
		update_option( 'woocommerce_catalog_rows', 1 );
		$in = WPNL_Admin::instance()->sanitize( array( 'paged_noindex' => array( 'tag', 'shop', 'author', 'junk' ) ) + WPNL_Settings::get() );
		$ok( 'paged: only known sections are saved', array( 'author', 'tag', 'shop' ) === $in['paged_noindex'], wp_json_encode( $in['paged_noindex'] ) );
		wpnl_it_set( array( 'paged_noindex' => array( 'author', 'shop' ) ) );
		$ok( 'paged: card in the settings', ! wpnl_it_missing( 'settings', array( 'id="wpnl-paged"', 'value="author"  checked=', 'value="product_cat"' ) ) );
		$ok( 'paged: in the support text', false !== strpos( WPNL_Support::text(), 'author, shop' ) );
	}
	if ( 'paged_off' === $group ) {
		wpnl_it_set( array( 'paged_noindex' => array() ) );
	}

	if ( 'cleanup_on' === $group ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = wp_tempnam( 'wpnl' );
		wp_delete_file( $file );
		$zip = new ZipArchive();
		$zip->open( $file, ZipArchive::CREATE );
		$zip->addFromString( 'xl/sharedStrings.xml', '<sst><si><t>' . esc_xml( home_url( '/shop/?orderby=price&filter_color=red,blue' ) ) . '</t></si><si><t>' . home_url( '/shop/?orderby=date' ) . '</t></si><si><t>' . home_url( '/sample-page/' ) . '</t></si><si><t>' . home_url( '/shop/?add-to-cart=5' ) . '</t></si></sst>' );
		$zip->close();
		$text = WPNL_Import::text( $file );
		$pcl  = new ReflectionMethod( 'WPNL_Import', 'unzip_pcl' );
		$std  = new ReflectionMethod( 'WPNL_Import', 'unzip' );
		if ( PHP_VERSION_ID < 80100 ) {
			$pcl->setAccessible( true );
			$std->setAccessible( true );
		}
		$ok( 'xlsx: the same without the zip extension', $std->invoke( null, $file ) === $pcl->invoke( null, $file ) && 1 === count( $pcl->invoke( null, $file ) ) );
		wp_delete_file( $file );
		WPNL_Cleanup::clear();
		$ok( 'cleanup: two hidden URLs from the xlsx file', 2 === WPNL_Cleanup::add( WPNL_Analyzer::extract_urls( (string) $text ) ), (string) $text );
		$c          = WPNL_Cleanup::get();
		$c['token'] = '0123456789abcdef'; // Known to run.sh.
		update_option( WPNL_Cleanup::OPTION, $c, false );
		wpnl_it_set( array( 'crawl_log' => 1 ) );
		set_transient( 'wpnl_gbv_' . md5( WPNL_Crawl_Log::client_ip() ), '1', 600 ); // This client counts as Googlebot.
		return $out;
	}
	if ( 'ip_on' === $group ) {
		$rows = WPNL_Cleanup::requests();
		$ok( 'requests: visitors and Googlebot are listed', in_array( 'google', array_column( $rows, 'w' ), true ) && in_array( 'other', array_column( $rows, 'w' ), true ) && $rows[0]['ms'] > 0, wp_json_encode( $rows ) );
		$remote = WPNL_Crawl_Log::remote_ip();
		set_transient( 'wpnl_gbv_' . md5( $remote ), '0', 600 ); // Now this client is the CDN.
		wpnl_it_set( array( 'ip_header' => 'X-Real-IP', 'ip_proxies' => $remote ) );
		$ok( 'ip: settings are cleaned and saved', $remote === WPNL_Settings::value( 'ip_proxies' ) && 'X-Real-IP' === WPNL_Settings::value( 'ip_header' ), WPNL_Settings::value( 'ip_proxies' ) );
		$form = WPNL_Settings::get();
		unset( $form['ip_header'], $form['ip_proxies'] );
		$kept = WPNL_Admin::instance()->sanitize( $form );
		$ok( 'ip: saving the settings form keeps them', 'X-Real-IP' === $kept['ip_header'] && $remote === $kept['ip_proxies'] );
		$kept = WPNL_Admin::instance()->sanitize( array( '_reset' => 1 ) );
		$ok( 'ip: a reset keeps them', 'X-Real-IP' === $kept['ip_header'] );
		delete_option( WPNL_Crawl_Log::SEEN_OPTION );
		return $out;
	}
	if ( 'ip_off' === $group ) {
		$check = WPNL_Cleanup::check_url( home_url( '/shop/?orderby=price' ) );
		$ok( 'old URL check: hidden URL has noindex', $check['ok'] && 200 === $check['code'], wp_json_encode( $check ) );
		$check = WPNL_Cleanup::check_url( home_url( '/sample-page/' ) );
		$ok( 'old URL check: normal page has none', ! $check['ok'] && 200 === $check['code'], wp_json_encode( $check ) );
		$ok( 'old URL check: missing page is fine', WPNL_Cleanup::check_url( home_url( '/no-such-page-here/' ) )['ok'] );
		$rows = array_map(
			static function ( $r ) {
				return $r['w'] . $r['c'];
			},
			array_slice( WPNL_Cleanup::requests(), 0, 3 )
		);
		$ok( 'ip: Google through the CDN, a fake, and an old address', array( 'google404', 'claim200', 'google200' ) === $rows, wp_json_encode( $rows ) );
		$r = WPNL_Crawl_Log::recognition();
		$ok( 'recognition: one confirmed visit a day is enough', array( 'ok', 1, 0 ) === array( $r['state'], $r['ok'], $r['no'] ), wp_json_encode( $r ) );
		$ok( 'report tab shows the card', array() === wpnl_it_missing( 'crawl', array( 'id="wpnl-google"', 'name="wpnl_ip_proxies"', 'X-Real-IP' ) ), wp_json_encode( wpnl_it_missing( 'crawl', array( 'id="wpnl-google"', 'name="wpnl_ip_proxies"', 'X-Real-IP' ) ) ) );
		$ok( 'tools tab shows the requests', array() === wpnl_it_missing( 'tools', array( 'wpnl-requests', '<code>404</code>', '<code>200</code>', 'id="wpnl-check-old"', 'wpnl-pace' ) ) );
		wpnl_it_set( array( 'ip_header' => '', 'ip_proxies' => '' ) );
		return $out;
	}
	if ( 'cleanup_pause' === $group ) {
		$c = WPNL_Cleanup::get();
		$ok( 'cleanup: visit of Googlebot is ticked off', array( WPNL_Cleanup::key( home_url( '/shop/?orderby=date' ) ) ) === array_keys( WPNL_Cleanup::seen() ), wp_json_encode( WPNL_Cleanup::seen() ) );
		$ok( 'cleanup: reading of the sitemap by Googlebot is noted', $c['read'] > 0 );
		wpnl_it_set( array( 'noindex_header' => 0 ) );
		return $out;
	}
	if ( 'cleanup_off' === $group ) {
		wpnl_it_set( array( 'noindex_header' => 1 ) );
		delete_transient( 'wpnl_gbv_' . md5( WPNL_Crawl_Log::client_ip() ) );
		delete_option( WPNL_Crawl_Log::OPTION );
		WPNL_Cleanup::clear();
		$ok( 'cleanup: deleted', null === WPNL_Cleanup::get() );
		return $out;
	}

	if ( 'admin' === $group ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( 1 );
		$info = get_plugins()['wpnoinlink/wpnoinlink.php'] ?? array( 'Description' => '<' );
		$ok( 'plugin description is plain text', false === strpos( $info['Description'], '<' ), $info['Description'] );

		// Clicks on hidden URLs: the exception survives the sanitizing of the settings, only that page gets visible.
		$persian = home_url( '/shop/?filter_brand=%D8%B3%D8%A7%D9%85%D8%B3%D9%88%D9%86%DA%AF' );
		$shop    = home_url( '/tag-x/samsung/' );
		$before  = WPNL_Settings::get();
		wpnl_it_set( array( 'custom_rules' => "?filter_*\n/tag-x/*" ) );
		WPNL_Clicks::record( array( 'from' => '', 'to' => '', 'urls' => array( array( $persian, 7, 70 ), array( $shop, 3, 30 ) ) ) );
		$ok( 'clicks: card in the tools tab', array() === wpnl_it_missing( 'tools', array( 'id="wpnl-clicks"', 'name="wpnl_keys[]" value="' . WPNL_Cleanup::key( $shop ) . '"', 'id="wpnl-watch"' ) ) );
		$ok( 'clicks: two exceptions', 2 === WPNL_Clicks::add_exceptions( array( WPNL_Cleanup::key( $persian ), WPNL_Cleanup::key( $shop ) ) ) );
		$ok( 'clicks: pages are visible', ! WPNL_Rules::instance()->matches( $persian ) && ! WPNL_Rules::instance()->matches( $shop ), WPNL_Settings::value( 'exclude_rules' ) );
		$ok( 'clicks: others stay hidden', WPNL_Rules::instance()->matches( home_url( '/shop/?filter_brand=lg' ) ) && WPNL_Rules::instance()->matches( $shop . '?filter_color=red' ) );
		$ok( 'clicks: change is in the history', false !== strpos( wp_json_encode( get_option( 'wpnl_history' ) ), 'clicks' ) );
		wpnl_it_set( $before );
		WPNL_Clicks::forget();

		// Search Console exports: two reports of one reason, and the card in Tools.
		$rep = static function ( $path, $date, $n ) {
			return array( 'issue' => 'Crawled <b>x</b>', 'scope' => 'All', 'chart' => array( '2026-11-01' => 9, $date => $n ), 'urls' => array( home_url( $path ) ) );
		};
		WPNL_Exports::record( $rep( '/shop/?orderby=price', '2026-11-10', 7 ) );
		WPNL_Exports::record( $rep( '/shop/?orderby=date', '2026-11-20', 4 ) );
		$card = new ReflectionMethod( 'WPNL_Admin', 'render_exports' );
		if ( PHP_VERSION_ID < 80100 ) {
			$card->setAccessible( true );
		}
		ob_start();
		$card->invoke( WPNL_Admin::instance() );
		$html = ob_get_clean();
		$ok( 'exports: card compares two exports', false !== strpos( $html, '<polyline' ) && false !== strpos( $html, '?orderby × 1' ) && false === strpos( $html, '<b>x' ), substr( wp_strip_all_tags( $html ), 0, 300 ) );
		WPNL_Exports::record( array_merge( $rep( '/shop/?orderby=price', '2026-11-20', 3 ), array( 'issue' => 'Excluded by noindex' ) ) );
		ob_start();
		$card->invoke( WPNL_Admin::instance() );
		$html = ob_get_clean();
		$ok( 'exports: where the URLs went', false !== strpos( $html, 'wpnl-split' ) && 3 === substr_count( $html, '<polyline' ) && 2 === substr_count( $html, '1 (50%)' ), substr( wp_strip_all_tags( $html ), 0, 500 ) );
		foreach ( array_keys( WPNL_Exports::all() ) as $k ) {
			WPNL_Exports::forget( $k );
		}
		$ok( 'exports: deleted', array() === WPNL_Exports::all() );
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

	// The other edition of the plugin (here a second copy) next to the active one.
	if ( 'editions' === $group ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		$second = 'wpnl-second/wpnoinlink.php';
		$die    = static function () {
			return static function ( $message ) {
				throw new RuntimeException( $message );
			};
		};
		add_filter( 'wp_die_handler', $die );
		$message = '';
		try {
			activate_plugin( $second );
		} catch ( RuntimeException $e ) {
			$message = $e->getMessage();
		}
		remove_filter( 'wp_die_handler', $die );
		$ok( 'editions: the second one is refused with a message', false !== strpos( $message, 'wpnoinlink/wpnoinlink.php' ), $message );
		$ok( 'editions: the second one is not active', ! is_plugin_active( $second ) && is_plugin_active( 'wpnoinlink/wpnoinlink.php' ) );
		$before = get_option( WPNL_OPTION );
		uninstall_plugin( $second );
		wp_cache_flush();
		$ok( 'editions: deleting one keeps the settings of the other', $before && get_option( WPNL_OPTION ) === $before );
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
