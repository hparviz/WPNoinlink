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
		add_action( 'admin_post_wpnl_add_rules', array( $this, 'handle_add_rules' ) );
		add_action( 'admin_post_wpnl_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_wpnl_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_wpnl_clear_log', array( $this, 'handle_clear_log' ) );
		add_action( 'wp_ajax_wpnl_scan_page', array( $this, 'ajax_scan_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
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
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'home'  => home_url( '/' ),
				'nonce' => wp_create_nonce( 'wpnl_scan' ),
				'i18n'  => array(
					'scanning' => __( 'در حال اسکن', 'wpnoinlink' ),
					'none'     => __( 'لینک مشکوکی پیدا نشد؛ همه لینک‌های پارامتری تبدیل شده‌اند.', 'wpnoinlink' ),
					'done'     => __( 'اسکن تمام شد؛ در حال تحلیل ...', 'wpnoinlink' ),
					'failed'   => __( 'صفحات ناموفق', 'wpnoinlink' ),
					'reset'    => __( 'همه تنظیمات به حالت پیشنهادی ووکامرس برگردد؟ قوانین سفارشی شما پاک می‌شود.', 'wpnoinlink' ),
				),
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

		// "Restore recommended WooCommerce settings" button.
		if ( ! empty( $in['_reset'] ) ) {
			add_settings_error( WPNL_OPTION, 'wpnl_reset', __( 'تنظیمات پیشنهادی ووکامرس بازگردانی شد.', 'wpnoinlink' ), 'updated' );
			WPNL_Settings::flush();
			WPNL_Rules::reset();
			return $defaults;
		}

		foreach ( $defaults as $key => $default ) {
			if ( is_int( $default ) ) {
				$out[ $key ] = empty( $in[ $key ] ) ? 0 : 1;
			}
		}

		$valid_presets  = array_keys( WPNL_Settings::presets() );
		$out['presets'] = array_values( array_intersect( (array) ( $in['presets'] ?? array() ), $valid_presets ) );

		$out['output_tag'] = in_array( $in['output_tag'] ?? '', array( 'a', 'span', 'button' ), true ) ? $in['output_tag'] : $defaults['output_tag'];

		foreach ( array( 'custom_rules', 'exclude_rules' ) as $key ) {
			$text = sanitize_textarea_field( (string) ( $in[ $key ] ?? '' ) );
			foreach ( WPNL_Settings::lines( $text ) as $line ) {
				if ( 0 === stripos( $line, 'regex:' ) && null === WPNL_Rules::compile_rule( $line ) ) {
					add_settings_error( WPNL_OPTION, 'bad_regex', __( 'عبارت منظم نامعتبر است و نادیده گرفته می‌شود:', 'wpnoinlink' ) . ' ' . esc_html( $line ) );
				}
			}
			$out[ $key ] = $text;
		}

		$out['classes'] = sanitize_text_field( (string) ( $in['classes'] ?? '' ) );

		WPNL_Settings::flush();
		WPNL_Rules::reset();
		delete_site_transient( 'update_plugins' );
		delete_transient( 'wpnl_gh_release' );
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Handlers
	 * ------------------------------------------------------------------- */

	/** Capability + nonce guard for admin-post handlers. */
	private function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی ندارید.', 'wpnoinlink' ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirect back to a tab with a message key.
	 *
	 * @param string $tab Tab.
	 * @param string $msg Message key.
	 */
	private function back( $tab, $msg ) {
		wp_safe_redirect( add_query_arg( array( 'page' => 'wpnoinlink', 'tab' => $tab, 'wpnl_msg' => $msg ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/** Append suggested rules to the custom rules. */
	public function handle_add_rules() {
		$this->guard( 'wpnl_add_rules' );
		$new = array_filter( array_map( 'sanitize_text_field', array_map( 'wp_unslash', (array) ( $_POST['rules'] ?? array() ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( $new ) {
			$s        = WPNL_Settings::get();
			$existing = WPNL_Settings::lines( $s['custom_rules'] );
			$add      = array_diff( $new, $existing );
			if ( $add ) {
				$s['custom_rules'] = rtrim( $s['custom_rules'] ) . "\n\n# " . __( 'افزوده از ابزار تحلیل', 'wpnoinlink' ) . ' ' . gmdate( 'Y-m-d' ) . "\n" . implode( "\n", $add );
				update_option( WPNL_OPTION, $s );
			}
		}
		$this->back( 'settings', 'rules_added' );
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
		$this->guard( 'wpnl_import' );
		$json = '';
		if ( ! empty( $_FILES['wpnl_file']['tmp_name'] ) && is_uploaded_file( $_FILES['wpnl_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$json = (string) file_get_contents( $_FILES['wpnl_file']['tmp_name'], false, null, 0, 1048576 ); // phpcs:ignore
		} elseif ( ! empty( $_POST['wpnl_json'] ) ) {
			$json = (string) wp_unslash( $_POST['wpnl_json'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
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
		update_option( WPNL_OPTION, array_merge( WPNL_Settings::defaults(), $data ) );
		$this->back( 'tools', 'imported' );
	}

	/** Clear the Googlebot log. */
	public function handle_clear_log() {
		$this->guard( 'wpnl_clear_log' );
		WPNL_Crawl_Log::clear();
		$this->back( 'crawl', 'log_cleared' );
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
			'rules_added'   => array( 'success', __( 'قوانین انتخاب‌شده به «قوانین سفارشی» اضافه شدند.', 'wpnoinlink' ) ),
			'imported'      => array( 'success', __( 'تنظیمات با موفقیت درون‌ریزی شد.', 'wpnoinlink' ) ),
			'import_failed' => array( 'error', __( 'فایل یا متن JSON معتبر نیست.', 'wpnoinlink' ) ),
			'log_cleared'   => array( 'success', __( 'گزارش خزش پاک شد.', 'wpnoinlink' ) ),
		);
		$key  = isset( $_GET['wpnl_msg'] ) ? sanitize_key( $_GET['wpnl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $msgs[ $key ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $msgs[ $key ][0] ), esc_html( $msgs[ $key ][1] ) );
		}
	}

	/** Render the page. */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array(
			'settings' => __( 'تنظیمات', 'wpnoinlink' ),
			'tools'    => __( 'ابزارها (تحلیل، اسکن، پشتیبان)', 'wpnoinlink' ),
			'crawl'    => __( 'گزارش خزش Googlebot', 'wpnoinlink' ),
		);
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'settings';
		?>
		<div class="wrap wpnl-wrap">
			<?php $this->render_hero(); ?>
			<h1 class="screen-reader-text">WPNoinlink</h1>
			<?php $this->notice(); ?>
			<nav class="nav-tab-wrapper wpnl-tabs">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'wpnoinlink', 'tab' => $key ), admin_url( 'options-general.php' ) ) ); ?>" class="nav-tab <?php echo $tab === $key ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'tools' === $tab ) {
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
					<?php $this->checkbox( 'enabled', __( 'فعال‌سازی تبدیل لینک‌ها', 'wpnoinlink' ), __( 'لینک‌های منطبق با قوانین از حالت <a href> خارج می‌شوند؛ کاربر با کلیک همچنان به همان آدرس می‌رود.', 'wpnoinlink' ) ); ?>
				</section>

				<section class="wpnl-card">
					<?php $this->card_head( 'dashicons-screenoptions', __( 'قوانین آماده', 'wpnoinlink' ), __( 'گروه‌های آماده برای ووکامرس و وردپرس؛ هر کدام را که لازم ندارید خاموش کنید.', 'wpnoinlink' ) ); ?>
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
					<p class="description"><?php esc_html_e( 'قانون «افزونه سئو» به‌صورت خودکار از تنظیمات noindex افزونه Yoast یا Rank Math ساخته می‌شود (مثلاً اگر برچسب‌ها یا صفحه نویسنده noindex باشند).', 'wpnoinlink' ); ?></p>
				</section>

				<section class="wpnl-card">
					<?php $this->card_head( 'dashicons-editor-code', __( 'قوانین شما', 'wpnoinlink' ), __( 'هر قانون در یک خط. خطوط شروع شده با # توضیح هستند. ستاره * یعنی «هر چیزی».', 'wpnoinlink' ) ); ?>
					<div class="wpnl-grid2">
						<div>
							<label class="wpnl-label" for="wpnl_custom"><?php esc_html_e( 'قوانین سفارشی', 'wpnoinlink' ); ?></label>
							<textarea id="wpnl_custom" name="<?php echo esc_attr( $name ); ?>[custom_rules]" rows="10" class="large-text code" dir="ltr"><?php echo esc_textarea( $s['custom_rules'] ); ?></textarea>
						</div>
						<div>
							<label class="wpnl-label" for="wpnl_exclude"><?php esc_html_e( 'استثناها', 'wpnoinlink' ); ?></label>
							<textarea id="wpnl_exclude" name="<?php echo esc_attr( $name ); ?>[exclude_rules]" rows="10" class="large-text code" dir="ltr"><?php echo esc_textarea( $s['exclude_rules'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'لینک‌هایی که با این قوانین منطبق باشند هرگز تبدیل نمی‌شوند و noindex هم نمی‌گیرند.', 'wpnoinlink' ); ?></p>
						</div>
					</div>
					<ul class="wpnl-syntax">
						<li><code dir="ltr">?color</code> <?php esc_html_e( 'هر آدرسی که این پارامتر را دارد.', 'wpnoinlink' ); ?></li>
						<li><code dir="ltr">?color=black</code> <?php esc_html_e( 'فقط با مقدار مشخص (ستاره هم مجاز است).', 'wpnoinlink' ); ?></li>
						<li><code dir="ltr">/cart*</code> <code dir="ltr">*/feed/</code> <?php esc_html_e( 'مسیر آدرس نسبت به آدرس سایت (پیشوند زبان WPML/Polylang خودکار حذف می‌شود).', 'wpnoinlink' ); ?></li>
						<li><code dir="ltr">regex:...</code> <?php esc_html_e( 'عبارت منظم روی آدرس کامل.', 'wpnoinlink' ); ?></li>
					</ul>
					<label class="wpnl-label" for="wpnl_classes"><?php esc_html_e( 'بر اساس کلاس CSS', 'wpnoinlink' ); ?></label>
					<input id="wpnl_classes" type="text" class="regular-text code" dir="ltr" name="<?php echo esc_attr( $name ); ?>[classes]" value="<?php echo esc_attr( $s['classes'] ); ?>" placeholder="share-link, social-icon">
					<p class="description"><?php esc_html_e( 'لینک‌های دارای این کلاس‌ها همیشه تبدیل می‌شوند. روی هر لینک: کلاس wpnl = تبدیل اجباری، کلاس wpnl-keep = هرگز. در المنتور: Custom Attributes لینک را data-wpnl-hide|1 بگذارید. در گوتنبرگ: دکمه «مخفی از خزنده» در نوار ابزار متن.', 'wpnoinlink' ); ?></p>
				</section>

				<section class="wpnl-card">
					<?php $this->card_head( 'dashicons-admin-appearance', __( 'خروجی و رفتار', 'wpnoinlink' ) ); ?>
					<label class="wpnl-label" for="wpnl_tag"><?php esc_html_e( 'نوع عنصر', 'wpnoinlink' ); ?></label>
					<select id="wpnl_tag" name="<?php echo esc_attr( $name ); ?>[output_tag]">
						<option value="a" <?php selected( $s['output_tag'], 'a' ); ?>><?php esc_html_e( '<a> بدون href (پیشنهادی — استایل قالب حفظ می‌شود)', 'wpnoinlink' ); ?></option>
						<option value="span" <?php selected( $s['output_tag'], 'span' ); ?>>&lt;span role="link"&gt;</option>
						<option value="button" <?php selected( $s['output_tag'], 'button' ); ?>>&lt;button&gt;</option>
					</select>
					<div class="wpnl-switches">
						<?php
						$this->checkbox( 'encode', __( 'کدگذاری آدرس (Base64) در data-wpnl', 'wpnoinlink' ), __( 'آدرس به‌صورت متن خام هم در HTML دیده نمی‌شود', 'wpnoinlink' ) );
						$this->checkbox( 'external', __( 'اعمال قوانین روی لینک‌های خارجی هم', 'wpnoinlink' ) );
						$this->checkbox( 'wc_fragments', __( 'تبدیل لینک‌های مینی‌کارت ووکامرس (AJAX fragments)', 'wpnoinlink' ) );
						$this->checkbox( 'ajax_convert', __( 'تبدیل لینک‌ها در پاسخ‌های AJAX (فیلترهای ایجکسی، مشاهده سریع و ...)', 'wpnoinlink' ) );
						$this->checkbox( 'skip_logged_in', __( 'برای کاربران وارد شده تبدیل انجام نشود', 'wpnoinlink' ) );
						$this->checkbox( 'debug_highlight', __( 'نمایش کادر قرمز دور لینک‌های تبدیل‌شده (فقط برای مدیر)', 'wpnoinlink' ), __( 'برای بررسی؛ بعد از تست خاموش کنید', 'wpnoinlink' ) );
						$this->checkbox( 'adminbar', __( 'شمارنده لینک‌های مخفی در نوار مدیریت (فقط برای مدیر)', 'wpnoinlink' ) );
						?>
					</div>
				</section>

				<div class="wpnl-grid2">
					<section class="wpnl-card">
						<?php $this->card_head( 'dashicons-shield', __( 'مقصد آدرس‌ها', 'wpnoinlink' ), __( 'برای آدرس‌هایی که گوگل از قبل می‌شناسد', 'wpnoinlink' ) ); ?>
						<div class="wpnl-switches">
							<?php
							$this->checkbox( 'noindex_header', __( 'noindex روی آدرس‌های منطبق (متا robots + هدر X-Robots-Tag)', 'wpnoinlink' ) );
							$this->checkbox( 'sitemap_exclude', __( 'حذف آدرس‌های منطبق از سایت‌مپ (وردپرس، Yoast، Rank Math)', 'wpnoinlink' ) );
							$this->checkbox( 'crawl_log', __( 'ثبت گزارش خزش Googlebot تأییدشده', 'wpnoinlink' ) );
							?>
						</div>
					</section>
					<section class="wpnl-card">
						<?php $this->card_head( 'dashicons-performance', __( 'پاک‌سازی head وردپرس', 'wpnoinlink' ) ); ?>
						<div class="wpnl-switches">
							<?php
							$this->checkbox( 'remove_shortlink', __( 'حذف shortlink', 'wpnoinlink' ), '?p=123' );
							$this->checkbox( 'remove_rest_link', __( 'حذف لینک REST API', 'wpnoinlink' ), '/wp-json/...' );
							$this->checkbox( 'remove_oembed', __( 'حذف لینک‌های oEmbed', 'wpnoinlink' ), '/wp-json/oembed/1.0/embed?url=...' );
							$this->checkbox( 'remove_rsd', __( 'حذف لینک RSD', 'wpnoinlink' ), 'xmlrpc.php?rsd' );
							$this->checkbox( 'remove_feed_links', __( 'حذف لینک‌های فید از head', 'wpnoinlink' ), __( 'اگر فید را لازم ندارید', 'wpnoinlink' ) );
							?>
						</div>
					</section>
				</div>

				<div class="wpnl-actions">
					<?php submit_button( __( 'ذخیره تنظیمات', 'wpnoinlink' ), 'primary large', 'submit', false ); ?>
					<button type="submit" class="button button-large wpnl-reset" name="<?php echo esc_attr( $name ); ?>[_reset]" value="1"><?php esc_html_e( 'بازگردانی تنظیمات پیشنهادی ووکامرس', 'wpnoinlink' ); ?></button>
				</div>
			</form>
		</div>
		<?php $this->render_sidebar(); ?>
		</div>
		<?php
	}

	/**
	 * Card header.
	 *
	 * @param string $icon  Dashicon class.
	 * @param string $title Title.
	 * @param string $desc  Description.
	 */
	private function card_head( $icon, $title, $desc = '' ) {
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
					<span class="wpnl-pill <?php echo $on ? 'on' : 'off'; ?>"><?php echo $on ? esc_html__( 'فعال', 'wpnoinlink' ) : esc_html__( 'غیرفعال', 'wpnoinlink' ); ?></span>
				</h2>
				<p><?php esc_html_e( 'لینک‌های فیلتر، مرتب‌سازی، سبد خرید و ورود را از دید گوگل پنهان کنید تا بودجه خزش صرف صفحات مهم شود.', 'wpnoinlink' ); ?></p>
			</div>
			<div class="wpnl-hero-actions">
				<a class="button wpnl-btn-light" href="<?php echo esc_url( WPNL_URL . 'docs/guide.html' ); ?>" target="_blank" rel="noopener"><span class="dashicons dashicons-book-alt" aria-hidden="true"></span> <?php esc_html_e( 'راهنمای راه‌اندازی', 'wpnoinlink' ); ?></a>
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
			array( 'https://t.me/hparvizir', 'dashicons-megaphone', __( 'کانال تلگرام', 'wpnoinlink' ), 'telegram' ),
			array( 'https://www.linkedin.com/in/hparviz/', 'dashicons-linkedin', 'LinkedIn', 'linkedin' ),
			array( 'https://github.com/' . WPNL_GITHUB_REPO, 'dashicons-editor-code', 'GitHub', 'github' ),
		);
		?>
		<aside class="wpnl-side">
			<div class="wpnl-card wpnl-author">
				<div class="wpnl-avatar" aria-hidden="true">HP</div>
				<h3><?php esc_html_e( 'حمید پرویز', 'wpnoinlink' ); ?></h3>
				<p class="wpnl-muted" dir="ltr">HamiD ParviZ</p>
				<p><?php esc_html_e( 'سازنده WPNoinlink. برای آموزش‌ها، خبر نسخه‌های جدید و پشتیبانی، کانال و شبکه‌های اجتماعی را دنبال کنید.', 'wpnoinlink' ); ?></p>
				<ul class="wpnl-social">
					<?php foreach ( $links as $l ) : ?>
						<li><a class="wpnl-s-<?php echo esc_attr( $l[3] ); ?>" href="<?php echo esc_url( $l[0] ); ?>" target="_blank" rel="noopener"><span class="dashicons <?php echo esc_attr( $l[1] ); ?>" aria-hidden="true"></span><span><?php echo esc_html( $l[2] ); ?></span></a></li>
					<?php endforeach; ?>
				</ul>
			</div>
			<div class="wpnl-card wpnl-update">
				<h3><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php esc_html_e( 'بروزرسانی خودکار', 'wpnoinlink' ); ?></h3>
				<p><?php esc_html_e( 'نسخه نصب‌شده:', 'wpnoinlink' ); ?> <code dir="ltr"><?php echo esc_html( WPNL_VERSION ); ?></code></p>
				<?php if ( $latest ) : ?>
					<p><?php esc_html_e( 'آخرین نسخه در GitHub:', 'wpnoinlink' ); ?> <code dir="ltr"><?php echo esc_html( $latest ); ?></code>
						<?php if ( version_compare( $latest, WPNL_VERSION, '>' ) ) : ?>
							<a class="wpnl-pill on" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'بروزرسانی موجود است', 'wpnoinlink' ); ?></a>
						<?php else : ?>
							<span class="wpnl-pill ok"><?php esc_html_e( 'به‌روز هستید', 'wpnoinlink' ); ?></span>
						<?php endif; ?>
					</p>
				<?php endif; ?>
				<p class="wpnl-muted"><?php esc_html_e( 'نسخه‌های جدید از مخزن رسمی GitHub دریافت می‌شوند و مثل هر افزونه دیگری در صفحه افزونه‌ها نمایش داده می‌شوند.', 'wpnoinlink' ); ?></p>
				<a class="button" href="<?php echo esc_url( 'https://github.com/' . WPNL_GITHUB_REPO . '/releases' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'تغییرات نسخه‌ها', 'wpnoinlink' ); ?></a>
			</div>
		</aside>
		<?php
	}

	/** URL tester box. */
	private function render_tester() {
		$test = isset( $_GET['wpnl_test'] ) ? esc_url_raw( wp_unslash( $_GET['wpnl_test'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="wpnl-card wpnl-tester">
			<?php $this->card_head( 'dashicons-search', __( 'تست آدرس', 'wpnoinlink' ), __( 'یک آدرس وارد کنید تا ببینید تبدیل می‌شود یا نه، و با کدام قانون.', 'wpnoinlink' ) ); ?>
			<form method="get" action="">
				<input type="hidden" name="page" value="wpnoinlink">
				<input type="text" name="wpnl_test" class="code" dir="ltr" value="<?php echo esc_attr( $test ); ?>" placeholder="<?php echo esc_attr( home_url( '/shop/?orderby=price' ) ); ?>">
				<?php submit_button( __( 'بررسی', 'wpnoinlink' ), 'secondary', '', false ); ?>
			</form>
			<?php
			if ( $test ) {
				list( $hit, $reason ) = WPNL_Rules::instance()->explain( $test );
				printf(
					'<p style="font-weight:600;color:%1$s">%2$s</p><p>%3$s</p>',
					$hit ? '#d63638' : '#00a32a',
					esc_html( $hit ? __( '✔ این لینک تبدیل می‌شود (از دید گوگل مخفی می‌شود).', 'wpnoinlink' ) : __( '✘ این لینک تبدیل نمی‌شود (لینک عادی باقی می‌ماند).', 'wpnoinlink' ) ),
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
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput
		if ( isset( $_POST['wpnl_analyze'] ) && check_admin_referer( 'wpnl_analyze' ) ) {
			$text = (string) wp_unslash( $_POST['wpnl_urls'] ?? '' );
			if ( ! empty( $_FILES['wpnl_csv']['tmp_name'] ) && is_uploaded_file( $_FILES['wpnl_csv']['tmp_name'] ) ) {
				$text .= "\n" . (string) file_get_contents( $_FILES['wpnl_csv']['tmp_name'], false, null, 0, 10485760 ); // phpcs:ignore
			}
			$result = WPNL_Analyzer::suggest( WPNL_Analyzer::extract_urls( $text ), ! empty( $_POST['wpnl_suspicious'] ) );
		}
		// phpcs:enable
		?>
		<div class="card">
			<h2 class="title"><?php esc_html_e( '۱) ساخت قانون از خروجی سرچ کنسول', 'wpnoinlink' ); ?></h2>
			<p><?php esc_html_e( 'در سرچ کنسول: Pages ← روی یکی از دلایل (مثلاً Excluded by noindex tag یا Crawled - currently not indexed) کلیک کنید ← Export ← CSV. فایل را اینجا آپلود کنید یا آدرس‌ها را بچسبانید.', 'wpnoinlink' ); ?></p>
			<form method="post" enctype="multipart/form-data" id="wpnl-analyze-form">
				<?php wp_nonce_field( 'wpnl_analyze' ); ?>
				<input type="hidden" name="wpnl_analyze" value="1">
				<input type="hidden" name="wpnl_suspicious" id="wpnl-suspicious" value="">
				<p><input type="file" name="wpnl_csv" accept=".csv,.txt,text/csv,text/plain"></p>
				<textarea name="wpnl_urls" id="wpnl-urls" rows="5" class="large-text code" dir="ltr" placeholder="https://example.com/shop/?filter_color=red&#10;https://example.com/product-tag/sale/"></textarea>
				<?php submit_button( __( 'تحلیل آدرس‌ها', 'wpnoinlink' ), 'primary', '', false ); ?>
			</form>
		</div>

		<?php if ( $result ) : ?>
			<div class="card">
				<h2 class="title"><?php esc_html_e( 'پیشنهادها', 'wpnoinlink' ); ?></h2>
				<p>
					<?php
					/* translators: 1: total URLs, 2: URLs already covered */
					printf( esc_html__( '%1$d آدرس داخلی بررسی شد؛ %2$d آدرس با قوانین فعلی پوشش داده می‌شود.', 'wpnoinlink' ), (int) $result['total'], (int) $result['covered'] );
					?>
				</p>
				<?php if ( empty( $result['items'] ) ) : ?>
					<p><?php esc_html_e( 'پیشنهادی وجود ندارد.', 'wpnoinlink' ); ?></p>
				<?php else : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'wpnl_add_rules' ); ?>
						<input type="hidden" name="action" value="wpnl_add_rules">
						<table class="wpnl-table">
							<thead><tr><th></th><th><?php esc_html_e( 'قانون', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'تعداد آدرس', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'وضعیت', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'نمونه', 'wpnoinlink' ); ?></th></tr></thead>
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
											<span class="wpnl-badge ok"><?php esc_html_e( 'پوشش داده شده', 'wpnoinlink' ); ?></span>
										<?php elseif ( $risky ) : ?>
											<span class="wpnl-badge warn"><?php esc_html_e( 'بخش کامل سایت؛ با احتیاط', 'wpnoinlink' ); ?></span>
										<?php else : ?>
											<span class="wpnl-badge"><?php echo esc_html( sprintf( '%d / %d', $item['covered'], $item['count'] ) ); ?></span>
										<?php endif; ?>
									</td>
									<td class="wpnl-ltr" style="max-width:420px;overflow-wrap:anywhere"><?php echo esc_html( rawurldecode( $item['sample'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<p class="description"><?php esc_html_e( 'قبل از افزودن مطمئن شوید هیچ‌کدام از این الگوها صفحات مهم سئو (دسته، محصول، مقاله) را شامل نمی‌شود. موارد «بخش کامل سایت» به‌صورت پیش‌فرض انتخاب نشده‌اند.', 'wpnoinlink' ); ?></p>
						<?php submit_button( __( 'افزودن قوانین انتخاب‌شده', 'wpnoinlink' ) ); ?>
					</form>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<div class="card">
			<h2 class="title"><?php esc_html_e( '۲) اسکن سایت', 'wpnoinlink' ); ?></h2>
			<p><?php esc_html_e( 'صفحات اصلی سایت (خانه، فروشگاه، دسته‌ها، چند محصول و مقاله) را می‌خواند و لینک‌های پارامتری یا عملکردی را که هنوز به‌صورت <a href> باقی مانده‌اند پیدا می‌کند. نتیجه در همان جدول پیشنهادها نمایش داده می‌شود.', 'wpnoinlink' ); ?></p>
			<button type="button" class="button button-primary" id="wpnl-scan-btn" data-urls="<?php echo esc_attr( wp_json_encode( WPNL_Analyzer::scan_targets() ) ); ?>"><?php esc_html_e( 'شروع اسکن', 'wpnoinlink' ); ?></button>
			<span id="wpnl-scan-log" class="wpnl-ltr" style="margin-inline-start:10px"></span>
		</div>

		<div class="card">
			<h2 class="title"><?php esc_html_e( '۳) برون‌بری و درون‌ریزی تنظیمات', 'wpnoinlink' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:16px">
				<?php wp_nonce_field( 'wpnl_export' ); ?>
				<input type="hidden" name="action" value="wpnl_export">
				<?php submit_button( __( 'دانلود فایل تنظیمات (JSON)', 'wpnoinlink' ), 'secondary', '', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<?php wp_nonce_field( 'wpnl_import' ); ?>
				<input type="hidden" name="action" value="wpnl_import">
				<p><input type="file" name="wpnl_file" accept=".json,application/json"></p>
				<textarea name="wpnl_json" rows="3" class="large-text code" dir="ltr" placeholder="{ ... }"></textarea>
				<?php submit_button( __( 'درون‌ریزی', 'wpnoinlink' ), 'secondary', '', false ); ?>
			</form>
		</div>
		<?php
	}

	/** Googlebot report tab. */
	private function render_crawl() {
		$log  = WPNL_Crawl_Log::get();
		$days = array();
		for ( $i = 29; $i >= 0; $i-- ) {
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
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'ثبت گزارش خزش در تنظیمات غیرفعال است.', 'wpnoinlink' ); ?></p></div>
		<?php endif; ?>
		<div class="card">
			<h2 class="title"><?php esc_html_e( 'درخواست‌های Googlebot در ۳۰ روز اخیر', 'wpnoinlink' ); ?></h2>
			<p>
				<?php
				/* translators: 1: all hits, 2: hits on matching URLs */
				printf( esc_html__( 'کل درخواست‌ها: %1$d — درخواست به آدرس‌های منطبق با قوانین: %2$d', 'wpnoinlink' ), (int) $all, (int) $matched );
				?>
			</p>
			<div class="wpnl-bar" dir="ltr">
				<?php foreach ( $days as $d => $row ) : ?>
					<div style="height:<?php echo esc_attr( round( 100 * $row['all'] / $max, 2 ) ); ?>%" title="<?php echo esc_attr( $d . ' — ' . $row['all'] . ' / ' . $row['matched'] ); ?>">
						<span style="height:<?php echo esc_attr( $row['all'] ? round( 100 * $row['matched'] / $row['all'], 2 ) : 0 ); ?>%"></span>
					</div>
				<?php endforeach; ?>
			</div>
			<p class="description">
				<span style="display:inline-block;width:10px;height:10px;background:#c3c4c7"></span> <?php esc_html_e( 'همه درخواست‌ها', 'wpnoinlink' ); ?>
				&nbsp; <span style="display:inline-block;width:10px;height:10px;background:#d63638"></span> <?php esc_html_e( 'آدرس‌های منطبق با قوانین (باید به‌مرور کم شود)', 'wpnoinlink' ); ?>
			</p>
			<p class="description"><?php esc_html_e( 'فقط Googlebot تأییدشده با DNS ثبت می‌شود. صفحاتی که مستقیم از کش کامل صفحه (مثل کش سرور یا CDN) سرو می‌شوند به PHP نمی‌رسند و در این گزارش نیستند.', 'wpnoinlink' ); ?></p>
		</div>

		<div class="card">
			<h2 class="title"><?php esc_html_e( 'پرتکرارترین قوانین', 'wpnoinlink' ); ?></h2>
			<?php if ( ! $rules ) : ?>
				<p><?php esc_html_e( 'هنوز داده‌ای ثبت نشده است.', 'wpnoinlink' ); ?></p>
			<?php else : ?>
				<table class="wpnl-table">
					<?php foreach ( array_slice( $rules, 0, 20, true ) as $r => $n ) : ?>
						<tr><td><code class="wpnl-ltr"><?php echo esc_html( $r ); ?></code></td><td><?php echo (int) $n; ?></td></tr>
					<?php endforeach; ?>
				</table>
			<?php endif; ?>
		</div>

		<div class="card">
			<h2 class="title"><?php esc_html_e( 'آخرین درخواست‌ها', 'wpnoinlink' ); ?></h2>
			<?php if ( empty( $log['recent'] ) ) : ?>
				<p><?php esc_html_e( 'هنوز داده‌ای ثبت نشده است.', 'wpnoinlink' ); ?></p>
			<?php else : ?>
				<table class="wpnl-table">
					<thead><tr><th><?php esc_html_e( 'زمان', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'آدرس', 'wpnoinlink' ); ?></th><th><?php esc_html_e( 'قانون', 'wpnoinlink' ); ?></th></tr></thead>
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
				<?php submit_button( __( 'پاک کردن گزارش', 'wpnoinlink' ), 'delete', '', false ); ?>
			</form>
		</div>
		<?php
	}
}
