<?php
/**
 * Reads noindex settings of Yoast SEO and Rank Math and turns them into rules,
 * so links to sections the SEO plugin already marks as noindex are hidden too.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_SEO {

	/** @var string[]|null */
	private static $cache = null;

	/**
	 * Rules derived from the active SEO plugin.
	 *
	 * @return string[]
	 */
	public static function rules() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		if ( ! did_action( 'init' ) ) {
			return array(); // Taxonomies/post types are not registered yet; do not cache.
		}

		$rules = array();

		// Yoast SEO.
		if ( defined( 'WPSEO_VERSION' ) ) {
			$t = (array) get_option( 'wpseo_titles', array() );
			foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
				if ( ! empty( $t[ 'noindex-tax-' . $tax->name ] ) ) {
					$rules = array_merge( $rules, self::tax_rules( $tax ) );
				}
			}
			foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
				if ( ! empty( $t[ 'noindex-' . $pt->name ] ) ) {
					$rules = array_merge( $rules, self::post_type_rules( $pt ) );
				}
			}
			if ( ! empty( $t['noindex-author-wpseo'] ) || ! empty( $t['disable-author'] ) ) {
				$rules = array_merge( $rules, self::author_rules() );
			}
		}

		// Rank Math.
		if ( class_exists( 'RankMath' ) ) {
			$t = (array) get_option( 'rank-math-options-titles', array() );
			foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
				if ( self::rm_noindex( $t, 'tax_' . $tax->name ) ) {
					$rules = array_merge( $rules, self::tax_rules( $tax ) );
				}
			}
			foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
				if ( self::rm_noindex( $t, 'pt_' . $pt->name ) ) {
					$rules = array_merge( $rules, self::post_type_rules( $pt ) );
				}
			}
			if ( ( isset( $t['disable_author_archives'] ) && 'on' === $t['disable_author_archives'] ) || self::rm_noindex( $t, 'author' ) ) {
				$rules = array_merge( $rules, self::author_rules() );
			}
		}

		self::$cache = array_values( array_unique( apply_filters( 'wpnl_seo_rules', $rules ) ) );
		return self::$cache;
	}

	/**
	 * Rank Math: custom robots enabled and containing noindex.
	 *
	 * @param array  $t      Options.
	 * @param string $prefix Prefix, e.g. tax_product_tag.
	 * @return bool
	 */
	private static function rm_noindex( $t, $prefix ) {
		return isset( $t[ $prefix . '_custom_robots' ] ) && 'on' === $t[ $prefix . '_custom_robots' ]
			&& in_array( 'noindex', (array) ( $t[ $prefix . '_robots' ] ?? array() ), true );
	}

	/**
	 * Rules for a taxonomy archive.
	 *
	 * @param WP_Taxonomy $tax Taxonomy.
	 * @return string[]
	 */
	private static function tax_rules( $tax ) {
		$rules = array();
		if ( is_array( $tax->rewrite ) && ! empty( $tax->rewrite['slug'] ) ) {
			$rules[] = '/' . trim( rawurldecode( $tax->rewrite['slug'] ), '/' ) . '/*';
		}
		if ( ! empty( $tax->query_var ) && is_string( $tax->query_var ) ) {
			$rules[] = '?' . $tax->query_var;
		}
		return $rules;
	}

	/**
	 * Rules for a post type (never for post/page, whose URLs have no prefix).
	 *
	 * @param WP_Post_Type $pt Post type.
	 * @return string[]
	 */
	private static function post_type_rules( $pt ) {
		if ( in_array( $pt->name, array( 'post', 'page' ), true ) ) {
			return array();
		}
		$rules = array();
		if ( is_array( $pt->rewrite ) && ! empty( $pt->rewrite['slug'] ) ) {
			$rules[] = '/' . trim( rawurldecode( $pt->rewrite['slug'] ), '/' ) . '/*';
		}
		if ( 'attachment' === $pt->name ) {
			$rules[] = '?attachment_id';
			$rules[] = '*/attachment/*';
		}
		return $rules;
	}

	/**
	 * Rules for author archives.
	 *
	 * @return string[]
	 */
	private static function author_rules() {
		global $wp_rewrite;
		$base = ( $wp_rewrite && ! empty( $wp_rewrite->author_base ) ) ? $wp_rewrite->author_base : 'author';
		return array( '/' . trim( $base, '/' ) . '/*', '?author' );
	}
}
