<?php
/**
 * Safety check: warns when the rules would hide or noindex important pages
 * (home page, shop, categories, products, posts, pages).
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Guard {

	/** @var array|null */
	private static $urls = null;

	/**
	 * Important URLs of the site, label => URL. Cached for one hour.
	 *
	 * @return array
	 */
	public static function important_urls() {
		if ( null !== self::$urls ) {
			return self::$urls;
		}
		$cached = get_transient( 'wpnl_guard_urls' );
		if ( is_array( $cached ) ) {
			self::$urls = $cached;
			return $cached;
		}

		$urls = array( home_url( '/' ) => __( 'Home page', 'wpnoinlink' ) );
		$skip = array();

		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$urls[ wc_get_page_permalink( 'shop' ) ] = __( 'Shop', 'wpnoinlink' );
			// Cart, checkout and account pages are meant to be hidden.
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
				$skip[] = (int) wc_get_page_id( $page );
			}
			$urls += self::term_links( 'product_cat', __( 'Product category', 'wpnoinlink' ) );
			$urls += self::post_links( 'product', 5, __( 'Product', 'wpnoinlink' ) );
		}
		$urls += self::term_links( 'category', __( 'Category', 'wpnoinlink' ) );
		$urls += self::post_links( 'post', 5, __( 'Post', 'wpnoinlink' ) );
		$urls += self::post_links( 'page', 10, __( 'Page', 'wpnoinlink' ), $skip );

		unset( $urls[''] );
		self::$urls = (array) apply_filters( 'wpnl_important_urls', $urls );
		set_transient( 'wpnl_guard_urls', self::$urls, HOUR_IN_SECONDS );
		return self::$urls;
	}

	/**
	 * Links of the biggest terms of a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $label    Label.
	 * @return array
	 */
	private static function term_links( $taxonomy, $label ) {
		$out   = array();
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'number'     => 10,
				'orderby'    => 'count',
				'order'      => 'DESC',
				'hide_empty' => true,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$link = get_term_link( $term );
			if ( is_string( $link ) ) {
				$out[ $link ] = $label . ': ' . $term->name;
			}
		}
		return $out;
	}

	/**
	 * Links of recent posts of a type.
	 *
	 * @param string $type  Post type.
	 * @param int    $count Number.
	 * @param string $label Label.
	 * @param int[]  $skip  IDs to skip.
	 * @return array
	 */
	private static function post_links( $type, $count, $label, array $skip = array() ) {
		$out = array();
		$ids = get_posts(
			array(
				'post_type'   => $type,
				'numberposts' => $count + count( $skip ),
				'fields'      => 'ids',
				'post_status' => 'publish',
			)
		);
		foreach ( $ids as $id ) {
			if ( in_array( (int) $id, $skip, true ) || count( $out ) >= $count ) {
				continue;
			}
			$link = get_permalink( $id );
			if ( $link ) {
				$out[ $link ] = $label . ': ' . get_the_title( $id );
			}
		}
		return $out;
	}

	/**
	 * Important URLs the rules would hide, without the sections that the SEO plugin keeps out of Google.
	 *
	 * @param array|null $fields Unsaved settings to test (null = saved settings).
	 * @return array List of [url, label, rule, source].
	 */
	public static function risky( $fields = null ) {
		return self::check( $fields )['risky'];
	}

	/**
	 * Important URLs the rules would hide: by accident, or because the SEO plugin has them on noindex.
	 *
	 * @param array|null $fields Unsaved settings to test (null = saved settings).
	 * @return array risky: list of [url, label, rule, source]. seo: name of the SEO plugin => names of its sections.
	 */
	public static function check( $fields = null ) {
		$urls = self::important_urls();
		if ( null !== $fields ) {
			// Pages with clicks from Google count only when the new rules hide them, not when they are hidden already.
			WPNL_Rules::reset();
			$known = array_map( array( 'WPNL_Cleanup', 'key' ), array_keys( $urls ) );
			foreach ( WPNL_Clicks::visible() as $url => $label ) {
				if ( ! in_array( WPNL_Cleanup::key( $url ), $known, true ) ) {
					$urls[ $url ] = $label;
				}
			}
			WPNL_Settings::override( $fields );
		}
		WPNL_Rules::reset();
		$rules = WPNL_Rules::instance();
		$out   = array(
			'risky' => array(),
			'seo'   => array(),
		);
		foreach ( $urls as $url => $label ) {
			$rule = $rules->matched_rule( $url );
			if ( null === $rule ) {
				continue;
			}
			$seo = WPNL_SEO::noindexed( $url );
			if ( $seo ) {
				$out['seo'][ $seo['name'] ][ $seo['label'] ] = $seo['label'];
				continue;
			}
			$out['risky'][] = array(
				'url'    => $url,
				'label'  => $label,
				'rule'   => $rule,
				'source' => implode( ', ', WPNL_Rules::sources( $rule ) ),
			);
		}
		if ( null !== $fields ) {
			WPNL_Settings::flush();
		}
		WPNL_Rules::reset();
		return $out;
	}

	/**
	 * Products of a page whose only links there are hidden by "Hide all other parameters too":
	 * Google then finds no way from this page to the product.
	 *
	 * Uses the current rules (also the unsaved ones during a preview).
	 *
	 * @param string   $html   HTML of the page, with normal links.
	 * @param string[] $hidden Addresses that are hidden on it.
	 * @return array List of [url, label, rule, params].
	 */
	public static function hidden_products( $html, array $hidden ) {
		if ( ! $hidden || ! WPNL_Settings::value( 'other_params' ) || ! post_type_exists( 'product' ) ) {
			return array();
		}
		$rules = WPNL_Rules::instance();
		$home  = (string) preg_replace( '~^(https?://[^/]+).*$~i', '$1', home_url( '/' ) );
		$page  = static function ( $href ) use ( $home ) {
			$url = (string) strtok( $href, '?#' );
			if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
				$url = $home . $url;
			}
			return WPNL_Rules::is_internal( $url ) ? $url : '';
		};
		$key   = static function ( $url ) {
			return strtolower( rtrim( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), '/' ) );
		};

		// Products behind the hidden links.
		$found = array();
		foreach ( $hidden as $href ) {
			$url = $page( $href );
			// Buttons (add to cart, wishlist, compare, reply) are no way to the product.
			if ( '' === $url || isset( $found[ $key( $url ) ] ) || WPNL_Rules::OTHER_PARAMS !== $rules->matched_rule( $href ) || preg_match( '~[?&][^=&#]*(add[-_]to|remove|wishlist|compare|quick|reply|nonce)~i', $href ) ) {
				continue;
			}
			$found[ $key( $url ) ] = array( $url, $href );
			if ( count( $found ) >= 30 ) {
				break;
			}
		}
		if ( ! $found ) {
			return array();
		}

		// A normal link to the same product is enough.
		$hidden = array_flip( $hidden );
		preg_match_all( '~<a\s[^>]*\bhref\s*=\s*(["\'])(.*?)\1~is', $html, $m );
		foreach ( $m[2] as $href ) {
			$href = html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( ! isset( $hidden[ $href ] ) ) {
				unset( $found[ $key( $page( $href ) ) ] );
			}
		}

		$out = array();
		foreach ( $found as $f ) {
			$id = url_to_postid( $f[0] );
			if ( $id && 'product' === get_post_type( $id ) ) {
				$params = $rules->unknown_params( $f[1] );
				$out[]  = array(
					'url'    => $f[1],
					'label'  => __( 'Product', 'wpnoinlink' ) . ': ' . html_entity_decode( get_the_title( $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'rule'   => '?' . implode( ' ?', $params ),
					'params' => $params,
				);
			}
		}
		return $out;
	}

	/**
	 * Notice about hidden_products() of the home page.
	 *
	 * @param array $products Result of hidden_products().
	 * @return string Empty when there are none.
	 */
	public static function products_message( array $products ) {
		if ( ! $products ) {
			return '';
		}
		$names = array_slice( array_column( $products, 'label' ), 0, 3 );
		return sprintf(
			/* translators: 1: number of products, 2: names of up to three products, 3: URL parameters */
			_n( 'Careful: “Hide all other parameters too” hides the only link to %1$d product on the home page: %2$s. To keep it visible for Google, add this to the allowed parameters: %3$s', 'Careful: “Hide all other parameters too” hides the only links to %1$d products on the home page, for example %2$s. To keep them visible for Google, add this to the allowed parameters: %3$s', count( $products ), 'wpnoinlink' ),
			count( $products ),
			implode( '; ', $names ),
			implode( ' ', array_unique( array_merge( ...array_column( $products, 'params' ) ) ) )
		);
	}

	/**
	 * One-line summary for notices.
	 *
	 * @param array $risky Result of risky().
	 * @return string
	 */
	public static function message( array $risky ) {
		$parts = array();
		foreach ( array_slice( $risky, 0, 5 ) as $r ) {
			// Isolated: a rule keeps its direction in right-to-left text.
			$parts[] = $r['label'] . " (\u{2068}" . $r['rule'] . "\u{2069})";
		}
		/* translators: %s: list of pages and the rules that hide them */
		$msg = sprintf( __( 'Warning: these rules also hide important pages: %s. Check your custom rules or add an exception.', 'wpnoinlink' ), implode( '; ', $parts ) );
		if ( count( $risky ) > 5 ) {
			/* translators: %d: number of other pages */
			$msg .= ' ' . sprintf( __( '(and %d more)', 'wpnoinlink' ), count( $risky ) - 5 );
		}
		$from = array_unique( array_filter( array_column( $risky, 'source' ) ) );
		if ( $from ) {
			/* translators: %s: names of boxes and presets on the settings page */
			$msg .= ' ' . sprintf( __( 'These rules are in: %s', 'wpnoinlink' ), implode( '; ', $from ) );
		}
		return $msg;
	}

	/**
	 * Calm note about sections that are hidden because the SEO plugin has them on noindex.
	 *
	 * @param array $seo Item "seo" of check().
	 * @return string Empty when there are none.
	 */
	public static function seo_message( array $seo ) {
		$out = array();
		foreach ( $seo as $name => $sections ) {
			/* translators: 1: SEO plugin, 2: names of sections, for example Categories */
			$out[] = sprintf( __( 'In %1$s these sections are set to noindex, so links to them are hidden too: %2$s. If that is on purpose, there is nothing to do.', 'wpnoinlink' ), $name, implode( ', ', $sections ) );
		}
		return implode( ' ', $out );
	}
}
