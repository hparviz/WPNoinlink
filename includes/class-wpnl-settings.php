<?php
/**
 * Settings storage, defaults and presets.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Settings {

	/** @var array|null */
	private static $cache = null;

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'            => 1,
			'presets'            => array( 'wc_filters', 'wc_actions', 'wc_pages', 'wc_misc', 'seo_noindex', 'login', 'comments', 'search' ),
			'custom_rules'       => self::default_custom_rules(),
			'exclude_rules'      => self::default_exclude_rules(),
			'other_params'       => 0,        // hide every URL parameter that is not allowed below.
			'allowed_params'     => "lang\nproduct-page\nquery-*page\ne-page-*",
			'classes'            => '',
			'output_tag'         => 'a',      // a | span | button.
			'encode'             => 1,        // base64-encode the URL in data attribute.
			'external'           => 0,        // also apply rules to external links.
			'skip_logged_in'     => 0,
			'wc_fragments'       => 1,
			'debug_highlight'    => 0,
			'remove_shortlink'   => 1,
			'remove_rest_link'   => 1,
			'remove_oembed'      => 1,
			'remove_rsd'         => 1,
			'remove_feed_links'  => 0,
			'remove_rel_hidden'  => 1,        // drop <link rel=next/prev> to hidden URLs from <head>.
			'noindex_header'     => 1,        // noindex (meta + X-Robots-Tag) on matching URLs opened directly.
			'sitemap_exclude'    => 1,        // drop matching URLs from XML sitemaps.
			'paged_noindex'      => array(),  // sections whose pages 2 and later get noindex (their links stay).
			'crawl_log'          => 1,        // log verified Googlebot hits.
			'ip_header'          => '',       // request header with the visitor's address behind a CDN or proxy.
			'ip_proxies'         => '',       // addresses of that CDN; the header is only trusted from there.
			'ajax_convert'       => 1,        // convert HTML inside front-end AJAX responses.
			'adminbar'           => 1,        // admin-bar counter on the front end.
			'dry_run'            => 0,        // count matching links only, change nothing.
			'ui_language'        => '',       // '' = WordPress language, or fa_IR / en_US.
			// Automation (each one can be switched off to keep the server load down).
			'auto_purge'         => 1,        // purge page caches when the rules change.
			'risk_warning'       => 1,        // warn when rules hide important pages.
			'robots_check'       => 1,        // compare the rules with robots.txt (cached 12 h).
			'weekly_email'       => 0,        // weekly e-mail report (WP-Cron).
			'report_email'       => '',       // '' = site admin e-mail.
			'bg_scan'            => 0,        // background sitemap scan, a few pages per hour (WP-Cron).
			'bg_monthly'         => 0,        // repeat the background scan every 30 days and e-mail new links.
			'noindex_check'      => 0,        // open 5 hidden URLs a week and look at their noindex (WP-Cron).
		);
	}

	/**
	 * Translations may only load after init (WordPress 6.7+ warns about earlier loading);
	 * before that the English text of the default rules is used.
	 *
	 * @return bool
	 */
	private static function can_translate() {
		return (bool) did_action( 'init' );
	}

	/**
	 * Default custom rules: common WooCommerce extras, ready to use.
	 * Lines starting with # are comments; remove the # to activate an example.
	 *
	 * @return string
	 */
	public static function default_custom_rules() {
		return implode(
			"\n",
			array(
				'# ' . ( self::can_translate() ? __( 'WooCommerce custom rules (one rule per line; lines starting with # are off)', 'wpnoinlink' ) : 'WooCommerce custom rules (one rule per line; lines starting with # are off)' ),
				'',
				'# ' . ( self::can_translate() ? __( 'Filters on common attributes (if you use parameter filters)', 'wpnoinlink' ) : 'Filters on common attributes (if you use parameter filters)' ),
				'?color',
				'?size',
				'',
				'# ' . ( self::can_translate() ? __( 'Examples; remove the # to activate:', 'wpnoinlink' ) : 'Examples; remove the # to activate:' ),
				'# ?brand',
				'# /product-tag/*',
				'# ?product_cat',
				'# ?post_type=product',
			)
		);
	}

	/**
	 * Default exclusions (links that must stay crawlable).
	 *
	 * @return string
	 */
	public static function default_exclude_rules() {
		return implode(
			"\n",
			array(
				'# ' . ( self::can_translate() ? __( 'URLs that must never be hidden (for example a filter page that is an SEO landing page)', 'wpnoinlink' ) : 'URLs that must never be hidden (for example a filter page that is an SEO landing page)' ),
				'# ?filter_brand=samsung',
			)
		);
	}

	/**
	 * Built-in rule presets. Rule syntax is documented in WPNL_Rules.
	 *
	 * @return array key => [label, description, rules[]]
	 */
	public static function presets() {
		$presets = array(
			'wc_filters' => array(
				'label' => __( 'Product filters and sorting (WooCommerce, Woodmart, WOOF, YITH, JetSmartFilters, …)', 'wpnoinlink' ),
				'rules' => array(
					// WooCommerce core: sorting, layered nav, price & rating widgets.
					'?orderby', '?order', '?filter_*', '?query_type_*', '?min_price', '?max_price',
					'?rating_filter', '?min_rating', '?stock_status', '?instock', '?onsale',
					// Theme view switches (Woodmart, Porto, Flatsome, Electro, ...).
					'?per_page', '?per_row', '?shop_view', '?product_view', '?shop_columns',
					'?view_mode', '?products-per-page', '?count', '?product_count', '?layout', '?shop_layout',
					// Filter plugins.
					'?swoof', '?really_curr_tax', '?yith_wcan', '?wpf*', '?pa_*', '?filtering',
					'?jsf', '?jsf_*', '/jsf/*', '?_*', '?wcpf*', '?prdctfltr*', '?berocket*',
				),
			),
			'wc_actions' => array(
				'label' => __( 'Add to cart / remove from cart / wishlist / compare / quick view', 'wpnoinlink' ),
				'rules' => array(
					'?add-to-cart', '?added-to-cart', '?remove_item', '?undo_item', '?quantity',
					'?add_to_wishlist', '?remove_from_wishlist', '?wishlist-action', '?wishlist_notice',
					'?add_to_compare', '?action=yith-woocompare-*', '?woosw*', '?woosc*', '?compare',
					'?quick_view', '?quickview', '?product_id', '?variation_id', '?wc-ajax',
				),
			),
			'wc_pages'   => array(
				'label' => __( 'Cart, checkout, my account, wishlist and compare pages', 'wpnoinlink' ),
				'rules' => array(), // Filled dynamically below.
			),
			'wc_misc'    => array(
				'label' => __( 'Currency switching, tracking and marketing parameters', 'wpnoinlink' ),
				'rules' => array(
					'?currency', '?wmc-currency', '?wcml-currency', '?wcpbc-manual-country',
					'?utm_*', '?gclid', '?fbclid', '?ref', '?share',
				),
			),
			'seo_noindex' => array(
				'label' => __( 'Follow the noindex settings of the SEO plugin (Yoast / Rank Math): tags, authors, …', 'wpnoinlink' ),
				'rules' => class_exists( 'WPNL_SEO' ) ? WPNL_SEO::rules() : array(),
			),
			'login'      => array(
				'label' => __( 'Login, registration, logout and dashboard', 'wpnoinlink' ),
				'rules' => array( '/wp-login.php*', '/wp-admin*', '?redirect_to', '?action=logout', '?action=lostpassword', '?action=register', '?loggedout', '?login', '?type=forgot-password', '?type=register' ),
			),
			'comments'   => array(
				'label' => __( 'Comment replies (replytocom) and comment pages', 'wpnoinlink' ),
				'rules' => array( '?replytocom', '*/comment-page-*' ),
			),
			'search'     => array(
				'label' => __( 'Search links (?s=)', 'wpnoinlink' ),
				'rules' => array( '?s', '/search/*' ),
			),
			'feeds'      => array(
				'label' => __( 'Feed links (RSS)', 'wpnoinlink' ),
				'rules' => array( '*/feed', '*/feed/', '*/feed/*', '?feed' ),
			),
		);

		// WooCommerce pages (cart, checkout, my-account) resolved from the real permalinks.
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
				$path = WPNL_Rules::relative_path( (string) wc_get_page_permalink( $page ) );
				if ( $path && '/' !== $path ) {
					$presets['wc_pages']['rules'][] = rtrim( $path, '/' ) . '*';
				}
			}
		}
		if ( empty( $presets['wc_pages']['rules'] ) ) {
			$presets['wc_pages']['rules'] = array( '/cart*', '/checkout*', '/my-account*' );
		}
		// Wishlist page of YITH / WPC / TI Wishlist, when configured.
		foreach ( array( 'yith_wcwl_wishlist_page_id', 'woosw_page_id', 'woosc_page_id', 'yith_woocompare_compare_page' ) as $opt ) {
			$page_id = (int) get_option( $opt );
			if ( $page_id > 0 ) {
				$path = WPNL_Rules::relative_path( (string) get_permalink( $page_id ) );
				if ( $path && '/' !== $path ) {
					$presets['wc_pages']['rules'][] = rtrim( $path, '/' ) . '*';
				}
			}
		}
		$presets['wc_pages']['rules'] = array_values( array_unique( array_merge( $presets['wc_pages']['rules'], array( '/wishlist*', '/compare*' ) ) ) );

		return apply_filters( 'wpnl_presets', $presets );
	}

	/**
	 * Sections with pages 2 and later that can get noindex.
	 *
	 * @return string[] key => label.
	 */
	public static function paged_sections() {
		return array(
			'author'      => __( 'Authors', 'wpnoinlink' ),
			'tag'         => __( 'Tags', 'wpnoinlink' ),
			'category'    => __( 'Categories', 'wpnoinlink' ),
			'blog'        => __( 'Blog', 'wpnoinlink' ),
			'shop'        => __( 'Shop', 'wpnoinlink' ),
			'product_cat' => __( 'Product categories', 'wpnoinlink' ),
			'product_tax' => __( 'Product tags, brands and attributes', 'wpnoinlink' ),
		);
	}

	/**
	 * Current merged settings.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null === self::$cache ) {
			$saved       = get_option( WPNL_OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Single setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function value( $key ) {
		$s = self::get();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	/** Reset the in-memory cache (after save). */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Use unsaved settings for the rest of the request (live preview). Call flush() afterwards.
	 *
	 * @param array $settings Settings to merge over the saved ones.
	 */
	public static function override( array $settings ) {
		self::$cache = array_merge( self::get(), $settings );
	}

	/**
	 * Parameter names from the "allowed parameters" field: one per line, or separated by commas
	 * or spaces; a leading ? and a value are ignored. A lone * would allow everything and is dropped.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function param_names( $text ) {
		$out = array();
		foreach ( preg_split( '/[\s,،]+/u', (string) $text ) as $name ) {
			$name = preg_replace( '/[=&#].*$/', '', ltrim( $name, '?&' ) );
			if ( '' !== trim( (string) $name, '*' ) ) {
				$out[] = $name;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Split a textarea into clean lines (ignores empty lines and # comments).
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function lines( $text ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || 0 === strpos( $line, '#' ) ) {
				continue;
			}
			$out[] = $line;
		}
		return $out;
	}

	/**
	 * Clean multi-line text such as URL lists, rules or JSON: valid UTF-8, no HTML tags,
	 * no control characters (line breaks and tabs are kept). Unlike sanitize_textarea_field()
	 * it keeps percent-encoded characters, which addresses in other languages need.
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	public static function clean_text( $text ) {
		$text = wp_check_invalid_utf8( is_scalar( $text ) ? (string) $text : '', true );
		$text = preg_replace( '~<[a-z!/?][^>]*>~i', '', $text );
		return (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', (string) $text );
	}

}
