<?php
/**
 * Remove plugin data on uninstall (every site on multisite).
 *
 * @package WPNoinlink
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// The GitHub and the WordPress.org edition share their data: keep it while the other one is installed.
foreach ( (array) glob( WP_PLUGIN_DIR . '/*/includes/class-wpnl-settings.php' ) as $wpnl_file ) {
	if ( basename( dirname( $wpnl_file, 2 ) ) !== basename( __DIR__ ) ) {
		return;
	}
}

// Deletes the options and transients of the current site. Not a named function: both editions can be
// deleted in one request.
$wpnl_uninstall_site = static function () {
	delete_option( 'wpnl_settings' );
	delete_option( 'wpnl_crawl_log' );
	foreach ( array( 'wpnl_events', 'wpnl_dry_stats', 'wpnl_installed', 'wpnl_welcome', 'wpnl_setup', 'wpnl_bgscan', 'wpnl_history', 'wpnl_cleanup', 'wpnl_cleanup_seen', 'wpnl_cleanup_log', 'wpnl_google_seen', 'wpnl_exports', 'wpnl_clicks', 'wpnl_noindex_check', 'wpnl_checkup' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'wpnl_robots_txt' );
	delete_transient( 'wpnl_guard_urls' );
	delete_transient( 'wpnl_home_count' );
	delete_transient( 'wpnl_bgscan_lock' );
	wp_clear_scheduled_hook( 'wpnl_weekly_report' );
	wp_clear_scheduled_hook( 'wpnl_bgscan_tick' );
	wp_clear_scheduled_hook( 'wpnl_noindex_check' );
	delete_transient( 'wpnl_gh_release' );
};

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wpnl_site_id ) {
		switch_to_blog( $wpnl_site_id );
		$wpnl_uninstall_site();
		restore_current_blog();
	}
} else {
	$wpnl_uninstall_site();
}
