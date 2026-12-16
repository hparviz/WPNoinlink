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
			if ( ! WPNL_Rules::is_internal( $url ) ) {
				continue;
			}
			$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
			$path  = WPNL_Rules::relative_path( $url );
			$found = false;
			$is_cv = $rules->matches( $url );

			$add = static function ( $rule, $type ) use ( &$groups, $url, $is_cv ) {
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
		$html  = (string) wp_remote_retrieve_body( $res );
		$links = array();
		$base  = preg_replace( '~^(https?://[^/]+).*$~i', '$1', home_url( '/' ) );
		if ( preg_match_all( '~<a(\s[^>]*)>~is', $html, $m ) ) {
			foreach ( $m[1] as $attr_str ) {
				$attrs = WPNL_Converter::parse_attrs( $attr_str );
				// Skip links without href and the admin bar (only present for logged-in users).
				if ( ! isset( $attrs['href'] ) || preg_match( '~\bab-item\b~', (string) ( $attrs['class'] ?? '' ) ) ) {
					continue;
				}
				$href = trim( html_entity_decode( $attrs['href'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
				if ( '' === $href || '#' === $href[0] || preg_match( '~^(mailto|tel|javascript|data|sms):~i', $href ) ) {
					continue;
				}
				if ( 0 === strpos( $href, '//' ) ) {
					$href = ( is_ssl() ? 'https:' : 'http:' ) . $href;
				} elseif ( '/' === $href[0] ) {
					$href = $base . $href;
				} elseif ( '?' === $href[0] ) {
					$href = strtok( $url, '?' ) . $href;
				}
				if ( WPNL_Rules::is_internal( $href ) && ! preg_match( '~^/wp-admin/~', WPNL_Rules::relative_path( $href ) ) ) {
					$links[] = strtok( $href, '#' );
				}
			}
		}
		return array_values( array_unique( $links ) );
	}
}
