<?php
/**
 * Background scan of the whole site from its XML sitemap. A few pages per hour are
 * fetched through WP-Cron (off by default), or one small step after another while the
 * Tools tab is open ("Scan now"), and their remaining parameter / action links are
 * collected for the rule suggestions in the Tools tab.
 *
 * Every step has a time budget and saves the state after each page, so a slow host or
 * a page that times out can never stop the scan from moving on.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_BgScan {

	const HOOK   = 'wpnl_bgscan_tick';
	const OPTION = 'wpnl_bgscan';
	const MAX    = 2000; // Pages per scan.
	const LOCK   = 'wpnl_bgscan_lock';
	const EVERY  = 30; // Days between automatic scans (setting bg_monthly).

	/** Register the cron callback. */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'tick' ) );
	}

	/**
	 * Scan state.
	 *
	 * @return array
	 */
	public static function state() {
		$s = get_option( self::OPTION, array() );
		return ( is_array( $s ) ? $s : array() ) + array(
			'status'   => 'idle', // idle | running | done.
			'started'  => 0,
			'finished' => 0,
			'sitemaps' => array(),
			'queue'    => array(),
			'total'    => 0,
			'done'     => 0,
			'failed'   => 0,
			'links'    => array(),
			'found'    => 0,
			'nomap'    => 0,
			'seen'     => 1, // 0 = finished, the result was not looked at yet (admin notice).
			'prev'     => null, // Links of the previous scan (link => 1), to mark new ones.
			'auto'     => 0,    // Started by the monthly repeat.
			'leaks'    => array(), // Hidden addresses found outside links: address => [p => page, w => where].
		);
	}

	/**
	 * Save the state.
	 *
	 * @param array $s State.
	 */
	private static function save( array $s ) {
		update_option( self::OPTION, $s, false );
	}

	/**
	 * Schedule or unschedule the hourly event to match the setting.
	 *
	 * @param bool $on Enabled.
	 */
	public static function sync( $on ) {
		$next = wp_next_scheduled( self::HOOK );
		if ( $on && ! $next ) {
			wp_schedule_event( time() + 60, 'hourly', self::HOOK );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Sitemap index addresses to read, as WordPress and the SEO plugins build them (they
	 * also work with plain permalinks): the SEO plugin's index first, then the core one.
	 *
	 * @return string[]
	 */
	public static function sitemap_urls() {
		$urls = array();
		if ( class_exists( 'WPSEO_Sitemaps_Router' ) && method_exists( 'WPSEO_Sitemaps_Router', 'get_base_url' ) ) {
			$urls[] = WPSEO_Sitemaps_Router::get_base_url( 'sitemap_index.xml' );
		} elseif ( class_exists( 'RankMath\\Sitemap\\Router' ) && method_exists( 'RankMath\\Sitemap\\Router', 'get_base_url' ) ) {
			$urls[] = call_user_func( array( 'RankMath\\Sitemap\\Router', 'get_base_url' ), 'sitemap_index.xml' );
		} elseif ( defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'AIOSEO_VERSION' ) ) {
			$urls[] = home_url( '/sitemap_index.xml' );
		}
		$core = function_exists( 'get_sitemap_url' ) ? get_sitemap_url( 'index' ) : false;
		if ( $core ) {
			$urls[] = $core;
		}
		return array_values( array_unique( array_filter( array_map( 'strval', $urls ) ) ) );
	}

	/**
	 * Start (or restart) a scan. The links of the previous scan are kept, so links that
	 * appear for the first time can be marked as new.
	 *
	 * @param bool $auto Started by the monthly schedule (e-mails the new links).
	 */
	public static function start( $auto = false ) {
		$old  = self::state();
		$prev = $old['links'] ? array_fill_keys( array_keys( $old['links'] ), 1 ) : ( isset( $old['prev'] ) ? $old['prev'] : null );
		$sitemaps = self::sitemap_urls();
		self::save(
			array(
				'status'   => 'running',
				'started'  => time(),
				'finished' => 0,
				'sitemaps' => (array) apply_filters( 'wpnl_bgscan_sitemaps', $sitemaps ),
				'queue'    => array(),
				'total'    => 0,
				'done'     => 0,
				'failed'   => 0,
				'links'    => array(),
				'prev'     => $prev,
				'auto'     => $auto ? 1 : 0,
				'leaks'    => array(),
			)
		);
	}

	/**
	 * Start the next scan when the monthly repeat is on and the last one is old enough.
	 *
	 * @return bool True when a scan was started.
	 */
	public static function maybe_restart() {
		$s = self::state();
		if ( ! WPNL_Settings::value( 'bg_monthly' ) || 'done' !== $s['status'] || ! $s['finished'] || time() - $s['finished'] < self::EVERY * DAY_IN_SECONDS ) {
			return false;
		}
		self::start( true );
		return true;
	}

	/**
	 * When the next automatic scan starts (0 = not scheduled).
	 *
	 * @return int Timestamp.
	 */
	public static function next_auto() {
		$s = self::state();
		return WPNL_Settings::value( 'bg_scan' ) && WPNL_Settings::value( 'bg_monthly' ) && 'done' === $s['status'] && $s['finished'] ? $s['finished'] + self::EVERY * DAY_IN_SECONDS : 0;
	}

	/**
	 * Links found by this scan that the previous scan did not see (none on the first scan).
	 *
	 * @return string[]
	 */
	public static function new_links() {
		$s = self::state();
		if ( empty( $s['prev'] ) ) {
			return array();
		}
		return array_map( 'strval', array_keys( array_diff_key( $s['links'], $s['prev'] ) ) );
	}

	/**
	 * Whether a link is new since the previous scan.
	 *
	 * @param string $link Link.
	 * @return bool
	 */
	public static function is_new( $link ) {
		$s = self::state();
		return ! empty( $s['prev'] ) && isset( $s['links'][ $link ] ) && ! isset( $s['prev'][ $link ] );
	}

	/**
	 * New links that the rules do not hide yet: the ones worth an e-mail.
	 *
	 * @return string[]
	 */
	public static function new_visible() {
		$rules = WPNL_Rules::instance();
		$out   = array();
		foreach ( self::new_links() as $link ) {
			if ( ! $rules->explain( $link )[0] ) {
				$out[] = $link;
			}
		}
		return $out;
	}

	/**
	 * E-mail the new visible links after an automatic scan (nothing new = no e-mail).
	 *
	 * @return bool Sent.
	 */
	public static function mail_new() {
		$new = self::new_visible();
		if ( ! $new ) {
			return false;
		}
		$s    = self::state();
		$dir  = class_exists( 'WPNL_Admin' ) ? WPNL_Admin::dir() : ( is_rtl() ? 'rtl' : 'ltr' );
		$html = '<div dir="' . esc_attr( $dir ) . '" style="font-family:Tahoma,Arial,sans-serif;font-size:14px;color:#1d2327;max-width:560px">';
		$html .= '<h2 style="margin:0 0 4px">WPNoinlink</h2><p style="margin:0 0 16px;color:#646970">' . esc_html( get_bloginfo( 'name' ) ) . ' — ' . esc_html( home_url( '/' ) ) . '</p>';
		/* translators: 1: scanned pages, 2: new links */
		$html .= '<p>' . esc_html( sprintf( __( 'The monthly background scan checked %1$d pages and found %2$d new links that Google can still see.', 'wpnoinlink' ), $s['done'], count( $new ) ) ) . '</p><ul dir="ltr">';
		foreach ( array_slice( $new, 0, 20 ) as $link ) {
			$from  = self::source( $link );
			$html .= '<li><code>' . esc_html( rawurldecode( $link ) ) . '</code>' . ( $from ? '<br><small>' . esc_html( rawurldecode( $from ) ) . '</small>' : '' ) . '</li>';
		}
		$html .= '</ul><p><a href="' . esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=tools&wpnl_bg=1#wpnl-suggestions' ) ) . '">' . esc_html__( 'Show rule suggestions', 'wpnoinlink' ) . '</a></p>';
		$html .= '<p style="color:#646970;font-size:12px">' . esc_html__( 'You get this e-mail because “Repeat every 30 days” is on for the background scan in the WPNoinlink settings.', 'wpnoinlink' ) . '</p></div>';
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] WPNoinlink: new links found by the background scan', 'wpnoinlink' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		return wp_mail( WPNL_Report::recipient(), $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/** Stop and forget the current scan. */
	public static function reset() {
		delete_option( self::OPTION );
		delete_transient( self::LOCK );
	}

	/**
	 * <loc> entries of a sitemap.
	 *
	 * @param string $xml XML.
	 * @return array [sitemaps[], pages[]]
	 */
	public static function parse_sitemap( $xml ) {
		$maps  = array();
		$pages = array();
		$index = false !== stripos( (string) $xml, '<sitemapindex' );
		if ( preg_match_all( '~<loc>\s*(.*?)\s*</loc>~is', (string) $xml, $m ) ) {
			foreach ( $m[1] as $loc ) {
				$loc = html_entity_decode( preg_replace( '~^<!\[CDATA\[(.*)\]\]>$~s', '$1', trim( $loc ) ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
				if ( $index ) {
					$maps[] = $loc;
				} else {
					$pages[] = $loc;
				}
			}
		}
		return array( $maps, $pages );
	}

	/**
	 * One step: read pending sitemaps, then scan pages until the batch or the time budget
	 * is used up. The state is saved after each page, so a request that dies (time limit,
	 * memory) loses at most the page it was on, and that page is not tried again.
	 *
	 * @param int|null   $batch  Pages to scan (default 5, filter wpnl_bgscan_batch).
	 * @param float|null $budget Seconds to spend (default 20, filter wpnl_bgscan_budget).
	 * @param bool       $force  Run even when the setting is off (WP-CLI).
	 * @return bool False when another step holds the lock.
	 */
	public static function tick( $batch = null, $budget = null, $force = false ) {
		if ( ! $force && ! WPNL_Settings::value( 'bg_scan' ) ) {
			return;
		}
		if ( ! $force ) {
			self::maybe_restart();
		}
		$s = self::state();
		if ( 'running' !== $s['status'] ) {
			return;
		}
		// One step at a time (WP-Cron and the "Scan now" button may overlap).
		if ( get_transient( self::LOCK ) ) {
			return false;
		}
		set_transient( self::LOCK, 1, 90 );
		if ( ! class_exists( 'WPNL_Analyzer' ) ) {
			require_once WPNL_DIR . 'includes/class-wpnl-analyzer.php';
		}

		$start  = microtime( true );
		$batch  = null === $batch ? (int) apply_filters( 'wpnl_bgscan_batch', 5 ) : (int) $batch;
		$budget = null === $budget ? (float) apply_filters( 'wpnl_bgscan_budget', 20 ) : (float) $budget;

		// Read up to 3 sitemaps per step, until there are pages to scan (an index adds its child sitemaps).
		$reads = 0;
		while ( $s['sitemaps'] && $reads < 3 && count( $s['queue'] ) < $batch && microtime( true ) - $start < $budget ) {
			++$reads;
			$map = array_shift( $s['sitemaps'] );
			$res = wp_remote_get( $map, array( 'timeout' => 10, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				self::save( $s );
				continue; // Try the next candidate (e.g. sitemap_index.xml missing).
			}
			list( $maps, $pages ) = self::parse_sitemap( (string) wp_remote_retrieve_body( $res ) );
			if ( empty( $s['found'] ) ) {
				// The first sitemap that works decides; drop the other candidates.
				$s['found']    = 1;
				$s['sitemaps'] = $maps;
			} else {
				$s['sitemaps'] = array_merge( $s['sitemaps'], $maps );
			}
			foreach ( $pages as $page ) {
				if ( $s['total'] >= self::MAX ) {
					break;
				}
				if ( WPNL_Rules::is_internal( $page ) && ! WPNL_Rules::instance()->matches( $page ) ) {
					$s['queue'][] = $page;
					++$s['total'];
				}
			}
			self::save( $s );
		}

		for ( $i = 0; $i < $batch && $s['queue'] && microtime( true ) - $start < $budget; $i++ ) {
			$url = array_shift( $s['queue'] );
			++$s['done'];
			self::save( $s ); // Counted before the request: a page that kills the request is not tried again.
			$page = WPNL_Analyzer::scan_page_full( $url, 10 );
			if ( is_wp_error( $page ) ) {
				++$s['failed'];
			} else {
				foreach ( $page['leaks'] as $leak => $where ) {
					if ( ! isset( $s['leaks'][ $leak ] ) && count( $s['leaks'] ) < 500 ) {
						$s['leaks'][ $leak ] = array(
							'p' => $url,
							'w' => $where,
						);
					}
				}
				foreach ( $page['links'] as $link ) {
					if ( count( $s['links'] ) >= 3000 ) {
						break;
					}
					if ( ! isset( $s['links'][ $link ] ) ) {
						$s['links'][ $link ] = $url; // The first page the link was found on.
					}
				}
			}
			self::save( $s );
		}

		if ( ! $s['sitemaps'] && ! $s['queue'] ) {
			$s['status']   = 'done';
			$s['finished'] = time();
			$s['nomap']    = $s['found'] ? 0 : 1;
			$s['seen']     = 0;
			$finished      = true;
		}
		self::save( $s );
		delete_transient( self::LOCK );
		if ( ! empty( $finished ) && ! empty( $s['auto'] ) && WPNL_Settings::value( 'bg_monthly' ) ) {
			self::mail_new();
		}
		return true;
	}

	/** The result was looked at: no more "scan finished" notice. */
	public static function mark_seen() {
		$s = self::state();
		if ( empty( $s['seen'] ) ) {
			$s['seen'] = 1;
			self::save( $s );
		}
	}

	/**
	 * Whether a finished scan waits to be looked at.
	 *
	 * @return bool
	 */
	public static function unseen() {
		$s = self::state();
		return 'done' === $s['status'] && empty( $s['seen'] );
	}

	/**
	 * Rows for the CSV download: link, page it was found on, and whether the rules hide it.
	 *
	 * @return array List of [link, found_on, hidden_by].
	 */
	public static function csv_rows() {
		$rows  = array( array( 'link', 'found_on', 'hidden_by', 'new' ) );
		$rules = WPNL_Rules::instance();
		foreach ( self::state()['links'] as $link => $from ) {
			list( $hit, $why ) = $rules->explain( $link );
			$rows[]            = array( rawurldecode( $link ), is_string( $from ) ? rawurldecode( $from ) : '', $hit ? $why : '', self::is_new( $link ) ? 'yes' : '' );
		}
		// A cell that starts with = + - @ is a formula in spreadsheet apps.
		foreach ( $rows as &$row ) {
			foreach ( $row as &$cell ) {
				if ( '' !== $cell && false !== strpos( '=+-@', $cell[0] ) ) {
					$cell = "'" . $cell;
				}
			}
		}
		return $rows;
	}

	/**
	 * Page of the site where a link was first found (empty for scans made before 1.5.0).
	 *
	 * @param string $link Link found by the scan.
	 * @return string
	 */
	public static function source( $link ) {
		$from = self::state()['links'][ $link ] ?? '';
		return is_string( $from ) ? $from : '';
	}

	/**
	 * Rule suggestions from the links found so far.
	 *
	 * @return array|null Result of WPNL_Analyzer::suggest(), or null when nothing was found.
	 */
	public static function suggestions() {
		$s = self::state();
		if ( ! $s['links'] ) {
			return null;
		}
		return WPNL_Analyzer::suggest( array_keys( $s['links'] ), true );
	}
}
