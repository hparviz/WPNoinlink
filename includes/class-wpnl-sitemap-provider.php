<?php
/**
 * Wrapper around a core sitemap provider (posts, taxonomies, users) that leaves out the
 * URLs matching the rules. Loaded only when WordPress builds its sitemaps.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Sitemap_Provider extends WP_Sitemaps_Provider {

	/** @var WP_Sitemaps_Provider Wrapped provider. */
	private $inner;

	/** @var callable Returns true for a URL that must be left out. */
	private $hide;

	/**
	 * Constructor.
	 *
	 * @param WP_Sitemaps_Provider $inner Provider.
	 * @param callable             $hide  URL test.
	 */
	public function __construct( WP_Sitemaps_Provider $inner, callable $hide ) {
		$this->inner       = $inner;
		$this->hide        = $hide;
		$this->name        = $inner->name;
		$this->object_type = $inner->object_type;
	}

	/**
	 * URL list of one sitemap page, without the hidden URLs.
	 *
	 * @param int    $page_num       Page.
	 * @param string $object_subtype Subtype.
	 * @return array[]
	 */
	public function get_url_list( $page_num, $object_subtype = '' ) {
		$out = array();
		foreach ( (array) $this->inner->get_url_list( $page_num, $object_subtype ) as $entry ) {
			if ( is_array( $entry ) && ! empty( $entry['loc'] ) && call_user_func( $this->hide, $entry['loc'] ) ) {
				continue;
			}
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * Number of pages (as the wrapped provider).
	 *
	 * @param string $object_subtype Subtype.
	 * @return int
	 */
	public function get_max_num_pages( $object_subtype = '' ) {
		return $this->inner->get_max_num_pages( $object_subtype );
	}

	/**
	 * Subtypes (as the wrapped provider).
	 *
	 * @return array
	 */
	public function get_object_subtypes() {
		return $this->inner->get_object_subtypes();
	}
}
