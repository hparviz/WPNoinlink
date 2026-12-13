<?php
/**
 * Logs requests of verified Googlebot (reverse + forward DNS) and whether the
 * requested URL matches the rules, so you can watch those crawls fade out.
 *
 * Note: pages served from a full-page cache never reach PHP and are not logged.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Crawl_Log {

	const OPTION   = 'wpnl_crawl_log';
	const KEEP     = 90;  // Days.
	const RECENT   = 100; // Last hits kept.

	/**
	 * Is the user agent a Google crawler?
	 *
	 * @return bool
	 */
	public static function is_google_ua() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return (bool) preg_match( '~Googlebot|Google-InspectionTool~i', $ua );
	}

	/**
	 * Client IP (Cloudflare aware, filterable).
	 *
	 * @return string
	 */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip = (string) $_SERVER['HTTP_CF_CONNECTING_IP']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		$ip = (string) apply_filters( 'wpnl_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Verify that an IP really belongs to Google (cached for a day).
	 *
	 * @param string $ip IP.
	 * @return bool
	 */
	private static function is_verified( $ip ) {
		if ( '' === $ip ) {
			return false;
		}
		$key    = 'wpnl_gbv_' . md5( $ip );
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return '1' === $cached;
		}

		$ok   = false;
		$host = gethostbyaddr( $ip );
		if ( $host && $host !== $ip && preg_match( '~\.(googlebot|google)\.com$~i', $host ) ) {
			if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
				$records = function_exists( 'dns_get_record' ) ? (array) @dns_get_record( $host, DNS_AAAA ) : array(); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				foreach ( $records as $r ) {
					if ( isset( $r['ipv6'] ) && inet_pton( $r['ipv6'] ) === inet_pton( $ip ) ) {
						$ok = true;
						break;
					}
				}
			} else {
				$ok = in_array( $ip, (array) gethostbynamel( $host ), true );
			}
		}
		set_transient( $key, $ok ? '1' : '0', DAY_IN_SECONDS );
		return $ok;
	}

	/**
	 * Record the current request if it comes from verified Googlebot.
	 *
	 * @param string      $url  Requested URL.
	 * @param string|null $rule Matching rule or null.
	 */
	public static function maybe_log( $url, $rule ) {
		if ( ! self::is_google_ua() || ! self::is_verified( self::client_ip() ) ) {
			return;
		}

		$log = get_option( self::OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		$log += array( 'days' => array(), 'recent' => array() );

		$day = gmdate( 'Y-m-d' );
		if ( ! isset( $log['days'][ $day ] ) ) {
			$log['days'][ $day ] = array( 'all' => 0, 'matched' => 0, 'rules' => array() );
		}
		++$log['days'][ $day ]['all'];
		if ( null !== $rule ) {
			++$log['days'][ $day ]['matched'];
			$log['days'][ $day ]['rules'][ $rule ] = ( $log['days'][ $day ]['rules'][ $rule ] ?? 0 ) + 1;
		}

		array_unshift(
			$log['recent'],
			array(
				't' => time(),
				'u' => substr( $url, 0, 500 ),
				'r' => $rule,
			)
		);
		$log['recent'] = array_slice( $log['recent'], 0, self::RECENT );

		// Prune old days.
		$min = gmdate( 'Y-m-d', time() - self::KEEP * DAY_IN_SECONDS );
		foreach ( array_keys( $log['days'] ) as $d ) {
			if ( $d < $min ) {
				unset( $log['days'][ $d ] );
			}
		}
		ksort( $log['days'] );

		update_option( self::OPTION, $log, false );
	}

	/**
	 * Stored log.
	 *
	 * @return array
	 */
	public static function get() {
		$log = get_option( self::OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		return $log + array( 'days' => array(), 'recent' => array() );
	}

	/** Delete the log. */
	public static function clear() {
		delete_option( self::OPTION );
	}
}
