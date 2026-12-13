<?php
/**
 * Plugin Name:       WPNoinlink
 * Plugin URI:        https://github.com/hparviz/WPNoinlink
 * Description:       جلوی «کشف» شدن آدرس‌های بی‌ارزش (فیلتر، مرتب‌سازی، افزودن به سبد، ورود، replytocom و ...) توسط گوگل را می‌گیرد؛ لینک‌های <a href> منطبق با قوانین را به عنصر بدون href تبدیل می‌کند که با جاوااسکریپت کار می‌کند.
 * Version:           1.2.0
 * Requires at least: 5.7
 * Requires PHP:      7.4
 * Author:            حمید پرویز
 * Author URI:        https://hparviz.ir
 * Update URI:        https://github.com/hparviz/WPNoinlink
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wpnoinlink
 * Domain Path:       /languages
 * Network:           false
 */

defined( 'ABSPATH' ) || exit;

define( 'WPNL_VERSION', '1.2.0' );
define( 'WPNL_FILE', __FILE__ );
define( 'WPNL_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPNL_URL', plugin_dir_url( __FILE__ ) );
define( 'WPNL_OPTION', 'wpnl_settings' );
define( 'WPNL_GITHUB_REPO', 'hparviz/WPNoinlink' );

require_once WPNL_DIR . 'includes/class-wpnl-settings.php';
require_once WPNL_DIR . 'includes/class-wpnl-seo.php';
require_once WPNL_DIR . 'includes/class-wpnl-rules.php';
require_once WPNL_DIR . 'includes/class-wpnl-converter.php';
require_once WPNL_DIR . 'includes/class-wpnl-crawl-log.php';
require_once WPNL_DIR . 'includes/class-wpnl-frontend.php';
require_once WPNL_DIR . 'includes/class-wpnl-editor.php';
require_once WPNL_DIR . 'includes/class-wpnl-updater.php';

if ( is_admin() ) {
	require_once WPNL_DIR . 'includes/class-wpnl-analyzer.php';
	require_once WPNL_DIR . 'includes/class-wpnl-admin.php';
}

/**
 * Public helper: convert matching links inside an arbitrary HTML string.
 * Useful for themes/plugins that return HTML in their own way.
 *
 * @param string $html HTML.
 * @return string
 */
function wpnl_convert_html( $html ) {
	return WPNL_Converter::instance()->convert( (string) $html );
}

add_action(
	'plugins_loaded',
	static function () {
		WPNL_Frontend::instance()->init();
		WPNL_Editor::init();
		WPNL_Updater::init();
		if ( is_admin() ) {
			WPNL_Admin::instance()->init();
		}
	}
);

add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'wpnoinlink', false, dirname( plugin_basename( WPNL_FILE ) ) . '/languages' );
	}
);

/** Add default settings to the current site. */
function wpnl_install_site() {
	if ( false === get_option( WPNL_OPTION ) ) {
		add_option( WPNL_OPTION, WPNL_Settings::defaults() );
	}
}

register_activation_hook(
	__FILE__,
	static function ( $network_wide ) {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( $site_id );
				wpnl_install_site();
				restore_current_blog();
			}
		} else {
			wpnl_install_site();
		}
	}
);

// Multisite: new sites get the defaults when the plugin is network-active.
add_action(
	'wp_initialize_site',
	static function ( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( is_plugin_active_for_network( plugin_basename( WPNL_FILE ) ) ) {
			switch_to_blog( $site->blog_id );
			wpnl_install_site();
			restore_current_blog();
		}
	},
	20
);

add_filter(
	'plugin_row_meta',
	static function ( $meta, $file ) {
		if ( plugin_basename( WPNL_FILE ) === $file ) {
			$meta[] = '<a href="https://github.com/' . esc_attr( WPNL_GITHUB_REPO ) . '" target="_blank" rel="noopener">GitHub</a>';
			$meta[] = '<a href="https://t.me/hparvizir" target="_blank" rel="noopener">' . esc_html__( 'کانال تلگرام', 'wpnoinlink' ) . '</a>';
			$meta[] = '<a href="' . esc_url( WPNL_URL . 'docs/guide.html' ) . '" target="_blank" rel="noopener">' . esc_html__( 'راهنمای راه‌اندازی', 'wpnoinlink' ) . '</a>';
		}
		return $meta;
	},
	10,
	2
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		$url = admin_url( 'options-general.php?page=wpnoinlink' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'تنظیمات', 'wpnoinlink' ) . '</a>' );
		return $links;
	}
);
