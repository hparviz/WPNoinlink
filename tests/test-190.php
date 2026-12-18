<?php
// 1.9.0: next / previous page links to hidden URLs, GitHub update downloads.

// <link rel=next|prev> in <head> to hidden URLs are removed; other links and the body stay.
$html = '<html><head><title>x</title>'
	. '<link rel="next" href="https://www.ex.com/shop/page/2/?filter_color=red">'
	. "<link rel='prev' href='/shop/?filter_color=red&amp;orderby=price' />"
	. '<link rel="next" href="https://www.ex.com/blog/page/2/">'
	. '<link rel="stylesheet" href="/shop/?filter_color=red">'
	. '<link rel="canonical" href="https://www.ex.com/shop/?filter_color=red">'
	. '</head><body><link rel="next" href="/shop/?filter_color=blue"></body></html>';
$out = WPNL_Frontend::strip_rel_links( $html, $removed );
check( 'rel next/prev to hidden urls removed', 2 === $removed && false === strpos( $out, 'page/2/?filter_color=red' ) && false === strpos( $out, "rel='prev'" ) );
check( 'rel next to normal url kept', false !== strpos( $out, '/blog/page/2/' ) );
check( 'other link tags kept', false !== strpos( $out, 'rel="stylesheet"' ) && false !== strpos( $out, 'rel="canonical"' ) );
check( 'body untouched', false !== strpos( $out, '<body><link rel="next" href="/shop/?filter_color=blue">' ) );
check( 'no head, no change', '<p>x</p>' === WPNL_Frontend::strip_rel_links( '<p>x</p>', $n ) && 0 === $n );
check( 'option on by default', 1 === WPNL_Settings::defaults()['remove_rel_hidden'] );

// Exceptions are respected.
wpnl_test_reset( array_merge( WPNL_Settings::defaults(), array( 'exclude_rules' => '?filter_color=red' ) ) );
WPNL_Frontend::strip_rel_links( '<head><link rel="next" href="/shop/?filter_color=red"></head>', $n );
check( 'exception keeps rel next', 0 === $n );
wpnl_test_reset();

// Updater (GitHub edition only).
if ( ! defined( 'WPNL_GITHUB_REPO' ) ) {
	define( 'WPNL_GITHUB_REPO', 'hparviz/WPNoinlink' );
}
if ( ! function_exists( 'download_url' ) ) {
	function download_url( $url, $timeout = 300 ) {
		$GLOBALS['downloads'][] = $url;
		$r = array_shift( $GLOBALS['download_results'] );
		return $r;
	}
}
require_once WPNL_DIR . 'includes/class-wpnl-updater.php';

check( 'own release url', WPNL_Updater::is_own_url( 'https://github.com/hparviz/WPNoinlink/releases/download/v1.9.0/wpnoinlink.zip' ) );
check( 'own api url', WPNL_Updater::is_own_url( 'https://api.github.com/repos/hparviz/WPNoinlink/releases/latest' ) );
check( 'other urls not own', ! WPNL_Updater::is_own_url( 'https://github.com/other/WPNoinlink/x.zip' ) && ! WPNL_Updater::is_own_url( 'https://downloads.wordpress.org/plugin/woocommerce.zip' ) && ! WPNL_Updater::is_own_url( 'https://github.com/hparviz/WPNoinlinkX/a.zip' ) && ! WPNL_Updater::is_own_url( null ) );

$pkg = 'https://github.com/hparviz/WPNoinlink/releases/download/v1.9.0/wpnoinlink.zip';
$GLOBALS['downloads'] = array();
$GLOBALS['download_results'] = array( new WP_Error( 'http_request_failed' ), '/tmp/wpnl.zip' );
check( 'download retried once', '/tmp/wpnl.zip' === WPNL_Updater::download( false, $pkg ) && 2 === count( $GLOBALS['downloads'] ) );

$GLOBALS['downloads'] = array();
$GLOBALS['download_results'] = array( new WP_Error( 'cURL error 28' ), new WP_Error( 'cURL error 28' ) );
$e = WPNL_Updater::download( false, $pkg );
check( 'download failure explained', is_wp_error( $e ) && 2 === count( $GLOBALS['downloads'] ) );

$GLOBALS['downloads'] = array();
check( 'other packages left to WordPress', false === WPNL_Updater::download( false, 'https://downloads.wordpress.org/plugin/woocommerce.zip' ) && ! $GLOBALS['downloads'] );
check( 'earlier reply kept', 'x' === WPNL_Updater::download( 'x', $pkg ) );
