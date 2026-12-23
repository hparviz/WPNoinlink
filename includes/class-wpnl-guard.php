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
	 * Important URLs the rules would hide.
	 *
	 * @param array|null $fields Unsaved settings to test (null = saved settings).
	 * @return array List of [url, label, rule].
	 */
	public static function risky( $fields = null ) {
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
		$out   = array();
		foreach ( $urls as $url => $label ) {
			$rule = $rules->matched_rule( $url );
			if ( null !== $rule ) {
				$out[] = array(
					'url'   => $url,
					'label' => $label,
					'rule'  => $rule,
				);
			}
		}
		if ( null !== $fields ) {
			WPNL_Settings::flush();
		}
		WPNL_Rules::reset();
		return $out;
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
			$parts[] = $r['label'] . ' (' . $r['rule'] . ')';
		}
		/* translators: %s: list of pages and the rules that hide them */
		$msg = sprintf( __( 'Warning: these rules also hide important pages: %s. Check your custom rules or add an exception.', 'wpnoinlink' ), implode( '; ', $parts ) );
		if ( count( $risky ) > 5 ) {
			/* translators: %d: number of other pages */
			$msg .= ' ' . sprintf( __( '(and %d more)', 'wpnoinlink' ), count( $risky ) - 5 );
		}
		return $msg;
	}
}
