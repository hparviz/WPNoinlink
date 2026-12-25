<?php
/**
 * Minimal WordPress stand-ins so the plugin classes can be tested with plain PHP
 * (no database, no WordPress install). Run: php tests/run.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPNL_VERSION', 'test' );
define( 'WPNL_DIR', dirname( __DIR__ ) . '/' );
define( 'WPNL_FILE', WPNL_DIR . 'wpnoinlink.php' );
define( 'WPNL_URL', 'https://ex.com/wp-content/plugins/wpnoinlink/' );
define( 'WPNL_OPTION', 'wpnl_settings' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MB_IN_BYTES', 1048576 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'WP_LANG_DIR', __DIR__ . '/no-such-languages-dir' );

$GLOBALS['opts']    = array();
$GLOBALS['filters'] = array();
$GLOBALS['theme']   = 'twentytwentyfive';

function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function get_site_option( $k, $d = false ) { return $d; }
function is_multisite() { return false; }
function wp_parse_args( $a, $d ) { return array_merge( $d, $a ); }
function add_filter( $t, $cb, $p = 10, $n = 1 ) { $GLOBALS['filters'][ $t ][] = $cb; return true; }
function apply_filters( $t, $v, ...$args ) {
	foreach ( $GLOBALS['filters'][ $t ] ?? array() as $cb ) {
		$v = $cb( $v, ...$args );
	}
	return $v;
}
function home_url( $p = '/' ) { return 'https://www.ex.com' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function is_ssl() { return true; }
function wp_unslash( $v ) { return $v; }
function __( $s, $d = '' ) { return $s; }
function translate( $s, $d = '' ) { return $s; }
function esc_html__( $s, $d = '' ) { return $s; }
function _n( $a, $b, $n, $d = '' ) { return 1 === $n ? $a : $b; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function did_action( $a ) { return 1; }
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function get_permalink( $id ) { return ''; }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function get_template() { return $GLOBALS['theme']; }
function get_stylesheet() { return $GLOBALS['theme']; }

function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function get_current_user_id() { return 1; }
function has_action( $t ) { return ! empty( $GLOBALS['actions'][ $t ] ); }
function do_action( $t, ...$a ) { $GLOBALS['fired'][] = $t; }
class WP_Error {
	public $code;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; }
	public function get_error_message() { return (string) $this->code; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }

// HTTP: tests set $GLOBALS['http'] to a callable( $url ) returning array( code, body ) or a WP_Error.
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['requests'][] = $url;
	$r = isset( $GLOBALS['http'] ) ? ( $GLOBALS['http'] )( $url ) : new WP_Error( 'http' );
	return is_wp_error( $r ) ? $r : array( 'response' => array( 'code' => $r[0] ), 'body' => $r[1] );
}
function wp_remote_retrieve_response_code( $r ) { return $r['response']['code'] ?? 0; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
function add_query_arg( $k, $v, $u ) { return $u . ( false === strpos( $u, '?' ) ? '?' : '&' ) . $k . '=' . $v; }
function wp_rand( $a = 0, $b = 0 ) { return random_int( $a, $b ); }

// Translations: calls are recorded with all their arguments.
function load_textdomain( ...$args ) { $GLOBALS['i18n'][] = array_merge( array( 'load' ), $args ); return true; }
function unload_textdomain( ...$args ) { $GLOBALS['i18n'][] = array_merge( array( 'unload' ), $args ); return true; }
function determine_locale() { return $GLOBALS['locale'] ?? 'en_US'; }

// Admin screens.
function admin_url( $p = '' ) { return 'https://www.ex.com/wp-admin/' . $p; }
function esc_url( $u ) { return (string) $u; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function wp_list_pluck( $list, $field ) { return array_column( $list, $field ); }
function wp_remote_retrieve_header( $r, $name ) { return ''; }
function wp_remote_head( $url, $args = array() ) { return wp_remote_get( $url, $args ); }
function get_taxonomies( $args = array(), $output = 'names' ) { return $GLOBALS['taxes'] ?? array(); }
function get_post_types( $args = array(), $output = 'names' ) { return $GLOBALS['ptypes'] ?? array(); }
function wp_mail( $to, $subject, $body, $headers = '' ) { $GLOBALS['mails'][] = compact( 'to', 'subject', 'body' ); return true; }
function get_bloginfo( $k = '' ) { return 'Test shop'; }
function wp_specialchars_decode( $s, $q = 0 ) { return $s; }
function is_email( $e ) { return filter_var( $e, FILTER_VALIDATE_EMAIL ) ? $e : false; }
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
if ( ! function_exists( 'is_rtl' ) ) { function is_rtl() { return ! empty( $GLOBALS['is_rtl'] ); } }
function get_translations_for_domain( $d ) { return null; }
function is_textdomain_loaded( $d ) { return ! empty( $GLOBALS['td_loaded'] ); }
function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) { $f = '<input type="hidden" name="' . $name . '" value="nonce-' . $action . '">'; if ( $echo ) { echo $f; } return $f; }

// Sanitizing (simplified versions of the WordPress functions).
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function esc_url_raw( $u ) { return preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\x80-\xff]|i', '', (string) $u ); }
function wp_check_invalid_utf8( $s, $strip = false ) { return mb_check_encoding( (string) $s, 'UTF-8' ) ? (string) $s : ( $strip ? mb_convert_encoding( (string) $s, 'UTF-8', 'UTF-8' ) : '' ); }
function esc_xml( $s ) { return htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' ); }
function wp_generate_password( $n = 12, $a = true, $b = false ) { return bin2hex( random_bytes( $n ) ); }
function map_deep( $v, $cb ) { if ( is_array( $v ) ) { foreach ( $v as $k => $x ) { $v[ $k ] = map_deep( $x, $cb ); } return $v; } return call_user_func( $cb, $v ); }
function get_sitemap_url( $name ) { return 'index' === $name ? home_url( '/wp-sitemap.xml' ) : false; }
if ( ! function_exists( 'add_action' ) ) { function add_action( $t, $cb, $p = 10, $n = 1 ) { $GLOBALS['actions'][ $t ][] = $cb; return true; } }

require WPNL_DIR . 'includes/class-wpnl-settings.php';
require WPNL_DIR . 'includes/class-wpnl-history.php';
require WPNL_DIR . 'includes/class-wpnl-i18n.php';
require WPNL_DIR . 'includes/class-wpnl-seo.php';
require WPNL_DIR . 'includes/class-wpnl-rules.php';
require WPNL_DIR . 'includes/class-wpnl-converter.php';
require WPNL_DIR . 'includes/class-wpnl-analyzer.php';
require WPNL_DIR . 'includes/class-wpnl-stats.php';
require WPNL_DIR . 'includes/class-wpnl-detector.php';
require WPNL_DIR . 'includes/class-wpnl-crawl-log.php';
require WPNL_DIR . 'includes/class-wpnl-cleanup.php';
require WPNL_DIR . 'includes/class-wpnl-import.php';
require WPNL_DIR . 'includes/class-wpnl-exports.php';
require WPNL_DIR . 'includes/class-wpnl-clicks.php';
require WPNL_DIR . 'includes/class-wpnl-watch.php';
require WPNL_DIR . 'includes/class-wpnl-access-log.php';
require WPNL_DIR . 'includes/class-wpnl-frontend.php';
require WPNL_DIR . 'includes/class-wpnl-cache.php';
require WPNL_DIR . 'includes/class-wpnl-guard.php';
require WPNL_DIR . 'includes/class-wpnl-checkup.php';
require WPNL_DIR . 'includes/class-wpnl-robots.php';
require WPNL_DIR . 'includes/class-wpnl-robots-fix.php';
require WPNL_DIR . 'includes/class-wpnl-report.php';
require WPNL_DIR . 'includes/class-wpnl-bgscan.php';
require WPNL_DIR . 'includes/class-wpnl-health.php';
require WPNL_DIR . 'includes/class-wpnl-dashboard.php';

$_SERVER['REQUEST_URI'] = '/shop/';

$GLOBALS['fail']  = 0;
$GLOBALS['count'] = 0;

/**
 * Record one assertion.
 *
 * @param string $name Test name.
 * @param bool   $cond Result.
 */
function check( $name, $cond ) {
	++$GLOBALS['count'];
	if ( ! $cond ) {
		++$GLOBALS['fail'];
		echo "FAIL $name\n";
	}
}

/** Reset settings and caches. */
function wpnl_test_reset( array $settings = array() ) {
	$GLOBALS['opts']    = $settings ? array( 'wpnl_settings' => $settings ) : array();
	$GLOBALS['filters'] = array();
	$GLOBALS['requests']   = array();
	$GLOBALS['i18n']       = array();
	unset( $GLOBALS['http'] );
	WPNL_Settings::flush();
	WPNL_Rules::reset();
}
