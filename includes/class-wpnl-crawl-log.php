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
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return (bool) preg_match( '~Googlebot|Google-InspectionTool~i', $ua );
	}

	/**
	 * Cloudflare's published address ranges (https://www.cloudflare.com/ips/).
	 *
	 * @return string[]
	 */
	public static function cloudflare_ranges() {
		$ranges = array(
			'173.245.48.0/20',
			'103.21.244.0/22',
			'103.22.200.0/22',
			'103.31.4.0/22',
			'141.101.64.0/18',
			'108.162.192.0/18',
			'190.93.240.0/20',
			'188.114.96.0/20',
			'197.234.240.0/22',
			'198.41.128.0/17',
			'162.158.0.0/15',
			'104.16.0.0/13',
			'104.24.0.0/14',
			'172.64.0.0/13',
			'131.0.72.0/22',
			'2400:cb00::/32',
			'2606:4700::/32',
			'2803:f800::/32',
			'2405:b500::/32',
			'2405:8100::/32',
			'2a06:98c0::/29',
			'2c0f:f248::/32',
		);
		return (array) apply_filters( 'wpnl_cloudflare_ranges', $ranges );
	}

	/**
	 * Is an IP inside a CIDR range (IPv4 or IPv6)?
	 *
	 * @param string $ip    IP.
	 * @param string $range CIDR range.
	 * @return bool
	 */
	public static function ip_in_range( $ip, $range ) {
		$parts = explode( '/', (string) $range, 2 );
		$ip    = @inet_pton( (string) $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- invalid input returns false.
		$net   = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- invalid input returns false.
		if ( false === $ip || false === $net || strlen( $ip ) !== strlen( $net ) ) {
			return false;
		}
		$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $ip ) * 8;
		$full = intdiv( $bits, 8 );
		if ( substr( $ip, 0, $full ) !== substr( $net, 0, $full ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
		return ( $ip[ $full ] & $mask ) === ( $net[ $full ] & $mask );
	}

	/**
	 * Client IP. The Cloudflare header is only trusted when the request really comes from
	 * a Cloudflare address; anyone can send that header to a site that is not behind it.
	 *
	 * @return string
	 */
	public static function client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$remote = filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '';
		$ip     = $remote;
		if ( '' !== $remote && isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$cf = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			if ( filter_var( $cf, FILTER_VALIDATE_IP ) ) {
				foreach ( self::cloudflare_ranges() as $range ) {
					if ( self::ip_in_range( $remote, $range ) ) {
						$ip = $cf;
						break;
					}
				}
			}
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

		// At most 30 DNS checks per hour, so that requests with a fake Googlebot user agent
		// from many addresses cannot cause many lookups. Unchecked addresses are not cached.
		$budget_key = 'wpnl_dns_' . gmdate( 'YmdH' );
		$budget     = (int) get_transient( $budget_key );
		if ( $budget >= 30 ) {
			return false;
		}
		set_transient( $budget_key, $budget + 1, 2 * HOUR_IN_SECONDS );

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
