<?php
/**
 * Test-only endpoint for tests/integration/run.sh: /wp-admin/admin-post.php?wpnl_it=<group> runs checks inside
 * a real WordPress request and prints them as JSON. Never shipped (tests/ is export-ignored).
 *
 * @package WPNoinlink
 */

add_action(
	'init',
	static function () {
		if ( empty( $_GET['wpnl_it'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- test endpoint.
			return;
		}
		require_once WP_PLUGIN_DIR . '/wpnoinlink/tests/integration/checks.php';
		// A fatal error cannot be caught: report it as a failed check instead of the error page.
		add_filter( 'wp_should_handle_php_error', '__return_false' );
		register_shutdown_function(
			static function () {
				$e = error_get_last();
				if ( $e && in_array( $e['type'], array( E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR ), true ) ) {
					echo wp_json_encode( array( array( 'no fatal error', false, $e['message'] . ' at ' . basename( $e['file'] ) . ':' . $e['line'] ) ) );
				}
			}
		);
		try {
			$result = wpnl_it_run( sanitize_key( wp_unslash( $_GET['wpnl_it'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- test endpoint.
		} catch ( Throwable $e ) {
			$result = array( array( 'no error', false, get_class( $e ) . ': ' . $e->getMessage() . ' at ' . basename( $e->getFile() ) . ':' . $e->getLine() ) );
		}
		wp_send_json( $result );
	},
	99
);

// Front-end AJAX handlers for run.sh: one ends with wp_send_json(), one with a plain exit.
$wpnl_it_links = '<a href="/shop/?orderby=price">sort</a> <a href="/sample-page/">page</a>';
add_action(
	'wp_ajax_nopriv_it_json',
	static function () use ( $wpnl_it_links ) {
		wp_send_json_success( array( 'html' => $wpnl_it_links ) );
	}
);
add_action(
	'wp_ajax_nopriv_it_exit',
	static function () use ( $wpnl_it_links ) {
		echo $wpnl_it_links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed test markup.
		exit;
	}
);

// No background updates in the test site: an update of an older WordPress or WooCommerce
// puts the site in maintenance mode in the middle of the checks.
add_filter( 'automatic_updater_disabled', '__return_true' );

// Next / previous page links in <head> for run.sh: one to a hidden URL, one to a normal page.
add_action(
	'wp_head',
	static function () {
		if ( isset( $_GET['it_rel'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- test endpoint.
			echo '<link rel="next" href="' . esc_url( home_url( '/shop/?orderby=price&paged=2' ) ) . '" />' . "\n";
			echo '<link rel="prev" href="' . esc_url( home_url( '/sample-page/' ) ) . '" />' . "\n";
		}
	}
);

// Elementor is active only for requests with it_elementor: it switches the output buffer of WordPress 6.9+ off.
if ( isset( $_GET['it_elementor'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- test endpoint.
	add_filter(
		'option_active_plugins',
		static function ( $plugins ) {
			return array_values( array_unique( array_merge( (array) $plugins, array( 'elementor/elementor.php' ) ) ) );
		}
	);
}
