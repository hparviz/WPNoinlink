<?php
/**
 * Groups a list of URLs (Search Console export, site scan) into rule suggestions.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Analyzer {

	/**
	 * Path patterns that are almost always "functional" URLs.
	 *
	 * @return array regex => rule
	 */
	private static function path_patterns() {
		return array(
			'~/feed/?$~i'            => '*/feed/',
			'~/comment-page-\d+~i'   => '*/comment-page-*',
			'~/amp/?$~i'             => '*/amp/',
			'~/embed/?$~i'           => '*/embed/',
			'~/trackback/?$~i'       => '*/trackback/',
			'~/attachment/~i'        => '*/attachment/*',
			'~^/wp-json/~i'          => '/wp-json/*',
			'~^/wp-login\.php~i'     => '/wp-login.php*',
			'~^/wp-admin/~i'         => '/wp-admin*',
			'~^/xmlrpc\.php~i'       => '/xmlrpc.php*',
		);
	}

	/**
	 * Extract URLs from pasted text or a CSV file.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function extract_urls( $text ) {
		$urls = array();
		// Line by line, parsed as CSV: Search Console URLs may themselves contain commas
		// (e.g. ?filter_color=red,blue), which are then quoted.
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$found = false;
			foreach ( str_getcsv( $line, ',', '"', '' ) as $field ) {
				$field = trim( $field, " \t\"'" );
				if ( preg_match( '~^https?://\S+$~i', $field ) ) {
					$urls[] = $field;
					$found  = true;
				} elseif ( '' !== $field && '/' === $field[0] && false === strpos( $field, ' ' ) ) {
					$urls[] = home_url( $field );
					$found  = true;
				}
			}
			// Free text: pick any URL in the line.
			if ( ! $found && preg_match_all( '~https?://[^\s"<>\'`]+~i', $line, $m ) ) {
				$urls = array_merge( $urls, $m[0] );
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Can a suggested rule be added as it is (one line, no spaces or control characters,
	 * not a comment)?
	 *
	 * @param string $rule Rule.
	 * @return bool
	 */
	public static function valid_rule( $rule ) {
		$rule = (string) $rule;
		return '' !== $rule && strlen( $rule ) <= 200 && '#' !== $rule[0] && ! preg_match( '/[\s\x00-\x1F\x7F]/u', $rule );
	}

	/**
	 * Append rules to the custom rules and save.
	 *
	 * @param string[] $new    Rules.
	 * @param string   $source Source for the settings history.
	 * @return int Number of rules added.
	 */
	public static function add_rules( array $new, $source ) {
		$s   = WPNL_Settings::get();
		$add = array_diff( array_filter( $new, array( __CLASS__, 'valid_rule' ) ), WPNL_Settings::lines( $s['custom_rules'] ) );
		if ( $add ) {
			$s['custom_rules'] = rtrim( $s['custom_rules'] ) . "\n\n# " . __( 'Added from the analyzer', 'wpnoinlink' ) . ' ' . gmdate( 'Y-m-d' ) . "\n" . implode( "\n", $add );

			WPNL_History::$source = $source;
			update_option( WPNL_OPTION, $s );
			WPNL_History::$source = 'settings';
			WPNL_Settings::flush();
			WPNL_Rules::reset();
		}
		return count( $add );
	}

	/**
	 * Build suggestions.
	 *
	 * @param string[] $urls            URLs.
	 * @param bool     $only_suspicious Ignore plain URLs without query/functional path (site scan).
	 * @return array{total:int,covered:int,items:array}
	 */
	public static function suggest( array $urls, $only_suspicious = false ) {
		$rules   = WPNL_Rules::instance();
		$groups  = array();
		$total   = 0;
		$covered = 0;

		foreach ( array_slice( $urls, 0, 50000 ) as $url ) {
			if ( ! WPNL_Rules::is_internal( $url ) || WPNL_Rules::is_file( $url ) ) {
				continue;
			}
			$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
			$path  = WPNL_Rules::relative_path( $url );
			$found = false;
			$is_cv = $rules->matches( $url );

			$add = static function ( $rule, $type ) use ( &$groups, $url, $is_cv ) {
				// A rule is one line without spaces: a parameter name with an encoded line
				// break, space or control character must not turn into extra rules.
				if ( ! WPNL_Analyzer::valid_rule( $rule ) ) {
					return;
				}
				if ( ! isset( $groups[ $rule ] ) ) {
					$groups[ $rule ] = array(
						'rule'    => $rule,
						'type'    => $type,
						'count'   => 0,
						'covered' => 0,
						'sample'  => $url,
					);
				}
				++$groups[ $rule ]['count'];
				if ( $is_cv ) {
					++$groups[ $rule ]['covered'];
				}
			};

			if ( '' !== $query ) {
				$prefixes = array();
				foreach ( explode( '&', $query ) as $pair ) {
					$name = urldecode( explode( '=', $pair, 2 )[0] );
					if ( '' === $name ) {
						continue;
					}
					$add( '?' . $name, 'param' );
					if ( preg_match( '~^([a-z]+[_-])~i', $name, $pm ) ) {
						$prefixes[ $pm[1] ] = true;
					}
					$found = true;
				}
				foreach ( array_keys( $prefixes ) as $prefix ) {
					$add( '?' . $prefix . '*', 'group' );
				}
			}

			foreach ( self::path_patterns() as $re => $rule ) {
				if ( preg_match( $re, $path ) ) {
					$add( $rule, 'path' );
					$found = true;
				}
			}

			if ( ! $found && ! $only_suspicious && preg_match( '~^/([^/]+)/~', $path, $seg ) ) {
				$add( '/' . $seg[1] . '/*', 'section' );
				$found = true;
			}

			if ( $found || ! $only_suspicious ) {
				++$total;
				if ( $is_cv ) {
					++$covered;
				}
			}
		}

		// A prefix group is only useful when it covers more than one distinct parameter.
		foreach ( $groups as $rule => $g ) {
			if ( 'group' === $g['type'] ) {
				$prefix   = substr( $rule, 1, -1 );
				$distinct = 0;
				foreach ( $groups as $r2 => $g2 ) {
					if ( 'param' === $g2['type'] && 0 === stripos( substr( $r2, 1 ), $prefix ) ) {
						++$distinct;
					}
				}
				if ( $distinct < 2 ) {
					unset( $groups[ $rule ] );
				}
			}
		}

		uasort(
			$groups,
			static function ( $a, $b ) {
				// Not-yet-covered rules first, then by number of URLs.
				$a_done = $a['covered'] >= $a['count'];
				$b_done = $b['covered'] >= $b['count'];
				return array( $a_done, $b['count'] ) <=> array( $b_done, $a['count'] );
			}
		);

		return array(
			'total'   => $total,
			'covered' => $covered,
			'items'   => array_slice( array_values( $groups ), 0, 80 ),
		);
	}

	/**
	 * Pages used by the site scanner.
	 *
	 * @return string[]
	 */
	public static function scan_targets() {
		$urls = array( home_url( '/' ) );

		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$urls[] = wc_get_page_permalink( 'shop' );
			$terms  = get_terms(
				array(
					'taxonomy'   => 'product_cat',
					'number'     => 4,
					'orderby'    => 'count',
					'order'      => 'DESC',
					'hide_empty' => true,
				)
			);
			if ( is_array( $terms ) ) {
				foreach ( $terms as $t ) {
					$link = get_term_link( $t );
					if ( is_string( $link ) ) {
						$urls[] = $link;
					}
				}
			}
			foreach ( get_posts( array( 'post_type' => 'product', 'numberposts' => 3, 'fields' => 'ids' ) ) as $id ) {
				$urls[] = get_permalink( $id );
			}
		}

		foreach ( get_posts( array( 'numberposts' => 3, 'fields' => 'ids' ) ) as $id ) {
			$urls[] = get_permalink( $id );
		}
		foreach ( get_categories( array( 'number' => 2, 'orderby' => 'count', 'order' => 'DESC' ) ) as $cat ) {
			$urls[] = get_category_link( $cat );
		}

		$urls = array_values( array_unique( array_filter( array_map( 'strval', $urls ) ) ) );
		return array_slice( (array) apply_filters( 'wpnl_scan_targets', $urls ), 0, 20 );
	}

	/**
	 * Fetch a page of this site and return its remaining (unconverted) internal links.
	 *
	 * @param string $url     URL.
	 * @param int    $timeout Seconds to wait for the page.
	 * @return string[]|WP_Error
	 */
	public static function scan_page( $url, $timeout = 20 ) {
		$res = self::scan_page_full( $url, $timeout );
		return is_wp_error( $res ) ? $res : $res['links'];
	}

	/**
	 * Fetch a page of this site: its remaining internal links and the addresses the rules
	 * hide that still appear outside links (see leaks()).
	 *
	 * @param string $url     URL.
	 * @param int    $timeout Seconds to wait for the page.
	 * @return array|WP_Error Array with links (string[]) and leaks (address => where).
	 */
	public static function scan_page_full( $url, $timeout = 20 ) {
		if ( ! WPNL_Rules::is_internal( $url ) ) {
			return new WP_Error( 'wpnl_external', 'External URL' );
		}
		$res = wp_remote_get(
			$url,
			array(
				'timeout'     => (int) $timeout,
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$html = (string) wp_remote_retrieve_body( $res );
		return array(
			'links' => self::links( $html, $url ),
			'leaks' => self::leaks( $html, $url ),
		);
	}

	/**
	 * Internal links of a page that are still plain <a href>.
	 *
	 * @param string $html HTML of the page.
	 * @param string $url  Address of the page.
	 * @return string[]
	 */
	public static function links( $html, $url ) {
		$links = array();
		if ( preg_match_all( '~<a(\s[^>]*)>~is', $html, $m ) ) {
			foreach ( $m[1] as $attr_str ) {
				$attrs = WPNL_Converter::parse_attrs( $attr_str );
				// Skip links without href and the admin bar (only present for logged-in users).
				if ( ! isset( $attrs['href'] ) || preg_match( '~\bab-item\b~', (string) ( $attrs['class'] ?? '' ) ) ) {
					continue;
				}
				$href = self::absolute( $attrs['href'], $url );
				if ( null !== $href && WPNL_Rules::is_internal( $href ) && ! preg_match( '~^/wp-admin/~', WPNL_Rules::relative_path( $href ) ) ) {
					$links[] = $href;
				}
			}
		}
		return array_values( array_unique( $links ) );
	}

	/**
	 * Addresses that the rules hide but that still appear in the page outside <a href>:
	 * in other HTML attributes (option values, data-* attributes, <link rel>, iframes) and in
	 * structured data (JSON-LD). WPNoinlink only changes links, and Google can find
	 * addresses in these places too. Plain scripts are left out: a URL in a script variable
	 * is not a link, and every WooCommerce page has some (cart_url, checkout_url).
	 *
	 * @param string $html HTML of the page.
	 * @param string $url  Address of the page.
	 * @return array Address => where it was found, e.g. option[value], JSON-LD.
	 */
	public static function leaks( $html, $url ) {
		$rules = WPNL_Rules::instance();
		$found = array();
		$add   = static function ( $raw, $where ) use ( &$found, $rules, $url ) {
			$href = self::absolute( $raw, $url );
			// Templates such as ?s={search_term_string} are not addresses.
			if ( null === $href || isset( $found[ $href ] ) || preg_match( '~[{}]|%7B|%%~i', $href ) ) {
				return;
			}
			if ( WPNL_Rules::is_internal( $href ) && $rules->matches( $href ) ) {
				$found[ $href ] = $where;
			}
		};
		$urls_in = static function ( $text ) {
			preg_match_all( '~https?://[^\s"\'<>\\\\]+~i', str_replace( '\/', '/', $text ), $m );
			return array_map(
				static function ( $u ) {
					return rtrim( $u, '),.;' );
				},
				$m[0]
			);
		};

		$html = preg_replace( '~<!--.*?-->~s', '', (string) $html );
		if ( preg_match_all( '~<script\b([^>]*)>(.*?)</script\s*>~is', $html, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $script ) {
				if ( preg_match( '~application/ld\+json~i', $script[1] ) ) {
					foreach ( $urls_in( html_entity_decode( $script[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) as $u ) {
						$add( $u, 'JSON-LD' );
					}
				}
			}
		}
		$html = preg_replace( '~<(script|style)\b.*?</\1\s*>~is', '', $html );
		if ( ! preg_match_all( '~<([a-z][a-z0-9-]*)(\s[^>]*)?>~i', $html, $m, PREG_SET_ORDER ) ) {
			return $found;
		}
		$skip = array( 'src', 'srcset', 'class', 'id', 'style', 'alt', 'title', 'name', 'type', 'width', 'height' );
		foreach ( $m as $tag ) {
			$name = strtolower( $tag[1] );
			if ( 'a' === $name || empty( $tag[2] ) ) {
				continue; // Links are handled by the plugin itself.
			}
			$attrs = WPNL_Converter::parse_attrs( $tag[2] );
			if ( 'form' === $name && 'get' !== strtolower( (string) ( $attrs['method'] ?? 'get' ) ) ) {
				continue; // Google does not send POST forms.
			}
			foreach ( $attrs as $attr => $value ) {
				$attr = strtolower( $attr );
				if ( 0 === strpos( $attr, 'data-wpnl' ) || 0 === strpos( $attr, 'on' ) || ( in_array( $attr, $skip, true ) && ! ( 'iframe' === $name && 'src' === $attr ) ) ) {
					continue;
				}
				$value = trim( html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				$where = $name . '[' . $attr . ']';
				if ( 'link' === $name && isset( $attrs['rel'] ) ) {
					$where = 'link[rel=' . strtolower( (string) $attrs['rel'] ) . ']';
				}
				if ( '' !== $value && ( '{' === $value[0] || '[' === $value[0] ) ) {
					foreach ( $urls_in( $value ) as $u ) {
						$add( $u, $where );
					}
				} elseif ( preg_match( '~^(https?:)?//|^[/?]~i', $value ) ) {
					$add( $value, $where );
				}
			}
		}
		return $found;
	}

	/**
	 * Make an address from a page absolute; null for anchors, mailto: and the like.
	 *
	 * @param string $href Address as written in the page.
	 * @param string $url  Address of the page.
	 * @return string|null Without #fragment.
	 */
	private static function absolute( $href, $url ) {
		$href = trim( html_entity_decode( (string) $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $href || '#' === $href[0] || preg_match( '~^(mailto|tel|javascript|data|sms):~i', $href ) ) {
			return null;
		}
		$base = preg_replace( '~^(https?://[^/]+).*$~i', '$1', home_url( '/' ) );
		if ( 0 === strpos( $href, '//' ) ) {
			$href = ( is_ssl() ? 'https:' : 'http:' ) . $href;
		} elseif ( '/' === $href[0] ) {
			$href = $base . $href;
		} elseif ( '?' === $href[0] ) {
			$href = strtok( $url, '?' ) . $href;
		}
		return strtok( $href, '#' );
	}
}
