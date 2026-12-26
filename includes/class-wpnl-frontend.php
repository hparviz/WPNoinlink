<?php
/**
 * Front-end: output buffering, AJAX responses, noindex for matching URLs,
 * sitemap filtering, crawl logging, admin-bar counter and head cleanup.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Frontend {

	/** @var WPNL_Frontend|null */
	private static $instance = null;

	/** @var bool Page buffer active. */
	private $buffering = false;

	/** @var string|null|false Rule matched by the current request URL (false = not computed). */
	private $request_rule = false;

	/** @var bool|null Does the current page get noindex? Null until it is known. */
	private $noindex = null;

	/** @var int Level of the page output buffer this plugin opened (0 = none open). */
	private $page_level = 0;

	/** @var int Level of the AJAX output buffer this plugin opened (0 = none open). */
	private $ajax_level = 0;

	/** @return WPNL_Frontend */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Register hooks. */
	public function init() {
		$this->cleanup_head();

		if ( ! WPNL_Settings::value( 'enabled' ) ) {
			return;
		}

		// AJAX responses of front-end requests (filter plugins, quick view, ...).
		if ( WPNL_Settings::value( 'ajax_convert' ) && $this->is_frontend_ajax() ) {
			add_action( 'init', array( $this, 'start_ajax_buffer' ), 0 );
		}

		if ( is_admin() ) {
			return;
		}

		add_action( 'template_redirect', array( $this, 'request_checks' ), 1 );
		// Start late so we are the innermost buffer: page-cache plugins then store our converted HTML.
		add_action( 'template_redirect', array( $this, 'start_buffer' ), 9999 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_head', array( $this, 'print_script' ), 1 );

		if ( WPNL_Settings::value( 'wc_fragments' ) ) {
			add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'convert_fragments' ), 9999 );
		}

		$dry = (bool) WPNL_Settings::value( 'dry_run' );

		if ( ( WPNL_Settings::value( 'noindex_header' ) || WPNL_Settings::value( 'paged_noindex' ) ) && ! $dry ) {
			add_filter( 'wp_robots', array( $this, 'filter_wp_robots' ), 999 );
			add_filter( 'wpseo_robots', array( $this, 'filter_robots_string' ), 999 );
			add_filter( 'rank_math/frontend/robots', array( $this, 'filter_rank_math_robots' ), 999 );
		}

		if ( WPNL_Settings::value( 'sitemap_exclude' ) && ! $dry ) {
			add_filter( 'wp_sitemaps_add_provider', array( $this, 'wrap_sitemap_provider' ), 999, 2 );
			add_filter( 'wpseo_sitemap_entry', array( $this, 'filter_sitemap_entry' ), 999, 1 );
			add_filter( 'rank_math/sitemap/entry', array( $this, 'filter_sitemap_entry' ), 999, 1 );
		}

		if ( WPNL_Settings::value( 'adminbar' ) ) {
			add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 999 );
		}
	}

	/* ---------------------------------------------------------------------
	 * Page HTML
	 * ------------------------------------------------------------------- */

	/**
	 * Whether the current request should be processed.
	 *
	 * @return bool
	 */
	private function should_process() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_robots() || is_trackback() || is_embed() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return false;
		}
		if ( get_query_var( 'sitemap' ) || get_query_var( 'sitemap-subtype' ) || get_query_var( 'sitemap-stylesheet' ) ) {
			return false;
		}
		if ( is_customize_preview() ) {
			return false;
		}
		if ( WPNL_Settings::value( 'skip_logged_in' ) && is_user_logged_in() ) {
			return false;
		}
		return (bool) apply_filters( 'wpnl_should_process', true );
	}

	/**
	 * Convert the links of the page.
	 *
	 * WordPress 6.9+ passes the whole page through the 'wp_template_enhancement_output_buffer'
	 * filter, from an output buffer that WordPress itself opens and closes, so no buffer of
	 * our own is needed. On older versions, and when another plugin (Elementor) has switched
	 * the buffer of WordPress off, the plugin opens one buffer and closes it itself
	 * at shutdown (before WordPress flushes the remaining buffers), only if it is still the
	 * innermost one.
	 */
	public function start_buffer() {
		if ( ! $this->should_process() ) {
			return;
		}
		$this->buffering = true;
		// Administrators get the matching rule on each converted link (admin-bar counter).
		WPNL_Converter::instance()->annotate = WPNL_Settings::value( 'adminbar' ) && current_user_can( 'manage_options' );
		if ( function_exists( 'wp_start_template_enhancement_output_buffer' ) ) {
			add_filter( 'wp_template_enhancement_output_buffer', array( $this, 'enhance_output' ), 10, 1 );
			// Runs right after WordPress opens its buffer (priority 1000).
			add_action( 'wp_before_include_template', array( $this, 'own_buffer_if_needed' ), 1001 );
			return;
		}
		$this->open_own_buffer();
	}

	/** Another plugin can switch the buffer of WordPress off (Elementor does): then open our own. */
	public function own_buffer_if_needed() {
		if ( did_action( 'wp_template_enhancement_output_buffer_started' ) ) {
			return;
		}
		remove_filter( 'wp_template_enhancement_output_buffer', array( $this, 'enhance_output' ), 10 );
		$this->open_own_buffer();
	}

	/** Open one output buffer; end_buffer() closes it at shutdown. */
	private function open_own_buffer() {
		if ( ob_start( array( $this, 'buffer_callback' ) ) ) {
			$this->page_level = ob_get_level();
			add_action( 'shutdown', array( $this, 'end_buffer' ), 0 );
		}
	}

	/**
	 * WordPress 6.9+ template output filter.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function enhance_output( $html ) {
		return $this->buffer_callback( (string) $html );
	}

	/** Close the page buffer opened by open_own_buffer(). */
	public function end_buffer() {
		if ( $this->page_level > 0 && ob_get_level() === $this->page_level ) {
			ob_end_flush();
		}
		$this->page_level = 0;
	}

	/**
	 * Is the response HTML (by Content-Type header and first character)?
	 *
	 * @param string $out Output.
	 * @return bool
	 */
	private static function looks_like_html( $out ) {
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'content-type:' ) && false === stripos( $header, 'html' ) ) {
				return false;
			}
		}
		$trim = ltrim( $out );
		return '' !== $trim && '<' === $trim[0] && 0 !== strpos( $trim, '<?xml' );
	}

	/**
	 * Output buffer callback.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public function buffer_callback( $html ) {
		if ( ! is_string( $html ) || '' === $html || ! self::looks_like_html( $html ) ) {
			return $html;
		}
		$conv = WPNL_Converter::instance();
		$out  = $conv->convert( $html );
		$dry  = (bool) WPNL_Settings::value( 'dry_run' );
		if ( $dry && ! current_user_can( 'manage_options' ) ) {
			WPNL_Stats::record_dry( $conv->count, $conv->rule_hits );
		}
		if ( ! $dry && WPNL_Settings::value( 'remove_rel_hidden' ) ) {
			$out = self::strip_rel_links( $out );
		}
		return $out;
	}

	/**
	 * Remove <link rel="next|prev"> tags from <head> whose address matches the rules. Themes and
	 * SEO plugins print them on paginated (filtered) pages, and Google discovers URLs from them
	 * like from links.
	 *
	 * @param string $html    Page HTML.
	 * @param int    $removed Number of removed tags (output).
	 * @return string
	 */
	public static function strip_rel_links( $html, &$removed = 0 ) {
		$removed = 0;
		$end     = stripos( (string) $html, '</head>' );
		if ( false === $end ) {
			return $html;
		}
		$head = preg_replace_callback(
			'~<link\b[^>]*>~i',
			static function ( $m ) use ( &$removed ) {
				if ( ! preg_match( '~\brel\s*=\s*(["\']?)[^"\'>]*\b(?:next|prev|previous)\b~i', $m[0] )
					|| ! preg_match( '~\bhref\s*=\s*(["\'])(.*?)\1~is', $m[0], $h ) ) {
					return $m[0];
				}
				$url = html_entity_decode( $h[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				if ( ! WPNL_Rules::instance()->matches( $url ) ) {
					return $m[0];
				}
				++$removed;
				return '';
			},
			substr( $html, 0, $end )
		);
		return null === $head ? $html : $head . substr( $html, $end );
	}

	/**
	 * Convert WooCommerce cart fragments (mini-cart "remove" links etc.).
	 *
	 * @param array $fragments Fragments.
	 * @return array
	 */
	public function convert_fragments( $fragments ) {
		if ( is_array( $fragments ) ) {
			foreach ( $fragments as $key => $value ) {
				if ( is_string( $value ) ) {
					$fragments[ $key ] = WPNL_Converter::instance()->convert( $value );
				}
			}
		}
		return $fragments;
	}

	/* ---------------------------------------------------------------------
	 * AJAX responses
	 * ------------------------------------------------------------------- */

	/**
	 * AJAX request coming from the public site (not from wp-admin screens)?
	 *
	 * @return bool
	 */
	private function is_frontend_ajax() {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		$is_ajax = wp_doing_ajax() || isset( $_GET['wc-ajax'] );
		if ( ! $is_ajax ) {
			return false;
		}
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		if ( 'heartbeat' === $action || 0 === strpos( $action, 'wpnl_' ) ) {
			return false;
		}
		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		// phpcs:enable
		if ( '' !== $referer && false !== strpos( $referer, '/wp-admin/' ) ) {
			return false;
		}
		return (bool) apply_filters( 'wpnl_convert_ajax', true, $action );
	}

	/**
	 * Buffer the AJAX response. The buffer is closed by end_ajax_buffer() when the handler
	 * ends with wp_die() / wp_send_json(), or at shutdown when it ends with exit.
	 */
	public function start_ajax_buffer() {
		if ( ob_start( array( $this, 'ajax_callback' ) ) ) {
			$this->ajax_level = ob_get_level();
			add_filter( 'wp_die_ajax_handler', array( $this, 'end_ajax_buffer_on_die' ), 0 );
			add_action( 'shutdown', array( $this, 'end_ajax_buffer' ), 0 );
		}
	}

	/**
	 * Close the AJAX buffer just before wp_die() ends the request.
	 *
	 * @param callable $handler wp_die handler (returned unchanged).
	 * @return callable
	 */
	public function end_ajax_buffer_on_die( $handler ) {
		$this->end_ajax_buffer();
		return $handler;
	}

	/** Close the AJAX buffer opened by start_ajax_buffer(), if it is still the innermost one. */
	public function end_ajax_buffer() {
		if ( $this->ajax_level > 0 && ob_get_level() === $this->ajax_level ) {
			ob_end_flush();
		}
		$this->ajax_level = 0;
	}

	/**
	 * Convert links in HTML or JSON AJAX output.
	 *
	 * @param string $out Output.
	 * @return string
	 */
	public function ajax_callback( $out ) {
		if ( ! is_string( $out ) || '' === $out || false === stripos( $out, '<a' ) ) {
			return $out;
		}
		$trim = ltrim( $out );
		if ( '' === $trim ) {
			return $out;
		}
		if ( '{' === $trim[0] || '[' === $trim[0] ) {
			$data = json_decode( $out );
			if ( null === $data && JSON_ERROR_NONE !== json_last_error() ) {
				return $out;
			}
			$before = WPNL_Converter::instance()->count;
			$data   = $this->convert_json( $data );
			if ( WPNL_Converter::instance()->count === $before ) {
				return $out; // Nothing changed: keep the original bytes.
			}
			$json = wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			return false === $json ? $out : $json;
		}
		if ( '<' === $trim[0] ) {
			return WPNL_Converter::instance()->convert( $out );
		}
		return $out;
	}

	/**
	 * Recursively convert strings inside decoded JSON (objects kept as objects).
	 *
	 * @param mixed $v Value.
	 * @return mixed
	 */
	private function convert_json( $v ) {
		if ( is_string( $v ) ) {
			return false !== stripos( $v, '<a' ) ? WPNL_Converter::instance()->convert( $v ) : $v;
		}
		if ( is_array( $v ) ) {
			foreach ( $v as $k => $item ) {
				$v[ $k ] = $this->convert_json( $item );
			}
			return $v;
		}
		if ( is_object( $v ) ) {
			foreach ( get_object_vars( $v ) as $k => $item ) {
				$v->$k = $this->convert_json( $item );
			}
		}
		return $v;
	}

	/* ---------------------------------------------------------------------
	 * Requests to matching URLs: noindex + crawl log
	 * ------------------------------------------------------------------- */

	/**
	 * Rule matched by the URL of the current request (null when none).
	 *
	 * @return string|null
	 */
	private function request_rule() {
		if ( false === $this->request_rule ) {
			$this->request_rule = WPNL_Rules::instance()->matched_rule( WPNL_Rules::current_url() );
		}
		return $this->request_rule;
	}

	/**
	 * Section of the archive when this is its page 2 or later.
	 *
	 * @return string Key of WPNL_Settings::paged_sections(), '' for every other page.
	 */
	private static function paged_section() {
		if ( ! is_paged() || is_404() || is_search() ) {
			return '';
		}
		if ( is_home() ) {
			return 'blog';
		}
		if ( is_author() ) {
			return 'author';
		}
		if ( is_category() ) {
			return 'category';
		}
		if ( is_tag() ) {
			return 'tag';
		}
		if ( is_tax( 'product_cat' ) ) {
			return 'product_cat';
		}
		if ( is_tax() ) {
			$term = get_queried_object();
			return $term instanceof WP_Term && is_object_in_taxonomy( 'product', $term->taxonomy ) ? 'product_tax' : '';
		}
		return is_post_type_archive( 'product' ) ? 'shop' : '';
	}

	/**
	 * Should the current page get noindex: a hidden URL, or page 2 and later of a chosen section?
	 *
	 * @return bool
	 */
	private function wants_noindex() {
		if ( null === $this->noindex ) {
			$this->noindex = WPNL_Settings::value( 'noindex_header' ) && null !== $this->request_rule();
			$sections      = (array) WPNL_Settings::value( 'paged_noindex' );
			if ( ! $this->noindex && $sections && in_array( self::paged_section(), $sections, true ) ) {
				// Exceptions never get noindex.
				$this->noindex = ! WPNL_Rules::matches_any( WPNL_Rules::current_url(), WPNL_Rules::instance()->raw_exclude_rules() );
			}
		}
		return $this->noindex;
	}

	/** Runs early on template_redirect. */
	public function request_checks() {
		$rule = $this->request_rule();

		if ( ! WPNL_Settings::value( 'dry_run' ) && $this->wants_noindex() && ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, follow', true );
		}

		if ( WPNL_Settings::value( 'crawl_log' ) && WPNL_Crawl_Log::is_google_ua() ) {
			WPNL_Crawl_Log::maybe_log( WPNL_Rules::current_url(), $rule );
		}
	}

	/**
	 * Core wp_robots (meta robots) – WordPress 5.7+.
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public function filter_wp_robots( $robots ) {
		if ( $this->wants_noindex() ) {
			unset( $robots['index'] );
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}

	/**
	 * Yoast robots string.
	 *
	 * @param string $robots Robots.
	 * @return string
	 */
	public function filter_robots_string( $robots ) {
		if ( $this->wants_noindex() ) {
			$robots = preg_replace( '~\bindex\b~', 'noindex', (string) $robots );
			if ( false === strpos( $robots, 'noindex' ) ) {
				$robots = 'noindex, ' . $robots;
			}
		}
		return $robots;
	}

	/**
	 * Rank Math robots array.
	 *
	 * @param array $robots Robots.
	 * @return array
	 */
	public function filter_rank_math_robots( $robots ) {
		if ( $this->wants_noindex() ) {
			$robots          = (array) $robots;
			$robots['index'] = 'noindex';
		}
		return $robots;
	}

	/* ---------------------------------------------------------------------
	 * Sitemaps
	 * ------------------------------------------------------------------- */

	/**
	 * Does a sitemap URL match the rules?
	 *
	 * @param string $loc URL.
	 * @return bool
	 */
	public function sitemap_url_matches( $loc ) {
		return WPNL_Rules::instance()->matches( html_entity_decode( trim( (string) $loc ), ENT_QUOTES | ENT_XML1, 'UTF-8' ) );
	}

	/**
	 * Yoast / Rank Math sitemap entry filter: returning false drops the entry.
	 *
	 * @param array $url Entry.
	 * @return array|false
	 */
	public function filter_sitemap_entry( $url ) {
		if ( is_array( $url ) && ! empty( $url['loc'] ) && $this->sitemap_url_matches( $url['loc'] ) ) {
			return false;
		}
		return $url;
	}

	/**
	 * Core WordPress sitemaps (wp-sitemap*.xml): wrap each provider so that its URL list
	 * leaves out the URLs that match the rules. No output buffer is needed.
	 *
	 * @param WP_Sitemaps_Provider $provider Provider.
	 * @param string               $name     Provider name.
	 * @return WP_Sitemaps_Provider
	 */
	public function wrap_sitemap_provider( $provider, $name ) {
		if ( ! class_exists( 'WP_Sitemaps_Provider' ) || ! $provider instanceof WP_Sitemaps_Provider || $provider instanceof WPNL_Sitemap_Provider ) {
			return $provider;
		}
		require_once WPNL_DIR . 'includes/class-wpnl-sitemap-provider.php';
		return new WPNL_Sitemap_Provider( $provider, array( $this, 'sitemap_url_matches' ) );
	}

	/* ---------------------------------------------------------------------
	 * Assets, admin bar, head cleanup
	 * ------------------------------------------------------------------- */

	/** Front-end script + minimal CSS. */
	public function enqueue() {

		$css = '[data-wpnl]{cursor:pointer}button[data-wpnl]{font:inherit;color:inherit}';
		if ( WPNL_Settings::value( 'debug_highlight' ) && current_user_can( 'manage_options' ) ) {
			$css .= '[data-wpnl]{outline:2px dashed #e53935!important;outline-offset:2px}[data-wpnl-dry]{outline:2px dashed #f0a000!important;outline-offset:2px}';
		}
		wp_register_style( 'wpnoinlink', false, array(), WPNL_VERSION );
		wp_enqueue_style( 'wpnoinlink' );
		wp_add_inline_style( 'wpnoinlink', $css );

		if ( WPNL_Settings::value( 'adminbar' ) && is_admin_bar_showing() && current_user_can( 'manage_options' ) ) {
			// WordPress hides every non-core toolbar item below 783px; keep the counter, compact.
			wp_add_inline_style(
				'admin-bar',
				'#wpadminbar #wp-admin-bar-wpnoinlink .ab-icon:before{content:"\\f530";top:2px}'
				. '@media screen and (max-width:782px){#wpadminbar li#wp-admin-bar-wpnoinlink{display:block}'
				. '#wpadminbar #wp-admin-bar-wpnoinlink>.ab-item{display:flex;align-items:center;gap:2px;padding:0 6px;font-size:14px;width:auto;text-indent:0}'
				. '#wpadminbar #wp-admin-bar-wpnoinlink .ab-icon{margin:0;width:auto}#wpadminbar #wp-admin-bar-wpnoinlink .ab-icon:before{top:0;font-size:22px}'
				. '#wpadminbar #wp-admin-bar-wpnoinlink .wpnl-ab-label{display:none}}'
			);
		}
	}

	/**
	 * Print the click handler inline in <head>, marked so that optimisation plugins
	 * (LiteSpeed, WP Rocket, Autoptimize, Cloudflare Rocket Loader, ...) neither delay
	 * nor combine it: converted links must work on the very first click.
	 */
	public function print_script() {
		$file = WPNL_DIR . 'assets/js/wpnoinlink.js';
		$js   = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( '' === $js ) {
			return;
		}
		wp_print_inline_script_tag(
			$js,
			array(
				'id'                     => 'wpnoinlink-js',
				'data-no-optimize'       => '1',
				'data-no-defer'          => '1',
				'data-no-minify'         => '1',
				'data-cfasync'           => 'false',
				'data-pagespeed-no-defer' => true,
				'nowprocket'             => true,
			)
		);
	}

	/**
	 * Admin-bar counter (placeholders are filled in buffer_callback).
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public function admin_bar( $bar ) {
		if ( is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Numbers are filled in by assets/js/wpnoinlink.js from the DOM, so this also
		// works when a cache plugin renders the admin bar separately (e.g. LiteSpeed ESI).
		$bar->add_node(
			array(
				'id'    => 'wpnoinlink',
				'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="wpnl-ab-label">WPNoinlink' . ( WPNL_Settings::value( 'dry_run' ) ? ' (' . esc_html__( 'dry run', 'wpnoinlink' ) . ')' : '' ) . ': </span><span class="wpnl-ab-count">0</span><span class="wpnl-ab-label"> ' . esc_html__( 'hidden links', 'wpnoinlink' ) . '</span>',
				'href'  => admin_url( 'options-general.php?page=wpnoinlink' ),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'wpnoinlink',
				'id'     => 'wpnoinlink-rules',
				'title'  => '<span class="wpnl-ab-rules" data-empty="' . esc_attr__( 'No links were converted on this page.', 'wpnoinlink' ) . '"></span>',
			)
		);
		$rule = $this->request_rule();
		if ( null !== $rule && ! WPNL_Settings::value( 'dry_run' ) ) {
			$bar->add_node(
				array(
					'parent' => 'wpnoinlink',
					'id'     => 'wpnoinlink-self',
					'title'  => esc_html__( 'This page is noindex; rule:', 'wpnoinlink' ) . ' <span dir="ltr">' . esc_html( $rule ) . '</span>',
				)
			);
		}
	}

	/** Remove URL "discovery" sources that WordPress prints in <head> and HTTP headers. */
	private function cleanup_head() {
		if ( WPNL_Settings::value( 'remove_shortlink' ) ) {
			remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
			remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
		}
		if ( WPNL_Settings::value( 'remove_rest_link' ) ) {
			remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
			remove_action( 'template_redirect', 'rest_output_link_header', 11 );
		}
		if ( WPNL_Settings::value( 'remove_oembed' ) ) {
			remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );
		}
		if ( WPNL_Settings::value( 'remove_rsd' ) ) {
			remove_action( 'wp_head', 'rsd_link' );
		}
		if ( WPNL_Settings::value( 'remove_feed_links' ) ) {
			remove_action( 'wp_head', 'feed_links', 2 );
			remove_action( 'wp_head', 'feed_links_extra', 3 );
		}
	}
}
