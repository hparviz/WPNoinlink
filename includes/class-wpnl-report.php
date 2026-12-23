<?php
/**
 * Weekly e-mail report: Googlebot before / after, last week's hits on hidden URLs,
 * top rules and dry-run numbers. Runs once a week through WP-Cron (off by default).
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Report {

	const HOOK = 'wpnl_weekly_report';

	/** Register the cron callback. */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'send' ) );
	}

	/**
	 * Schedule or unschedule the weekly event to match the setting.
	 *
	 * @param bool $on Enabled.
	 */
	public static function sync( $on ) {
		$next = wp_next_scheduled( self::HOOK );
		if ( $on && ! $next ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::HOOK );
		} elseif ( ! $on && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/**
	 * Recipient address.
	 *
	 * @return string
	 */
	public static function recipient() {
		$to = (string) WPNL_Settings::value( 'report_email' );
		return is_email( $to ) ? $to : (string) get_option( 'admin_email' );
	}

	/**
	 * Numbers for the report.
	 *
	 * @return array
	 */
	public static function data() {
		require_once WPNL_DIR . 'includes/class-wpnl-exports.php'; // Not loaded in WP-Cron.
		$log   = WPNL_Crawl_Log::get();
		$days  = (array) $log['days'];
		$week  = array( 'all' => 0, 'matched' => 0 );
		$rules = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$d = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			if ( isset( $days[ $d ] ) ) {
				$week['all']     += (int) $days[ $d ]['all'];
				$week['matched'] += (int) $days[ $d ]['matched'];
				foreach ( (array) ( $days[ $d ]['rules'] ?? array() ) as $r => $n ) {
					$rules[ $r ] = ( $rules[ $r ] ?? 0 ) + (int) $n;
				}
			}
		}
		arsort( $rules );
		return array(
			'week'    => $week,
			'rules'   => array_slice( $rules, 0, 8, true ),
			'compare' => WPNL_Stats::compare( $days ),
			'dry'     => WPNL_Settings::value( 'dry_run' ) ? WPNL_Stats::dry() : null,
			'cleanup' => WPNL_Cleanup::status(),
			'google'  => self::google_problem(),
			'noindex' => WPNL_Watch::problem(),
			'exports' => WPNL_Exports::reminder(),
		);
	}

	/**
	 * Warning when Googlebot cannot be told from fake ones any more.
	 *
	 * @return string '' without a problem.
	 */
	private static function google_problem() {
		if ( ! WPNL_Settings::value( 'crawl_log' ) ) {
			return '';
		}
		$r = WPNL_Crawl_Log::recognition();
		return $r['broken'] ? WPNL_Crawl_Log::recognition_text( $r ) : '';
	}

	/**
	 * Build the HTML body.
	 *
	 * @return string
	 */
	public static function body() {
		$d    = self::data();
		$rtl  = class_exists( 'WPNL_Admin' ) ? 'rtl' === WPNL_Admin::dir() : is_rtl();
		$dir  = $rtl ? 'rtl' : 'ltr';
		$rows = array(
			__( 'Googlebot requests in the last 7 days', 'wpnoinlink' ) => number_format_i18n( $d['week']['all'] ),
			__( 'of them to hidden URLs', 'wpnoinlink' )               => number_format_i18n( $d['week']['matched'] ),
		);
		if ( $d['compare'] ) {
			$c = $d['compare'];
			/* translators: %d: days */
			$rows[ sprintf( __( 'Hidden-URL hits per day, first %d days', 'wpnoinlink' ), $c['span'] ) ] = number_format_i18n( $c['first']['matched'], 1 );
			/* translators: %d: days */
			$rows[ sprintf( __( 'Hidden-URL hits per day, last %d days', 'wpnoinlink' ), $c['span'] ) ] = number_format_i18n( $c['last']['matched'], 1 );
			if ( null !== $c['change'] ) {
				$rows[ __( 'Change', 'wpnoinlink' ) ] = ( $c['change'] > 0 ? '+' : '' ) . number_format_i18n( $c['change'], 0 ) . '%';
			}
		}
		if ( $d['dry'] ) {
			$rows[ __( 'Dry run: links that would have been hidden', 'wpnoinlink' ) ] = number_format_i18n( $d['dry']['links'] );
		}
		if ( $d['cleanup'] ) {
			/* translators: 1: URLs visited again, 2: all URLs */
			$rows[ __( 'Clean-up: old URLs Googlebot visited again', 'wpnoinlink' ) ] = sprintf( __( '%1$s of %2$s', 'wpnoinlink' ), number_format_i18n( $d['cleanup']['seen'] ), number_format_i18n( $d['cleanup']['total'] ) );
		}

		$html  = '<div dir="' . $dir . '" style="font-family:Tahoma,Arial,sans-serif;font-size:14px;color:#1d2327;max-width:560px">';
		$html .= '<h2 style="margin:0 0 4px">WPNoinlink</h2><p style="margin:0 0 16px;color:#646970">' . esc_html( get_bloginfo( 'name' ) ) . ' — ' . esc_html( home_url( '/' ) ) . '</p>';
		$html .= '<table cellpadding="8" style="border-collapse:collapse;width:100%">';
		foreach ( $rows as $label => $value ) {
			$html .= '<tr style="border-bottom:1px solid #eee"><td>' . esc_html( $label ) . '</td><td style="font-weight:bold" dir="' . ( preg_match( '~^[+-]~', $value ) ? 'ltr' : 'auto' ) . '">' . esc_html( $value ) . '</td></tr>';
		}
		$html .= '</table>';
		if ( '' !== $d['google'] ) {
			$html .= '<p style="padding:10px;background:#fef3c7">' . esc_html( $d['google'] ) . ' <a href="' . esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=crawl#wpnl-google' ) ) . '">' . esc_html__( 'Solve this', 'wpnoinlink' ) . '</a></p>';
		}
		if ( '' !== $d['noindex'] ) {
			$html .= '<p style="padding:10px;background:#fef3c7">' . esc_html( $d['noindex'] ) . ' <a href="' . esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=tools#wpnl-watch' ) ) . '">' . esc_html__( 'Open', 'wpnoinlink' ) . '</a></p>';
		}
		$todo  = $d['cleanup'] ? WPNL_Cleanup::message( $d['cleanup']['state'] ) : '';
		if ( '' !== $todo ) {
			$html .= '<p style="padding:10px;background:#fef3c7">' . esc_html__( 'Clean up old URLs in Google', 'wpnoinlink' ) . ': ' . esc_html( $todo ) . ' <a href="' . esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=tools#wpnl-cleanup' ) ) . '">' . esc_html__( 'Open', 'wpnoinlink' ) . '</a></p>';
		}
		if ( '' !== $d['exports'] ) {
			$html .= '<p style="padding:10px;background:#e0e7ff">' . esc_html( $d['exports'] ) . ' <a href="' . esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=tools#wpnl-exports' ) ) . '">' . esc_html__( 'Open', 'wpnoinlink' ) . '</a></p>';
		}
		if ( $d['rules'] ) {
			$html .= '<h3>' . esc_html__( 'Most frequent rules', 'wpnoinlink' ) . '</h3><ul dir="ltr">';
			foreach ( $d['rules'] as $r => $n ) {
				$html .= '<li><code>' . esc_html( $r ) . '</code> × ' . (int) $n . '</li>';
			}
			$html .= '</ul>';
		}
		if ( ! WPNL_Settings::value( 'crawl_log' ) ) {
			$html .= '<p>' . esc_html__( 'Crawl logging is disabled in the settings.', 'wpnoinlink' ) . '</p>';
		}
		$html .= '<p><a href="' . esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=crawl' ) ) . '">' . esc_html__( 'Open the Googlebot crawl report', 'wpnoinlink' ) . '</a></p>';
		$html .= '<p style="color:#646970;font-size:12px">' . esc_html__( 'You get this e-mail because the weekly report is on in the WPNoinlink settings.', 'wpnoinlink' ) . '</p></div>';
		return $html;
	}

	/**
	 * Send the report (from cron only while the setting is on).
	 *
	 * @param bool $force Send even when the weekly report is off (test / CLI).
	 * @return bool
	 */
	public static function send( $force = false ) {
		if ( ! $force && ! WPNL_Settings::value( 'weekly_email' ) ) {
			return false;
		}
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] WPNoinlink weekly report', 'wpnoinlink' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		return wp_mail( self::recipient(), $subject, self::body(), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
