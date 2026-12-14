<?php
/**
 * Background scan of the whole site from its XML sitemap. A few pages per hour are
 * fetched through WP-Cron (off by default) and their remaining parameter / action
 * links are collected for the rule suggestions in the Tools tab.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_BgScan {

	const HOOK   = 'wpnl_bgscan_tick';
	const OPTION = 'wpnl_bgscan';
	const MAX    = 2000; // Pages per scan.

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
	 * One cron run: read one pending sitemap, then scan a few pages.
	 *
	 * @param int|null $batch Pages to scan (default 5, filter wpnl_bgscan_batch).
	 */
	public static function tick( $batch = null ) {
		if ( ! WPNL_Settings::value( 'bg_scan' ) ) {
			return;
		}
		$s = self::state();
		if ( 'running' !== $s['status'] ) {
			return;
		}
		if ( ! class_exists( 'WPNL_Analyzer' ) ) {
			require_once WPNL_DIR . 'includes/class-wpnl-analyzer.php';
		}

		$batch = null === $batch ? (int) apply_filters( 'wpnl_bgscan_batch', 5 ) : (int) $batch;

		// Read up to 3 sitemaps per run, until there are pages to scan (an index adds its child sitemaps).
		$reads = 0;
		while ( $s['sitemaps'] && $reads < 3 && count( $s['queue'] ) < $batch ) {
			++$reads;
			$map = array_shift( $s['sitemaps'] );
			$res = wp_remote_get( $map, array( 'timeout' => 15, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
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
		}

		for ( $i = 0; $i < $batch && $s['queue']; $i++ ) {
			$url   = array_shift( $s['queue'] );
			$links = WPNL_Analyzer::scan_page( $url );
			++$s['done'];
			if ( is_wp_error( $links ) ) {
				++$s['failed'];
				continue;
			}
			foreach ( $links as $link ) {
				if ( count( $s['links'] ) >= 3000 ) {
					break;
				}
				$s['links'][ $link ] = 1;
			}
		}

		if ( ! $s['sitemaps'] && ! $s['queue'] ) {
			$s['status']   = 'done';
			$s['finished'] = time();
		}
		self::save( $s );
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
