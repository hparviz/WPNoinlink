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
		foreach ( self::sections() as $section ) {
			$rules = array_merge( $rules, $section['rules'] );
		}
		self::$cache = array_values( array_unique( apply_filters( 'wpnl_seo_rules', $rules ) ) );
		return self::$cache;
	}

	/**
	 * Sections the SEO plugins mark as noindex and that have their own URLs, so they can be
	 * followed by rules (posts and pages have no URL prefix and are left out).
	 *
	 * @param string $plugin Only this plugin: 'yoast' or 'rankmath' ('' = both).
	 * @return array List of [plugin, label, rules[], kind, object].
	 */
	public static function sections( $plugin = '' ) {
		$out = array();

		// Yoast SEO.
		if ( defined( 'WPSEO_VERSION' ) && in_array( $plugin, array( '', 'yoast' ), true ) ) {
			$t = (array) get_option( 'wpseo_titles', array() );
			foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
				if ( ! empty( $t[ 'noindex-tax-' . $tax->name ] ) ) {
					$out[] = self::section( 'yoast', $tax->labels->name, self::tax_rules( $tax ), 'tax', $tax->name );
				}
			}
			foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
				if ( ! empty( $t[ 'noindex-' . $pt->name ] ) ) {
					$out[] = self::section( 'yoast', $pt->labels->name, self::post_type_rules( $pt ), 'post', $pt->name );
				}
			}
			if ( ! empty( $t['noindex-author-wpseo'] ) || ! empty( $t['disable-author'] ) ) {
				$out[] = self::section( 'yoast', __( 'Author archives', 'wpnoinlink' ), self::author_rules() );
			}
		}

		// Rank Math.
		if ( class_exists( 'RankMath' ) && in_array( $plugin, array( '', 'rankmath' ), true ) ) {
			$t = (array) get_option( 'rank-math-options-titles', array() );
			foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
				if ( self::rm_noindex( $t, 'tax_' . $tax->name ) ) {
					$out[] = self::section( 'rankmath', $tax->labels->name, self::tax_rules( $tax ), 'tax', $tax->name );
				}
			}
			foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
				if ( self::rm_noindex( $t, 'pt_' . $pt->name ) ) {
					$out[] = self::section( 'rankmath', $pt->labels->name, self::post_type_rules( $pt ), 'post', $pt->name );
				}
			}
			if ( ( isset( $t['disable_author_archives'] ) && 'on' === $t['disable_author_archives'] ) || self::rm_noindex( $t, 'author' ) ) {
				$out[] = self::section( 'rankmath', __( 'Author archives', 'wpnoinlink' ), self::author_rules() );
			}
		}

		return array_values( array_filter( $out ) );
	}

	/**
	 * Settings page of an SEO plugin where sections are set to noindex.
	 *
	 * @param string $plugin 'yoast' or 'rankmath'.
	 * @return string
	 */
	public static function settings_url( $plugin ) {
		return 'rankmath' === $plugin ? admin_url( 'admin.php?page=rank-math-options-titles' ) : admin_url( 'admin.php?page=wpseo_page_settings' );
	}

	/**
	 * One section, or null when it has no URL of its own.
	 *
	 * @param string   $plugin Plugin key.
	 * @param string   $label  Section name.
	 * @param string[] $rules  Rules.
	 * @param string   $kind   'tax', 'post' or '' (author archives).
	 * @param string   $object Name of the taxonomy or post type.
	 * @return array|null
	 */
	private static function section( $plugin, $label, array $rules, $kind = '', $object = '' ) {
		return $rules ? array( 'plugin' => $plugin, 'label' => (string) $label, 'rules' => $rules, 'kind' => $kind, 'object' => $object ) : null;
	}

	/**
	 * The section that the SEO plugin keeps out of Google and that this address belongs to.
	 * Null for a page that is set to "index" there itself: it is meant to be in Google.
	 *
	 * @param string $url URL.
	 * @return array|null name (of the SEO plugin) and label (of the section).
	 */
	public static function noindexed( $url ) {
		foreach ( self::sections() as $s ) {
			if ( WPNL_Rules::matches_any( $url, $s['rules'] ) && ! self::own_index( $url, $s ) ) {
				return array(
					'name'  => 'rankmath' === $s['plugin'] ? 'Rank Math' : 'Yoast SEO',
					'label' => $s['label'],
				);
			}
		}
		return null;
	}

	/**
	 * Is this one page set to "index", against the setting of its section?
	 *
	 * @param string $url     URL.
	 * @param array  $section Item of sections().
	 * @return bool
	 */
	private static function own_index( $url, array $section ) {
		if ( 'tax' === $section['kind'] ) {
			$term = get_term_by( 'slug', basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ), $section['object'] );
			if ( ! $term instanceof WP_Term ) {
				return false;
			}
			if ( 'rankmath' === $section['plugin'] ) {
				return in_array( 'index', (array) get_term_meta( $term->term_id, 'rank_math_robots', true ), true );
			}
			$meta = get_option( 'wpseo_taxonomy_meta' );
			return 'index' === ( $meta[ $section['object'] ][ $term->term_id ]['wpseo_noindex'] ?? '' );
		}
		$id = 'post' === $section['kind'] ? url_to_postid( $url ) : 0;
		if ( ! $id ) {
			return false;
		}
		return 'rankmath' === $section['plugin']
			? in_array( 'index', (array) get_post_meta( $id, 'rank_math_robots', true ), true )
			: '2' === (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true );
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
