<?php
/**
 * Checks in Tools → Site Health: link conversion switched off or a dry run left on,
 * rules missing for a detected theme or plugin, robots.txt blocking pages the plugin
 * hides, and (with the background scan on) a missing XML sitemap.
 *
 * The checks that need an HTTP request run asynchronously, so Site Health stays fast.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Health {

	/** A dry run older than this many days gets a reminder. */
	const DRY_DAYS = 14;

	/** Register the hooks. */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'tests' ) );
		add_action( 'wp_ajax_health-check-wpnl-robots', array( __CLASS__, 'ajax_robots' ) );
		add_action( 'wp_ajax_health-check-wpnl-sitemap', array( __CLASS__, 'ajax_sitemap' ) );
	}

	/**
	 * Add the checks.
	 *
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public static function tests( $tests ) {
		$tests['direct']['wpnl_status']   = array(
			'label' => 'WPNoinlink',
			'test'  => array( __CLASS__, 'status_test' ),
		);
		$tests['direct']['wpnl_detector'] = array(
			'label' => 'WPNoinlink',
			'test'  => array( __CLASS__, 'detector_test' ),
		);
		if ( WPNL_Settings::value( 'crawl_log' ) ) {
			$tests['direct']['wpnl_google'] = array(
				'label' => 'WPNoinlink',
				'test'  => array( __CLASS__, 'google_test' ),
			);
		}
		if ( WPNL_Settings::value( 'noindex_check' ) && WPNL_Watch::get() ) {
			$tests['direct']['wpnl_noindex'] = array(
				'label' => 'WPNoinlink',
				'test'  => array( __CLASS__, 'noindex_test' ),
			);
		}
		if ( WPNL_Cleanup::get() ) {
			$tests['direct']['wpnl_cleanup'] = array(
				'label' => 'WPNoinlink',
				'test'  => array( __CLASS__, 'cleanup_test' ),
			);
		}
		if ( WPNL_Settings::value( 'enabled' ) && WPNL_Settings::value( 'robots_check' ) ) {
			$tests['async']['wpnl_robots'] = array(
				'label'             => 'WPNoinlink',
				'test'              => 'wpnl-robots',
				'has_rest'          => false,
				'async_direct_test' => array( __CLASS__, 'robots_test' ),
			);
		}
		if ( WPNL_Settings::value( 'bg_scan' ) ) {
			$tests['async']['wpnl_sitemap'] = array(
				'label'             => 'WPNoinlink',
				'test'              => 'wpnl-sitemap',
				'has_rest'          => false,
				'async_direct_test' => array( __CLASS__, 'sitemap_test' ),
			);
		}
		return $tests;
	}

	/**
	 * One Site Health result.
	 *
	 * @param string $test        Test id.
	 * @param string $status      good | recommended | critical.
	 * @param string $label       Title.
	 * @param string $description Plain-text explanation.
	 * @param string $tab         Settings tab the action links to ('' = no action).
	 * @param string $before      Extra action HTML before the link (already escaped).
	 * @return array
	 */
	public static function result( $test, $status, $label, $description, $tab = '', $before = '' ) {
		$actions = $before;
		if ( '' !== $tab ) {
			$url      = admin_url( 'options-general.php?page=wpnoinlink' . ( 'settings' === $tab ? '' : '&tab=' . $tab ) );
			$actions .= sprintf( '<p><a href="%1$s">%2$s</a></p>', esc_url( $url ), esc_html__( 'Open the WPNoinlink settings', 'wpnoinlink' ) );
		}
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => 'WPNoinlink',
				'color' => 'good' === $status ? 'blue' : 'orange',
			),
			'description' => '<p dir="auto">' . esc_html( $description ) . '</p>',
			'actions'     => $actions,
			'test'        => $test,
		);
	}

	/**
	 * Link conversion on, and no dry run forgotten.
	 *
	 * @return array
	 */
	public static function status_test() {
		if ( ! WPNL_Settings::value( 'enabled' ) ) {
			return self::result( 'wpnl_status', 'recommended', __( 'WPNoinlink link conversion is switched off', 'wpnoinlink' ), __( 'Filter, sorting, cart and login links are visible to Google again. Switch link conversion on when you have finished testing.', 'wpnoinlink' ), 'settings' );
		}
		if ( WPNL_Settings::value( 'dry_run' ) ) {
			$days = (int) floor( ( time() - (int) WPNL_Stats::dry()['since'] ) / DAY_IN_SECONDS );
			if ( $days >= self::DRY_DAYS ) {
				return self::result(
					'wpnl_status',
					'recommended',
					__( 'The WPNoinlink dry run has been on for a long time', 'wpnoinlink' ),
					/* translators: %d: days */
					sprintf( __( 'The dry run started %d days ago. It only counts links and hides nothing from Google. Check the numbers and switch the dry run off.', 'wpnoinlink' ), $days ),
					'settings'
				);
			}
		}
		return self::result( 'wpnl_status', 'good', __( 'WPNoinlink is hiding filter and action links', 'wpnoinlink' ), __( 'Link conversion is on.', 'wpnoinlink' ) );
	}

	/**
	 * The temporary sitemap of the clean-up works, or can go.
	 *
	 * @return array
	 */
	public static function cleanup_test() {
		$s    = WPNL_Cleanup::status();
		$todo = $s ? WPNL_Cleanup::message( $s['state'] ) : '';
		if ( '' !== $todo ) {
			return self::result( 'wpnl_cleanup', 'recommended', __( 'The WPNoinlink clean-up of old URLs needs your attention', 'wpnoinlink' ), $todo, 'tools' );
		}
		/* translators: 1: URLs visited again, 2: all URLs */
		return self::result( 'wpnl_cleanup', 'good', __( 'The WPNoinlink clean-up of old URLs is running', 'wpnoinlink' ), sprintf( __( 'Googlebot has visited %1$s of %2$s old URLs again.', 'wpnoinlink' ), number_format_i18n( $s['seen'] ?? 0 ), number_format_i18n( $s['total'] ?? 0 ) ) );
	}

	/**
	 * Hidden URLs still have noindex (result of the weekly check).
	 *
	 * @return array
	 */
	public static function noindex_test() {
		$problem = WPNL_Watch::problem();
		if ( '' !== $problem ) {
			return self::result( 'wpnl_noindex', 'recommended', __( 'Some URLs hidden by WPNoinlink open without noindex', 'wpnoinlink' ), $problem, 'tools' );
		}
		return self::result( 'wpnl_noindex', 'good', __( 'The weekly noindex check of WPNoinlink found no problem', 'wpnoinlink' ), __( 'No URL opened without noindex in the last check.', 'wpnoinlink' ) );
	}

	/**
	 * Visits of Googlebot can be told from fake ones.
	 *
	 * @return array
	 */
	public static function google_test() {
		$r = WPNL_Crawl_Log::recognition();
		if ( $r['broken'] ) {
			return self::result( 'wpnl_google', 'recommended', __( 'WPNoinlink cannot recognise Googlebot on this site', 'wpnoinlink' ), WPNL_Crawl_Log::recognition_text( $r ), 'crawl' );
		}
		return self::result( 'wpnl_google', 'good', __( 'WPNoinlink has no problem recognising Googlebot', 'wpnoinlink' ), WPNL_Crawl_Log::recognition_text( $r ) );
	}

	/**
	 * Rules suggested for a detected theme or plugin that are not active.
	 *
	 * @param array|null $detected Result of WPNL_Detector::detect() (for tests).
	 * @return array
	 */
	public static function detector_test( $detected = null ) {
		if ( ! class_exists( 'WPNL_Detector' ) ) {
			require_once WPNL_DIR . 'includes/class-wpnl-detector.php';
		}
		$detected = null === $detected ? WPNL_Detector::detect() : $detected;
		$names    = array();
		$rules    = array();
		foreach ( $detected as $item ) {
			if ( $item['missing'] ) {
				$names[] = $item['name'];
				$rules   = array_merge( $rules, $item['missing'] );
			}
		}
		if ( $names ) {
			return self::result(
				'wpnl_detector',
				'recommended',
				__( 'WPNoinlink has suggested rules that are not active', 'wpnoinlink' ),
				/* translators: %s: names of themes or plugins */
				sprintf( __( 'These make filter, wishlist or compare links that are still visible to Google: %s. Add the suggested rules in the “Detected on your site” card.', 'wpnoinlink' ), implode( ', ', $names ) ),
				'settings',
				self::add_rules_form( array_values( array_unique( $rules ) ) )
			);
		}
		return self::result( 'wpnl_detector', 'good', __( 'WPNoinlink covers the detected theme and plugins', 'wpnoinlink' ), __( 'All rules suggested for your theme and plugins are active.', 'wpnoinlink' ) );
	}

	/**
	 * One-click form that adds rules through the settings page handler (same nonce, same
	 * checks as the "Add the suggested rules" button of the settings page).
	 *
	 * @param string[] $rules Rules to add.
	 * @return string HTML.
	 */
	public static function add_rules_form( array $rules ) {
		$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><p>'
			. wp_nonce_field( 'wpnl_add_rules', '_wpnonce', true, false )
			. '<input type="hidden" name="action" value="wpnl_add_rules">';
		foreach ( $rules as $rule ) {
			$html .= '<input type="hidden" name="rules[]" value="' . esc_attr( $rule ) . '">';
		}
		$html .= '<code dir="ltr">' . esc_html( implode( '  ', $rules ) ) . '</code><br><br>'
			. '<button type="submit" class="button button-primary">' . esc_html__( 'Add the suggested rules', 'wpnoinlink' ) . '</button></p></form>';
		return $html;
	}

	/**
	 * robots.txt does not block pages whose links the plugin hides (Google would never see their noindex).
	 *
	 * @param array|null|false $conflicts Result of WPNL_Robots::conflicts(); false = read it now.
	 * @param array            $mistakes  Result of WPNL_Robots_Fix::mistakes(), when $conflicts is given.
	 * @return array
	 */
	public static function robots_test( $conflicts = false, array $mistakes = array() ) {
		if ( ! class_exists( 'WPNL_Robots' ) ) {
			require_once WPNL_DIR . 'includes/class-wpnl-robots.php';
		}
		if ( ! class_exists( 'WPNL_Robots_Fix' ) ) {
			require_once WPNL_DIR . 'includes/class-wpnl-robots-fix.php';
		}
		if ( false === $conflicts ) {
			$conflicts = WPNL_Robots::conflicts();
			$mistakes  = null === $conflicts ? array() : WPNL_Robots_Fix::mistakes( WPNL_Robots::content() );
		}
		if ( null === $conflicts ) {
			return self::result( 'wpnl_robots', 'good', __( 'WPNoinlink could not read robots.txt', 'wpnoinlink' ), __( 'Nothing to check: the site has no readable robots.txt.', 'wpnoinlink' ) );
		}
		if ( $conflicts ) {
			return self::result(
				'wpnl_robots',
				'recommended',
				__( 'robots.txt blocks pages that WPNoinlink hides', 'wpnoinlink' ),
				/* translators: %s: rules */
				sprintf( __( 'Google cannot open these pages, so it never sees their noindex and may keep them in the index: %s. Remove the matching Disallow lines from robots.txt.', 'wpnoinlink' ), implode( ', ', wp_list_pluck( $conflicts, 'rule' ) ) ),
				'settings'
			);
		}
		foreach ( $mistakes as $m ) {
			// A robot with a block of its own can be on purpose; the card in the Tools tab shows it.
			if ( 'own' !== $m[0] ) {
				return self::result( 'wpnl_robots', 'recommended', __( 'Google ignores a part of robots.txt', 'wpnoinlink' ), $m[1] . ' — ' . $m[2], 'tools' );
			}
		}
		return self::result( 'wpnl_robots', 'good', __( 'robots.txt works with WPNoinlink', 'wpnoinlink' ), __( 'robots.txt does not block the pages whose links are hidden.', 'wpnoinlink' ) );
	}

	/**
	 * An XML sitemap exists for the background scan.
	 *
	 * @param bool|null $found Whether a sitemap answered (for tests); null = check now.
	 * @return array
	 */
	public static function sitemap_test( $found = null ) {
		if ( null === $found ) {
			$found = false;
			foreach ( array( '/wp-sitemap.xml', '/sitemap_index.xml' ) as $path ) {
				$res = wp_remote_head( home_url( $path ), array( 'timeout' => 10, 'redirection' => 3, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
				if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
					$found = true;
					break;
				}
			}
		}
		if ( ! $found ) {
			return self::result( 'wpnl_sitemap', 'recommended', __( 'The WPNoinlink background scan finds no XML sitemap', 'wpnoinlink' ), __( 'Neither wp-sitemap.xml nor sitemap_index.xml answers, so the background scan has no pages to check. Turn on the sitemap of WordPress or of your SEO plugin.', 'wpnoinlink' ), 'tools' );
		}
		return self::result( 'wpnl_sitemap', 'good', __( 'The WPNoinlink background scan can read the XML sitemap', 'wpnoinlink' ), __( 'The sitemap answers, so the background scan can check every page.', 'wpnoinlink' ) );
	}

	/** AJAX: the robots.txt check (asynchronous Site Health test). */
	public static function ajax_robots() {
		check_ajax_referer( 'health-check-site-status' );
		if ( ! current_user_can( 'view_site_health_checks' ) ) {
			wp_send_json_error();
		}
		wp_send_json_success( self::robots_test() );
	}

	/** AJAX: the sitemap check (asynchronous Site Health test). */
	public static function ajax_sitemap() {
		check_ajax_referer( 'health-check-site-status' );
		if ( ! current_user_can( 'view_site_health_checks' ) ) {
			wp_send_json_error();
		}
		wp_send_json_success( self::sitemap_test() );
	}
}
