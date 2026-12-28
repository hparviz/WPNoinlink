<?php
/**
 * robots.txt check: finds URLs that the plugin marks noindex but robots.txt blocks.
 * Google cannot crawl a blocked URL, so it never sees the noindex and an already
 * indexed URL stays "Indexed, though blocked by robots.txt".
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Robots {

	/** Google reads this many bytes of robots.txt and ignores the rest. */
	const LIMIT = 512000;

	/**
	 * robots.txt as Google gets it (cached 12 hours).
	 *
	 * @param bool $refresh Ignore the cache.
	 * @return string|null Null when it could not be read.
	 */
	public static function content( $refresh = false ) {
		$cached = $refresh ? false : get_transient( 'wpnl_robots_txt' );
		if ( is_array( $cached ) ) {
			return $cached['body'];
		}
		$body = null;
		$res  = wp_remote_get(
			home_url( '/robots.txt' ),
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
			)
		);
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$body = (string) wp_remote_retrieve_body( $res );
		}
		set_transient( 'wpnl_robots_txt', array( 'body' => $body ), 12 * HOUR_IN_SECONDS );
		return $body;
	}

	/**
	 * The part of robots.txt that Google reads.
	 *
	 * @param string $txt robots.txt.
	 * @return string
	 */
	public static function seen( $txt ) {
		$txt = (string) preg_replace( '~^\xEF\xBB\xBF~', '', (string) $txt );
		return strlen( $txt ) > self::LIMIT ? substr( $txt, 0, self::LIMIT ) : $txt;
	}

	/**
	 * Allow / Disallow lines that apply to Googlebot.
	 *
	 * @param string $txt robots.txt.
	 * @return array List of [type allow|disallow, path pattern].
	 */
	public static function parse( $txt ) {
		$groups  = array();
		$agents  = array();
		$in_rule = false;
		foreach ( preg_split( '~\r\n|\r|\n~', self::seen( $txt ) ) as $line ) {
			$line = trim( preg_replace( '~#.*$~', '', $line ) );
			if ( ! preg_match( '~^([a-z-]+)\s*:\s*(.*)$~i', $line, $m ) ) {
				continue;
			}
			$key = strtolower( $m[1] );
			$val = trim( $m[2] );
			if ( 'user-agent' === $key ) {
				if ( $in_rule ) {
					$agents  = array();
					$in_rule = false;
				}
				$agents[] = strtolower( $val );
				continue;
			}
			if ( 'allow' === $key || 'disallow' === $key ) {
				$in_rule = true;
				if ( '' === $val ) {
					continue; // "Disallow:" with nothing allows everything.
				}
				foreach ( $agents as $agent ) {
					$groups[ $agent ][] = array( $key, $val );
				}
			}
		}
		// Google obeys the most specific group: "googlebot" over "*".
		foreach ( array( 'googlebot', '*' ) as $agent ) {
			if ( isset( $groups[ $agent ] ) ) {
				return $groups[ $agent ];
			}
		}
		return array();
	}

	/**
	 * Is a path (with query) blocked? Google rules: the longest match wins, Allow wins ties.
	 *
	 * @param array  $rules Result of parse().
	 * @param string $path  Path with query, e.g. /shop/?orderby=price.
	 * @return string|null The Disallow pattern that blocks it.
	 */
	public static function blocked_by( array $rules, $path ) {
		$best = null;
		$len  = -1;
		foreach ( $rules as $rule ) {
			list( $type, $pattern ) = $rule;
			$re = '~^' . str_replace( array( '\*', '\$' ), array( '.*', '$' ), preg_quote( $pattern, '~' ) ) . '~';
			if ( preg_match( $re, $path ) ) {
				$l = strlen( $pattern );
				if ( $l > $len || ( $l === $len && 'allow' === $type ) ) {
					$len  = $l;
					$best = $rule;
				}
			}
		}
		return ( $best && 'disallow' === $best[0] ) ? $best[1] : null;
	}

	/**
	 * A sample path for a rule, or null when no sensible sample exists (regex rules).
	 *
	 * @param string $rule Rule.
	 * @return string|null
	 */
	public static function sample( $rule ) {
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( 0 === stripos( $rule, 'regex:' ) ) {
			return null;
		}
		if ( '?' === $rule[0] ) {
			$q = substr( $rule, 1 );
			$q = false === strpos( $q, '=' ) ? $q . '=1' : $q;
			return $home . '/shop/?' . str_replace( '*', 'x', $q );
		}
		$path = rtrim( $rule, '*' );
		$path = str_replace( '*', 'x', $path );
		return $home . ( '/' === ( $path[0] ?? '' ) ? '' : '/' ) . $path;
	}

	/**
	 * Active rules whose URLs robots.txt blocks.
	 *
	 * @param string|null $txt Text to check (null = robots.txt of the site).
	 * @return array|null List of [rule, sample, disallow]; null when robots.txt was not readable.
	 */
	public static function conflicts( $txt = null ) {
		$txt = null === $txt ? self::content() : $txt;
		if ( null === $txt ) {
			return null;
		}
		$rules = self::parse( $txt );
		$out   = array();
		/**
		 * Disallow patterns that are fine to keep. WordPress and WooCommerce add these themselves;
		 * action URLs (add to cart, wishlist) only redirect, so they need no noindex.
		 *
		 * @param string[] $ignore Substrings of Disallow patterns.
		 */
		$ignore = (array) apply_filters( 'wpnl_robots_ignore', array( 'add-to-cart', 'add_to_wishlist', '/wp-admin', '/wp-content/' ) );
		$active = WPNL_Rules::instance()->raw_include_rules();
		if ( WPNL_Settings::value( 'other_params' ) ) {
			$active[] = WPNL_Rules::OTHER_PARAMS;
		}
		if ( WPNL_Settings::value( 'paged_noindex' ) ) {
			$active[] = '*/page/*';
		}
		foreach ( $active as $rule ) {
			$sample = self::sample( $rule );
			if ( null === $sample ) {
				continue;
			}
			$by = self::blocked_by( $rules, $sample );
			if ( null !== $by && ! self::ignored( $by, $ignore ) ) {
				$out[] = array(
					'rule'     => $rule,
					'sample'   => $sample,
					'disallow' => $by,
				);
			}
		}
		return $out;
	}

	/**
	 * Is a Disallow pattern on the ignore list?
	 *
	 * @param string   $pattern Disallow pattern.
	 * @param string[] $ignore  Substrings.
	 * @return bool
	 */
	private static function ignored( $pattern, array $ignore ) {
		foreach ( $ignore as $needle ) {
			if ( '' !== $needle && false !== stripos( $pattern, $needle ) ) {
				return true;
			}
		}
		return false;
	}
}
