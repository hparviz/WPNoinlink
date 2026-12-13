<?php
/**
 * Timeline events (activation, settings changes), dry-run statistics and the
 * "before / after" summary of the Googlebot crawl log.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Stats {

	const EVENTS = 'wpnl_events';
	const DRY    = 'wpnl_dry_stats';

	/* ---------------------------------------------------------------------
	 * Events
	 * ------------------------------------------------------------------- */

	/**
	 * Record a timeline event.
	 *
	 * @param string $type activated | settings | dry_on | dry_off | reset | import.
	 */
	public static function event( $type ) {
		$events = get_option( self::EVENTS, array() );
		$events = is_array( $events ) ? $events : array();
		// One "settings" event per day is enough for the chart.
		if ( 'settings' === $type && $events ) {
			$last = end( $events );
			if ( 'settings' === $last['e'] && gmdate( 'Y-m-d', (int) $last['t'] ) === gmdate( 'Y-m-d' ) ) {
				return;
			}
		}
		$events[] = array(
			't' => time(),
			'e' => sanitize_key( $type ),
		);
		update_option( self::EVENTS, array_slice( $events, -100 ), false );
	}

	/**
	 * All events, oldest first.
	 *
	 * @return array
	 */
	public static function events() {
		$events = get_option( self::EVENTS, array() );
		return is_array( $events ) ? $events : array();
	}

	/**
	 * Activation time (first activation of the plugin on this site).
	 *
	 * @return int Unix time.
	 */
	public static function installed() {
		$t = (int) get_option( 'wpnl_installed', 0 );
		if ( ! $t ) {
			$t = time();
			update_option( 'wpnl_installed', $t, false );
		}
		return $t;
	}

	/** Called on plugin activation. */
	public static function activated() {
		self::installed();
		self::event( 'activated' );
		update_option( 'wpnl_welcome', 1, false );
	}

	/* ---------------------------------------------------------------------
	 * Dry run
	 * ------------------------------------------------------------------- */

	/**
	 * Add the links counted on one page view in dry-run mode.
	 *
	 * @param int   $links Links that would be converted.
	 * @param array $rules rule => count.
	 */
	public static function record_dry( $links, array $rules ) {
		$s = self::dry();
		++$s['pages'];
		$s['links'] += (int) $links;
		foreach ( $rules as $rule => $n ) {
			$s['rules'][ $rule ] = ( $s['rules'][ $rule ] ?? 0 ) + (int) $n;
		}
		if ( count( $s['rules'] ) > 200 ) {
			arsort( $s['rules'] );
			$s['rules'] = array_slice( $s['rules'], 0, 200, true );
		}
		update_option( self::DRY, $s, false );
	}

	/**
	 * Dry-run statistics.
	 *
	 * @return array{since:int,pages:int,links:int,rules:array}
	 */
	public static function dry() {
		$s = get_option( self::DRY, array() );
		$s = is_array( $s ) ? $s : array();
		return $s + array(
			'since' => time(),
			'pages' => 0,
			'links' => 0,
			'rules' => array(),
		);
	}

	/** Start a fresh dry-run measurement. */
	public static function reset_dry() {
		update_option(
			self::DRY,
			array(
				'since' => time(),
				'pages' => 0,
				'links' => 0,
				'rules' => array(),
			),
			false
		);
	}

	/* ---------------------------------------------------------------------
	 * Before / after summary
	 * ------------------------------------------------------------------- */

	/**
	 * Compare the first and the last week of the crawl log.
	 *
	 * @param array $days Crawl-log days: Y-m-d => [all, matched, rules].
	 * @return array|null Null when there is not enough data.
	 */
	public static function compare( array $days ) {
		ksort( $days );
		$keys = array_keys( $days );
		if ( count( $keys ) < 2 ) {
			return null;
		}
		$span = min( 7, (int) floor( count( $keys ) / 2 ) );
		$sum  = static function ( $list ) use ( $days ) {
			$all     = 0;
			$matched = 0;
			foreach ( $list as $d ) {
				$all     += (int) $days[ $d ]['all'];
				$matched += (int) $days[ $d ]['matched'];
			}
			$n = max( 1, count( $list ) );
			return array(
				'from'    => reset( $list ),
				'to'      => end( $list ),
				'all'     => $all / $n,
				'matched' => $matched / $n,
				'share'   => $all ? 100 * $matched / $all : 0,
			);
		};
		$first = $sum( array_slice( $keys, 0, $span ) );
		$last  = $sum( array_slice( $keys, -$span ) );
		return array(
			'span'   => $span,
			'first'  => $first,
			'last'   => $last,
			'change' => $first['matched'] > 0 ? 100 * ( $last['matched'] - $first['matched'] ) / $first['matched'] : null,
			'saved'  => max( 0, ( $first['matched'] - $last['matched'] ) * 7 ),
		);
	}
}
