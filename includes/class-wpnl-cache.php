<?php
/**
 * Purges the page cache of common cache plugins after the rules change, so visitors
 * (and Googlebot) get pages with the new rules instead of old cached HTML.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Cache {

	/**
	 * Names of the active page caches we know how to purge.
	 *
	 * @return string[]
	 */
	public static function active() {
		return array_keys(
			array_filter(
				array(
					'LiteSpeed Cache' => defined( 'LSCWP_V' ) || has_action( 'litespeed_purge_all' ),
					'WP Rocket' => function_exists( 'rocket_clean_domain' ),
					'W3 Total Cache' => function_exists( 'w3tc_flush_all' ),
					'WP Super Cache' => function_exists( 'wp_cache_clear_cache' ),
					'WP Fastest Cache' => isset( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ),
					'SiteGround Optimizer' => function_exists( 'sg_cachepress_purge_cache' ),
					'Breeze' => class_exists( 'Breeze_PurgeCache' ) || has_action( 'breeze_clear_all_cache' ),
					'Nginx Helper' => has_action( 'rt_nginx_helper_purge_all' ),
					'Autoptimize' => class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ),
					'Cache Enabler' => function_exists( 'cache_enabler_clear_complete_cache' ) || has_action( 'cache_enabler_clear_complete_cache' ),
					'WP Engine' => class_exists( 'WpeCommon' ) && method_exists( 'WpeCommon', 'purge_varnish_cache' ),
				)
			)
		);
	}

	/**
	 * Purge every page cache we know how to purge.
	 *
	 * @return string[] Names of the caches that were purged.
	 */
	public static function purge() {
		$done = self::active();
		foreach ( $done as $name ) {
			switch ( $name ) {
				case 'LiteSpeed Cache':
					do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of the cache plugin.
					break;
				case 'WP Rocket':
					rocket_clean_domain();
					break;
				case 'W3 Total Cache':
					w3tc_flush_all();
					break;
				case 'WP Super Cache':
					wp_cache_clear_cache();
					break;
				case 'WP Fastest Cache':
					$GLOBALS['wp_fastest_cache']->deleteCache( true );
					break;
				case 'SiteGround Optimizer':
					sg_cachepress_purge_cache();
					break;
				case 'Breeze':
					do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of the cache plugin.
					break;
				case 'Nginx Helper':
					do_action( 'rt_nginx_helper_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of the cache plugin.
					break;
				case 'Autoptimize':
					autoptimizeCache::clearall();
					break;
				case 'Cache Enabler':
					do_action( 'cache_enabler_clear_complete_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- hook of the cache plugin.
					break;
				case 'WP Engine':
					WpeCommon::purge_varnish_cache();
					break;
			}
		}

		/**
		 * Purge other caches (e.g. a CDN). Return the list of purged cache names.
		 *
		 * @param string[] $done Purged caches.
		 */
		return (array) apply_filters( 'wpnl_purge_cache', $done );
	}

	/**
	 * Settings that change the HTML of pages (a purge is useful only when one of them changes).
	 *
	 * @return string[]
	 */
	public static function html_keys() {
		return array( 'enabled', 'dry_run', 'presets', 'custom_rules', 'exclude_rules', 'other_params', 'allowed_params', 'classes', 'output_tag', 'encode', 'external', 'skip_logged_in', 'noindex_header', 'paged_noindex', 'remove_shortlink', 'remove_rest_link', 'remove_oembed', 'remove_rsd', 'remove_feed_links', 'remove_rel_hidden' );
	}

	/**
	 * After the settings are saved: purge when the page HTML changes.
	 *
	 * @param mixed $old Old settings.
	 * @param mixed $new New settings.
	 */
	public static function on_save( $old, $new ) {
		if ( ! is_array( $new ) || empty( $new['auto_purge'] ) ) {
			return;
		}
		$old = is_array( $old ) ? $old : array();
		foreach ( self::html_keys() as $key ) {
			if ( ( $old[ $key ] ?? null ) != ( $new[ $key ] ?? null ) ) { // phpcs:ignore Universal.Operators.StrictComparisons
				$done = self::purge();
				if ( $done ) {
					set_transient( 'wpnl_purged_' . get_current_user_id(), $done, 120 );
				}
				return;
			}
		}
	}
}
