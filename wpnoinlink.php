<?php
/**
 * Plugin Name:       WPNoinlink
 * Plugin URI:        https://github.com/hparviz/WPNoinlink
 * Description:       Stops Google from discovering worthless URLs (filters, sorting, add to cart, login, replytocom …): matching links become elements without an href that still work with JavaScript.
 * Version:           1.18.1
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

// The GitHub and the WordPress.org edition share their settings and names: only one of them can run.
// No function or class may be declared in this file, because PHP would do that before this check.
if ( defined( 'WPNL_VERSION' ) ) {
	$wpnl_this_file = __FILE__;
	require __DIR__ . '/includes/other-edition.php';
	return;
}

define( 'WPNL_VERSION', '1.18.1' );
define( 'WPNL_FILE', __FILE__ );
define( 'WPNL_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPNL_URL', plugin_dir_url( __FILE__ ) );
define( 'WPNL_OPTION', 'wpnl_settings' );
define( 'WPNL_GITHUB_REPO', 'hparviz/WPNoinlink' );

require_once WPNL_DIR . 'includes/plugin.php';
