<?php
/**
 * Included instead of the plugin when another edition of it (GitHub or WordPress.org) is already running:
 * refuses the activation with a clear message.
 *
 * @package WPNoinlink
 *
 * @var string $wpnl_this_file Main file of this edition.
 */

defined( 'ABSPATH' ) || exit;

$wpnl_other_message = static function () {
	$mo = dirname( __DIR__ ) . '/languages/wpnoinlink-' . determine_locale() . '.mo';
	if ( ! is_textdomain_loaded( 'wpnoinlink' ) && is_readable( $mo ) ) {
		load_textdomain( 'wpnoinlink', $mo );
	}
	return sprintf(
		/* translators: %s: folder and file of the active plugin */
		__( 'Another edition of this plugin is already active (%s). Both use the same settings, so only one can run. Deactivate that one first, then activate this one: your settings stay.', 'wpnoinlink' ),
		plugin_basename( WPNL_FILE )
	);
};

// Runs before WordPress saves the plugin as active.
register_activation_hook(
	$wpnl_this_file,
	static function () use ( $wpnl_other_message ) {
		$message = $wpnl_other_message();
		if ( wp_doing_ajax() ) {
			// "Activate" on the Add Plugins screen shows errorMessage.
			wp_send_json_error(
				array(
					'errorCode'    => 'plugin_activation_error',
					'errorMessage' => $message,
				)
			);
		}
		wp_die( esc_html( $message ), '', array( 'back_link' => true ) );
	}
);

// Both active, for example through the database or a network activation.
add_action(
	'admin_notices',
	static function () use ( $wpnl_other_message ) {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $wpnl_other_message() ) . '</p></div>';
		}
	}
);
