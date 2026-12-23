<?php
/**
 * Remove plugin data on uninstall (every site on multisite).
 *
 * @package WPNoinlink
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/** Delete options and transients of the current site. */
function wpnl_uninstall_site() {
	delete_option( 'wpnl_settings' );
	delete_option( 'wpnl_crawl_log' );
	foreach ( array( 'wpnl_events', 'wpnl_dry_stats', 'wpnl_installed', 'wpnl_welcome', 'wpnl_bgscan', 'wpnl_history', 'wpnl_cleanup', 'wpnl_cleanup_seen', 'wpnl_cleanup_log', 'wpnl_google_seen', 'wpnl_exports', 'wpnl_clicks', 'wpnl_noindex_check' ) as $option ) {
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
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $wpnl_site_id ) {
		switch_to_blog( $wpnl_site_id );
		wpnl_uninstall_site();
		restore_current_blog();
	}
} else {
	wpnl_uninstall_site();
}
