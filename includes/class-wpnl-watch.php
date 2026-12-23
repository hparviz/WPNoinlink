<?php
/**
 * Weekly check that hidden URLs still answer with noindex: a new theme, cache or CDN can remove it
 * without anybody noticing. Opens a few URLs once a week through WP-Cron (off by default).
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Watch {

	const HOOK   = 'wpnl_noindex_check';
	const OPTION = 'wpnl_noindex_check';

	/** URLs opened in one check. */
	const COUNT = 5;

	/** No new URL is opened after this many seconds. */
	const SECONDS = 40;

	/** Register the cron callback. */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
	}

	/**
	 * Schedule or unschedule the weekly event to match the setting.
	 *
	 * @param bool $on Enabled.
	 */
	public static function sync( $on ) {
		$next = wp_next_scheduled( self::HOOK );
		if ( $on && ! $next ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::HOOK );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Result of the last check.
	 *
	 * @return array|null t (time), n (URLs that opened), failed (URLs that could not be judged), bad (URLs without noindex).
	 */
	public static function get() {
		$r = get_option( self::OPTION );
		return is_array( $r ) && isset( $r['t'], $r['bad'] ) ? $r : null;
	}

	/**
	 * Hidden URLs to choose from: those of the clean-up and of the Search Console exports.
	 *
	 * @return string[]
	 */
	public static function candidates() {
		require_once WPNL_DIR . 'includes/class-wpnl-exports.php'; // Not loaded in WP-Cron.
		$c    = WPNL_Cleanup::get();
		$urls = $c ? $c['urls'] : array();
		foreach ( WPNL_Exports::all() as $e ) {
			$urls += $e['urls'];
		}
		return array_values( $urls );
	}

	/**
	 * Open a few random hidden URLs and look at their noindex.
	 *
	 * @param bool $force Also when the weekly check is off (button, WP-CLI).
	 * @return bool False when there was nothing to check.
	 */
	public static function run( $force = false ) {
		if ( ( ! $force && ! WPNL_Settings::value( 'noindex_check' ) ) || '' !== WPNL_Cleanup::blocker() ) {
			return false;
		}
		$urls = self::candidates();
		// What was wrong last time comes first: then the warning goes as soon as it is solved.
		shuffle( $urls );
		$last = self::get();
		$urls = array_unique( array_merge( $last ? $last['bad'] : array(), $urls ) );
		$out  = array(
			't'      => time(),
			'n'      => 0,
			'failed' => 0,
			'bad'    => array(),
		);
		$done = 0;
		foreach ( $urls as $url ) {
			if ( $done >= self::COUNT || time() - $out['t'] >= self::SECONDS ) {
				break;
			}
			if ( WPNL_Cleanup::is_action( $url ) || WPNL_Rules::is_file( $url ) || ! WPNL_Rules::instance()->matches( $url ) ) {
				continue;
			}
			++$done;
			$r = WPNL_Cleanup::check_url( $url );
			if ( $r['ok'] ) {
				++$out['n'];
			} elseif ( 200 === $r['code'] ) {
				++$out['n'];
				$out['bad'][] = $url;
			} else {
				++$out['failed']; // Redirects and refused requests say nothing about the noindex.
			}
		}
		if ( ! $done ) {
			return false;
		}
		update_option( self::OPTION, $out, false );
		return true;
	}

	/**
	 * URLs without noindex in the last check that the rules still hide.
	 *
	 * @return string[]
	 */
	public static function bad() {
		$r = self::get();
		$out = array();
		foreach ( $r ? $r['bad'] : array() as $url ) {
			if ( ! WPNL_Rules::is_file( $url ) && WPNL_Rules::instance()->matches( $url ) ) {
				$out[] = $url;
			}
		}
		return $out;
	}

	/**
	 * Warning for the dashboard, the weekly report and Site Health.
	 *
	 * @return string '' without a problem.
	 */
	public static function problem() {
		$bad = WPNL_Settings::value( 'noindex_check' ) && '' === WPNL_Cleanup::blocker() ? count( self::bad() ) : 0;
		if ( ! $bad ) {
			return '';
		}
		/* translators: 1: URLs without noindex, 2: checked URLs */
		return sprintf( __( '%1$s of %2$s checked hidden URLs open without noindex, so Google may index them. Purge the page cache and the CDN, then check again.', 'wpnoinlink' ), number_format_i18n( $bad ), number_format_i18n( self::get()['n'] ) );
	}
}
