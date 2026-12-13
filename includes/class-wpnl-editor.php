<?php
/**
 * Block editor integration: "Hide from crawlers" rich-text format.
 *
 * @package WPNoinlink
 */

defined( 'ABSPATH' ) || exit;

class WPNL_Editor {

	/** Hooks. */
	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'assets' ) );
	}

	/** Editor script + a visual hint for marked text. */
	public static function assets() {
		wp_enqueue_script(
			'wpnl-editor',
			WPNL_URL . 'assets/js/editor.js',
			array( 'wp-rich-text', 'wp-element', 'wp-block-editor', 'wp-i18n' ),
			WPNL_VERSION,
			true
		);
		wp_set_script_translations( 'wpnl-editor', 'wpnoinlink', WPNL_DIR . 'languages' );

		wp_register_style( 'wpnl-editor', false, array(), WPNL_VERSION );
		wp_enqueue_style( 'wpnl-editor' );
		wp_add_inline_style( 'wpnl-editor', '.wpnl-mark{border-bottom:2px dashed #d63638}' );
	}
}
