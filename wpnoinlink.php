<?php
/**
 * Plugin Name:       WPNoinlink
 * Plugin URI:        https://github.com/hparviz/WPNoinlink
 * Description:       Stops Google from discovering worthless URLs (filters, sorting, add to cart, login, replytocom …): matching links become elements without an href that still work with JavaScript.
 * Version:           1.17.3
 * Requires at least: 5.7
 * Requires PHP:      7.4
 * Author:            Hamid Parviz
 * Author URI:        https://hparviz.ir
 * Update URI:        https://github.com/hparviz/WPNoinlink
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wpnoinlink
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'WPNL_VERSION', '1.17.3' );
define( 'WPNL_FILE', __FILE__ );
define( 'WPNL_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPNL_URL', plugin_dir_url( __FILE__ ) );
define( 'WPNL_OPTION', 'wpnl_settings' );
define( 'WPNL_GITHUB_REPO', 'hparviz/WPNoinlink' );

require_once WPNL_DIR . 'includes/class-wpnl-settings.php';
require_once WPNL_DIR . 'includes/class-wpnl-history.php';
require_once WPNL_DIR . 'includes/class-wpnl-i18n.php';
require_once WPNL_DIR . 'includes/class-wpnl-seo.php';
require_once WPNL_DIR . 'includes/class-wpnl-rules.php';
require_once WPNL_DIR . 'includes/class-wpnl-converter.php';
require_once WPNL_DIR . 'includes/class-wpnl-crawl-log.php';
require_once WPNL_DIR . 'includes/class-wpnl-cleanup.php';
require_once WPNL_DIR . 'includes/class-wpnl-stats.php';
require_once WPNL_DIR . 'includes/class-wpnl-frontend.php';
require_once WPNL_DIR . 'includes/class-wpnl-editor.php';
require_once WPNL_DIR . 'includes/class-wpnl-cache.php';
require_once WPNL_DIR . 'includes/class-wpnl-report.php';
require_once WPNL_DIR . 'includes/class-wpnl-bgscan.php';
require_once WPNL_DIR . 'includes/class-wpnl-watch.php';

// GitHub edition only: the WordPress.org edition is built without this file and updates from WordPress.org.
if ( file_exists( WPNL_DIR . 'includes/class-wpnl-updater.php' ) ) {
	require_once WPNL_DIR . 'includes/class-wpnl-updater.php';
}

if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
	require_once WPNL_DIR . 'includes/class-wpnl-analyzer.php';
	require_once WPNL_DIR . 'includes/class-wpnl-import.php';
	require_once WPNL_DIR . 'includes/class-wpnl-exports.php';
	require_once WPNL_DIR . 'includes/class-wpnl-clicks.php';
	require_once WPNL_DIR . 'includes/class-wpnl-access-log.php';
	require_once WPNL_DIR . 'includes/class-wpnl-detector.php';
	require_once WPNL_DIR . 'includes/class-wpnl-guard.php';
	require_once WPNL_DIR . 'includes/class-wpnl-robots.php';
	require_once WPNL_DIR . 'includes/class-wpnl-admin.php';
	require_once WPNL_DIR . 'includes/class-wpnl-health.php';
	require_once WPNL_DIR . 'includes/class-wpnl-dashboard.php';
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WPNL_DIR . 'includes/class-wpnl-cli.php';
	WP_CLI::add_command( 'wpnl', 'WPNL_CLI' );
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
		WPNL_Report::init();
		WPNL_BgScan::init();
		WPNL_Watch::init();
		WPNL_Cleanup::init();
		if ( class_exists( 'WPNL_Updater' ) ) {
			WPNL_Updater::init();
		}
		if ( is_admin() ) {
			WPNL_Admin::instance()->init();
			WPNL_Health::init();
			WPNL_Dashboard::init();
		}
	}
);

WPNL_I18n::init();

/**
 * After the settings change: purge page caches and (un)schedule the cron jobs.
 *
 * @param mixed $old Old value.
 * @param mixed $new New value.
 */
function wpnl_settings_saved( $old, $new ) {
	WPNL_History::record( $old, $new );
	WPNL_Cache::on_save( $old, $new );
	$new = is_array( $new ) ? $new : array();
	WPNL_Report::sync( ! empty( $new['weekly_email'] ) );
	WPNL_BgScan::sync( ! empty( $new['bg_scan'] ) );
	WPNL_Watch::sync( ! empty( $new['noindex_check'] ) );
	delete_transient( 'wpnl_guard_urls' );
	delete_transient( 'wpnl_home_count' );
}
add_action( 'update_option_' . WPNL_OPTION, 'wpnl_settings_saved', 10, 2 );
add_action(
	'add_option_' . WPNL_OPTION,
	static function ( $option, $value ) {
		wpnl_settings_saved( array(), $value );
	},
	10,
	2
);

/** Schedule the cron jobs of the current site from its saved settings (on activation). */
function wpnl_sync_cron() {
	WPNL_Settings::flush();
	WPNL_Report::sync( (bool) WPNL_Settings::value( 'weekly_email' ) );
	WPNL_BgScan::sync( (bool) WPNL_Settings::value( 'bg_scan' ) );
	WPNL_Watch::sync( (bool) WPNL_Settings::value( 'noindex_check' ) );
}

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( WPNL_Report::HOOK );
		wp_clear_scheduled_hook( WPNL_BgScan::HOOK );
		wp_clear_scheduled_hook( WPNL_Watch::HOOK );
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
				WPNL_Stats::activated();
				wpnl_sync_cron();
				restore_current_blog();
			}
		} else {
			wpnl_install_site();
			WPNL_Stats::activated();
			wpnl_sync_cron();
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
			$meta[] = '<a href="https://t.me/hparvizir" target="_blank" rel="noopener">' . esc_html__( 'Telegram channel', 'wpnoinlink' ) . '</a>';
			$meta[] = '<a href="' . esc_url( WPNL_URL . 'docs/guide.html' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Setup guide', 'wpnoinlink' ) . '</a>';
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
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'wpnoinlink' ) . '</a>' );
		return $links;
	}
);
