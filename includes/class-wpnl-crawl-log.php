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

	/** Days of Googlebot requests that rule suggestions are based on. */
	const SUGGEST_DAYS = 30;

	/** User agents of Google's crawlers. */
	const GOOGLE_UA = '~Googlebot|Google-InspectionTool~i';

	/**
	 * Address blocks that Google publishes for its crawlers
	 * (https://developers.google.com/crawling/ipranges/common-crawlers.json). The published blocks
	 * in Google Cloud are left out, because Cloud customers have neighbouring addresses: DNS decides there.
	 */
	const GOOGLE_RANGES = array( '66.249.64.0/19', '192.178.4.0/22', '2001:4860:4801::/48' );

	/** Most candidate rules kept. */
	const SUGGEST_MAX = 200;

	/**
	 * Is the user agent a Google crawler?
	 *
	 * @return bool
	 */
	public static function is_google_ua() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return (bool) preg_match( self::GOOGLE_UA, $ua );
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
	 * What is known about an IP without asking DNS.
	 *
	 * @param string $ip IP.
	 * @return bool|null Null: only DNS can tell.
	 */
	private static function known( $ip ) {
		if ( '' === $ip ) {
			return false;
		}
		foreach ( self::GOOGLE_RANGES as $range ) {
			if ( self::ip_in_range( $ip, $range ) ) {
				return true;
			}
		}
		$cached = get_transient( 'wpnl_gbv_' . md5( $ip ) );
		return false === $cached ? null : '1' === $cached;
	}

	/**
	 * Run something if the current request is from verified Googlebot. A DNS lookup can take many
	 * seconds, so when one is needed it is made after the visitor has got the whole answer.
	 *
	 * @param callable $callback Callback.
	 */
	public static function when_google( $callback ) {
		$known = self::is_google_ua() ? self::known( self::client_ip() ) : false;
		if ( $known ) {
			$callback();
		} elseif ( null === $known ) {
			add_action(
				'shutdown',
				static function () use ( $callback ) {
					if ( function_exists( 'fastcgi_finish_request' ) ) {
						fastcgi_finish_request();
					} elseif ( function_exists( 'litespeed_finish_request' ) ) {
						litespeed_finish_request();
					} else {
						flush();
					}
					if ( self::is_verified_google() ) {
						$callback();
					}
				},
				PHP_INT_MAX
			);
		}
	}

	/**
	 * Verify that an IP really belongs to Google (cached for a day).
	 *
	 * @param string $ip IP.
	 * @return bool
	 */
	private static function is_verified( $ip ) {
		$known = self::known( $ip );
		if ( null !== $known ) {
			return $known;
		}
		$key = 'wpnl_gbv_' . md5( $ip );

		// At most 30 DNS checks per hour, so that requests with a fake Googlebot user agent
		// from many addresses cannot cause many lookups. Unchecked addresses are not cached.
		$budget_key = 'wpnl_dns_' . gmdate( 'YmdH' );
		$budget     = (int) get_transient( $budget_key );
		if ( $budget >= 30 ) {
			return false;
		}
		set_transient( $budget_key, $budget + 1, 2 * HOUR_IN_SECONDS );

		$ok = self::dns_check( $ip );
		set_transient( $key, $ok ? '1' : '0', DAY_IN_SECONDS );
		return $ok;
	}

	/**
	 * Is the current request from verified Googlebot?
	 *
	 * @return bool
	 */
	public static function is_verified_google() {
		return self::is_google_ua() && self::is_verified( self::client_ip() );
	}

	/**
	 * Reverse and forward DNS check of an address, without cache or budget.
	 *
	 * @param string $ip IP.
	 * @return bool
	 */
	public static function dns_check( $ip ) {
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
		return $ok;
	}

	/**
	 * Record the current request if it comes from verified Googlebot.
	 *
	 * @param string      $url  Requested URL.
	 * @param string|null $rule Matching rule or null.
	 */
	public static function maybe_log( $url, $rule ) {
		self::when_google(
			static function () use ( $url, $rule ) {
				self::log( $url, $rule );
			}
		);
	}

	/**
	 * Record a visit of Googlebot.
	 *
	 * @param string      $url  Requested URL.
	 * @param string|null $rule Matching rule or null.
	 */
	private static function log( $url, $rule ) {
		if ( null !== $rule ) {
			WPNL_Cleanup::mark( array( $url => time() ) );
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
		} else {
			$log['uncovered'] = self::track_uncovered( isset( $log['uncovered'] ) && is_array( $log['uncovered'] ) ? $log['uncovered'] : array(), $url, $day );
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
	 * Count a crawled URL that no rule hides under the rules that would hide it
	 * (parameters such as ?add_to_wishlist, groups such as ?filter_*, action paths).
	 *
	 * @param array  $uncovered Rule => array( t => type, s => example URL, d => day => count ).
	 * @param string $url       Crawled URL.
	 * @param string $day       Y-m-d.
	 * @return array
	 */
	public static function track_uncovered( array $uncovered, $url, $day ) {
		if ( ! class_exists( 'WPNL_Analyzer' ) ) {
			require_once WPNL_DIR . 'includes/class-wpnl-analyzer.php';
		}
		$res = WPNL_Analyzer::suggest( array( (string) $url ), true );
		foreach ( $res['items'] as $item ) {
			// A whole section (/product/*) is never suggested from crawling: too broad.
			if ( 'section' === $item['type'] || $item['covered'] >= $item['count'] || ! WPNL_Analyzer::valid_rule( $item['rule'] ) ) {
				continue;
			}
			$r = $item['rule'];
			if ( ! isset( $uncovered[ $r ] ) ) {
				$uncovered[ $r ] = array(
					't' => $item['type'],
					'd' => array(),
				);
			}
			$uncovered[ $r ]['s']         = substr( (string) $url, 0, 500 );
			$uncovered[ $r ]['d'][ $day ] = ( $uncovered[ $r ]['d'][ $day ] ?? 0 ) + 1;
		}

		$min = gmdate( 'Y-m-d', time() - self::SUGGEST_DAYS * DAY_IN_SECONDS );
		foreach ( $uncovered as $r => $entry ) {
			foreach ( array_keys( (array) $entry['d'] ) as $d ) {
				if ( $d < $min ) {
					unset( $uncovered[ $r ]['d'][ $d ] );
				}
			}
			if ( empty( $uncovered[ $r ]['d'] ) ) {
				unset( $uncovered[ $r ] );
			}
		}
		if ( count( $uncovered ) > self::SUGGEST_MAX ) {
			uasort(
				$uncovered,
				static function ( $a, $b ) {
					return array_sum( $b['d'] ) <=> array_sum( $a['d'] );
				}
			);
			$uncovered = array_slice( $uncovered, 0, self::SUGGEST_MAX, true );
		}
		return $uncovered;
	}

	/**
	 * Rules suggested by what verified Googlebot crawled in the last 30 days and no rule hides
	 * yet, most requested first. WordPress query variables (?p, ?page_id, ?paged, ?lang …) are
	 * left out: they open real pages.
	 *
	 * @param int $limit Most suggestions returned.
	 * @return array[] Each: rule, type, count, last (Y-m-d), sample.
	 */
	public static function suggestions( $limit = 20 ) {
		$log   = self::get();
		$min   = gmdate( 'Y-m-d', time() - self::SUGGEST_DAYS * DAY_IN_SECONDS );
		$qvars = isset( $GLOBALS['wp'] ) && is_object( $GLOBALS['wp'] ) && isset( $GLOBALS['wp']->public_query_vars ) ? (array) $GLOBALS['wp']->public_query_vars : array();
		$qvars = array_merge( $qvars, array( 'p', 'page_id', 'paged', 'page', 'cat', 'tag', 'author', 'lang', 'preview' ) );
		$rules = WPNL_Rules::instance();
		$out   = array();
		foreach ( (array) ( $log['uncovered'] ?? array() ) as $rule => $entry ) {
			$days = array_filter(
				(array) ( $entry['d'] ?? array() ),
				static function ( $d ) use ( $min ) {
					return $d >= $min;
				},
				ARRAY_FILTER_USE_KEY
			);
			if ( ! $days || empty( $entry['s'] ) ) {
				continue;
			}
			if ( 'param' === ( $entry['t'] ?? '' ) && in_array( substr( (string) $rule, 1 ), $qvars, true ) ) {
				continue;
			}
			// Covered in the meantime (a rule was added later).
			if ( $rules->matches( $entry['s'] ) ) {
				continue;
			}
			$out[] = array(
				'rule'   => (string) $rule,
				'type'   => (string) ( $entry['t'] ?? '' ),
				'count'  => (int) array_sum( $days ),
				'last'   => (string) max( array_keys( $days ) ),
				'sample' => (string) $entry['s'],
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $b['count'] <=> $a['count'];
			}
		);
		return array_slice( $out, 0, $limit );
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
