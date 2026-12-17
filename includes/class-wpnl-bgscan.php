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

	/** Start (or restart) a scan. */
	public static function start() {
		$sitemaps = array( home_url( '/wp-sitemap.xml' ) );
		if ( defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'AIOSEO_VERSION' ) ) {
			array_unshift( $sitemaps, home_url( '/sitemap_index.xml' ) );
		}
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
			)
		);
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
			$links = WPNL_Analyzer::scan_page( $url, 10 );
			if ( is_wp_error( $links ) ) {
				++$s['failed'];
			} else {
				foreach ( $links as $link ) {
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
		}
		self::save( $s );
		delete_transient( self::LOCK );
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
		$rows  = array( array( 'link', 'found_on', 'hidden_by' ) );
		$rules = WPNL_Rules::instance();
		foreach ( self::state()['links'] as $link => $from ) {
			list( $hit, $why ) = $rules->explain( $link );
			$rows[]            = array( rawurldecode( $link ), is_string( $from ) ? rawurldecode( $from ) : '', $hit ? $why : '' );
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
