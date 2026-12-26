<?php
/**
 * Admin page (Settings → WPNoinlink) with tabs: settings, tools, Googlebot report.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Admin {

	/** @var WPNL_Admin|null */
	private static $instance = null;

	/** @return WPNL_Admin */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Hooks. */
	public function init() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_post_wpnl_setup', array( $this, 'handle_setup' ) );
		add_action( 'admin_post_wpnl_add_rules', array( $this, 'handle_add_rules' ) );
		add_action( 'admin_post_wpnl_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_wpnl_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_wpnl_restore', array( $this, 'handle_restore' ) );
		add_action( 'admin_post_wpnl_cleanup', array( $this, 'handle_cleanup' ) );
		add_action( 'admin_post_wpnl_export_add', array( $this, 'handle_export_add' ) );
		add_action( 'admin_post_wpnl_export_forget', array( $this, 'handle_export_forget' ) );
		add_action( 'admin_post_wpnl_clicks', array( $this, 'handle_clicks' ) );
		add_action( 'admin_post_wpnl_clicks_keep', array( $this, 'handle_clicks_keep' ) );
		add_action( 'admin_post_wpnl_watch', array( $this, 'handle_watch' ) );
		add_action( 'admin_post_wpnl_ip', array( $this, 'handle_ip' ) );
		add_action( 'admin_post_wpnl_clear_log', array( $this, 'handle_clear_log' ) );
		add_action( 'admin_post_wpnl_dismiss_welcome', array( $this, 'handle_dismiss_welcome' ) );
		add_action( 'admin_post_wpnl_send_report', array( $this, 'handle_send_report' ) );
		add_action( 'admin_post_wpnl_bgscan', array( $this, 'handle_bgscan' ) );
		add_action( 'admin_post_wpnl_check_updates', array( $this, 'handle_check_updates' ) );
		add_action( 'admin_post_wpnl_bgscan_csv', array( $this, 'handle_bgscan_csv' ) );
		add_action( 'admin_post_wpnl_bgscan_seen', array( $this, 'handle_bgscan_seen' ) );
		add_action( 'admin_post_wpnl_robots', array( 'WPNL_Robots_Fix', 'handle_refresh' ) );
		add_action( 'wp_ajax_wpnl_scan_page', array( $this, 'ajax_scan_page' ) );
		add_action( 'wp_ajax_wpnl_preview', array( $this, 'ajax_preview' ) );
		add_action( 'wp_ajax_wpnl_bgscan_step', array( $this, 'ajax_bgscan_step' ) );
		add_action( 'wp_ajax_wpnl_checkup', array( $this, 'ajax_checkup' ) );
		add_action( 'wp_ajax_wpnl_check_old', array( $this, 'ajax_check_old' ) );
		add_action( 'wp_ajax_wpnl_home_count', array( $this, 'ajax_home_count' ) );
		add_action( 'admin_bar_menu', array( $this, 'admin_bar' ), 999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_bar_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_notices', array( $this, 'welcome_notice' ) );
		add_action( 'admin_notices', array( $this, 'bgscan_notice' ) );
	}

	/** Menu item. */
	public function menu() {
		add_options_page( 'WPNoinlink', 'WPNoinlink', 'manage_options', 'wpnoinlink', array( $this, 'render' ) );
	}

	/** Register the option. */
	public function register() {
		register_setting(
			'wpnl_group',
			WPNL_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => WPNL_Settings::defaults(),
			)
		);
	}

	/**
	 * Admin assets for the tools tab.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( $hook ) {
		if ( 'settings_page_wpnoinlink' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wpnl-admin', WPNL_URL . 'assets/css/admin.css', array(), WPNL_VERSION );
		wp_enqueue_script( 'wpnl-admin', WPNL_URL . 'assets/js/admin.js', array(), WPNL_VERSION, true );
		wp_localize_script(
			'wpnl-admin',
			'wpnlAdmin',
			array(
				'ajax'    => admin_url( 'admin-ajax.php' ),
				'home'    => home_url( '/' ),
				'nonce'   => wp_create_nonce( 'wpnl_scan' ),
				'preview' => wp_create_nonce( 'wpnl_preview' ),
				'checkup' => wp_create_nonce( 'wpnl_checkup' ),
				'classes' => (string) WPNL_Settings::value( 'classes' ),
				'i18n'    => array(
					'pv_loading' => __( 'Checking the page …', 'wpnoinlink' ),
					/* translators: 1: links hidden with the form as it is now, 2: links on the page */
					'pv_result'  => __( '%1$d of %2$d links on this page will be hidden', 'wpnoinlink' ),
					/* translators: %d: links hidden with the saved settings */
					'pv_saved'   => __( 'saved settings: %d', 'wpnoinlink' ),
					'pv_added'   => __( 'Newly hidden', 'wpnoinlink' ),
					'pv_removed' => __( 'No longer hidden', 'wpnoinlink' ),
					'pv_hidden'  => __( 'Hidden addresses on this page, for example', 'wpnoinlink' ),
					'pv_safe'    => __( 'None of the checked important pages (home, shop, categories, products, posts) is hidden.', 'wpnoinlink' ),
					/* translators: 1: hidden links, 2: links on the page */
					'pv_setup'   => __( '%1$d of %2$d links on this page are hidden', 'wpnoinlink' ),
					'pv_fix'     => __( 'Add an exception for them in the settings, or choose “Dry run first” in the next step.', 'wpnoinlink' ),
					'copied'     => __( 'Copied.', 'wpnoinlink' ),
					'copy_hand'  => __( 'The text is selected; copy it with Ctrl+C (⌘C on a Mac).', 'wpnoinlink' ),
					'pv_error'   => __( 'The page could not be loaded.', 'wpnoinlink' ),
					'err_time'   => __( 'The server did not answer in time. Try again in a minute, or choose another page.', 'wpnoinlink' ),
					/* translators: %d: HTTP status code, for example 403 */
					'err_block'  => __( 'The server refused the request (error %d). The usual cause is a firewall: ask your host to allow admin-ajax.php for administrators.', 'wpnoinlink' ),
					/* translators: %d: HTTP status code, for example 500 */
					'err_server' => __( 'The server reported an error (%d). The error log of your host says more.', 'wpnoinlink' ),
					'err_login'  => __( 'This page has been open for too long. Reload it and try again.', 'wpnoinlink' ),
					'err_answer' => __( 'The answer of the server could not be read.', 'wpnoinlink' ),
					/* translators: 1: number of the page, 2: number of pages */
					'cu_running' => __( 'Checking page %1$d of %2$d …', 'wpnoinlink' ),
					/* translators: 1: checked items without a problem, 2: checked items */
					'cu_done'    => __( 'Finished: %1$d of %2$d are fine.', 'wpnoinlink' ),
					'cu_ok'      => __( 'Fine', 'wpnoinlink' ),
					'cu_warn'    => __( 'Have a look', 'wpnoinlink' ),
					'cu_bad'     => __( 'Problem', 'wpnoinlink' ),
					'pv_risky'   => __( 'Careful: these important pages would be hidden too', 'wpnoinlink' ),
					'scanning' => __( 'Scanning', 'wpnoinlink' ),
					'none'     => __( 'No suspicious links found; all parameter links are converted.', 'wpnoinlink' ),
					'done'     => __( 'Scan finished; analysing …', 'wpnoinlink' ),
					'failed'   => __( 'Failed pages', 'wpnoinlink' ),
					'reset'    => __( 'Restore all settings to the recommended WooCommerce defaults? Your custom rules will be removed.', 'wpnoinlink' ),
					/* translators: 1: scanned pages, 2: pages in the sitemap, 3: links found */
					'bg_progress' => __( '%1$d of %2$d pages scanned, %3$d visible links found.', 'wpnoinlink' ),
					'bg_running'  => __( 'Scanning … keep this page open.', 'wpnoinlink' ),
					'bg_done'     => __( 'Finished. Loading the suggestions …', 'wpnoinlink' ),
					/* translators: 1: URLs checked, 2: URLs to check */
					'old_running' => __( 'Checking … %1$d of %2$d', 'wpnoinlink' ),
					/* translators: 1: URLs without a problem, 2: checked URLs */
					'old_done'    => __( '%1$d of %2$d checked URLs are fine.', 'wpnoinlink' ),
					'old_failed'  => __( 'The check was interrupted. Reload the page and try again.', 'wpnoinlink' ),
					'bg_error'    => __( 'The scan step failed; it will try again in a few seconds.', 'wpnoinlink' ),
				),
				'bgscan'  => wp_create_nonce( 'wpnl_bgscan_step' ),
				'old'     => wp_create_nonce( 'wpnl_check_old' ),
				'bgdone'  => admin_url( 'options-general.php?page=wpnoinlink&tab=tools&wpnl_bg=1#wpnl-suggestions' ),
			)
		);
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param mixed $in Input.
	 * @return array
	 */
	public function sanitize( $in ) {
		$in       = is_array( $in ) ? $in : array();
		$defaults = WPNL_Settings::defaults();
		$out      = array();

		$old      = WPNL_Settings::get();

		// "Restore recommended WooCommerce settings" button.
		if ( ! empty( $in['_reset'] ) ) {
			self::settings_error( 'wpnl_reset', __( 'Recommended WooCommerce settings restored.', 'wpnoinlink' ), 'updated' );
			WPNL_Settings::flush();
			WPNL_Rules::reset();
			WPNL_Stats::event( 'reset' );
			WPNL_History::$source = 'reset';
			return self::keep_ip( $defaults, $old );
		}

		foreach ( $defaults as $key => $default ) {
			if ( is_int( $default ) ) {
				$out[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
			}
		}

		$valid_presets  = array_keys( WPNL_Settings::presets() );
		$out['presets'] = array_values( array_intersect( (array) ( $in['presets'] ?? array() ), $valid_presets ) );

		$out['paged_noindex'] = array_values( array_intersect( array_keys( WPNL_Settings::paged_sections() ), array_map( 'strval', (array) ( $in['paged_noindex'] ?? array() ) ) ) );

		$out['output_tag'] = in_array( $in['output_tag'] ?? '', array( 'a', 'span', 'button' ), true ) ? $in['output_tag'] : $defaults['output_tag'];

		foreach ( array( 'custom_rules', 'exclude_rules' ) as $key ) {
			$text = sanitize_textarea_field( (string) ( $in[ $key ] ?? '' ) );
			foreach ( WPNL_Settings::lines( $text ) as $line ) {
				if ( 0 === stripos( $line, 'regex:' ) && null === WPNL_Rules::compile_rule( $line ) ) {
					self::settings_error( 'bad_regex', __( 'Invalid regular expression, ignored:', 'wpnoinlink' ) . ' ' . esc_html( $line ) );
				}
			}
			$out[ $key ] = $text;
		}

		$out['allowed_params'] = isset( $in['allowed_params'] ) ? implode( "\n", WPNL_Settings::param_names( sanitize_textarea_field( (string) $in['allowed_params'] ) ) ) : $defaults['allowed_params'];

		$out['classes'] = sanitize_text_field( (string) ( $in['classes'] ?? '' ) );

		$out['ui_language'] = in_array( $in['ui_language'] ?? '', array( 'fa_IR', 'en_US' ), true ) ? $in['ui_language'] : '';

		// Not in the settings form: the form of the Googlebot report tab sets them.
		$ip                = isset( $in['ip_header'] ) ? $in : $old;
		$out['ip_header']  = WPNL_Crawl_Log::header_name( $ip['ip_header'] );
		$out['ip_proxies'] = implode( "\n", WPNL_Crawl_Log::parse_ranges( $ip['ip_proxies'] ?? '' )[0] );

		$email               = sanitize_email( (string) ( $in['report_email'] ?? '' ) );
		$out['report_email'] = is_email( $email ) ? $email : '';

		if ( $out['dry_run'] && empty( $old['dry_run'] ) ) {
			WPNL_Stats::reset_dry();
			WPNL_Stats::event( 'dry_on' );
		} elseif ( ! $out['dry_run'] && ! empty( $old['dry_run'] ) ) {
			WPNL_Stats::event( 'dry_off' );
		}
		WPNL_Stats::event( 'settings' );

		// Warn (but still save) when the new rules hide important pages.
		if ( $out['risk_warning'] && class_exists( 'WPNL_Guard' ) ) {
			$guard = WPNL_Guard::check( array_merge( $defaults, $out ) );
			if ( $guard['risky'] || $guard['seo'] ) {
				// WordPress leaves out its own message as soon as there is another one.
				self::settings_error( 'wpnl_saved', __( 'The settings were saved.', 'wpnoinlink' ), 'success' );
			}
			if ( $guard['risky'] ) {
				self::settings_error( 'wpnl_risky', WPNL_Guard::message( $guard['risky'] ), 'warning' );
			}
			if ( $guard['seo'] ) {
				self::settings_error( 'wpnl_seo', WPNL_Guard::seo_message( $guard['seo'] ), 'info' );
			}
		}

		WPNL_Settings::flush();
		WPNL_Rules::reset();
		delete_site_transient( 'update_plugins' );
		delete_transient( 'wpnl_gh_release' );
		return $out;
	}

	/**
	 * Settings with the CDN settings of this site: a reset or the backup of another site
	 * says nothing about the network this site is in.
	 *
	 * @param array $settings New settings.
	 * @param array $old      Settings of this site.
	 * @return array
	 */
	private static function keep_ip( array $settings, array $old ) {
		return array_merge( $settings, array_intersect_key( $old, array_flip( array( 'ip_header', 'ip_proxies' ) ) ) );
	}

	/**
	 * Text direction of the plugin screens: follows the plugin language, not only the site.
	 *
	 * @return string rtl|ltr
	 */
	public static function dir() {
		return wpnl_ui_dir();
	}

	/**
	 * add_settings_error() when available (it is not loaded in WP-CLI).
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param string $type    Type.
	 */
	private static function settings_error( $code, $message, $type = 'error' ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( WPNL_OPTION, $code, $message, $type );
		}
	}

	/**
	 * Rule fields of the (unsaved) settings form, sanitized like on save.
	 *
	 * @param array $in Form values.
	 * @return array
	 */
	private static function rule_fields( array $in ) {
		return array(
			'other_params'   => empty( $in['other_params'] ) ? 0 : 1,
			'allowed_params' => sanitize_textarea_field( (string) ( $in['allowed_params'] ?? '' ) ),
			'presets'        => array_values( array_intersect( array_map( 'strval', (array) ( $in['presets'] ?? array() ) ), array_keys( WPNL_Settings::presets() ) ) ),
			'custom_rules'   => sanitize_textarea_field( (string) ( $in['custom_rules'] ?? '' ) ),
			'exclude_rules'  => sanitize_textarea_field( (string) ( $in['exclude_rules'] ?? '' ) ),
			'classes'        => sanitize_text_field( (string) ( $in['classes'] ?? '' ) ),
			'external'       => empty( $in['external'] ) ? 0 : 1,
		);
	}

	/* ---------------------------------------------------------------------
	 * Handlers
	 * ------------------------------------------------------------------- */

	/** Capability + nonce guard for admin-post handlers. */
	private function guard( $action ) {
		$this->can_manage();
		check_admin_referer( $action );
	}

	/** Stop unless the user may change the settings. */
	private function can_manage() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission.', 'wpnoinlink' ) );
		}
	}

	/**
	 * Redirect back to a tab with a message key.
	 *
	 * @param string $tab    Tab.
	 * @param string $msg    Message key.
	 * @param string $anchor Optional #fragment to scroll to.
	 */
	private function back( $tab, $msg, $anchor = '' ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'wpnoinlink', 'tab' => $tab, 'wpnl_msg' => $msg ), admin_url( 'options-general.php' ) ) . $anchor );
		exit;
	}

	/** Check of old URLs: without a key a random choice, with a key the answer of that URL. */
	public function ajax_check_old() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		check_ajax_referer( 'wpnl_check_old', 'nonce' );
		$c    = WPNL_Cleanup::get();
		$urls = array();
		foreach ( $c ? WPNL_Cleanup::pending( $c ) : array() as $url ) {
			$urls[ WPNL_Cleanup::key( $url ) ] = $url;
		}
		$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		if ( '' === $key ) {
			$keys = array_map( 'strval', array_keys( $urls ) );
			shuffle( $keys );
			wp_send_json_success( array_slice( $keys, 0, 10 ) );
		}
		if ( ! isset( $urls[ $key ] ) ) {
			wp_send_json_error( 'unknown' ); // Only URLs of the clean-up are opened.
		}
		wp_send_json_success( array( 'url' => rawurldecode( $urls[ $key ] ) ) + WPNL_Cleanup::check_url( $urls[ $key ] ) );
	}

	/**
	 * Path of an uploaded file.
	 *
	 * @param string $field Form field.
	 * @return string '' when nothing usable was uploaded.
	 */
	private static function upload( $field ) {
		$path = isset( $_FILES[ $field ]['tmp_name'] ) ? sanitize_text_field( wp_unslash( $_FILES[ $field ]['tmp_name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- callers check the nonce.
		return '' !== $path && is_uploaded_file( $path ) ? $path : '';
	}

	/** Did the browser send a file that the server refused (too large)? */
	private static function upload_refused() {
		foreach ( $_FILES as $file ) { // phpcs:ignore WordPress.Security.NonceVerification -- only the error code is read.
			if ( isset( $file['error'] ) && in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE, UPLOAD_ERR_PARTIAL ), true ) ) {
				return true;
			}
		}
		// Over post_max_size PHP drops the whole form.
		return isset( $_SERVER['REQUEST_METHOD'], $_SERVER['CONTENT_LENGTH'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && (int) $_SERVER['CONTENT_LENGTH'] > 0 && ! $_POST; // phpcs:ignore WordPress.Security.NonceVerification -- nothing is read from the form.
	}

	/** Start, extend or delete the clean-up of old URLs. */
	public function handle_cleanup() {
		$this->guard( 'wpnl_cleanup' );
		if ( isset( $_POST['wpnl_delete'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard().
			WPNL_Cleanup::clear();
			$this->back( 'tools', 'cleanup_deleted', '#wpnl-cleanup' );
		}
		$path = self::upload( 'wpnl_old' );
		$text = $path ? WPNL_Import::text( $path ) : null;
		$urls = null === $text ? array() : array_filter( WPNL_Analyzer::extract_urls( $text ), array( 'WPNL_Rules', 'is_internal' ) );
		if ( ! $urls ) {
			$this->back( 'tools', self::upload_refused() ? 'upload_large' : 'cleanup_empty', '#wpnl-cleanup' );
		}
		WPNL_Cleanup::add( $urls );
		WPNL_Exports::record( WPNL_Import::report( $path ) );
		$this->back( 'tools', 'cleanup_started', '#wpnl-cleanup' );
	}

	/** Remember a Search Console export only for the comparison. */
	public function handle_export_add() {
		$this->guard( 'wpnl_export_add' );
		$path = self::upload( 'wpnl_export' );
		if ( $path && '' !== WPNL_Exports::record( WPNL_Import::report( $path ) ) ) {
			$this->back( 'tools', 'export_added', '#wpnl-exports' );
		}
		$this->back( 'tools', self::upload_refused() ? 'upload_large' : 'export_unknown', '#wpnl-exports' );
	}

	/** Delete the numbers of one Search Console reason. */
	public function handle_export_forget() {
		$this->guard( 'wpnl_export_forget' );
		WPNL_Exports::forget( isset( $_POST['wpnl_key'] ) ? sanitize_key( wp_unslash( $_POST['wpnl_key'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard().
		$this->back( 'tools', 'export_forgotten', '#wpnl-exports' );
	}

	/** Compare a Performance export with the rules, or forget it. */
	public function handle_clicks() {
		$this->guard( 'wpnl_clicks' );
		if ( isset( $_POST['wpnl_delete'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard().
			WPNL_Clicks::forget();
			$this->back( 'tools', 'clicks_deleted', '#wpnl-clicks' );
		}
		$path = self::upload( 'wpnl_performance' );
		if ( $path && WPNL_Clicks::record( WPNL_Import::performance( $path ) ) ) {
			$this->back( 'tools', 'clicks_added', '#wpnl-clicks' );
		}
		$this->back( 'tools', self::upload_refused() ? 'upload_large' : 'clicks_unknown', '#wpnl-clicks' );
	}

	/** Exceptions for the selected pages with clicks. */
	public function handle_clicks_keep() {
		$this->can_manage();
		check_admin_referer( 'wpnl_clicks_keep' );
		$keys = isset( $_POST['wpnl_keys'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['wpnl_keys'] ) ) : array();
		$this->back( 'tools', WPNL_Clicks::add_exceptions( $keys ) ? 'clicks_kept' : 'clicks_none', '#wpnl-clicks' );
	}

	/** Check the noindex of a few hidden URLs now. */
	public function handle_watch() {
		$this->guard( 'wpnl_watch' );
		$this->back( 'tools', WPNL_Watch::run( true ) ? 'watch_done' : 'watch_empty', '#wpnl-watch' );
	}

	/** Buttons of the setup. */
	public function handle_setup() {
		$this->guard( 'wpnl_setup' );
		$msg = WPNL_Setup::apply( isset( $_POST['wpnl_do'] ) ? sanitize_key( wp_unslash( $_POST['wpnl_do'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification -- checked in guard().
		if ( 'step' === $msg ) {
			wp_safe_redirect( WPNL_Setup::url( 2 ) );
			exit;
		}
		$this->back( 'settings', $msg );
	}

	/** Append suggested rules to the custom rules. */
	public function handle_add_rules() {
		$this->can_manage();
		check_admin_referer( 'wpnl_add_rules' );
		$new = isset( $_POST['rules'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['rules'] ) ) : array();
		WPNL_Analyzer::add_rules( $new, 'rules' );
		$this->back( 'settings', 'rules_added' );
	}

	/** Where the address of a visitor comes from (Googlebot report tab). */
	public function handle_ip() {
		$this->can_manage();
		check_admin_referer( 'wpnl_ip' );
		$header = WPNL_Crawl_Log::header_name( isset( $_POST['wpnl_ip_header'] ) ? sanitize_text_field( wp_unslash( $_POST['wpnl_ip_header'] ) ) : '' );
		$ranges = WPNL_Crawl_Log::parse_ranges( isset( $_POST['wpnl_ip_proxies'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wpnl_ip_proxies'] ) ) : '' );
		if ( '' !== $header && ( ! $ranges[0] || $ranges[1] ) ) {
			$this->back( 'crawl', 'ip_invalid', '#wpnl-google' );
		}
		$s               = WPNL_Settings::get();
		$s['ip_header']  = $header;
		$s['ip_proxies'] = '' === $header ? '' : implode( "\n", $ranges[0] );
		update_option( WPNL_OPTION, $s );
		delete_option( WPNL_Crawl_Log::SEEN_OPTION );
		$this->back( 'crawl', 'ip_saved', '#wpnl-google' );
	}

	/** Download settings as JSON. */
	public function handle_export() {
		$this->guard( 'wpnl_export' );
		$data = array(
			'plugin'   => 'wpnoinlink',
			'version'  => WPNL_VERSION,
			'settings' => WPNL_Settings::get(),
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=wpnoinlink-settings-' . gmdate( 'Y-m-d' ) . '.json' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/** Import settings from JSON (file or pasted). */
	public function handle_import() {
		$this->can_manage();
		check_admin_referer( 'wpnl_import' );
		$json = '';
		if ( ! empty( $_FILES['wpnl_file']['tmp_name'] ) && is_uploaded_file( $_FILES['wpnl_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$json = WPNL_Settings::clean_text( file_get_contents( $_FILES['wpnl_file']['tmp_name'], false, null, 0, 1048576 ) ); // phpcs:ignore
		} elseif ( ! empty( $_POST['wpnl_json'] ) ) {
			$json = WPNL_Settings::clean_text( wp_unslash( $_POST['wpnl_json'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by clean_text().
		}
		$data = json_decode( $json, true );
		if ( is_array( $data ) && isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$data = $data['settings'];
		}
		if ( ! is_array( $data ) || ! $data ) {
			$this->back( 'tools', 'import_failed' );
		}
		unset( $data['_reset'] );
		// update_option runs sanitize() on the merged array.
		WPNL_History::$source = 'import';
		update_option( WPNL_OPTION, self::keep_ip( array_merge( WPNL_Settings::defaults(), $data ), WPNL_Settings::get() ) );
		WPNL_Stats::event( 'import' );
		$this->back( 'tools', 'imported' );
	}

	/** Put back the settings as they were before a change of the history. */
	public function handle_restore() {
		$this->guard( 'wpnl_restore' );
		$t = isset( $_POST['t'] ) ? absint( $_POST['t'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().
		$this->back( 'tools', WPNL_History::restore( $t ) ? 'restored' : 'restore_failed', '#wpnl-history' );
	}

	/** Clear the Googlebot log. */
	public function handle_clear_log() {
		$this->guard( 'wpnl_clear_log' );
		WPNL_Crawl_Log::clear();
		$this->back( 'crawl', 'log_cleared' );
	}

	/** Send the weekly report now (test). */
	public function handle_send_report() {
		$this->guard( 'wpnl_send_report' );
		$this->back( 'settings', WPNL_Report::send( true ) ? 'report_sent' : 'report_failed' );
	}

	/** Check GitHub for a new version now. */
	public function handle_check_updates() {
		$this->guard( 'wpnl_check_updates' );
		$rel = class_exists( 'WPNL_Updater' ) ? WPNL_Updater::refresh() : array();
		if ( ! $rel ) {
			$this->back( 'settings', 'update_failed' );
		}
		$this->back( 'settings', version_compare( $rel['version'], WPNL_VERSION, '>' ) ? 'update_found' : 'update_none' );
	}

	/** Start or reset the background scan. */
	public function handle_bgscan() {
		$this->guard( 'wpnl_bgscan' );
		if ( isset( $_POST['wpnl_reset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			WPNL_BgScan::reset();
			$this->back( 'tools', 'bgscan_reset' );
		}
		WPNL_BgScan::start();
		WPNL_BgScan::sync( true );
		WPNL_BgScan::tick( 2 ); // Read the sitemap and the first pages right away.
		$this->back( 'tools', 'bgscan_started', '#wpnl-bgscan' );
	}

	/** Download the links of the background scan as CSV. */
	public function handle_bgscan_csv() {
		$this->guard( 'wpnl_bgscan_csv' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=wpnoinlink-scan-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 mark so spreadsheet apps show Persian URLs.
		foreach ( WPNL_BgScan::csv_rows() as $row ) {
			fputcsv( $out, $row, ',', '"', '\\' );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- streaming the download.
		exit;
	}

	/** Hide the "background scan finished" notice. */
	public function handle_bgscan_seen() {
		$this->guard( 'wpnl_bgscan_seen' );
		WPNL_BgScan::mark_seen();
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/** Notice on other admin screens when the background scan has finished. */
	public function bgscan_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! WPNL_BgScan::unseen() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'settings_page_wpnoinlink' === $screen->id ) {
			return;
		}
		$s       = WPNL_BgScan::state();
		$result  = WPNL_BgScan::suggestions();
		$open    = 0;
		foreach ( $result ? $result['items'] : array() as $item ) {
			$open += $item['covered'] < $item['count'] ? 1 : 0;
		}
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=wpnl_bgscan_seen' ), 'wpnl_bgscan_seen' );
		?>
		<div class="notice notice-info" dir="<?php echo esc_attr( self::dir() ); ?>">
			<p><strong><?php esc_html_e( 'WPNoinlink: the background scan has finished.', 'wpnoinlink' ); ?></strong>
			<?php
			if ( ! empty( $s['nomap'] ) ) {
				echo ' ' . esc_html__( 'No XML sitemap was found (wp-sitemap.xml or sitemap_index.xml), so there was nothing to scan.', 'wpnoinlink' );
			} else {
				/* translators: 1: scanned pages, 2: visible links, 3: suggested rules */
				echo ' ' . esc_html( sprintf( __( '%1$d pages scanned, %2$d visible links found, %3$d rule suggestions.', 'wpnoinlink' ), $s['done'], count( $s['links'] ), $open ) );
				self::new_count_text();
				self::leak_count_text();
			}
			?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=tools&wpnl_bg=1#wpnl-suggestions' ) ); ?>"><?php esc_html_e( 'Show rule suggestions', 'wpnoinlink' ); ?></a>
				<a class="button" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'wpnoinlink' ); ?></a>
			</p>
		</div>
		<?php
	}

	/** Hide the welcome notice. */
	public function handle_dismiss_welcome() {
		$this->guard( 'wpnl_dismiss_welcome' );
		delete_option( 'wpnl_welcome' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/** First-run notice after activation, with the detected theme/plugins. */
	public function welcome_notice() {
		if ( ! get_option( 'wpnl_welcome' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'settings_page_wpnoinlink' === $screen->id ) {
			return;
		}
		$names   = wp_list_pluck( WPNL_Detector::detect(), 'name' );
		$missing = count( WPNL_Detector::missing_rules() );
		$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=wpnl_dismiss_welcome' ), 'wpnl_dismiss_welcome' );
		?>
		<div class="notice notice-info">
			<p><strong><?php esc_html_e( 'WPNoinlink is active with the recommended WooCommerce settings.', 'wpnoinlink' ); ?></strong>
			<?php
			if ( $names ) {
				/* translators: %s: list of detected themes and plugins */
				echo ' ' . esc_html( sprintf( __( 'Detected on your site: %s.', 'wpnoinlink' ), implode( ', ', $names ) ) );
			}
			if ( $missing ) {
				/* translators: %d: number of suggested rules */
				echo ' ' . esc_html( sprintf( _n( '%d extra rule is suggested for them.', '%d extra rules are suggested for them.', $missing, 'wpnoinlink' ), $missing ) );
			}
			?>
			</p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'options-general.php?page=wpnoinlink' ) ); ?>"><?php echo WPNL_Setup::pending() ? esc_html__( 'Start the setup', 'wpnoinlink' ) : esc_html__( 'Review the settings', 'wpnoinlink' ); ?></a>
				<a class="button" href="<?php echo esc_url( $dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'wpnoinlink' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * AJAX: live preview. Counts the links of one page that the saved settings and the
	 * unsaved form would hide, and lists the difference.
	 */
	public function ajax_preview() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		check_ajax_referer( 'wpnl_preview', 'nonce' );
		$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : '';
		// Links of the page as the browser read them. Without them the server opens the page itself.
		$html = isset( $_POST['links'] ) ? WPNL_Converter::links_html( self::posted_json( 'links' ) ) : '';
		// Unsaved settings form: decoded, then every value is cleaned and only the rule fields are used.
		$form = self::posted_json( 'form' );
		// The setup has no form: it shows what the saved settings do.
		$fields = $form ? self::rule_fields( $form ) : null;
		if ( ! isset( $_POST['links'] ) ) {
			if ( ! WPNL_Rules::is_internal( $url ) ) {
				wp_send_json_error( 'url' );
			}
			$res = wp_remote_get( $url, array( 'timeout' => 30, 'redirection' => 3, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
			if ( is_wp_error( $res ) ) {
				wp_send_json_error( __( 'The server could not open the page:', 'wpnoinlink' ) . ' ' . $res->get_error_message() );
			}
			if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				wp_send_json_error( __( 'The server could not open the page:', 'wpnoinlink' ) . ' HTTP ' . (int) wp_remote_retrieve_response_code( $res ) );
			}
			$html = (string) wp_remote_retrieve_body( $res );
		}
		$html  = WPNL_Converter::unconvert( substr( $html, 0, 4 * MB_IN_BYTES ) );
		$total = preg_match_all( '~<a\s[^>]*\bhref\s*=~i', $html );

		$saved = self::preview_run( $html, null );
		$draft = null === $fields ? $saved : self::preview_run( $html, $fields );

		$guard = null === $fields || WPNL_Settings::value( 'risk_warning' ) ? WPNL_Guard::check( $fields ) : null;

		arsort( $draft['rules'] );
		wp_send_json_success(
			array(
				'total'   => (int) $total,
				'saved'   => $saved['count'],
				'draft'   => $draft['count'],
				'rules'   => array_slice( $draft['rules'], 0, 12, true ),
				'added'   => array_slice( array_values( array_diff( $draft['hrefs'], $saved['hrefs'] ) ), 0, 8 ),
				'removed' => array_slice( array_values( array_diff( $saved['hrefs'], $draft['hrefs'] ) ), 0, 8 ),
				'hidden'  => null === $fields ? array_slice( $saved['hrefs'], 0, 8 ) : array(),
				'risky'   => $guard ? array_slice( array_merge( $guard['risky'], $draft['products'] ), 0, 8 ) : array(),
				'seo'     => $guard ? WPNL_Guard::seo_message( $guard['seo'] ) : '',
			)
		);
	}

	/**
	 * Convert the HTML with the saved settings (null) or with overridden rule fields.
	 *
	 * @param string     $html   HTML.
	 * @param array|null $fields Rule fields.
	 * @return array{count:int,rules:array,hrefs:array,products:array}
	 */
	private static function preview_run( $html, $fields ) {
		if ( null !== $fields ) {
			WPNL_Settings::override( $fields );
		}
		WPNL_Rules::reset();
		$conv      = new WPNL_Converter();
		$conv->dry = false;
		$conv->convert( $html );
		$hrefs    = array_values( array_unique( $conv->hrefs ) );
		$products = WPNL_Guard::hidden_products( $html, $hrefs );
		WPNL_Settings::flush();
		WPNL_Rules::reset();
		return array(
			'count'    => $conv->count,
			'rules'    => $conv->rule_hits,
			'hrefs'    => $hrefs,
			'products' => $products,
		);
	}

	/**
	 * A JSON object or list sent by admin.js. Every value is cleaned.
	 *
	 * @param string $name Name of the field.
	 * @return array
	 */
	private static function posted_json( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- the callers check the nonce; sanitized by clean_text().
		$data = isset( $_POST[ $name ] ) ? json_decode( WPNL_Settings::clean_text( wp_unslash( $_POST[ $name ] ) ), true ) : array();
		return is_array( $data ) ? map_deep( $data, array( 'WPNL_Settings', 'clean_text' ) ) : array();
	}

	/** AJAX: the site check. Without a page the list of pages, with one its result. */
	public function ajax_checkup() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		check_ajax_referer( 'wpnl_checkup', 'nonce' );
		$pages = WPNL_Checkup::pages();
		$key   = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		if ( '' === $key ) {
			wp_send_json_success( WPNL_Checkup::start( $pages ) );
		}
		if ( ! isset( $pages[ $key ] ) ) {
			wp_send_json_error( 'unknown' ); // Only pages of the list are opened.
		}
		$page = isset( $_POST['page'] ) ? WPNL_Checkup::from_browser( self::posted_json( 'page' ) ) : null;
		$copy = isset( $_POST['copy'] ) ? WPNL_Checkup::from_browser( self::posted_json( 'copy' ) ) : null;
		wp_send_json_success( WPNL_Checkup::check( $key, $pages[ $key ], $page, $copy ) );
	}

	/** AJAX: one step of the background scan, driven by the "Scan now" button. */
	public function ajax_bgscan_step() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		check_ajax_referer( 'wpnl_bgscan_step', 'nonce' );
		if ( ! WPNL_Settings::value( 'bg_scan' ) ) {
			wp_send_json_error( 'off' );
		}
		WPNL_BgScan::tick( 5, 15 );
		$s = WPNL_BgScan::state();
		wp_send_json_success(
			array(
				'status' => $s['status'],
				'done'   => (int) $s['done'],
				'total'  => (int) $s['total'],
				'links'  => count( $s['links'] ),
				'nomap'  => ! empty( $s['nomap'] ),
			)
		);
	}

	/**
	 * Hidden links on the home page with the saved settings, cached for 12 hours
	 * (cleared when the settings are saved).
	 *
	 * @param bool $refresh Count again now.
	 * @return array{hidden:int,total:int,warn:string}|null Null when not counted yet or the page failed.
	 */
	public static function home_count( $refresh = false ) {
		$c = get_transient( 'wpnl_home_count' );
		if ( ! $refresh ) {
			return is_array( $c ) ? $c : null;
		}
		$res = wp_remote_get( home_url( '/' ), array( 'timeout' => 15, 'redirection' => 3, 'sslverify' => apply_filters( 'https_local_ssl_verify', false ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core WordPress filter.
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$html = WPNL_Converter::unconvert( substr( (string) wp_remote_retrieve_body( $res ), 0, 4 * MB_IN_BYTES ) );
		$run  = self::preview_run( $html, null );
		$c    = array(
			'hidden' => (int) $run['count'],
			'total'  => (int) preg_match_all( '~<a\s[^>]*\bhref\s*=~i', $html ),
			'warn'   => WPNL_Settings::value( 'risk_warning' ) ? WPNL_Guard::products_message( $run['products'] ) : '',
		);
		set_transient( 'wpnl_home_count', $c, 12 * HOUR_IN_SECONDS );
		return $c;
	}

	/** AJAX: count the hidden links of the home page (admin bar and settings header). */
	public function ajax_home_count() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		check_ajax_referer( 'wpnl_home_count', 'nonce' );
		$c = self::home_count( true );
		if ( null === $c ) {
			wp_send_json_error( 'page' );
		}
		wp_send_json_success( $c );
	}

	/**
	 * Admin-bar counter on admin screens: hidden links of the home page (the per-page
	 * counter is shown on the site itself).
	 *
	 * @param WP_Admin_Bar $bar Admin bar.
	 */
	public function admin_bar( $bar ) {
		if ( ! is_admin() || ! WPNL_Settings::value( 'adminbar' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$c   = self::home_count();
		$dry = WPNL_Settings::value( 'dry_run' ) ? ' (' . esc_html__( 'dry run', 'wpnoinlink' ) . ')' : '';
		$bar->add_node(
			array(
				'id'    => 'wpnoinlink',
				'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="wpnl-ab-label">WPNoinlink' . $dry . ': </span><span class="wpnl-ab-count">' . ( $c ? (int) $c['hidden'] : '…' ) . '</span><span class="wpnl-ab-label"> ' . esc_html__( 'hidden links on the home page', 'wpnoinlink' ) . '</span>',
				'href'  => admin_url( 'options-general.php?page=wpnoinlink' ),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'wpnoinlink',
				'id'     => 'wpnoinlink-home',
				'title'  => esc_html__( 'Open the site to see the counter of each page', 'wpnoinlink' ),
				'href'   => home_url( '/' ),
			)
		);
	}

	/**
	 * Icon of the admin-bar counter, and the script that counts the home page when the
	 * number is not cached yet.
	 */
	public function admin_bar_assets() {
		if ( ! WPNL_Settings::value( 'adminbar' ) || ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_add_inline_style(
			'admin-bar',
			'#wpadminbar #wp-admin-bar-wpnoinlink .ab-icon:before{content:"\\f530";top:2px}'
			. '@media screen and (max-width:782px){#wpadminbar li#wp-admin-bar-wpnoinlink{display:block}'
			. '#wpadminbar #wp-admin-bar-wpnoinlink>.ab-item{display:flex;align-items:center;gap:2px;padding:0 6px;font-size:14px;width:auto;text-indent:0}'
			. '#wpadminbar #wp-admin-bar-wpnoinlink .ab-icon{margin:0;width:auto}#wpadminbar #wp-admin-bar-wpnoinlink .ab-icon:before{top:0;font-size:22px}'
			. '#wpadminbar #wp-admin-bar-wpnoinlink .wpnl-ab-label{display:none}}'
		);
		if ( null !== self::home_count() ) {
			return;
		}
		$data = array(
			'ajax'   => admin_url( 'admin-ajax.php' ),
			'nonce'  => wp_create_nonce( 'wpnl_home_count' ),
			/* translators: 1: hidden links, 2: links on the home page */
			'result' => __( 'On the home page %1$d of %2$d links are hidden.', 'wpnoinlink' ),
			'error'  => __( 'The home page could not be loaded to count the hidden links.', 'wpnoinlink' ),
		);
		wp_add_inline_script(
			'admin-bar',
			'(function(c){var b=new FormData();b.append("action","wpnl_home_count");b.append("nonce",c.nonce);'
			. 'fetch(c.ajax,{method:"POST",credentials:"same-origin",body:b}).then(function(r){return r.json();}).then(function(j){'
			. 'var ok=j&&j.success,d=ok?j.data:null;'
			. 'document.querySelectorAll(".wpnl-ab-count").forEach(function(e){e.textContent=ok?d.hidden:"–";});'
			. 'var h=document.getElementById("wpnl-home-count");if(h){h.textContent=ok?c.result.replace("%1$d",d.hidden).replace("%2$d",d.total):c.error;}'
			. 'var w=document.getElementById("wpnl-home-warn");if(w&&ok&&d.warn){w.textContent=d.warn;w.hidden=false;}'
			. '}).catch(function(){});})(' . wp_json_encode( $data ) . ');'
		);
	}

	/** AJAX: scan one page of the site. */
	public function ajax_scan_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'forbidden', 403 );
		}
		check_ajax_referer( 'wpnl_scan', 'nonce' );
		$url   = esc_url_raw( wp_unslash( $_POST['url'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$links = WPNL_Analyzer::scan_page( $url );
		if ( is_wp_error( $links ) ) {
			wp_send_json_error( $links->get_error_message() );
		}
		wp_send_json_success( array( 'links' => $links ) );
	}

	/* ---------------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------------- */

	/**
	 * Checkbox row helper.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $help  Help text.
	 */
	private function checkbox( $key, $label, $help = '' ) {
		printf(
			'<label class="wpnl-switch"><input type="checkbox" name="%1$s[%2$s]" value="1" %3$s><span class="wpnl-slider" aria-hidden="true"></span><span class="wpnl-switch-text">%4$s%5$s</span></label>',
			esc_attr( WPNL_OPTION ),
			esc_attr( $key ),
			checked( 1, (int) WPNL_Settings::value( $key ), false ),
			esc_html( $label ),
			$help ? '<small dir="auto">' . esc_html( $help ) . '</small>' : ''
		);
	}

	/** Show notice from ?wpnl_msg=. */
	private function notice() {
		$msgs = array(
			'setup_on'      => array( 'success', __( 'The plugin is on. Press “Check the site” in the Tools tab to see whether everything works; the counter in the admin bar shows how many links of each page are hidden.', 'wpnoinlink' ) ),
			'setup_dry'     => array( 'success', __( 'Dry run is on: nothing changes on the site. Look at the numbers here after a few days, then switch dry run off.', 'wpnoinlink' ) ),
			'rules_added'   => array( 'success', __( 'The selected rules were added to “Custom rules”.', 'wpnoinlink' ) . ( WPNL_Settings::value( 'auto_purge' ) ? '' : ' ' . __( 'Purge the page cache so visitors get the new rules.', 'wpnoinlink' ) ) ),
			'report_sent'   => array( 'success', __( 'The report was sent.', 'wpnoinlink' ) . ' ' . WPNL_Report::recipient() ),
			'report_failed' => array( 'error', __( 'The e-mail could not be sent. Check the e-mail settings of the site (for example with an SMTP plugin).', 'wpnoinlink' ) ),
			'bgscan_started' => array( 'success', __( 'Background scan started. It runs right away while this page stays open; if you close it, the scan carries on a few pages every hour.', 'wpnoinlink' ) ),
			'bgscan_reset'  => array( 'success', __( 'Background scan stopped and cleared.', 'wpnoinlink' ) ),
			'update_found'  => array( 'success', __( 'A new version is available. Update it on the Plugins page.', 'wpnoinlink' ) ),
			'update_none'   => array( 'success', __( 'You have the latest version.', 'wpnoinlink' ) ),
			'update_failed' => array( 'error', __( 'GitHub could not be reached: the connection from your server to GitHub is slow or blocked. Try again in a few minutes.', 'wpnoinlink' ) ),
			'imported'      => array( 'success', __( 'Settings imported successfully.', 'wpnoinlink' ) ),
			'import_failed' => array( 'error', __( 'The file or JSON text is not valid.', 'wpnoinlink' ) ),
			'restored'       => array( 'success', __( 'The earlier settings were restored. This restore is in the history too, so it can be undone.', 'wpnoinlink' ) ),
			'restore_failed' => array( 'error', __( 'That version is no longer in the history.', 'wpnoinlink' ) ),
			'cleanup_started' => array( 'success', __( 'The list was read. Submit the sitemap address below in Search Console.', 'wpnoinlink' ) ),
			'cleanup_deleted' => array( 'success', __( 'The clean-up and its sitemap were deleted.', 'wpnoinlink' ) ),
			'export_added'    => array( 'success', __( 'The export was remembered. The comparison is below.', 'wpnoinlink' ) ),
			'export_unknown'  => array( 'error', __( 'This is not the Excel or zip export of a Search Console reason of this site. Open the reason in Search Console → Pages and press Export.', 'wpnoinlink' ) ),
			'export_forgotten' => array( 'success', __( 'The numbers of this reason were deleted.', 'wpnoinlink' ) ),
			'clicks_added'    => array( 'success', __( 'The export was read. The result is below.', 'wpnoinlink' ) ),
			'clicks_deleted'  => array( 'success', __( 'The numbers were deleted.', 'wpnoinlink' ) ),
			'clicks_kept'     => array( 'success', __( 'The exceptions were added. These pages stay visible to Google; purge the CDN cache too.', 'wpnoinlink' ) ),
			'clicks_none'     => array( 'error', __( 'No exception was added. Select at least one address.', 'wpnoinlink' ) ),
			'clicks_unknown'  => array( 'error', __( 'No pages of this site with clicks were found in the file. Open Search Console → Performance → Search results and press Export.', 'wpnoinlink' ) ),
			'watch_done'      => array( 'success', __( 'The check has finished. The result is below.', 'wpnoinlink' ) ),
			'watch_empty'     => array( 'error', __( 'There is nothing to check yet: upload an export to the clean-up first, and make sure link conversion and noindex are on.', 'wpnoinlink' ) ),
			'cleanup_empty'   => array( 'error', __( 'No URLs of this site were found in the file. Use the export of a Search Console report: Excel, CSV or the zip file.', 'wpnoinlink' ) ),
			/* translators: %s: size, for example 64 MB */
			'upload_large'    => array( 'error', sprintf( __( 'The file is larger than this server accepts (%s).', 'wpnoinlink' ), size_format( wp_max_upload_size() ) ) ),
			'ip_saved'      => array( 'success', __( 'Saved. The check starts again from zero; look here again after a few days.', 'wpnoinlink' ) ),
			'ip_invalid'    => array( 'error', __( 'Not saved. Enter at least one address of your CDN, such as 203.0.113.7 or 203.0.113.0/24, and nothing else.', 'wpnoinlink' ) ),
			'log_cleared'   => array( 'success', __( 'Crawl log cleared.', 'wpnoinlink' ) ),
		);
		$key  = isset( $_GET['wpnl_msg'] ) ? sanitize_key( $_GET['wpnl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $msgs[ $key ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $msgs[ $key ][0] ), esc_html( $msgs[ $key ][1] ) );
		}
		$purged = get_transient( 'wpnl_purged_' . get_current_user_id() );
		if ( is_array( $purged ) ) {
			delete_transient( 'wpnl_purged_' . get_current_user_id() );
			/* translators: %s: names of cache plugins */
			$text = sprintf( __( 'Page cache purged automatically: %s.', 'wpnoinlink' ), implode( ', ', $purged ) );
			printf( '<div class="notice notice-info is-dismissible"><p>%s</p></div>', esc_html( $text ) );
		}
	}

	/** Render the page. */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array(
			'settings' => __( 'Settings', 'wpnoinlink' ),
			'tools'    => __( 'Tools (analyze, scan, backup)', 'wpnoinlink' ),
			'crawl'    => __( 'Googlebot crawl report', 'wpnoinlink' ),
		);
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification
		$setup = 'setup' === $tab;
		$tab   = isset( $tabs[ $tab ] ) ? $tab : 'settings';
		$setup = $setup || ( 'settings' === $tab && WPNL_Setup::pending() );
		?>
		<div class="wrap wpnl-wrap" dir="<?php echo esc_attr( self::dir() ); ?>">
			<?php $this->render_hero(); ?>
			<h1 class="screen-reader-text">WPNoinlink</h1>
			<hr class="wp-header-end"><?php // WordPress moves the notices here, otherwise into the banner. ?>
			<?php $this->notice(); ?>
			<nav class="nav-tab-wrapper wpnl-tabs">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'wpnoinlink', 'tab' => $key ), admin_url( 'options-general.php' ) ) ); ?>" class="nav-tab <?php echo $tab === $key ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( $setup ) {
				WPNL_Setup::render( isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification
			} elseif ( 'tools' === $tab ) {
				$this->render_tools();
			} elseif ( 'crawl' === $tab ) {
				$this->render_crawl();
			} else {
				$this->render_settings();
			}
			?>
		</div>
		<?php
	}

	/** Settings tab. */
	private function render_settings() {
		delete_option( 'wpnl_welcome' );
		$s       = WPNL_Settings::get();
		$name    = WPNL_OPTION;
		$presets = WPNL_Settings::presets();
		?>
		<div class="wpnl-layout">
		<div class="wpnl-main">
			<?php $this->render_tester(); ?>

			<form method="post" action="options.php" class="wpnl-form">
				<?php settings_fields( 'wpnl_group' ); ?>

				<section class="wpnl-card wpnl-status">
					<div class="wpnl-switches">
						<?php
						$this->checkbox( 'enabled', __( 'Enable link conversion', 'wpnoinlink' ), __( 'Links that match the rules stop being <a href> links; a click still takes the visitor to the same address.', 'wpnoinlink' ) );
						$this->checkbox( 'dry_run', __( 'Dry run (count only)', 'wpnoinlink' ), __( 'Links stay unchanged and no noindex is added; the plugin only counts what it would hide. Use it to test safely on a large site.', 'wpnoinlink' ) );
						?>
					</div>
					<?php $this->render_dry_stats(); ?>
					<p class="wpnl-lang">
						<label for="wpnl_lang"><span class="dashicons dashicons-translation" aria-hidden="true"></span> <?php esc_html_e( 'Plugin language', 'wpnoinlink' ); ?></label>
						<select id="wpnl_lang" name="<?php echo esc_attr( $name ); ?>[ui_language]">
							<option value="" <?php selected( $s['ui_language'], '' ); ?>><?php esc_html_e( 'Same as WordPress', 'wpnoinlink' ); ?></option>
							<option value="fa_IR" <?php selected( $s['ui_language'], 'fa_IR' ); ?>>فارسی</option>
							<option value="en_US" <?php selected( $s['ui_language'], 'en_US' ); ?>>English</option>
						</select>
					</p>
				</section>

				<?php $this->render_detected(); ?>
				<?php $this->render_robots(); ?>

				<section class="wpnl-card">
					<?php $this->card_head( 'dashicons-screenoptions', __( 'Presets', 'wpnoinlink' ), __( 'Ready-made groups for WooCommerce and WordPress; switch off any you do not need.', 'wpnoinlink' ) ); ?>
					<div class="wpnl-presets">
						<?php foreach ( $presets as $key => $preset ) : ?>
							<label class="wpnl-preset">
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[presets][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $s['presets'], true ) ); ?>>
								<span class="wpnl-preset-body">
									<strong><?php echo esc_html( $preset['label'] ); ?></strong>
									<code dir="ltr"><?php echo esc_html( $preset['rules'] ? implode( '  ', $preset['rules'] ) : '—' ); ?></code>
								</span>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="description"><?php esc_html_e( 'The “SEO plugin” rule is built automatically from the noindex settings of Yoast or Rank Math (for example when tags or author pages are noindex).', 'wpnoinlink' ); ?></p>
				</section>

				<?php $this->render_preview(); ?>

				<section class="wpnl-card">
					<?php $this->card_head( 'dashicons-editor-code', __( 'Your rules', 'wpnoinlink' ), __( 'One rule per line. Lines starting with # are comments. A star * means “anything”.', 'wpnoinlink' ) ); ?>
					<div class="wpnl-grid2">
						<div>
							<label class="wpnl-label" for="wpnl_custom"><?php esc_html_e( 'Custom rules', 'wpnoinlink' ); ?></label>
							<textarea id="wpnl_custom" name="<?php echo esc_attr( $name ); ?>[custom_rules]" rows="10" class="large-text code" dir="ltr"><?php echo esc_textarea( $s['custom_rules'] ); ?></textarea>
						</div>
						<div>
							<label class="wpnl-label" for="wpnl_exclude"><?php esc_html_e( 'Exceptions', 'wpnoinlink' ); ?></label>
							<textarea id="wpnl_exclude" name="<?php echo esc_attr( $name ); ?>[exclude_rules]" rows="10" class="large-text code" dir="ltr"><?php echo esc_textarea( $s['exclude_rules'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Links matching these rules are never converted and never get noindex.', 'wpnoinlink' ); ?></p>
						</div>
					</div>
					<ul class="wpnl-syntax">
						<li><code dir="ltr">?color</code> <?php esc_html_e( 'Any URL that has this parameter.', 'wpnoinlink' ); ?></li>
						<li><code dir="ltr">?color=black</code> <?php esc_html_e( 'Only with the given value (a star is allowed too).', 'wpnoinlink' ); ?></li>
						<li><code dir="ltr">/cart*</code> <code dir="ltr">*/feed/</code> <?php esc_html_e( 'URL path relative to the site address (WPML/Polylang language prefixes are removed automatically).', 'wpnoinlink' ); ?></li>
						<li><code dir="ltr">regex:...</code> <?php esc_html_e( 'Regular expression on the full URL.', 'wpnoinlink' ); ?></li>
					</ul>
					<div class="wpnl-other-params">
						<?php $this->checkbox( 'other_params', __( 'Hide all other parameters too', 'wpnoinlink' ), __( 'Every address of this site with a parameter that is not allowed below is hidden and gets noindex, even when no rule names it. Check the live preview before saving: a page that only opens with a parameter must be in the list.', 'wpnoinlink' ) ); ?>
						<label class="wpnl-label" for="wpnl_allowed"><?php esc_html_e( 'Allowed parameters', 'wpnoinlink' ); ?></label>
						<textarea id="wpnl_allowed" name="<?php echo esc_attr( $name ); ?>[allowed_params]" rows="5" class="large-text code" dir="ltr"><?php echo esc_textarea( $s['allowed_params'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Only the name before “=”, one per line, * allowed (not a file or an address): language, page numbers and other parameters that open real pages. The page parameters of WordPress itself (p, page_id, paged, …) and the variations of WooCommerce products (attribute_*) are always allowed. If an address also has a parameter that is not allowed, it is hidden.', 'wpnoinlink' ); ?></p>
					</div>
					<label class="wpnl-label" for="wpnl_classes"><?php esc_html_e( 'By CSS class', 'wpnoinlink' ); ?></label>
					<input id="wpnl_classes" type="text" class="regular-text code" dir="ltr" name="<?php echo esc_attr( $name ); ?>[classes]" value="<?php echo esc_attr( $s['classes'] ); ?>" placeholder="share-link, social-icon">
					<p class="description"><?php esc_html_e( 'Links with these classes are always converted. On any link: class wpnl = always convert, class wpnl-keep = never. In Elementor: add data-wpnl-hide|1 to the link Custom Attributes. In Gutenberg: the “Hide from crawlers” button in the text toolbar.', 'wpnoinlink' ); ?></p>
				</section>

				<section class="wpnl-card">
					<?php $this->card_head( 'dashicons-admin-appearance', __( 'Output and behaviour', 'wpnoinlink' ) ); ?>
					<label class="wpnl-label" for="wpnl_tag"><?php esc_html_e( 'Element type', 'wpnoinlink' ); ?></label>
					<select id="wpnl_tag" name="<?php echo esc_attr( $name ); ?>[output_tag]">
						<option value="a" <?php selected( $s['output_tag'], 'a' ); ?>><?php esc_html_e( '<a> without href (recommended — keeps the theme styles)', 'wpnoinlink' ); ?></option>
						<option value="span" <?php selected( $s['output_tag'], 'span' ); ?>>&lt;span role="link"&gt;</option>
						<option value="button" <?php selected( $s['output_tag'], 'button' ); ?>>&lt;button&gt;</option>
					</select>
					<div class="wpnl-switches">
						<?php
						$this->checkbox( 'encode', __( 'Encode the URL (Base64) in data-wpnl', 'wpnoinlink' ), __( 'The URL is not visible even as plain text in the HTML', 'wpnoinlink' ) );
						$this->checkbox( 'external', __( 'Apply the rules to external links too', 'wpnoinlink' ) );
						$this->checkbox( 'wc_fragments', __( 'Convert links in the WooCommerce mini cart (AJAX fragments)', 'wpnoinlink' ) );
						$this->checkbox( 'ajax_convert', __( 'Convert links in AJAX responses (AJAX filters, quick view, …)', 'wpnoinlink' ) );
						$this->checkbox( 'skip_logged_in', __( 'Do not convert for logged-in users', 'wpnoinlink' ) );
						$this->checkbox( 'debug_highlight', __( 'Show a red outline around converted links (admins only)', 'wpnoinlink' ), __( 'For checking; switch it off after testing', 'wpnoinlink' ) );
						$this->checkbox( 'adminbar', __( 'Hidden-link counter in the admin bar (admins only)', 'wpnoinlink' ) );
						?>
					</div>
				</section>

				<div class="wpnl-grid2">
					<section class="wpnl-card">
						<?php $this->card_head( 'dashicons-shield', __( 'Target URLs', 'wpnoinlink' ), __( 'For URLs Google already knows', 'wpnoinlink' ) ); ?>
						<div class="wpnl-switches">
							<?php
							$this->checkbox( 'noindex_header', __( 'noindex on matching URLs (meta robots + X-Robots-Tag header)', 'wpnoinlink' ) );
							$this->checkbox( 'sitemap_exclude', __( 'Remove matching URLs from sitemaps (WordPress, Yoast, Rank Math)', 'wpnoinlink' ) );
							$this->checkbox( 'crawl_log', __( 'Log verified Googlebot crawls', 'wpnoinlink' ) );
							?>
						</div>
					</section>
					<section class="wpnl-card">
						<?php $this->card_head( 'dashicons-performance', __( 'Clean up the WordPress head', 'wpnoinlink' ) ); ?>
						<div class="wpnl-switches">
							<?php
							$this->checkbox( 'remove_shortlink', __( 'Remove shortlink', 'wpnoinlink' ), '?p=123' );
							$this->checkbox( 'remove_rest_link', __( 'Remove REST API link', 'wpnoinlink' ), '/wp-json/...' );
							$this->checkbox( 'remove_oembed', __( 'Remove oEmbed links', 'wpnoinlink' ), '/wp-json/oembed/1.0/embed?url=...' );
							$this->checkbox( 'remove_rsd', __( 'Remove RSD link', 'wpnoinlink' ), 'xmlrpc.php?rsd' );
							$this->checkbox( 'remove_feed_links', __( 'Remove feed links from head', 'wpnoinlink' ), __( 'If you do not need the feeds', 'wpnoinlink' ) );
							$this->checkbox( 'remove_rel_hidden', __( 'Remove next / previous page links to hidden URLs', 'wpnoinlink' ), __( '<link rel="next"> in the head of filtered pages; Google follows these too', 'wpnoinlink' ) );
							?>
						</div>
					</section>
				</div>

				<?php $this->render_paged(); ?>

				<?php $this->render_automation(); ?>

				<div class="wpnl-actions">
					<?php submit_button( __( 'Save settings', 'wpnoinlink' ), 'primary large', 'submit', false ); ?>
					<button type="submit" class="button button-large wpnl-reset" name="<?php echo esc_attr( $name ); ?>[_reset]" value="1"><?php esc_html_e( 'Restore recommended WooCommerce settings', 'wpnoinlink' ); ?></button>
				</div>
			</form>
			<form id="wpnl-report-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'wpnl_send_report' ); ?>
				<input type="hidden" name="action" value="wpnl_send_report">
			</form>
			<form id="wpnl-detect-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'wpnl_add_rules' ); ?>
				<input type="hidden" name="action" value="wpnl_add_rules">
				<?php foreach ( WPNL_Detector::missing_rules() as $rule ) : ?>
					<input type="hidden" name="rules[]" value="<?php echo esc_attr( $rule ); ?>">
				<?php endforeach; ?>
			</form>
		</div>
		<?php $this->render_sidebar(); ?>
		</div>
		<?php
	}

	/** Card "Pages 2 and later": noindex for the numbered pages of an archive. */
	private function render_paged() {
		$on = (array) WPNL_Settings::value( 'paged_noindex' );
		$wc = class_exists( 'WooCommerce' );
		?>
		<section class="wpnl-card" id="wpnl-paged">
			<?php $this->card_head( 'dashicons-admin-page', __( 'Pages 2 and later', 'wpnoinlink' ), __( 'noindex for /page/2/, /page/3/, …; page 1 and all links stay as they are', 'wpnoinlink' ) ); ?>
			<p class="description"><?php esc_html_e( 'Most sites can leave this off: Google understands numbered pages by itself. It helps with archives of little value, such as authors and tags.', 'wpnoinlink' ); ?></p>
			<div class="wpnl-switches">
				<?php
				foreach ( WPNL_Settings::paged_sections() as $key => $label ) {
					$checked = in_array( $key, $on, true );
					if ( ! $wc && in_array( $key, array( 'shop', 'product_cat', 'product_tax' ), true ) ) {
						if ( $checked ) { // Keep the choice while WooCommerce is off.
							printf( '<input type="hidden" name="%s[paged_noindex][]" value="%s">', esc_attr( WPNL_OPTION ), esc_attr( $key ) );
						}
						continue;
					}
					printf(
						'<label class="wpnl-switch"><input type="checkbox" name="%1$s[paged_noindex][]" value="%2$s" %3$s><span class="wpnl-slider" aria-hidden="true"></span><span class="wpnl-switch-text">%4$s</span></label>',
						esc_attr( WPNL_OPTION ),
						esc_attr( $key ),
						checked( $checked, true, false ),
						esc_html( $label )
					);
				}
				?>
			</div>
			<p class="description"><?php esc_html_e( 'Do not block these pages in robots.txt: Google would no longer see the noindex and could miss older posts and products. Addresses in “Exceptions” stay as they are.', 'wpnoinlink' ); ?></p>
		</section>
		<?php
	}

	/** Dry-run statistics inside the status card. */
	private function render_dry_stats() {
		if ( ! WPNL_Settings::value( 'dry_run' ) ) {
			return;
		}
		$d = WPNL_Stats::dry();
		arsort( $d['rules'] );
		?>
		<div class="wpnl-dry">
			<strong><?php esc_html_e( 'Dry run is on: nothing is changed on the site.', 'wpnoinlink' ); ?></strong>
			<p>
				<?php
				/* translators: 1: date, 2: page views, 3: links */
				echo esc_html( sprintf( __( 'Since %1$s: %2$d page views by visitors, %3$d links would have been hidden.', 'wpnoinlink' ), wp_date( 'Y-m-d H:i', (int) $d['since'] ), (int) $d['pages'], (int) $d['links'] ) );
				?>
			</p>
			<?php if ( $d['rules'] ) : ?>
				<div class="wpnl-chips" dir="ltr">
					<?php foreach ( array_slice( $d['rules'], 0, 12, true ) as $rule => $n ) : ?>
						<span><code><?php echo esc_html( $rule ); ?></code> × <?php echo (int) $n; ?></span>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Pages served from a full-page cache are not counted. When the numbers look right, switch dry run off.', 'wpnoinlink' ); ?></p>
		</div>
		<?php
	}

	/** Detected theme / plugins with suggested rules and tips. */
	private function render_detected() {
		$items = WPNL_Detector::detect();
		if ( ! $items ) {
			return;
		}
		$missing = WPNL_Detector::missing_rules( $items );
		?>
		<section class="wpnl-card wpnl-detect">
			<?php $this->card_head( 'dashicons-search', __( 'Detected on your site', 'wpnoinlink' ), __( 'Theme and plugins that create filter, wishlist or compare links, or that affect WPNoinlink.', 'wpnoinlink' ) ); ?>
			<ul class="wpnl-detect-list">
				<?php foreach ( $items as $item ) : ?>
					<?php $seo = WPNL_Detector::seo_status( $item ); ?>
					<li>
						<strong><?php echo esc_html( $item['name'] ); ?></strong>
						<span class="wpnl-badge"><?php echo 'theme' === $item['type'] ? esc_html__( 'theme', 'wpnoinlink' ) : esc_html__( 'plugin', 'wpnoinlink' ); ?></span>
						<?php if ( $item['rules'] ) : ?>
							<?php if ( $item['missing'] ) : ?>
								<span class="wpnl-badge warn"><?php echo esc_html( sprintf( /* translators: %d: rules */ _n( '%d rule suggested', '%d rules suggested', count( $item['missing'] ), 'wpnoinlink' ), count( $item['missing'] ) ) ); ?></span>
								<code dir="ltr"><?php echo esc_html( implode( '  ', $item['missing'] ) ); ?></code>
							<?php else : ?>
								<span class="wpnl-badge ok"><?php esc_html_e( 'covered', 'wpnoinlink' ); ?></span>
							<?php endif; ?>
						<?php elseif ( $seo ) : ?>
							<?php if ( ! $seo['on'] ) : ?>
								<span class="wpnl-badge warn"><?php esc_html_e( 'preset off', 'wpnoinlink' ); ?></span>
							<?php elseif ( $seo['sections'] ) : ?>
								<span class="wpnl-badge ok"><?php echo esc_html( sprintf( /* translators: %d: sections */ _n( '%d section followed', '%d sections followed', count( $seo['sections'] ), 'wpnoinlink' ), count( $seo['sections'] ) ) ); ?></span>
							<?php else : ?>
								<span class="wpnl-badge"><?php esc_html_e( 'nothing to follow yet', 'wpnoinlink' ); ?></span>
							<?php endif; ?>
						<?php else : ?>
							<span class="wpnl-badge"><?php esc_html_e( 'no rules needed', 'wpnoinlink' ); ?></span>
						<?php endif; ?>
						<?php if ( $item['tip'] ) : ?>
							<p class="description"><?php echo esc_html( $item['tip'] ); ?></p>
						<?php endif; ?>
						<?php if ( $seo ) : ?>
							<p class="description">
								<?php
								if ( ! $seo['on'] ) {
									esc_html_e( 'The preset “Follow the noindex settings of the SEO plugin” is off, so links to its noindex sections stay visible. Switch it on under “Presets” above.', 'wpnoinlink' );
								} elseif ( $seo['sections'] ) {
									/* translators: %s: list of sections, e.g. "Product tags, Author archives" */
									echo esc_html( sprintf( __( 'Links to these noindex sections are hidden: %s.', 'wpnoinlink' ), implode( 'rtl' === self::dir() ? '، ' : ', ', $seo['sections'] ) ) );
								} else {
									/* translators: %s: SEO plugin name */
									echo esc_html( sprintf( __( 'No section with its own address is set to noindex in %s yet, so this preset hides nothing for now. Tags or author archives are the usual candidates.', 'wpnoinlink' ), $item['name'] ) );
								}
								?>
								<a href="<?php echo esc_url( $seo['url'] ); ?>"><?php echo esc_html( sprintf( /* translators: %s: SEO plugin name */ __( 'Open the noindex settings of %s', 'wpnoinlink' ), $item['name'] ) ); ?></a>
							</p>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $missing ) : ?>
				<button type="submit" form="wpnl-detect-form" class="button button-primary"><?php esc_html_e( 'Add the suggested rules', 'wpnoinlink' ); ?></button>
			<?php endif; ?>
		</section>
		<?php
	}

	/** robots.txt conflicts (cached 12 hours). */
	private function render_robots() {
		if ( ! WPNL_Settings::value( 'robots_check' ) ) {
			return;
		}
		$conflicts = WPNL_Robots::conflicts();
		if ( ! $conflicts ) {
			return;
		}
		?>
		<section class="wpnl-card wpnl-robots">
			<?php $this->card_head( 'dashicons-warning', __( 'robots.txt blocks some of these URLs', 'wpnoinlink' ), __( 'Google cannot crawl a URL blocked in robots.txt, so it never sees its noindex. URLs that are already indexed then stay in Search Console as “Indexed, though blocked by robots.txt”.', 'wpnoinlink' ) ); ?>
			<table class="wpnl-table" dir="ltr">
				<thead><tr><th><?php esc_html_e( 'Rule', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Example', 'wpnoinlink' ); ?></th><th>robots.txt</th></tr></thead>
				<?php foreach ( array_slice( $conflicts, 0, 15 ) as $c ) : ?>
					<tr><td><code><?php echo esc_html( $c['rule'] ); ?></code></td><td><code><?php echo esc_html( $c['sample'] ); ?></code></td><td><code>Disallow: <?php echo esc_html( $c['disallow'] ); ?></code></td></tr>
				<?php endforeach; ?>
			</table>
			<p class="description"><?php esc_html_e( 'Hiding the links already stops new discovery. If Search Console shows such URLs as indexed, remove these Disallow lines so Google can read the noindex and drop them; you can add the lines back once they are gone.', 'wpnoinlink' ); ?></p>
			<p><a class="button" href="<?php echo esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=tools#wpnl-robots' ) ); ?>"><?php esc_html_e( 'Show the corrected robots.txt', 'wpnoinlink' ); ?></a></p>
		</section>
		<?php
	}

	/** Automation switches. */
	private function render_automation() {
		$name = WPNL_OPTION;
		?>
		<section class="wpnl-card wpnl-automation" id="wpnl-automation">
			<?php $this->card_head( 'dashicons-controls-repeat', __( 'Automation', 'wpnoinlink' ), __( 'Each tool can be switched off. The ones that run in the background are off by default so they do not add server load.', 'wpnoinlink' ) ); ?>
			<div class="wpnl-switches">
				<?php
				$this->checkbox( 'auto_purge', __( 'Purge the page cache automatically when the rules change', 'wpnoinlink' ), __( 'LiteSpeed, WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround, Breeze, Nginx Helper, Autoptimize. Runs only when you save.', 'wpnoinlink' ) );
				$this->checkbox( 'risk_warning', __( 'Warn when the rules hide important pages', 'wpnoinlink' ), __( 'Checks the home page, shop, categories, products, posts and pages on save and in the live preview.', 'wpnoinlink' ) );
				$this->checkbox( 'robots_check', __( 'Check robots.txt for conflicts', 'wpnoinlink' ), __( 'Reads robots.txt at most twice a day, only when this page is opened.', 'wpnoinlink' ) );
				$this->checkbox( 'weekly_email', __( 'Weekly e-mail report', 'wpnoinlink' ), __( 'Googlebot before / after and the most hidden rules, once a week.', 'wpnoinlink' ) );
				?>
			</div>
			<p class="wpnl-report-email">
				<label for="wpnl_report_email"><?php esc_html_e( 'Send the report to', 'wpnoinlink' ); ?></label>
				<input id="wpnl_report_email" type="email" class="regular-text" dir="ltr" name="<?php echo esc_attr( $name ); ?>[report_email]" value="<?php echo esc_attr( WPNL_Settings::value( 'report_email' ) ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
				<button type="submit" form="wpnl-report-form" class="button"><?php esc_html_e( 'Send a test report now', 'wpnoinlink' ); ?></button>
			</p>
			<div class="wpnl-switches">
				<?php $this->checkbox( 'bg_scan', __( 'Background scan of the whole site', 'wpnoinlink' ), __( 'Checks every page of the XML sitemap for links that Google can still see: a few pages per hour in the background, or all at once with “Scan now” in the Tools tab.', 'wpnoinlink' ) ); ?>
				<?php $this->checkbox( 'bg_monthly', __( 'Repeat every 30 days', 'wpnoinlink' ), __( 'Runs the background scan again 30 days after the last one and e-mails the links that are new and still visible to Google (to the report address above). Nothing new, no e-mail.', 'wpnoinlink' ) ); ?>
				<?php $this->checkbox( 'noindex_check', __( 'Weekly noindex check', 'wpnoinlink' ), __( 'Opens 5 hidden URLs once a week and warns in the dashboard and the weekly e-mail when one has no noindex, for example after a change of theme, cache or CDN.', 'wpnoinlink' ) ); ?>
			</div>
			<p class="description"><a href="<?php echo esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=tools#wpnl-bgscan' ) ); ?>"><?php esc_html_e( 'Open the background scan', 'wpnoinlink' ); ?></a></p>
		</section>
		<?php
	}

	/**
	 * "Found on" line under a link of the background scan: the page that contains it.
	 *
	 * @param string $link Link found by the scan.
	 */
	private function found_on( $link ) {
		$from = WPNL_BgScan::source( $link );
		if ( '' === $from ) {
			return;
		}
		printf(
			'<br><small class="wpnl-found-on" dir="auto">%1$s <a href="%2$s" target="_blank" rel="noopener" dir="ltr">%3$s</a></small>',
			esc_html__( 'Found on:', 'wpnoinlink' ),
			esc_url( $from ),
			esc_html( rawurldecode( (string) wp_parse_url( $from, PHP_URL_PATH ) ) )
		);
	}

	/** Background scan card (Tools tab). */
	private function render_bgscan() {
		WPNL_BgScan::mark_seen();
		$s   = WPNL_BgScan::state();
		$on  = (bool) WPNL_Settings::value( 'bg_scan' );
		$pct = $s['total'] ? min( 100, (int) round( 100 * $s['done'] / $s['total'] ) ) : 0;
		?>
		<div class="card wpnl-bgscan" id="wpnl-bgscan">
			<h2 class="title"><?php esc_html_e( 'Background scan of the whole site', 'wpnoinlink' ); ?></h2>
			<p><?php esc_html_e( 'Scans every page of the XML sitemap, a few pages per hour, so the server is not loaded. Useful for large shops where the quick scan above sees only a few pages.', 'wpnoinlink' ); ?></p>
			<?php if ( $on && 'running' === $s['status'] ) : ?>
				<p class="description"><?php esc_html_e( 'In a hurry? “Scan now” runs the scan in small steps while this page stays open, usually in a few minutes. Closing the page is safe: the hourly scan carries on from where it stopped.', 'wpnoinlink' ); ?></p>
			<?php endif; ?>
			<?php if ( ! $on ) : ?>
				<p class="description"><?php esc_html_e( 'Switch on “Background scan of the whole site” in the Automation card of the settings first.', 'wpnoinlink' ); ?>
					<a href="<?php echo esc_url( admin_url( 'options-general.php?page=wpnoinlink#wpnl_report_email' ) ); ?>"><?php esc_html_e( 'Settings', 'wpnoinlink' ); ?></a></p>
			<?php endif; ?>
			<?php if ( 'idle' !== $s['status'] ) : ?>
				<p id="wpnl-bg-text">
					<?php
					/* translators: 1: scanned pages, 2: pages in the sitemap, 3: links found */
					echo esc_html( sprintf( __( '%1$d of %2$d pages scanned, %3$d visible links found.', 'wpnoinlink' ), $s['done'], $s['total'], count( $s['links'] ) ) );
					if ( 'done' === $s['status'] ) {
						echo ' ' . esc_html__( 'Finished.', 'wpnoinlink' );
						self::new_count_text();
						self::leak_count_text();
					} elseif ( $s['sitemaps'] ) {
						echo ' ' . esc_html__( 'The total still grows while more sitemaps are read.', 'wpnoinlink' );
					}
					?>
				</p>
				<?php if ( WPNL_BgScan::next_auto() ) : ?>
					<p class="description"><?php echo esc_html( sprintf( /* translators: %s: date */ __( 'Next automatic scan: %s.', 'wpnoinlink' ), wp_date( get_option( 'date_format' ), max( time(), WPNL_BgScan::next_auto() ) ) ) ); ?></p>
				<?php endif; ?>
				<?php if ( ! empty( $s['nomap'] ) ) : ?>
					<p class="description"><?php esc_html_e( 'No XML sitemap was found (wp-sitemap.xml or sitemap_index.xml), so there was nothing to scan.', 'wpnoinlink' ); ?></p>
				<?php endif; ?>
				<div class="wpnl-progress"><span id="wpnl-bg-bar" style="width:<?php echo (int) $pct; ?>%"></span></div>
				<p id="wpnl-bg-status" class="description" aria-live="polite"></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'wpnl_bgscan' ); ?>
				<input type="hidden" name="action" value="wpnl_bgscan">
				<?php
				if ( 'idle' === $s['status'] ) {
					$start_label = __( 'Start background scan', 'wpnoinlink' );
				} elseif ( 'done' === $s['status'] ) {
					$start_label = __( 'Scan again', 'wpnoinlink' );
				} else {
					$start_label = __( 'Restart', 'wpnoinlink' );
				}
				submit_button( $start_label, 'secondary', 'wpnl_start', false, $on ? array() : array( 'disabled' => 'disabled' ) );
				?>
				<?php if ( $on && 'running' === $s['status'] ) : ?>
					<button type="button" class="button button-primary" id="wpnl-bg-now"><?php esc_html_e( 'Scan now', 'wpnoinlink' ); ?></button>
				<?php endif; ?>
				<?php if ( 'idle' !== $s['status'] ) : ?>
					<?php submit_button( __( 'Stop and clear', 'wpnoinlink' ), 'delete', 'wpnl_reset', false ); ?>
					<?php if ( $s['links'] ) : ?>
						<a class="button button-primary" href="<?php echo esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=tools&wpnl_bg=1#wpnl-suggestions' ) ); ?>"><?php esc_html_e( 'Show rule suggestions', 'wpnoinlink' ); ?></a>
						<a class="button" href="<?php echo esc_url( self::csv_url() ); ?>"><?php esc_html_e( 'Download links (CSV)', 'wpnoinlink' ); ?></a>
					<?php endif; ?>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/** Print " N links are new since the previous scan." when there are any. */
	private static function new_count_text() {
		$new = count( WPNL_BgScan::new_links() );
		if ( $new ) {
			/* translators: %d: links */
			echo ' ' . esc_html( sprintf( _n( '%d link is new since the previous scan.', '%d links are new since the previous scan.', $new, 'wpnoinlink' ), $new ) );
		}
	}

	/** Print " N hidden addresses still appear outside links." when there are any. */
	private static function leak_count_text() {
		$n = count( WPNL_BgScan::state()['leaks'] );
		if ( $n ) {
			/* translators: %d: addresses */
			echo ' ' . esc_html( sprintf( _n( '%d address that the rules hide still appears outside links.', '%d addresses that the rules hide still appear outside links.', $n, 'wpnoinlink' ), $n ) );
		}
	}

	/** Card with the hidden addresses that the background scan found outside links. */
	private function render_leaks() {
		$leaks = WPNL_BgScan::state()['leaks'];
		if ( ! $leaks ) {
			return;
		}
		$rules = WPNL_Rules::instance();
		?>
		<div class="card wpnl-leaks" id="wpnl-leaks">
			<h2 class="title"><?php esc_html_e( 'Hidden addresses that still appear outside links', 'wpnoinlink' ); ?></h2>
			<p>
				<?php
				/* translators: %d: addresses */
				echo esc_html( sprintf( _n( 'The background scan found %d address that your rules hide in the HTML of the site, but not as a link.', 'The background scan found %d addresses that your rules hide in the HTML of the site, but not as a link.', count( $leaks ), 'wpnoinlink' ), count( $leaks ) ) );
				?>
			</p>
			<p class="description"><?php esc_html_e( 'WPNoinlink changes links (<a href>). Google can also pick up addresses from other places in the HTML: a sorting drop-down (option value), data-* attributes of a filter widget, <link rel> tags in the head or structured data (JSON-LD). These addresses still get noindex, so they are not indexed, but Google may spend crawl budget on them.', 'wpnoinlink' ); ?></p>
			<p class="description"><?php esc_html_e( 'They usually come from the theme or a filter plugin: look for a setting that turns them off, or ask its developer whether the widget can work without full addresses. A feed address in <link rel=alternate> goes away with “Remove feed links from head” in the settings.', 'wpnoinlink' ); ?>
				<?php esc_html_e( 'Next / previous page links (<link rel=next>, <link rel=prev>) to hidden URLs go away with “Remove next / previous page links to hidden URLs”, on by default.', 'wpnoinlink' ); ?></p>
			<table class="wpnl-table">
				<thead><tr><th><?php esc_html_e( 'Address', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Where', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Found on', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Rule', 'wpnoinlink' ); ?></th></tr></thead>
				<?php foreach ( array_slice( $leaks, 0, 100, true ) as $leak => $info ) : ?>
					<?php $why = $rules->matched_rule( (string) $leak ); ?>
					<tr>
						<td class="wpnl-ltr" style="overflow-wrap:anywhere"><?php echo esc_html( rawurldecode( (string) $leak ) ); ?></td>
						<td><code class="wpnl-ltr"><?php echo esc_html( $info['w'] ); ?></code></td>
						<td class="wpnl-ltr" style="overflow-wrap:anywhere"><a href="<?php echo esc_url( $info['p'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( rawurldecode( WPNL_Rules::relative_path( $info['p'] ) ) ); ?></a></td>
						<td><code class="wpnl-ltr"><?php echo esc_html( (string) $why ); ?></code></td>
					</tr>
				<?php endforeach; ?>
			</table>
			<?php if ( count( $leaks ) > 100 ) : ?>
				<p class="description"><?php esc_html_e( 'Only the first 100 are shown.', 'wpnoinlink' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Links with the ones new since the previous scan first.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	private static function new_first( array $links ) {
		$new = array();
		$old = array();
		foreach ( $links as $link ) {
			if ( WPNL_BgScan::is_new( $link ) ) {
				$new[] = $link;
			} else {
				$old[] = $link;
			}
		}
		return array_merge( $new, $old );
	}

	/**
	 * Download link for the CSV of the background scan.
	 *
	 * @return string
	 */
	private static function csv_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=wpnl_bgscan_csv' ), 'wpnl_bgscan_csv' );
	}

	/** Choice of a page and the place for its result (filled by admin.js). */
	public static function preview_picker() {
		$pages = array();
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$pages[ wc_get_page_permalink( 'shop' ) ] = __( 'Shop', 'wpnoinlink' );
		}
		$pages[ home_url( '/' ) ] = __( 'Home page', 'wpnoinlink' );
		if ( class_exists( 'WPNL_Analyzer' ) ) {
			foreach ( WPNL_Analyzer::scan_targets() as $url ) {
				if ( ! isset( $pages[ $url ] ) && count( $pages ) < 10 ) {
					$pages[ $url ] = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
				}
			}
		}
		?>
		<p>
			<label for="wpnl-preview-page"><?php esc_html_e( 'Page', 'wpnoinlink' ); ?></label>
			<select id="wpnl-preview-page">
				<?php foreach ( $pages as $url => $label ) : ?>
					<option value="<?php echo esc_attr( $url ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="button" id="wpnl-preview-run"><?php esc_html_e( 'Refresh', 'wpnoinlink' ); ?></button>
		</p>
		<div id="wpnl-preview-out" aria-live="polite"></div>
		<?php
	}

	/** Live preview card (filled by admin.js). */
	private function render_preview() {
		?>
		<section class="wpnl-card wpnl-preview" id="wpnl-preview">
			<?php $this->card_head( 'dashicons-visibility', __( 'Live preview', 'wpnoinlink' ), __( 'While you change presets and rules, see how many links of a real page would be hidden — before saving.', 'wpnoinlink' ) ); ?>
			<?php self::preview_picker(); ?>
		</section>
		<?php
	}

	/**
	 * Card header.
	 *
	 * @param string $icon  Dashicon class.
	 * @param string $title Title.
	 * @param string $desc  Description.
	 */
	public static function card_head( $icon, $title, $desc = '' ) {
		printf(
			'<header class="wpnl-card-head"><span class="dashicons %1$s" aria-hidden="true"></span><div><h2>%2$s</h2>%3$s</div></header>',
			esc_attr( $icon ),
			esc_html( $title ),
			$desc ? '<p>' . esc_html( $desc ) . '</p>' : ''
		);
	}

	/** Top banner. */
	private function render_hero() {
		$on = (int) WPNL_Settings::value( 'enabled' );
		?>
		<div class="wpnl-hero">
			<div class="wpnl-hero-logo" aria-hidden="true"><span class="dashicons dashicons-hidden"></span></div>
			<div class="wpnl-hero-text">
				<h2>WPNoinlink <span class="wpnl-ver" dir="ltr">v<?php echo esc_html( WPNL_VERSION ); ?></span>
					<span class="wpnl-pill <?php echo $on ? 'on' : 'off'; ?>"><?php echo $on ? esc_html__( 'Active', 'wpnoinlink' ) : esc_html__( 'Inactive', 'wpnoinlink' ); ?></span>
				</h2>
				<p><?php esc_html_e( 'Hide filter, sorting, cart and login links from Google so the crawl budget goes to the pages that matter.', 'wpnoinlink' ); ?></p>
				<?php if ( $on ) : ?>
					<?php $count = self::home_count(); ?>
					<p class="wpnl-hero-count"><span class="dashicons dashicons-visibility" aria-hidden="true"></span>
						<span id="wpnl-home-count">
						<?php
						if ( $count ) {
							/* translators: 1: hidden links, 2: links on the home page */
							echo esc_html( sprintf( __( 'On the home page %1$d of %2$d links are hidden.', 'wpnoinlink' ), $count['hidden'], $count['total'] ) );
						} else {
							esc_html_e( 'Counting the hidden links of the home page …', 'wpnoinlink' );
						}
						?>
						</span>
						<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the site to see the counter of each page', 'wpnoinlink' ); ?></a>
					</p>
					<p id="wpnl-home-warn" class="wpnl-hero-warn"<?php echo empty( $count['warn'] ) ? ' hidden' : ''; ?>><?php echo esc_html( $count['warn'] ?? '' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="wpnl-hero-actions">
				<a class="button wpnl-btn-light" href="<?php echo esc_url( WPNL_URL . 'docs/guide.html' ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-book-alt" aria-hidden="true"></span> <?php esc_html_e( 'Setup guide', 'wpnoinlink' ); ?></a>
				<a class="button wpnl-btn-ghost" href="<?php echo esc_url( 'https://github.com/' . WPNL_GITHUB_REPO ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span> GitHub</a>
			</div>
		</div>
		<?php
	}

	/** Sidebar: author and updates. */
	private function render_sidebar() {
		$rel    = get_transient( 'wpnl_gh_release' );
		$latest = is_array( $rel ) && ! empty( $rel['version'] ) ? $rel['version'] : '';
		$links  = array(
			array( 'https://hparviz.ir', 'dashicons-admin-site-alt3', 'hparviz.ir', 'site' ),
			array( 'https://t.me/hparvizir', 'dashicons-megaphone', __( 'Telegram channel', 'wpnoinlink' ), 'telegram' ),
			array( 'https://www.instagram.com/hparvizir/', 'dashicons-instagram', __( 'Instagram', 'wpnoinlink' ), 'instagram' ),
			array( 'https://www.linkedin.com/in/hparviz/', 'dashicons-linkedin', 'LinkedIn', 'linkedin' ),
			array( 'https://github.com/' . WPNL_GITHUB_REPO, 'dashicons-editor-code', 'GitHub', 'github' ),
		);
		?>
		<aside class="wpnl-side">
			<div class="wpnl-card wpnl-author">
				<div class="wpnl-avatar" aria-hidden="true">HP</div>
				<h3><?php esc_html_e( 'Hamid Parviz', 'wpnoinlink' ); ?></h3>
				<p class="wpnl-muted" dir="ltr">HamiD ParviZ</p>
				<p><?php esc_html_e( 'Creator of WPNoinlink. Follow the channel and social networks for tutorials, release news and support.', 'wpnoinlink' ); ?></p>
				<ul class="wpnl-social">
					<?php foreach ( $links as $l ) : ?>
						<li><a class="wpnl-s-<?php echo esc_attr( $l[3] ); ?>" href="<?php echo esc_url( $l[0] ); ?>" target="_blank" rel="noopener"><span class="dashicons <?php echo esc_attr( $l[1] ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $l[2] ); ?></span></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
			<div class="wpnl-card wpnl-help">
				<h3><span class="dashicons dashicons-sos" aria-hidden="true"></span> <?php esc_html_e( 'Help', 'wpnoinlink' ); ?></h3>
				<p><a href="<?php echo esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=tools#wpnl-checkup' ) ); ?>"><?php esc_html_e( 'Check the site', 'wpnoinlink' ); ?></a></p>
				<p><a href="<?php echo esc_url( WPNL_Setup::url() ); ?>"><?php esc_html_e( 'Open the three-step setup', 'wpnoinlink' ); ?></a></p>
				<p><a href="<?php echo esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=tools#wpnl-support' ) ); ?>"><?php esc_html_e( 'Copy the information for support', 'wpnoinlink' ); ?></a></p>
			</div>
			<?php if ( ! class_exists( 'WPNL_Updater' ) ) : ?>
			<div class="wpnl-card wpnl-update">
				<h3><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php esc_html_e( 'Updates', 'wpnoinlink' ); ?></h3>
				<p><?php esc_html_e( 'Installed version:', 'wpnoinlink' ); ?> <code dir="ltr"><?php echo esc_html( WPNL_VERSION ); ?></code></p>
				<p class="wpnl-muted"><?php esc_html_e( 'Updates come from WordPress.org and appear on the Plugins page.', 'wpnoinlink' ); ?></p>
			</div>
			<?php else : ?>
			<div class="wpnl-card wpnl-update">
				<h3><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php esc_html_e( 'Automatic updates', 'wpnoinlink' ); ?></h3>
				<p><?php esc_html_e( 'Installed version:', 'wpnoinlink' ); ?> <code dir="ltr"><?php echo esc_html( WPNL_VERSION ); ?></code></p>
				<?php if ( $latest ) : ?>
					<p><?php esc_html_e( 'Latest version on GitHub:', 'wpnoinlink' ); ?> <code dir="ltr"><?php echo esc_html( $latest ); ?></code>
						<?php if ( version_compare( $latest, WPNL_VERSION, '>' ) ) : ?>
							<a class="wpnl-pill on" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Update available', 'wpnoinlink' ); ?></a>
						<?php else : ?>
							<span class="wpnl-pill ok"><?php esc_html_e( 'You are up to date', 'wpnoinlink' ); ?></span>
						<?php endif; ?>
					</p>
				<?php endif; ?>
				<?php if ( ! empty( $rel['checked'] ) ) : ?>
					<p class="wpnl-muted">
						<?php
						/* translators: %s: time since the last check, e.g. "5 mins". */
						printf( esc_html__( 'Last checked %s ago.', 'wpnoinlink' ), esc_html( human_time_diff( (int) $rel['checked'] ) ) );
						?>
					</p>
				<?php endif; ?>
				<p class="wpnl-muted"><?php esc_html_e( 'New versions come from the official GitHub repository and appear on the Plugins page like any other plugin.', 'wpnoinlink' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpnl-update-actions">
					<input type="hidden" name="action" value="wpnl_check_updates">
					<?php wp_nonce_field( 'wpnl_check_updates' ); ?>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Check now', 'wpnoinlink' ); ?></button>
					<a class="button" href="<?php echo esc_url( 'https://github.com/' . WPNL_GITHUB_REPO . '/releases' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Changelog', 'wpnoinlink' ); ?></a>
				</form>
			</div>
			<?php endif; ?>
		</aside>
		<?php
	}

	/** URL tester box. */
	private function render_tester() {
		$test = isset( $_GET['wpnl_test'] ) ? esc_url_raw( wp_unslash( $_GET['wpnl_test'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="wpnl-card wpnl-tester">
			<?php $this->card_head( 'dashicons-search', __( 'URL tester', 'wpnoinlink' ), __( 'Enter a URL to see whether it is converted, and by which rule.', 'wpnoinlink' ) ); ?>
			<form method="get" action="">
				<input type="hidden" name="page" value="wpnoinlink">
				<input type="text" name="wpnl_test" class="code" dir="ltr" value="<?php echo esc_attr( $test ); ?>" placeholder="<?php echo esc_attr( home_url( '/shop/?orderby=price' ) ); ?>">
				<?php submit_button( __( 'Check', 'wpnoinlink' ), 'secondary', '', false ); ?>
			</form>
			<?php
			if ( $test ) {
				list( $hit, $reason ) = WPNL_Rules::instance()->explain( $test );
				printf(
					'<p style="font-weight:600;color:%1$s">%2$s</p><p>%3$s</p>',
					$hit ? '#d63638' : '#00a32a',
					esc_html( $hit ? __( '✔ This link is converted (hidden from Google).', 'wpnoinlink' ) : __( '✘ This link is not converted (it stays a normal link).', 'wpnoinlink' ) ),
					esc_html( $reason )
				);
			}
			?>
		</div>
		<?php
	}

	/** Tools tab: analyzer, scanner, import/export. */
	private function render_tools() {
		$result = null;
		$bg     = false;
		$log    = false; // False: no log sent; null: it could not be read.
		if ( self::upload_refused() ) {
			/* translators: %s: size, for example 64 MB */
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( sprintf( __( 'The file is larger than this server accepts (%s).', 'wpnoinlink' ), size_format( wp_max_upload_size() ) ) ) );
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput
		if ( isset( $_POST['wpnl_analyze'] ) && check_admin_referer( 'wpnl_analyze' ) ) {
			$text = isset( $_POST['wpnl_urls'] ) ? WPNL_Settings::clean_text( wp_unslash( $_POST['wpnl_urls'] ) ) : '';
			$path = self::upload( 'wpnl_csv' );
			if ( $path ) {
				$text .= "\n" . WPNL_Import::text( $path );
				WPNL_Exports::record( WPNL_Import::report( $path ) );
			}
			$result = WPNL_Analyzer::suggest( WPNL_Analyzer::extract_urls( $text ), ! empty( $_POST['wpnl_suspicious'] ) );
		} elseif ( isset( $_POST['wpnl_access'] ) && check_admin_referer( 'wpnl_access' ) ) {
			$path = self::upload( 'wpnl_access_file' );
			$log  = $path ? WPNL_Access_Log::analyze( $path ) : null;
			// Its suggestions use the same table as the Search Console analysis.
			$result = $log && $log['suggest']['items'] ? $log['suggest'] : null;
		} elseif ( isset( $_GET['wpnl_bg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$bg     = true;
			$result = WPNL_BgScan::suggestions();
		}
		// phpcs:enable
		?>
		<?php WPNL_Checkup::render(); ?>

		<div class="card">
			<h2 class="title"><?php esc_html_e( '1) Build rules from a Search Console export', 'wpnoinlink' ); ?></h2>
			<p><?php esc_html_e( 'In Search Console: Pages → click one of the reasons (for example Excluded by noindex tag or Crawled - currently not indexed) → Export → Excel or CSV. Upload the file here or paste the URLs.', 'wpnoinlink' ); ?></p>
			<form method="post" enctype="multipart/form-data" id="wpnl-analyze-form">
				<?php wp_nonce_field( 'wpnl_analyze' ); ?>
				<input type="hidden" name="wpnl_analyze" value="1">
				<input type="hidden" name="wpnl_suspicious" id="wpnl-suspicious" value="">
				<p><input type="file" name="wpnl_csv" accept=".xlsx,.csv,.zip,.txt"></p>
				<textarea name="wpnl_urls" id="wpnl-urls" rows="5" class="large-text code" dir="ltr" placeholder="https://example.com/shop/?filter_color=red&#10;https://example.com/product-tag/sale/"></textarea>
				<?php submit_button( __( 'Analyze URLs', 'wpnoinlink' ), 'primary', '', false ); ?>
			</form>
		</div>

		<?php if ( $bg && ! $result ) : ?>
			<div class="card wpnl-suggestions" id="wpnl-suggestions">
				<h2 class="title"><?php esc_html_e( 'Suggestions from the background scan', 'wpnoinlink' ); ?></h2>
				<p><?php esc_html_e( 'The scan has not found any visible links yet. Come back when more pages are scanned.', 'wpnoinlink' ); ?></p>
			</div>
		<?php endif; ?>

		<?php if ( $result ) : ?>
			<div class="card wpnl-suggestions" id="wpnl-suggestions">
				<h2 class="title"><?php echo $bg ? esc_html__( 'Suggestions from the background scan', 'wpnoinlink' ) : esc_html__( 'Suggestions', 'wpnoinlink' ); ?></h2>
				<p>
					<?php
					if ( $bg ) {
						$bg_links = array_keys( WPNL_BgScan::state()['links'] );
						/* translators: 1: visible links found by the scan, 2: of them filter/sort/cart/login style links */
						printf( esc_html__( 'The scan found %1$d links that Google can still see; %2$d of them look like filter, sorting, cart or login links.', 'wpnoinlink' ), count( $bg_links ), (int) $result['total'] );
					} else {
						/* translators: 1: total URLs, 2: URLs already covered */
						printf( esc_html__( '%1$d internal URLs checked; %2$d are covered by the current rules.', 'wpnoinlink' ), (int) $result['total'], (int) $result['covered'] );
					}
					?>
				</p>
				<?php if ( empty( $result['items'] ) ) : ?>
					<?php if ( $bg ) : ?>
						<p><span class="wpnl-badge ok"><?php esc_html_e( 'Nothing to add', 'wpnoinlink' ); ?></span>
							<?php esc_html_e( 'None of the visible links is a filter, sorting, cart or login link: they are normal pages (posts, products, categories) that Google should see. Your current rules already cover the rest.', 'wpnoinlink' ); ?></p>
						<details>
							<summary><?php esc_html_e( 'Show the links found', 'wpnoinlink' ); ?></summary>
							<ul class="wpnl-ltr" style="max-height:260px;overflow:auto;margin-top:8px">
								<?php foreach ( array_slice( self::new_first( $bg_links ), 0, 100 ) as $bg_link ) : ?>
									<li style="overflow-wrap:anywhere"><?php echo esc_html( rawurldecode( $bg_link ) ); ?><?php echo WPNL_BgScan::is_new( $bg_link ) ? ' <span class="wpnl-badge warn">' . esc_html__( 'new', 'wpnoinlink' ) . '</span>' : ''; ?><?php $this->found_on( $bg_link ); ?></li>
								<?php endforeach; ?>
							</ul>
							<p><a class="button" href="<?php echo esc_url( self::csv_url() ); ?>"><?php esc_html_e( 'Download links (CSV)', 'wpnoinlink' ); ?></a></p>
						</details>
					<?php else : ?>
						<p><?php esc_html_e( 'No suggestions.', 'wpnoinlink' ); ?></p>
					<?php endif; ?>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'wpnl_add_rules' ); ?>
						<input type="hidden" name="action" value="wpnl_add_rules">
						<table class="wpnl-table">
							<thead><tr><th></th><th><?php esc_html_e( 'Rule', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'URLs', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Status', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Example', 'wpnoinlink' ); ?></th></tr></thead>
							<tbody>
							<?php foreach ( $result['items'] as $item ) : ?>
								<?php
								$full  = $item['covered'] >= $item['count'];
								$risky = 'section' === $item['type'];
								?>
								<tr>
									<td><input type="checkbox" name="rules[]" value="<?php echo esc_attr( $item['rule'] ); ?>" <?php checked( ! $full && ! $risky ); ?> <?php disabled( $full ); ?>></td>
									<td><code class="wpnl-ltr"><?php echo esc_html( $item['rule'] ); ?></code></td>
									<td><?php echo (int) $item['count']; ?></td>
									<td>
										<?php if ( $full ) : ?>
											<span class="wpnl-badge ok"><?php esc_html_e( 'Covered', 'wpnoinlink' ); ?></span>
										<?php elseif ( $risky ) : ?>
											<span class="wpnl-badge warn"><?php esc_html_e( 'A whole section of the site; be careful', 'wpnoinlink' ); ?></span>
										<?php else : ?>
											<span class="wpnl-badge"><?php echo esc_html( sprintf( '%d / %d', $item['covered'], $item['count'] ) ); ?></span>
										<?php endif; ?>
									</td>
									<td class="wpnl-ltr" style="max-width:420px;overflow-wrap:anywhere"><?php echo esc_html( rawurldecode( $item['sample'] ) ); ?><?php if ( $bg ) { $this->found_on( $item['sample'] ); } ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<p class="description"><?php esc_html_e( 'Before adding, make sure none of these patterns matches important SEO pages (categories, products, posts). “Whole section” items are not selected by default.', 'wpnoinlink' ); ?></p>
						<p class="submit">
							<?php submit_button( __( 'Add selected rules', 'wpnoinlink' ), 'primary', 'submit', false ); ?>
							<?php if ( $bg ) : ?>
								<a class="button" href="<?php echo esc_url( self::csv_url() ); ?>"><?php esc_html_e( 'Download links (CSV)', 'wpnoinlink' ); ?></a>
							<?php endif; ?>
						</p>
					</form>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="card">
			<h2 class="title"><?php esc_html_e( '2) Scan the site', 'wpnoinlink' ); ?></h2>
			<p><?php esc_html_e( 'Reads the main pages of the site (home, shop, categories, some products and posts) and finds parameter or action links that are still plain <a href>. The result appears in the same suggestions table.', 'wpnoinlink' ); ?></p>
			<button type="button" class="button button-primary" id="wpnl-scan-btn" data-urls="<?php echo esc_attr( wp_json_encode( WPNL_Analyzer::scan_targets() ) ); ?>"><?php esc_html_e( 'Start scan', 'wpnoinlink' ); ?></button>
			<span id="wpnl-scan-log" class="wpnl-ltr" style="margin-inline-start:10px"></span>
		</div>

		<?php $this->render_cleanup(); ?>
		<?php $this->render_exports(); ?>
		<?php $this->render_clicks(); ?>
		<?php $this->render_watch(); ?>
		<?php $this->render_bgscan(); ?>
		<?php $this->render_leaks(); ?>
		<?php $this->render_access_log( $log ); ?>

		<div class="card">
			<h2 class="title"><?php esc_html_e( '3) Export and import settings', 'wpnoinlink' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:16px">
				<?php wp_nonce_field( 'wpnl_export' ); ?>
				<input type="hidden" name="action" value="wpnl_export">
				<?php submit_button( __( 'Download settings file (JSON)', 'wpnoinlink' ), 'secondary', '', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<?php wp_nonce_field( 'wpnl_import' ); ?>
				<input type="hidden" name="action" value="wpnl_import">
				<p><input type="file" name="wpnl_file" accept=".json,application/json"></p>
				<textarea name="wpnl_json" rows="3" class="large-text code" dir="ltr" placeholder="{ ... }"></textarea>
				<?php submit_button( __( 'Import', 'wpnoinlink' ), 'secondary', '', false ); ?>
			</form>
		</div>

		<?php $this->render_history(); ?>
		<?php WPNL_Robots_Fix::render(); ?>
		<?php WPNL_Support::render(); ?>
		<?php
	}

	/** Card: hidden URLs that have clicks from Google. */
	private function render_clicks() {
		$c = WPNL_Clicks::get();
		$h = $c ? WPNL_Clicks::hidden( $c ) : null;
		?>
		<div class="card" id="wpnl-clicks">
			<h2 class="title"><?php esc_html_e( 'Hidden pages with clicks from Google', 'wpnoinlink' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Make sure the rules hide no page that brings you visitors. In Search Console open Performance → Search results, press Export → Excel and upload the file here. It changes no settings.', 'wpnoinlink' ); ?></p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'wpnl_clicks' ); ?>
				<input type="hidden" name="action" value="wpnl_clicks">
				<p><input type="file" name="wpnl_performance" accept=".xlsx,.zip,.csv">
				<?php
				submit_button( __( 'Compare with the rules', 'wpnoinlink' ), $c ? 'secondary' : 'primary', 'wpnl_clicks_submit', false );
				if ( $c ) {
					echo ' ';
					submit_button( __( 'Delete these numbers', 'wpnoinlink' ), 'delete', 'wpnl_delete', false );
				}
				?>
				</p>
			</form>
			<?php if ( $h ) : ?>
				<p>
					<?php
					if ( '' !== $c['from'] ) {
						/* translators: 1: first date, 2: last date */
						echo esc_html( sprintf( __( '%1$s to %2$s', 'wpnoinlink' ), "\u{2066}{$c['from']}\u{2069}", "\u{2066}{$c['to']}\u{2069}" ) ) . ': ';
					}
					/* translators: 1: clicks on hidden URLs, 2: all clicks */
					echo '<strong>' . esc_html( sprintf( __( '%1$s of %2$s clicks went to URLs that are hidden now.', 'wpnoinlink' ), number_format_i18n( $h['hidden'] ), number_format_i18n( $h['clicks'] ) ) ) . '</strong>';
					if ( $c['full'] ) {
						echo ' ' . esc_html__( 'The export is full (1,000 URLs); pages with fewer clicks are missing.', 'wpnoinlink' );
					}
					?>
				</p>
				<?php if ( ! $h['check'] ) : ?>
					<p><span class="wpnl-badge ok"><?php esc_html_e( 'Good', 'wpnoinlink' ); ?></span> <?php esc_html_e( 'Your rules hide no filter, archive or other page with clicks.', 'wpnoinlink' ); ?></p>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'wpnl_clicks_keep' ); ?>
						<input type="hidden" name="action" value="wpnl_clicks_keep">
						<?php $this->clicks_table( $h['check'], true ); ?>
						<p class="description"><?php esc_html_e( 'Select only pages that you want in Google, such as the filter page of a well-known brand. An exception is for exactly this address; other filters stay hidden. If your SEO plugin sets noindex itself, change it there too.', 'wpnoinlink' ); ?></p>
						<p style="margin:18px 0"><?php submit_button( __( 'Keep the selected pages visible', 'wpnoinlink' ), 'primary', 'wpnl_keep', false ); ?></p>
					</form>
				<?php endif; ?>
				<?php if ( $h['usual'] ) : ?>
					<details>
						<?php /* translators: %s: number of URLs */ ?>
						<summary><?php echo esc_html( sprintf( __( 'Cart, account, login and search pages with clicks: %s. These are meant to be hidden.', 'wpnoinlink' ), number_format_i18n( count( $h['usual'] ) ) ) ); ?></summary>
						<?php $this->clicks_table( $h['usual'], false ); ?>
					</details>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Table of hidden URLs with clicks.
	 *
	 * @param array $rows   Key => [url, clicks, impressions, rule].
	 * @param bool  $select With checkboxes.
	 */
	private function clicks_table( array $rows, $select ) {
		?>
		<div style="overflow-x:auto">
		<table class="widefat striped" style="margin:8px 0">
			<thead><tr>
				<?php if ( $select ) : ?>
					<th><span class="screen-reader-text"><?php esc_html_e( 'Select', 'wpnoinlink' ); ?></span></th>
				<?php endif; ?>
				<th><?php esc_html_e( 'Address', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Clicks', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Impressions', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Rule', 'wpnoinlink' ); ?></th>
			</tr></thead>
			<tbody>
				<?php foreach ( array_slice( $rows, 0, 100, true ) as $key => $row ) : ?>
					<tr>
						<?php if ( $select ) : ?>
							<td>
								<?php if ( '' !== WPNL_Clicks::exception( $row[0] ) ) : ?>
									<input type="checkbox" name="wpnl_keys[]" value="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( rawurldecode( $row[0] ) ); ?>">
								<?php endif; ?>
							</td>
						<?php endif; ?>
						<td class="wpnl-ltr" dir="ltr" style="overflow-wrap:anywhere"><a href="<?php echo esc_url( $row[0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( rawurldecode( (string) preg_replace( '~^https?://[^/]+~i', '', $row[0] ) ) ); ?></a></td>
						<td><?php echo esc_html( number_format_i18n( $row[1] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row[2] ) ); ?></td>
						<td><code dir="ltr"><?php echo esc_html( $row[3] ); ?></code></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
		if ( count( $rows ) > 100 ) {
			/* translators: %s: number of URLs */
			echo '<p class="description">' . esc_html( sprintf( __( 'and %s more with fewer clicks', 'wpnoinlink' ), number_format_i18n( count( $rows ) - 100 ) ) ) . '</p>';
		}
	}

	/** Card: weekly check of the noindex. */
	private function render_watch() {
		$on  = (bool) WPNL_Settings::value( 'noindex_check' );
		$r   = WPNL_Watch::get();
		$bad = WPNL_Watch::bad();
		?>
		<div class="card" id="wpnl-watch">
			<h2 class="title"><?php esc_html_e( 'Weekly noindex check', 'wpnoinlink' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Opens 5 random hidden URLs from the clean-up and the Search Console exports, as a visitor gets them, and looks for the noindex. A new theme, cache or CDN can remove it without anybody noticing.', 'wpnoinlink' ); ?></p>
			<p>
				<span class="wpnl-badge <?php echo $on ? 'ok' : ''; ?>"><?php echo $on ? esc_html__( 'On, once a week', 'wpnoinlink' ) : esc_html__( 'Off', 'wpnoinlink' ); ?></span>
				<a href="<?php echo esc_url( admin_url( 'options-general.php?page=wpnoinlink#wpnl-automation' ) ); ?>"><?php esc_html_e( 'Switch in Settings → Automation', 'wpnoinlink' ); ?></a>
			</p>
			<?php if ( $r ) : ?>
				<p>
					<strong><?php esc_html_e( 'Last check:', 'wpnoinlink' ); ?></strong> <span dir="ltr"><?php echo esc_html( wp_date( 'Y-m-d H:i', $r['t'] ) ); ?></span> —
					<?php
					/* translators: 1: opened URLs, 2: URLs without noindex */
					echo esc_html( sprintf( __( '%1$s opened, %2$s without noindex.', 'wpnoinlink' ), number_format_i18n( $r['n'] ), number_format_i18n( count( $bad ) ) ) );
					if ( $r['failed'] ) {
						/* translators: %s: number of URLs */
						echo ' ' . esc_html( sprintf( __( '%s redirected or did not answer the server, so they say nothing about the noindex.', 'wpnoinlink' ), number_format_i18n( $r['failed'] ) ) );
					}
					?>
				</p>
				<?php if ( $bad ) : ?>
					<ul class="wpnl-ltr" dir="ltr">
						<?php foreach ( $bad as $url ) : ?>
							<li style="overflow-wrap:anywhere"><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( rawurldecode( $url ) ); ?></a></li>
						<?php endforeach; ?>
					</ul>
					<p><?php esc_html_e( 'Purge the page cache and the CDN and check again. If it stays, another plugin or the CDN removes the noindex.', 'wpnoinlink' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'wpnl_watch' ); ?>
				<input type="hidden" name="action" value="wpnl_watch">
				<?php submit_button( __( 'Check now', 'wpnoinlink' ), 'secondary', 'wpnl_watch_now', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Where the URLs of a reason went, compared with the noindex report.
	 *
	 * @param array      $e Reason of WPNL_Exports.
	 * @param array|null $n Its noindex report.
	 */
	private function render_moved( array $e, $n ) {
		if ( WPNL_Exports::is_noindex( $e ) ) {
			echo '<p class="description">' . esc_html__( 'This is the goal for hidden URLs: at first this number rises, after some months it falls.', 'wpnoinlink' ) . '</p>';
			return;
		}
		if ( ! $n ) {
			echo '<p class="description">' . esc_html__( 'Upload the export of “Excluded by ‘noindex’ tag” too, to see where these URLs went.', 'wpnoinlink' ) . '</p>';
			return;
		}
		$m     = WPNL_Exports::moved( $e, $n );
		$parts = array(
			array( 'moved', '#059669', __( 'Moved to noindex (the goal)', 'wpnoinlink' ) ),
			array( 'still', '#4f46e5', __( 'Still in this reason', 'wpnoinlink' ) ),
			array( 'neither', '#9ca3af', __( 'In neither list: indexed, removed or another reason', 'wpnoinlink' ) ),
		);
		?>
		<div class="wpnl-moved">
			<p class="wpnl-key" dir="ltr"><i style="background:#4f46e5"></i> <?php echo esc_html( $e['issue'] ); ?> &nbsp; <i style="background:#059669"></i> <?php echo esc_html( $n['issue'] ); ?></p>
			<h4><?php esc_html_e( 'Where did the URLs go?', 'wpnoinlink' ); ?></h4>
			<div class="wpnl-split" aria-hidden="true">
				<?php foreach ( $parts as $p ) : ?>
					<?php if ( $m[ $p[0] ] ) : ?>
						<span style="flex:<?php echo (int) $m[ $p[0] ]; ?>;background:<?php echo esc_attr( $p[1] ); ?>"></span>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
			<ul>
				<?php foreach ( $parts as $p ) : ?>
					<li><i style="background:<?php echo esc_attr( $p[1] ); ?>"></i> <?php echo esc_html( $p[2] ); ?>:
						<strong><?php echo esc_html( number_format_i18n( $m[ $p[0] ] ) . ' (' . number_format_i18n( 100 * $m[ $p[0] ] / max( 1, $m['total'] ), 0 ) . '%)' ); ?></strong></li>
				<?php endforeach; ?>
			</ul>
			<p class="description">
				<?php
				/* translators: %s: number of URLs */
				echo esc_html( sprintf( __( 'Out of %s URLs that your exports of this reason had so far.', 'wpnoinlink' ), number_format_i18n( $m['total'] ) ) );
				if ( $m['still'] ) {
					/* translators: %s: number of URLs */
					echo ' ' . esc_html( sprintf( __( 'Of those still there, your rules hide %s; only these can move to noindex.', 'wpnoinlink' ), number_format_i18n( $m['hidden'] ) ) );
				}
				if ( ! $m['exact'] ) {
					echo ' ' . esc_html__( 'At least one list is full (1,000 URLs), so these numbers are a sample; the chart shows the real totals.', 'wpnoinlink' );
				}
				if ( $m['stale'] ) {
					echo ' ' . esc_html__( 'The two exports are more than a week apart. Upload both on the same day for a fair comparison.', 'wpnoinlink' );
				}
				?>
			</p>
		</div>
		<?php
	}

	/** Card: Search Console exports of the same reason compared over time. */
	private function render_exports() {
		$all = WPNL_Exports::all();
		?>
		<div class="card" id="wpnl-exports">
			<h2 class="title"><?php esc_html_e( 'Compare Search Console exports', 'wpnoinlink' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Every Excel or zip export you upload on this page is remembered. Upload a newer export of the same reason after a few weeks to see which URLs left the report and which are new. (A single CSV file has neither the name of the reason nor the chart.)', 'wpnoinlink' ); ?></p>
			<?php $remind = WPNL_Exports::reminder(); ?>
			<?php if ( '' !== $remind ) : ?>
				<p class="wpnl-remind"><?php echo esc_html( $remind ); ?></p>
			<?php endif; ?>
			<details>
				<summary><?php esc_html_e( 'What happens to the old URLs in Search Console?', 'wpnoinlink' ); ?></summary>
				<ol>
					<li><?php esc_html_e( 'First they move: Google visits a URL again, sees the noindex and moves it from “Crawled - currently not indexed” to “Excluded by ‘noindex’ tag”. Both belong to “Not indexed”, so the total does not fall yet.', 'wpnoinlink' ); ?></li>
					<li><?php esc_html_e( 'Later they leave: without links Google visits them less and less and drops most of them from the report. That usually takes months.', 'wpnoinlink' ); ?></li>
					<li><?php esc_html_e( 'Some stay under noindex for a long time. That is not an error and does not hurt your other pages.', 'wpnoinlink' ); ?></li>
					<li><?php esc_html_e( 'Do not block these URLs in robots.txt: Google could no longer see the noindex and would keep them.', 'wpnoinlink' ); ?></li>
				</ol>
			</details>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'wpnl_export_add' ); ?>
				<input type="hidden" name="action" value="wpnl_export_add">
				<p><input type="file" name="wpnl_export" accept=".xlsx,.zip" required>
				<?php submit_button( __( 'Remember this export', 'wpnoinlink' ), 'secondary', 'wpnl_export_submit', false ); ?></p>
				<p class="description"><?php esc_html_e( 'Only for the comparison: it adds no rules and does not change the clean-up. Upload “Crawled - currently not indexed” and “Excluded by ‘noindex’ tag” one after the other.', 'wpnoinlink' ); ?></p>
			</form>
			<?php foreach ( $all as $key => $e ) : ?>
				<?php
				$t      = WPNL_Exports::trend( $e );
				$change = null === $t['change'] ? '' : ' (' . ( $t['change'] > 0 ? '+' : '' ) . number_format_i18n( $t['change'], 0 ) . '%)';
				/* translators: 1: date, 2: date */
				$period = sprintf( __( '%1$s to %2$s', 'wpnoinlink' ), "\u{2066}{$t['from']}\u{2069}", "\u{2066}{$t['to']}\u{2069}" );
				$target = WPNL_Exports::is_noindex( $e ) ? null : WPNL_Exports::noindex_of( $e, $all );
				?>
				<div class="wpnl-export">
					<h3><bdi dir="ltr"><?php echo esc_html( $e['issue'] ); ?></bdi></h3>
					<p><strong><bdi dir="ltr"><?php echo esc_html( number_format_i18n( $t['first'] ) . ' → ' . number_format_i18n( $t['last'] ) . $change ); ?></bdi></strong>
						<span class="description"><?php echo esc_html( $period ); ?></span></p>
					<?php echo WPNL_Exports::svg( $e['chart'], $e['issue'] . ', ' . $period, $target ? $target['chart'] : array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- numbers, and texts escaped in svg(). ?>
					<?php $this->render_moved( $e, $target ); ?>
					<?php if ( empty( $e['prev'] ) ) : ?>
						<p class="description"><?php esc_html_e( 'This is the first export of this reason. The comparison starts with the next one.', 'wpnoinlink' ); ?></p>
					<?php else : ?>
						<?php $new = WPNL_Exports::by_rule( $e['new'] ); ?>
						<p>
							<?php
							/* translators: 1: date, 2: number of URLs, 3: number of URLs */
							echo esc_html( sprintf( __( 'Since the export of %1$s: %2$s URLs left the report, %3$s are new.', 'wpnoinlink' ), "\u{2066}{$e['prev']}\u{2069}", number_format_i18n( count( $e['gone'] ) ), number_format_i18n( count( $e['new'] ) ) ) );
							?>
						</p>
						<?php if ( ! $e['gone_ok'] || ! $e['new_ok'] ) : ?>
							<p class="description"><?php esc_html_e( 'Search Console exports at most 1,000 URLs, and one of the two lists is full. These two numbers are therefore not exact; trust the chart.', 'wpnoinlink' ); ?></p>
						<?php endif; ?>
						<?php if ( $new['rules'] ) : ?>
							<p>
								<?php
								/* translators: %s: number of URLs */
								echo esc_html( sprintf( __( 'New ones that your rules already hide: %s', 'wpnoinlink' ), number_format_i18n( array_sum( $new['rules'] ) ) ) );
								?>
								<span class="wpnl-ltr" dir="ltr">
								<?php foreach ( array_slice( $new['rules'], 0, 6, true ) as $rule => $n ) : ?>
									<code><?php echo esc_html( $rule . ' × ' . $n ); ?></code>
								<?php endforeach; ?>
								</span>
							</p>
						<?php endif; ?>
						<?php
						/* translators: %s: number of URLs */
						$this->url_list( __( 'New ones without a rule: %s', 'wpnoinlink' ), $new['open'] );
						/* translators: %s: number of URLs */
						$this->url_list( __( 'URLs that left the report: %s', 'wpnoinlink' ), $e['gone'] );
						?>
						<?php if ( $e['gone'] ) : ?>
							<p class="description"><?php esc_html_e( 'A URL that left was either indexed or moved to another reason, for example “Excluded by noindex”, which is the goal for hidden URLs.', 'wpnoinlink' ); ?></p>
						<?php endif; ?>
					<?php endif; ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'wpnl_export_forget' ); ?>
						<input type="hidden" name="action" value="wpnl_export_forget">
						<input type="hidden" name="wpnl_key" value="<?php echo esc_attr( $key ); ?>">
						<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete these numbers', 'wpnoinlink' ); ?></button>
					</form>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Collapsed list of URLs.
	 *
	 * @param string   $title Title with %s for the number.
	 * @param string[] $urls  URLs.
	 */
	private function url_list( $title, array $urls ) {
		if ( ! $urls ) {
			return;
		}
		?>
		<details>
			<summary><?php echo esc_html( sprintf( $title, number_format_i18n( count( $urls ) ) ) ); ?></summary>
			<ul class="wpnl-ltr" dir="ltr" style="max-height:220px;overflow:auto">
				<?php foreach ( array_slice( $urls, 0, 200 ) as $url ) : ?>
					<li style="overflow-wrap:anywhere"><?php echo esc_html( rawurldecode( $url ) ); ?></li>
				<?php endforeach; ?>
			</ul>
		</details>
		<?php
	}

	/**
	 * How fast the clean-up goes on, and when it may be finished.
	 *
	 * @param array $c Clean-up.
	 */
	private function render_pace( array $c ) {
		$p   = WPNL_Cleanup::pace( $c );
		$max = max( 1, max( $p['days'] ) );
		if ( array_sum( $p['days'] ) ) :
			?>
			<div class="wpnl-bar wpnl-pace" dir="ltr" style="height:56px;max-width:420px">
				<?php foreach ( $p['days'] as $d => $n ) : ?>
					<div style="height:<?php echo esc_attr( round( 100 * $n / $max, 2 ) ); ?>%" title="<?php echo esc_attr( $d . ': ' . $n ); ?>"><span style="height:100%"></span></div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<p>
			<?php
			/* translators: %s: number of URLs */
			echo esc_html( sprintf( __( 'Old URLs visited in the last 7 days: %s.', 'wpnoinlink' ), number_format_i18n( $p['week'] ) ) ) . ' ';
			if ( null === $p['need'] ) {
				esc_html_e( 'When it will be finished can be estimated after a few days with visits.', 'wpnoinlink' );
			} elseif ( $p['need'] > 14 ) {
				/* translators: %s: number of weeks (3 or more) */
				echo esc_html( sprintf( __( 'At this pace it takes about %s more weeks.', 'wpnoinlink' ), number_format_i18n( ceil( $p['need'] / 7 ) ) ) );
			} else {
				/* translators: %s: number of days */
				echo esc_html( sprintf( _n( 'At this pace it takes about %s more day.', 'At this pace it takes about %s more days.', $p['need'], 'wpnoinlink' ), number_format_i18n( $p['need'] ) ) );
			}
			if ( $p['late'] ) {
				/* translators: %s: date */
				echo ' ' . esc_html( sprintf( __( 'The sitemap ends before that, on %s. Then upload a new export to go on with the rest.', 'wpnoinlink' ), wp_date( 'Y-m-d', $c['until'] ) ) );
			}
			?>
		</p>
		<?php
	}

	/** Button that opens ten of the old URLs and looks at their noindex. */
	private function render_check_old() {
		?>
		<div id="wpnl-check-old">
			<p><button type="button" class="button"><?php esc_html_e( 'Check 10 old URLs', 'wpnoinlink' ); ?></button> <span class="wpnl-check-state" role="status"></span></p>
			<ul class="wpnl-check-list" hidden></ul>
			<p class="description"><?php esc_html_e( 'Opens ten random URLs of the list one after another and checks that they answer and have noindex. It only runs when you press the button.', 'wpnoinlink' ); ?></p>
		</div>
		<?php
	}

	/** Last requests for the temporary sitemap. */
	private function render_requests() {
		$rows = WPNL_Cleanup::requests();
		$who  = array(
			'google' => array( 'ok', __( 'Google', 'wpnoinlink' ) ),
			'claim'  => array( 'warn', __( 'Calls itself Googlebot, not confirmed', 'wpnoinlink' ) ),
			'other'  => array( '', __( 'Someone else, for example you', 'wpnoinlink' ) ),
		);
		$note = array(
			404 => __( 'address of an earlier clean-up', 'wpnoinlink' ),
			410 => __( 'sitemap paused or ended', 'wpnoinlink' ),
		);
		?>
		<details class="wpnl-requests"<?php echo $rows ? ' open' : ''; ?>>
			<summary><?php esc_html_e( 'Who opened the sitemap?', 'wpnoinlink' ); ?></summary>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'No request for the sitemap has reached WordPress yet.', 'wpnoinlink' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="margin:8px 0">
					<thead><tr><th><?php esc_html_e( 'Time', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Visitor', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Answer', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'URLs', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Ready after', 'wpnoinlink' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $rows as $r ) : ?>
							<tr>
								<td><span dir="ltr"><?php echo esc_html( wp_date( 'Y-m-d H:i', $r['t'] ) ); ?></span></td>
								<td><span class="wpnl-badge <?php echo esc_attr( $who[ $r['w'] ][0] ); ?>"><?php echo esc_html( $who[ $r['w'] ][1] ); ?></span></td>
								<td><code><?php echo esc_html( $r['c'] ); ?></code> <?php echo esc_html( $note[ $r['c'] ] ?? '' ); ?></td>
								<td><?php echo esc_html( $r['n'] ? number_format_i18n( $r['n'] ) : '—' ); ?></td>
								<td>
									<?php
									/* translators: %s: seconds */
									echo esc_html( $r['ms'] ? sprintf( __( '%s s', 'wpnoinlink' ), number_format_i18n( $r['ms'] / 1000, 1 ) ) : '—' );
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'If Search Console says “Couldn’t fetch” and there is no row for that time, the request was stopped before WordPress: by the CDN, a firewall or the server.', 'wpnoinlink' ); ?></p>
		</details>
		<?php
	}

	/** Card: can the plugin tell Google from others on this site? */
	private function render_google() {
		$r       = WPNL_Crawl_Log::recognition();
		$remote  = WPNL_Crawl_Log::remote_ip();
		$used    = WPNL_Crawl_Log::client_ip();
		$headers = WPNL_Crawl_Log::address_headers();
		$header  = (string) WPNL_Settings::value( 'ip_header' );
		$proxies = (string) WPNL_Settings::value( 'ip_proxies' );
		$behind  = $remote === $used && array_diff( $headers, array( $remote ) );
		$badges  = array(
			'ok'     => array( 'ok', __( 'Yes', 'wpnoinlink' ) ),
			'hidden' => array( 'warn', __( 'No', 'wpnoinlink' ) ),
			'lost'   => array( 'warn', __( 'Not any more', 'wpnoinlink' ) ),
		);
		$badge   = $badges[ $r['state'] ] ?? array( '', __( 'Not known yet', 'wpnoinlink' ) );
		$options = $headers;
		if ( '' !== $header && ! in_array( strtolower( $header ), array_map( 'strtolower', array_keys( $headers ) ), true ) ) {
			$options[ $header ] = '';
		}
		$choice = $header;
		if ( '' === $header && $r['broken'] && isset( $headers[ $r['header'] ] ) ) {
			// Suggest what the last visits of Googlebot showed, if this request has the same header.
			$choice  = $r['header'];
			$proxies = implode( "\n", array_unique( array_merge( array( $remote ), $r['proxies'] ) ) );
		} elseif ( '' === $header && $behind ) {
			$proxies = $remote;
		}
		?>
		<div class="card" id="wpnl-google">
			<h2 class="title"><?php esc_html_e( 'Is Google recognised?', 'wpnoinlink' ); ?> <span class="wpnl-badge <?php echo esc_attr( $badge[0] ); ?>"><?php echo esc_html( $badge[1] ); ?></span></h2>
			<p><?php echo esc_html( WPNL_Crawl_Log::recognition_text( $r ) ); ?></p>
			<details>
				<summary><?php esc_html_e( 'How is this checked?', 'wpnoinlink' ); ?></summary>
				<p class="description"><?php esc_html_e( 'Only visits that call themselves Googlebot are looked at. The first confirmed one of a day is enough: after it this check writes nothing until the next day.', 'wpnoinlink' ); ?></p>
				<p class="description"><?php esc_html_e( 'To test it now: open a page of your site that is not cached with URL inspection in Search Console, choose “Test live URL”, and reload this page.', 'wpnoinlink' ); ?></p>
			</details>
			<details class="wpnl-cdn"<?php echo $r['broken'] || ( $behind && 'ok' !== $r['state'] ) ? ' open' : ''; ?>>
				<summary><?php esc_html_e( 'The site is behind a CDN or proxy', 'wpnoinlink' ); ?></summary>
				<p>
					<?php
					/* translators: %s: IP address */
					echo esc_html( sprintf( __( 'Address the plugin sees for you now: %s', 'wpnoinlink' ), "\u{2066}" . ( '' !== $used ? $used : '?' ) . "\u{2069}" ) );
					?>
					<br>
					<?php
					if ( $behind ) {
						esc_html_e( 'A header of this request holds another address. Search the web for “what is my IP”: if your address is the one in the header, choose that header below. If it is the one above, nothing needs to be set.', 'wpnoinlink' );
					} elseif ( ! $headers ) {
						esc_html_e( 'This request has no header with an address, so either there is no CDN in front of the site, or it does not pass the address on. In that case ask the CDN’s support to send it.', 'wpnoinlink' );
					} else {
						esc_html_e( 'If this is your own address (search the web for “what is my IP”), nothing needs to be changed.', 'wpnoinlink' );
					}
					?>
				</p>
				<?php if ( $options ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'wpnl_ip' ); ?>
						<input type="hidden" name="action" value="wpnl_ip">
						<p><label for="wpnl-ip-header"><?php esc_html_e( 'Header with the visitor’s address', 'wpnoinlink' ); ?></label><br>
							<select id="wpnl-ip-header" name="wpnl_ip_header">
								<option value=""><?php esc_html_e( 'None (no CDN, or Cloudflare)', 'wpnoinlink' ); ?></option>
								<?php foreach ( $options as $name => $ip ) : ?>
									<option value="<?php echo esc_attr( $name ); ?>"<?php selected( strtolower( $name ), strtolower( $choice ) ); ?>><?php echo esc_html( "\u{2066}" . $name . ( '' !== $ip ? ': ' . $ip : '' ) . "\u{2069}" ); ?></option>
								<?php endforeach; ?>
							</select></p>
						<p><label for="wpnl-ip-proxies"><?php esc_html_e( 'Addresses of the CDN, one per line', 'wpnoinlink' ); ?></label><br>
							<textarea id="wpnl-ip-proxies" name="wpnl_ip_proxies" rows="4" class="large-text code" dir="ltr" placeholder="203.0.113.0/24"><?php echo esc_textarea( $proxies ); ?></textarea></p>
						<p class="description"><?php esc_html_e( 'The header is believed only when a visit comes from one of these addresses, because anyone can send such a header. A CDN has many addresses: get the complete list from its website or support.', 'wpnoinlink' ); ?></p>
						<?php submit_button( __( 'Save', 'wpnoinlink' ), 'secondary', 'wpnl_ip_save', false ); ?>
					</form>
				<?php endif; ?>
			</details>
		</div>
		<?php
	}

	/** Card: clean-up of old URLs that Google already knows. */
	private function render_cleanup() {
		$c = WPNL_Cleanup::get();
		?>
		<div class="card" id="wpnl-cleanup">
			<h2 class="title"><?php esc_html_e( 'Clean up old URLs in Google', 'wpnoinlink' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Google keeps URLs it already knows until it crawls them again and sees their noindex, which can take months. Upload the export of a Search Console reason (for example Crawled - currently not indexed): the URLs that your rules hide go into a temporary sitemap, and the plugin counts which ones Googlebot has visited again.', 'wpnoinlink' ); ?></p>
			<?php
			if ( $c ) {
				$total   = count( $c['urls'] );
				$seen    = count( array_intersect_key( WPNL_Cleanup::seen(), $c['urls'] ) );
				$pending = WPNL_Cleanup::pending( $c );
				$blocker = WPNL_Cleanup::blocker();
				$ended   = time() >= $c['until'];
				$state   = WPNL_Cleanup::status()['state'];
				$unread  = in_array( $state, array( 'unread', 'unproven' ), true );
				$google  = WPNL_Crawl_Log::recognition();
				?>
				<?php if ( '' !== $blocker || $unread ) : ?>
					<div class="notice notice-warning inline"><p><?php echo esc_html( WPNL_Cleanup::message( $unread ? $state : $blocker ) ); ?></p></div>
				<?php endif; ?>
				<?php if ( ! WPNL_Settings::value( 'crawl_log' ) ) : ?>
					<div class="notice notice-warning inline"><p><?php esc_html_e( 'Visits are not counted: “Log verified Googlebot crawls” is off in the settings.', 'wpnoinlink' ); ?></p></div>
				<?php endif; ?>
				<?php if ( $google['broken'] ) : ?>
					<div class="notice notice-warning inline"><p><?php echo esc_html( WPNL_Crawl_Log::recognition_text( $google ) ); ?> <a href="<?php echo esc_url( admin_url( 'options-general.php?page=wpnoinlink&tab=crawl#wpnl-google' ) ); ?>"><?php esc_html_e( 'Solve this', 'wpnoinlink' ); ?></a></p></div>
				<?php endif; ?>
				<?php
				$blocked = 0;
				$robots  = WPNL_Robots::content();
				if ( $robots ) {
					$parsed = WPNL_Robots::parse( $robots );
					foreach ( $pending as $url ) {
						$q        = wp_parse_url( $url, PHP_URL_QUERY );
						$blocked += null === WPNL_Robots::blocked_by( $parsed, wp_parse_url( $url, PHP_URL_PATH ) . ( $q ? '?' . $q : '' ) ) ? 0 : 1;
					}
				}
				if ( $blocked ) :
					?>
					<div class="notice notice-warning inline"><p>
						<?php
						/* translators: %d: number of URLs */
						echo esc_html( sprintf( _n( 'robots.txt blocks %d of these URLs, so Google cannot see its noindex.', 'robots.txt blocks %d of these URLs, so Google cannot see their noindex.', $blocked, 'wpnoinlink' ), $blocked ) );
						?>
					</p></div>
				<?php endif; ?>
				<p><strong>
					<?php
					/* translators: 1: URLs visited again, 2: all URLs */
					echo esc_html( sprintf( __( 'Googlebot has visited %1$s of %2$s old URLs again.', 'wpnoinlink' ), number_format_i18n( $seen ), number_format_i18n( $total ) ) );
					?>
				</strong></p>
				<div class="wpnl-progress"><span style="width:<?php echo esc_attr( $total ? round( 100 * $seen / $total, 1 ) : 0 ); ?>%"></span></div>
				<?php if ( ! $total ) : ?>
					<p><?php echo esc_html( WPNL_Cleanup::message( 'empty' ) ); ?></p>
				<?php elseif ( ! $pending ) : ?>
					<p><span class="wpnl-badge ok"><?php esc_html_e( 'Finished', 'wpnoinlink' ); ?></span> <?php echo esc_html( WPNL_Cleanup::message( 'finished' ) ); ?></p>
				<?php elseif ( $ended ) : ?>
					<p><span class="wpnl-badge warn"><?php esc_html_e( 'Ended', 'wpnoinlink' ); ?></span> <?php echo esc_html( WPNL_Cleanup::message( 'ended' ) ); ?></p>
				<?php else : ?>
					<p><label for="wpnl-old-sitemap"><?php esc_html_e( 'Submit this address once in Search Console → Sitemaps:', 'wpnoinlink' ); ?></label>
						<input type="text" id="wpnl-old-sitemap" class="large-text code" dir="ltr" readonly onfocus="this.select()" value="<?php echo esc_attr( WPNL_Cleanup::sitemap_url( $c ) ); ?>"></p>
					<p class="description">
						<?php
						echo esc_html( $c['read'] ? sprintf( /* translators: %s: date and time */ __( 'Google last read the sitemap on %s.', 'wpnoinlink' ), wp_date( 'Y-m-d H:i', $c['read'] ) ) : __( 'Google has not read the sitemap yet.', 'wpnoinlink' ) );
						echo ' ' . esc_html( sprintf( /* translators: %s: date */ __( 'It ends by itself on %s, or when all URLs were visited.', 'wpnoinlink' ), wp_date( 'Y-m-d', $c['until'] ) ) );
						?>
					</p>
				<?php endif; ?>
				<?php
				if ( $pending && ! $ended ) {
					$this->render_pace( $c );
					if ( '' === $blocker ) {
						$this->render_check_old();
					}
				}
				$this->render_requests();
				?>
				<p class="description"><?php esc_html_e( 'A sitemap is a hint, Google decides when to crawl. In Search Console the number under “Excluded by noindex” rises first: that is the goal. Visits answered by a page cache are not counted here; a server log (below) adds them.', 'wpnoinlink' ); ?></p>
				<?php if ( $c['actions'] || $c['over'] ) : ?>
					<p class="description">
						<?php
						if ( $c['actions'] ) {
							/* translators: %s: number of URLs */
							echo esc_html( sprintf( __( 'Left out: %s add-to-cart and other action URLs, which Google should not open.', 'wpnoinlink' ), number_format_i18n( count( $c['actions'] ) ) ) ) . ' ';
						}
						if ( $c['over'] ) {
							/* translators: 1: number of URLs, 2: limit */
							echo esc_html( sprintf( __( '%1$s URLs did not fit: one clean-up holds %2$s.', 'wpnoinlink' ), number_format_i18n( $c['over'] ), number_format_i18n( WPNL_Cleanup::MAX ) ) );
						}
						?>
					</p>
				<?php endif; ?>
				<?php if ( $c['skipped'] ) : ?>
					<details>
						<summary><?php echo esc_html( sprintf( /* translators: %s: number of URLs */ __( 'Not in the sitemap, because no rule hides them: %s', 'wpnoinlink' ), number_format_i18n( count( $c['skipped'] ) ) ) ); ?></summary>
						<p class="description"><?php esc_html_e( 'Products, categories and posts in this list are real pages: they need better content and internal links, not noindex.', 'wpnoinlink' ); ?></p>
						<ul class="wpnl-ltr" dir="ltr" style="max-height:220px;overflow:auto">
							<?php foreach ( array_slice( $c['skipped'], 0, 200 ) as $url ) : ?>
								<li style="overflow-wrap:anywhere"><?php echo esc_html( rawurldecode( $url ) ); ?></li>
							<?php endforeach; ?>
						</ul>
					</details>
				<?php endif; ?>
				<?php
			}
			?>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px">
				<?php wp_nonce_field( 'wpnl_cleanup' ); ?>
				<input type="hidden" name="action" value="wpnl_cleanup">
				<p><input type="file" name="wpnl_old" accept=".xlsx,.csv,.zip,.txt"></p>
				<?php submit_button( $c ? __( 'Add another export', 'wpnoinlink' ) : __( 'Start the clean-up', 'wpnoinlink' ), $c ? 'secondary' : 'primary', 'wpnl_start', false ); ?>
				<?php
				if ( $c ) {
					submit_button( __( 'Delete the clean-up', 'wpnoinlink' ), 'delete', 'wpnl_delete', false );
				}
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Card: optional analysis of a server access log.
	 *
	 * @param array|null|false $log Result, null when unreadable, false when none was sent.
	 */
	private function render_access_log( $log ) {
		?>
		<div class="card" id="wpnl-access-log">
			<h2 class="title"><?php esc_html_e( 'Server access log (optional)', 'wpnoinlink' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Useful on sites with a page cache or CDN: pages served from the cache never reach WordPress and are missing from the Googlebot report, but the web server logs them. The file is read once and not kept.', 'wpnoinlink' ); ?></p>
			<?php if ( null === $log || ( $log && ! $log['parsed'] ) ) : ?>
				<div class="notice notice-error inline"><p>
					<?php
					if ( null === $log ) {
						esc_html_e( 'The file could not be read.', 'wpnoinlink' );
					} elseif ( $log['agent'] ) {
						esc_html_e( 'The file mentions Googlebot, but not in the combined log format of Apache, LiteSpeed and nginx, or for another site.', 'wpnoinlink' );
					} else {
						esc_html_e( 'No Googlebot requests in this file.', 'wpnoinlink' );
					}
					?>
				</p></div>
			<?php elseif ( $log ) : ?>
				<?php if ( $log['pages'] ) : ?>
					<p><strong>
						<?php
						/* translators: 1: page requests, 2: requests to hidden URLs, 3: percent */
						echo esc_html( sprintf( __( 'Googlebot requested %1$s pages; %2$s of them (%3$s%%) are URLs that your rules hide.', 'wpnoinlink' ), number_format_i18n( $log['pages'] ), number_format_i18n( $log['hidden'] ), number_format_i18n( 100 * $log['hidden'] / $log['pages'], 1 ) ) );
						?>
					</strong></p>
				<?php endif; ?>
				<ul style="list-style:disc;padding-inline-start:20px">
					<?php if ( $log['from'] ) : ?>
						<li><?php echo esc_html( sprintf( /* translators: 1: first day, 2: last day */ __( 'Period: %1$s to %2$s', 'wpnoinlink' ), wp_date( 'Y-m-d', $log['from'] ), wp_date( 'Y-m-d', $log['to'] ) ) ); ?></li>
					<?php endif; ?>
					<?php if ( $log['status'] ) : ?>
						<li><?php esc_html_e( 'Answers by status code:', 'wpnoinlink' ); ?> <span dir="ltr"><?php echo esc_html( implode( ', ', array_map( static function ( $code, $n ) { return $code . ' × ' . $n; }, array_keys( $log['status'] ), $log['status'] ) ) ); ?></span></li>
					<?php endif; ?>
					<?php if ( $log['rules'] ) : ?>
						<li><?php esc_html_e( 'Most crawled rules:', 'wpnoinlink' ); ?> <span dir="ltr"><?php echo esc_html( implode( ', ', array_map( static function ( $rule, $n ) { return $rule . ' × ' . $n; }, array_keys( array_slice( $log['rules'], 0, 8, true ) ), array_slice( $log['rules'], 0, 8, true ) ) ) ); ?></span></li>
					<?php endif; ?>
					<li><?php echo esc_html( sprintf( /* translators: %s: number */ __( 'Images, scripts and styles, not counted: %s', 'wpnoinlink' ), number_format_i18n( $log['assets'] ) ) ); ?></li>
					<?php if ( WPNL_Cleanup::get() ) : ?>
						<li><?php echo esc_html( sprintf( /* translators: %s: number */ __( 'Old URLs newly ticked off in the clean-up: %s', 'wpnoinlink' ), number_format_i18n( $log['ticked'] ) ) ); ?></li>
					<?php endif; ?>
					<?php if ( $log['unverified'] ) : ?>
						<li><?php echo esc_html( sprintf( /* translators: %s: number */ __( 'Not counted, because the address could not be confirmed as Google: %s. If this is most of them, the log has the addresses of a CDN such as Cloudflare instead of the visitors.', 'wpnoinlink' ), number_format_i18n( $log['unverified'] ) ) ); ?></li>
					<?php endif; ?>
				</ul>
				<?php if ( ! $log['complete'] ) : ?>
					<div class="notice notice-warning inline"><p><?php echo esc_html( sprintf( /* translators: %s: number of lines */ __( 'The time limit was reached after %s lines; the numbers cover only the first part of the file. For the whole file use WP-CLI: wp wpnl access-log file', 'wpnoinlink' ), number_format_i18n( $log['lines'] ) ) ); ?></p></div>
				<?php endif; ?>
				<?php if ( $log['suggest']['items'] ) : ?>
					<p><a href="#wpnl-suggestions"><?php esc_html_e( 'Show the rules suggested by this log', 'wpnoinlink' ); ?></a></p>
				<?php endif; ?>
			<?php endif; ?>
			<details <?php echo $log || null === $log ? 'open' : ''; ?>>
				<summary><?php esc_html_e( 'Upload a log file', 'wpnoinlink' ); ?></summary>
				<ul style="list-style:disc;padding-inline-start:20px">
					<li><?php esc_html_e( 'cPanel: Metrics → Raw Access → click the domain name.', 'wpnoinlink' ); ?></li>
					<li><?php esc_html_e( 'DirectAdmin: Site Summary / Statistics / Logs, or the monthly .tar.gz file in the folder domains/your-domain/logs of the File Manager.', 'wpnoinlink' ); ?></li>
				</ul>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( add_query_arg( array( 'page' => 'wpnoinlink', 'tab' => 'tools' ), admin_url( 'options-general.php' ) ) ); ?>#wpnl-access-log">
					<?php wp_nonce_field( 'wpnl_access' ); ?>
					<input type="hidden" name="wpnl_access" value="1">
					<p><input type="file" name="wpnl_access_file" accept=".log,.txt,.gz,.tgz"></p>
					<p class="description"><?php echo esc_html( sprintf( /* translators: %s: size, for example 64 MB */ __( 'Plain, .gz or .tar.gz, up to %s on this server.', 'wpnoinlink' ), size_format( wp_max_upload_size() ) ) ); ?></p>
					<?php submit_button( __( 'Analyze the log', 'wpnoinlink' ), 'secondary', '', false ); ?>
				</form>
			</details>
		</div>
		<?php
	}

	/** Card with the last settings changes and a restore button for each. */
	private function render_history() {
		$list = WPNL_History::get();
		?>
		<div class="card wpnl-history" id="wpnl-history">
			<h2 class="title"><?php esc_html_e( '4) Settings history', 'wpnoinlink' ); ?></h2>
			<p><?php esc_html_e( 'The last 10 changes of the settings. If a change hid the wrong pages, put back the version before it with one click.', 'wpnoinlink' ); ?></p>
			<?php if ( ! $list ) : ?>
				<p class="description"><?php esc_html_e( 'No changes recorded yet. Changes made from now on show up here.', 'wpnoinlink' ); ?></p>
			<?php else : ?>
				<?php foreach ( $list as $i => $entry ) : ?>
					<?php
					$changes = WPNL_History::diff( (array) $entry['old'], (array) $entry['new'] );
					$user    = $entry['user'] ? get_userdata( (int) $entry['user'] ) : null;
					?>
					<div class="wpnl-history-item">
						<p>
							<strong><?php echo esc_html( WPNL_History::source_label( $entry['source'] ) ); ?></strong>
							<span class="description">— <?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $entry['t'] ) ); ?><?php echo $user ? ' — ' . esc_html( $user->display_name ) : ''; ?></span>
							<?php if ( 0 === $i ) : ?>
								<span class="wpnl-badge"><?php esc_html_e( 'latest', 'wpnoinlink' ); ?></span>
							<?php endif; ?>
						</p>
						<ul>
							<?php foreach ( array_slice( $changes, 0, 8 ) as $change ) : ?>
								<li class="wpnl-change-<?php echo esc_attr( $change[0] ); ?>"><?php echo esc_html( 'add' === $change[0] ? '+ ' : ( 'remove' === $change[0] ? '− ' : '• ' ) ) . wp_kses( WPNL_History::html( $change[1] ), array( 'bdi' => array( 'dir' => true ) ) ); ?></li>
							<?php endforeach; ?>
							<?php if ( count( $changes ) > 8 ) : ?>
								<li><?php echo esc_html( sprintf( /* translators: %d: number of further changes */ __( '… and %d more', 'wpnoinlink' ), count( $changes ) - 8 ) ); ?></li>
							<?php endif; ?>
						</ul>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm(<?php echo esc_attr( wp_json_encode( 0 === $i ? __( 'Undo this change?', 'wpnoinlink' ) : __( 'Put back the settings as they were before this change? The changes made after it are undone too.', 'wpnoinlink' ) ) ); ?>);">
							<?php wp_nonce_field( 'wpnl_restore' ); ?>
							<input type="hidden" name="action" value="wpnl_restore">
							<input type="hidden" name="t" value="<?php echo (int) $entry['t']; ?>">
							<?php submit_button( 0 === $i ? __( 'Undo this change', 'wpnoinlink' ) : __( 'Restore the version before this change', 'wpnoinlink' ), 'secondary small', '', false ); ?>
						</form>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Readable names of timeline events.
	 *
	 * @param string[] $types Event types.
	 * @return string[]
	 */
	private static function event_labels( array $types ) {
		$names = array(
			'activated' => __( 'activated', 'wpnoinlink' ),
			'settings'  => __( 'settings saved', 'wpnoinlink' ),
			'dry_on'    => __( 'dry run on', 'wpnoinlink' ),
			'dry_off'   => __( 'dry run off', 'wpnoinlink' ),
			'reset'     => __( 'settings reset', 'wpnoinlink' ),
			'import'    => __( 'settings imported', 'wpnoinlink' ),
		);
		return array_map(
			static function ( $t ) use ( $names ) {
				return $names[ $t ] ?? $t;
			},
			array_values( array_unique( $types ) )
		);
	}

	/**
	 * Before / after tiles.
	 *
	 * @param array|null $cmp WPNL_Stats::compare() result.
	 */
	private function render_compare( $cmp ) {
		?>
		<div class="card wpnl-compare">
			<h2 class="title"><?php esc_html_e( 'Before and after', 'wpnoinlink' ); ?></h2>
			<?php if ( ! $cmp ) : ?>
				<p><?php esc_html_e( 'Not enough data yet. After a few days of Googlebot visits, the first week is compared here with the latest week.', 'wpnoinlink' ); ?></p>
			<?php else : ?>
				<div class="wpnl-tiles">
					<div class="wpnl-tile">
						<span><?php echo esc_html( sprintf( /* translators: %d: days */ __( 'First %d days', 'wpnoinlink' ), $cmp['span'] ) ); ?></span>
						<strong><?php echo esc_html( number_format_i18n( $cmp['first']['matched'], 1 ) ); ?></strong>
						<small><?php echo esc_html( sprintf( /* translators: 1: hits per day, 2: percent */ __( 'hidden-URL hits/day of %1$s (%2$s%%)', 'wpnoinlink' ), number_format_i18n( $cmp['first']['all'], 1 ), number_format_i18n( $cmp['first']['share'], 1 ) ) ); ?></small>
					</div>
					<div class="wpnl-tile">
						<span><?php echo esc_html( sprintf( /* translators: %d: days */ __( 'Last %d days', 'wpnoinlink' ), $cmp['span'] ) ); ?></span>
						<strong><?php echo esc_html( number_format_i18n( $cmp['last']['matched'], 1 ) ); ?></strong>
						<small><?php echo esc_html( sprintf( /* translators: 1: hits per day, 2: percent */ __( 'hidden-URL hits/day of %1$s (%2$s%%)', 'wpnoinlink' ), number_format_i18n( $cmp['last']['all'], 1 ), number_format_i18n( $cmp['last']['share'], 1 ) ) ); ?></small>
					</div>
					<div class="wpnl-tile <?php echo null !== $cmp['change'] && $cmp['change'] <= 0 ? 'good' : 'bad'; ?>">
						<span><?php esc_html_e( 'Change', 'wpnoinlink' ); ?></span>
						<strong dir="ltr"><?php echo null === $cmp['change'] ? '—' : esc_html( ( $cmp['change'] > 0 ? '+' : '' ) . number_format_i18n( $cmp['change'], 0 ) . '%' ); ?></strong>
						<small><?php echo esc_html( sprintf( /* translators: %s: number of requests */ __( '≈ %s fewer wasted Googlebot requests per week', 'wpnoinlink' ), number_format_i18n( $cmp['saved'], 0 ) ) ); ?></small>
					</div>
				</div>
				<p class="description"><?php esc_html_e( 'Googlebot keeps re-crawling URLs it already knows for a while; the purple share should fall over weeks, not days.', 'wpnoinlink' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Googlebot report tab. */
	private function render_crawl() {
		$log  = WPNL_Crawl_Log::get();
		$cmp  = WPNL_Stats::compare( $log['days'] );
		$span = (int) min( 90, max( 30, ceil( ( time() - WPNL_Stats::installed() ) / DAY_IN_SECONDS ) + 1 ) );
		$evts = array();
		foreach ( WPNL_Stats::events() as $ev ) {
			$evts[ gmdate( 'Y-m-d', (int) $ev['t'] ) ][] = $ev['e'];
		}
		$days = array();
		for ( $i = $span - 1; $i >= 0; $i-- ) {
			$d          = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$days[ $d ] = $log['days'][ $d ] ?? array( 'all' => 0, 'matched' => 0, 'rules' => array() );
		}
		$max     = max( 1, max( array_column( $days, 'all' ) ) );
		$all     = array_sum( array_column( $days, 'all' ) );
		$matched = array_sum( array_column( $days, 'matched' ) );
		$rules   = array();
		foreach ( $days as $d ) {
			foreach ( (array) $d['rules'] as $r => $n ) {
				$rules[ $r ] = ( $rules[ $r ] ?? 0 ) + $n;
			}
		}
		arsort( $rules );
		?>
		<?php if ( ! WPNL_Settings::value( 'crawl_log' ) ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Crawl logging is disabled in the settings.', 'wpnoinlink' ); ?></p></div>
		<?php endif; ?>
		<?php $this->render_google(); ?>
		<?php $this->render_compare( $cmp ); ?>
		<div class="card">
			<h2 class="title"><?php echo esc_html( sprintf( /* translators: %d: days */ __( 'Googlebot requests in the last %d days', 'wpnoinlink' ), $span ) ); ?></h2>
			<p>
				<?php
				/* translators: 1: all hits, 2: hits on matching URLs */
				printf( esc_html__( 'All requests: %1$d — requests to URLs matching the rules: %2$d', 'wpnoinlink' ), (int) $all, (int) $matched );
				?>
			</p>
			<div class="wpnl-bar" dir="ltr">
				<?php foreach ( $days as $d => $row ) : ?>
					<div class="<?php echo isset( $evts[ $d ] ) ? 'wpnl-ev' : ''; ?>" style="height:<?php echo esc_attr( round( 100 * $row['all'] / $max, 2 ) ); ?>%" title="<?php echo esc_attr( $d . ' — ' . $row['all'] . ' / ' . $row['matched'] . ( isset( $evts[ $d ] ) ? ' — ' . implode( ', ', self::event_labels( $evts[ $d ] ) ) : '' ) ); ?>">
						<span style="height:<?php echo esc_attr( $row['all'] ? round( 100 * $row['matched'] / $row['all'], 2 ) : 0 ); ?>%"></span>
					</div>
				<?php endforeach; ?>
			</div>
			<p class="description">
				<span style="display:inline-block;width:10px;height:10px;background:#e0e7ff;border:1px solid #c7d2fe"></span> <?php esc_html_e( 'All requests', 'wpnoinlink' ); ?>
				&nbsp; <span style="display:inline-block;width:10px;height:10px;background:#7c3aed"></span> <?php esc_html_e( 'URLs matching the rules (should fall over time)', 'wpnoinlink' ); ?>
				&nbsp; <span style="display:inline-block;width:2px;height:10px;background:rgba(79,70,229,.6)"></span> <?php esc_html_e( 'activation or settings change', 'wpnoinlink' ); ?>
			</p>
			<p class="description"><?php esc_html_e( 'Only Googlebot verified by DNS is logged. Pages served straight from a full-page cache (server cache or CDN) never reach PHP and are not in this report.', 'wpnoinlink' ); ?></p>
		</div>

		<?php $this->render_crawl_suggestions(); ?>

		<div class="card">
			<h2 class="title"><?php esc_html_e( 'Most frequent rules', 'wpnoinlink' ); ?></h2>
			<?php if ( ! $rules ) : ?>
				<p><?php esc_html_e( 'No data yet.', 'wpnoinlink' ); ?></p>
			<?php else : ?>
				<table class="wpnl-table">
					<?php foreach ( array_slice( $rules, 0, 20, true ) as $r => $n ) : ?>
						<tr><td><code class="wpnl-ltr"><?php echo esc_html( $r ); ?></code></td><td><?php echo (int) $n; ?></td></tr>
					<?php endforeach; ?>
				</table>
			<?php endif; ?>
		</div>

		<div class="card">
			<h2 class="title"><?php esc_html_e( 'Latest requests', 'wpnoinlink' ); ?></h2>
			<?php if ( empty( $log['recent'] ) ) : ?>
				<p><?php esc_html_e( 'No data yet.', 'wpnoinlink' ); ?></p>
			<?php else : ?>
				<table class="wpnl-table">
					<thead><tr><th><?php esc_html_e( 'Time', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'URL', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Rule', 'wpnoinlink' ); ?></th></tr></thead>
					<?php foreach ( array_slice( $log['recent'], 0, 50 ) as $row ) : ?>
						<tr>
							<td style="white-space:nowrap"><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $row['t'] ) ); ?></td>
							<td class="wpnl-ltr" style="overflow-wrap:anywhere"><?php echo esc_html( rawurldecode( $row['u'] ) ); ?></td>
							<td><?php echo $row['r'] ? '<code class="wpnl-ltr">' . esc_html( $row['r'] ) . '</code>' : '—'; ?></td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:12px">
				<?php wp_nonce_field( 'wpnl_clear_log' ); ?>
				<input type="hidden" name="action" value="wpnl_clear_log">
				<?php submit_button( __( 'Clear log', 'wpnoinlink' ), 'delete', '', false ); ?>
			</form>
		</div>
		<?php
	}

	/** Googlebot report: rules suggested by what Googlebot crawled and no rule hides yet. */
	private function render_crawl_suggestions() {
		$items = WPNL_Crawl_Log::suggestions( 20 );
		?>
		<div class="card" id="wpnl-crawl-suggestions">
			<h2 class="title"><?php esc_html_e( 'Rule suggestions from Googlebot’s crawl', 'wpnoinlink' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Addresses that verified Googlebot requested in the last 30 days and that no rule hides yet: filter, sorting and action parameters and action pages, grouped by the rule that would hide them. Most requested first.', 'wpnoinlink' ); ?></p>
			<?php if ( ! $items ) : ?>
				<p><span class="wpnl-badge ok"><?php esc_html_e( 'Nothing to add', 'wpnoinlink' ); ?></span>
					<?php esc_html_e( 'Googlebot has not crawled filter, sorting or action addresses that are still visible. New requests are counted as Googlebot visits the site.', 'wpnoinlink' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'wpnl_add_rules' ); ?>
					<input type="hidden" name="action" value="wpnl_add_rules">
					<table class="wpnl-table">
						<thead><tr><th></th><th><?php esc_html_e( 'Rule', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Googlebot requests', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Last request', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'Example', 'wpnoinlink' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $items as $item ) : ?>
							<?php
							$fields                 = WPNL_Settings::get();
							$fields['custom_rules'] = rtrim( (string) $fields['custom_rules'] ) . "\n" . $item['rule'];
							$risky                  = class_exists( 'WPNL_Guard' ) ? WPNL_Guard::risky( $fields ) : array();
							?>
							<tr>
								<td><input type="checkbox" name="rules[]" value="<?php echo esc_attr( $item['rule'] ); ?>" <?php checked( ! $risky ); ?>></td>
								<td><code class="wpnl-ltr"><?php echo esc_html( $item['rule'] ); ?></code>
									<?php if ( $risky ) : ?>
										<br><span class="wpnl-badge warn"><?php esc_html_e( 'Would hide important pages', 'wpnoinlink' ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo (int) $item['count']; ?></td>
								<td style="white-space:nowrap"><?php echo esc_html( $item['last'] ); ?></td>
								<td class="wpnl-ltr" style="max-width:420px;overflow-wrap:anywhere"><?php echo esc_html( rawurldecode( $item['sample'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p class="description"><?php esc_html_e( 'Before adding a rule, make sure it does not hide pages you want in Google. Rules that would hide the home page, shop, categories, products, posts or pages are not selected.', 'wpnoinlink' ); ?></p>
					<?php submit_button( __( 'Add selected rules', 'wpnoinlink' ), 'primary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
