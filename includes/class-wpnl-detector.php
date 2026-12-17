<?php
/**
 * Detects the theme and plugins that create "functional" URLs (filters, wishlist,
 * compare, ...) or that matter for WPNoinlink (cache, SEO, page builders), and
 * suggests rules and tips for them.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Detector {

	/**
	 * Known themes and plugins.
	 *
	 * Keys: theme template slug or plugin folder. "rules" are suggested rules,
	 * "tip" is advice shown with the detection.
	 *
	 * @return array
	 */
	private static function catalog() {
		return array(
			// Themes.
			'theme:woodmart'      => array(
				'name'  => 'Woodmart',
				'rules' => array( '?per_page', '?per_row', '?shop_view', '?stock_status', '?layout', '?filter_*', '?min_price', '?max_price' ),
			),
			'theme:flatsome'      => array(
				'name'  => 'Flatsome',
				'rules' => array( '?orderby', '?filter_*', '?min_price', '?max_price' ),
			),
			'theme:porto'         => array(
				'name'  => 'Porto',
				'rules' => array( '?count', '?view_mode', '?orderby', '?filter_*' ),
			),
			'theme:electro'       => array(
				'name'  => 'Electro',
				'rules' => array( '?shop_view', '?per_page', '?orderby', '?filter_*' ),
			),
			'theme:astra'         => array(
				'name'  => 'Astra',
				'rules' => array( '?orderby', '?filter_*' ),
			),
			// Filter plugins.
			'woocommerce-products-filter'           => array(
				'name'  => 'HUSKY / WOOF Products Filter',
				'rules' => array( '?swoof', '*/swoof/*', '?really_curr_tax', '?woof_*' ),
			),
			'yith-woocommerce-ajax-navigation'      => array(
				'name'  => 'YITH WooCommerce Ajax Product Filter',
				'rules' => array( '?yith_wcan', '?filter_*', '?query_type_*' ),
			),
			'yith-woocommerce-ajax-product-filter-premium' => array(
				'name'  => 'YITH WooCommerce Ajax Product Filter Premium',
				'rules' => array( '?yith_wcan', '?filter_*', '?query_type_*' ),
			),
			'jet-smart-filters'                     => array(
				'name'  => 'JetSmartFilters',
				'rules' => array( '?jsf', '?jsf_*', '/jsf/*', '*/jsf/*' ),
			),
			'woo-product-filter'                    => array(
				'name'  => 'Product Filter by WBW',
				'rules' => array( '?wpf*' ),
			),
			'woocommerce-ajax-filters'              => array(
				'name'  => 'BeRocket AJAX Product Filters',
				'rules' => array( '?filters', '*/filters/*', '?berocket*' ),
			),
			'wpc-ajax-product-filter'               => array(
				'name'  => 'WPC AJAX Product Filter',
				'rules' => array( '?wpc_*', '?filter_*' ),
			),
			// Wishlist / compare / quick view.
			'yith-woocommerce-wishlist'             => array(
				'name'  => 'YITH WooCommerce Wishlist',
				'rules' => array( '?add_to_wishlist', '?remove_from_wishlist', '?wishlist-action', '?wishlist_notice' ),
			),
			'woo-smart-wishlist'                    => array(
				'name'  => 'WPC Smart Wishlist',
				'rules' => array( '?woosw*' ),
			),
			'woo-smart-compare'                     => array(
				'name'  => 'WPC Smart Compare',
				'rules' => array( '?woosc*' ),
			),
			'yith-woocommerce-compare'              => array(
				'name'  => 'YITH WooCommerce Compare',
				'rules' => array( '?action=yith-woocompare-*', '?add_to_compare' ),
			),
			'woo-smart-quick-view'                  => array(
				'name'  => 'WPC Smart Quick View',
				'rules' => array( '?woosq*', '?quick_view' ),
			),
			// Currency switchers.
			'woocommerce-currency-switcher'         => array(
				'name'  => 'FOX / WOOCS Currency Switcher',
				'rules' => array( '?currency' ),
			),
			'woocommerce-multilingual'              => array(
				'name'  => 'WPML Multilingual & Multicurrency',
				'rules' => array( '?wcml-currency' ),
			),
			// Plugins that only need advice.
			'elementor'                             => array(
				'name' => 'Elementor',
				'tip'  => __( 'To hide a single Elementor link, add data-wpnl-hide|1 in its Link → Custom Attributes.', 'wpnoinlink' ),
			),
			'wordpress-seo'                         => array(
				'name' => 'Yoast SEO',
				'tip'  => __( 'Keep the "SEO plugin noindex" preset on: it hides links to sections Yoast already marks as noindex.', 'wpnoinlink' ),
			),
			'seo-by-rank-math'                      => array(
				'name' => 'Rank Math',
				'tip'  => __( 'Keep the "SEO plugin noindex" preset on: it hides links to sections Rank Math already marks as noindex.', 'wpnoinlink' ),
			),
			'litespeed-cache'                       => array(
				'name' => 'LiteSpeed Cache',
				'tip'  => __( 'Purge the page cache after every change of the rules. The click script is already excluded from delay and combine.', 'wpnoinlink' ),
			),
			'wp-rocket'                             => array(
				'name' => 'WP Rocket',
				'tip'  => __( 'Purge the page cache after every change of the rules. The click script is already excluded from delay and combine.', 'wpnoinlink' ),
			),
			'w3-total-cache'                        => array(
				'name' => 'W3 Total Cache',
				'tip'  => __( 'Purge the page cache after every change of the rules.', 'wpnoinlink' ),
			),
			'wp-super-cache'                        => array(
				'name' => 'WP Super Cache',
				'tip'  => __( 'Purge the page cache after every change of the rules.', 'wpnoinlink' ),
			),
			'autoptimize'                           => array(
				'name' => 'Autoptimize',
				'tip'  => __( 'The click script is marked so that Autoptimize leaves it alone; purge its cache after changes.', 'wpnoinlink' ),
			),
			'sitepress-multilingual-cms'            => array(
				'name' => 'WPML',
				'tip'  => __( 'Language prefixes (/en/) are removed automatically, so one rule works for every language.', 'wpnoinlink' ),
			),
			'polylang'                              => array(
				'name' => 'Polylang',
				'tip'  => __( 'Language prefixes (/en/) are removed automatically, so one rule works for every language.', 'wpnoinlink' ),
			),
		);
	}

	/**
	 * Active plugin folders (single site + network).
	 *
	 * @return string[]
	 */
	private static function active_plugin_dirs() {
		$plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$dirs = array();
		foreach ( $plugins as $file ) {
			$dirs[] = strtolower( (string) strtok( (string) $file, '/' ) );
		}
		return array_values( array_unique( $dirs ) );
	}

	/**
	 * Detect theme and plugins.
	 *
	 * @return array List of [key, name, type, rules[], missing[], tip].
	 */
	public static function detect() {
		$catalog = self::catalog();
		$found   = array();

		$templates = array_unique( array( strtolower( (string) get_template() ), strtolower( (string) get_stylesheet() ) ) );
		foreach ( $templates as $slug ) {
			if ( isset( $catalog[ 'theme:' . $slug ] ) ) {
				$found[ 'theme:' . $slug ] = 'theme';
			}
		}
		foreach ( self::active_plugin_dirs() as $dir ) {
			if ( isset( $catalog[ $dir ] ) ) {
				$found[ $dir ] = 'plugin';
			}
		}

		$active = WPNL_Rules::instance()->raw_include_rules();
		$out    = array();
		foreach ( apply_filters( 'wpnl_detected', $found ) as $key => $type ) {
			if ( ! isset( $catalog[ $key ] ) ) {
				continue;
			}
			$item  = $catalog[ $key ];
			$rules = isset( $item['rules'] ) ? $item['rules'] : array();
			$out[] = array(
				'key'     => $key,
				'name'    => $item['name'],
				'type'    => $type,
				'rules'   => $rules,
				'missing' => array_values( array_diff( $rules, $active ) ),
				'tip'     => isset( $item['tip'] ) ? $item['tip'] : '',
			);
		}
		return $out;
	}

	/**
	 * What the "SEO plugin noindex" preset does for a detected SEO plugin.
	 *
	 * @param array $item One item of detect().
	 * @return array|null Null for other plugins, else [plugin, on, sections[], url].
	 */
	public static function seo_status( array $item ) {
		$map = array(
			'wordpress-seo'    => 'yoast',
			'seo-by-rank-math' => 'rankmath',
		);
		if ( ! isset( $map[ $item['key'] ] ) || ! class_exists( 'WPNL_SEO' ) ) {
			return null;
		}
		$plugin = $map[ $item['key'] ];
		return array(
			'plugin'   => $plugin,
			'on'       => in_array( 'seo_noindex', (array) WPNL_Settings::value( 'presets' ), true ),
			'sections' => wp_list_pluck( WPNL_SEO::sections( $plugin ), 'label' ),
			'url'      => WPNL_SEO::settings_url( $plugin ),
		);
	}

	/**
	 * All rules suggested by the detection that are not active yet.
	 *
	 * @param array|null $detected Result of detect().
	 * @return string[]
	 */
	public static function missing_rules( $detected = null ) {
		$missing = array();
		foreach ( null === $detected ? self::detect() : $detected as $item ) {
			$missing = array_merge( $missing, $item['missing'] );
		}
		return array_values( array_unique( $missing ) );
	}
}
