<?php
// 1.8.1: input cleaning, Cloudflare IP, DNS budget, rule names, AJAX buffer, sitemap addresses.

// clean_text keeps line breaks and percent-encoding, drops tags and control characters.
$t = WPNL_Settings::clean_text( "https://www.ex.com/%D8%A7/?a=1\n<script>x</script>?b\x00\x07=2\t" );
check( 'clean_text keeps percent-encoding and newline', false !== strpos( $t, '/%D8%A7/?a=1' ) && false !== strpos( $t, "\n" ) );
check( 'clean_text drops tags', false === strpos( $t, '<script>' ) );
check( 'clean_text drops control characters', false === strpos( $t, "\x00" ) && false === strpos( $t, "\x07" ) && false !== strpos( $t, "\t" ) );
check( 'clean_text non-string', '' === WPNL_Settings::clean_text( array( 'x' ) ) );

// Suggested rules: one line, no spaces or control characters.
check( 'valid rule', WPNL_Analyzer::valid_rule( '?orderby' ) && WPNL_Analyzer::valid_rule( '/product-tag/*' ) );
check( 'rule with newline refused', ! WPNL_Analyzer::valid_rule( "?a\n/*" ) && ! WPNL_Analyzer::valid_rule( '?a b' ) && ! WPNL_Analyzer::valid_rule( '#x' ) && ! WPNL_Analyzer::valid_rule( '' ) );
$res   = WPNL_Analyzer::suggest( array( 'https://www.ex.com/shop/?evil%0A%2F%2A=1', 'https://www.ex.com/shop/?good=1' ) );
$rules = array_column( $res['items'], 'rule' );
check( 'encoded newline gives no rule', ! preg_grep( '/\s/', $rules ) && in_array( '?good', $rules, true ) );

// Cloudflare ranges.
check( 'ip in v4 range', WPNL_Crawl_Log::ip_in_range( '104.16.5.9', '104.16.0.0/13' ) && ! WPNL_Crawl_Log::ip_in_range( '104.24.0.1', '104.16.0.0/13' ) );
check( 'ip in v6 range', WPNL_Crawl_Log::ip_in_range( '2606:4700:10::6816:1', '2606:4700::/32' ) && ! WPNL_Crawl_Log::ip_in_range( '2001:db8::1', '2606:4700::/32' ) );
check( 'ip range odd bits', WPNL_Crawl_Log::ip_in_range( '2a06:98c7::1', '2a06:98c0::/29' ) && ! WPNL_Crawl_Log::ip_in_range( '2a06:98c8::1', '2a06:98c0::/29' ) );
check( 'ip range mixed families', ! WPNL_Crawl_Log::ip_in_range( '104.16.5.9', '2606:4700::/32' ) && ! WPNL_Crawl_Log::ip_in_range( 'junk', '104.16.0.0/13' ) );

$_SERVER['REMOTE_ADDR']           = '203.0.113.7';
$_SERVER['HTTP_CF_CONNECTING_IP'] = '66.249.66.1';
check( 'cf header ignored without cloudflare', '203.0.113.7' === WPNL_Crawl_Log::client_ip() );
$_SERVER['REMOTE_ADDR'] = '172.70.1.2';
check( 'cf header used behind cloudflare', '66.249.66.1' === WPNL_Crawl_Log::client_ip() );
$_SERVER['HTTP_CF_CONNECTING_IP'] = 'not-an-ip';
check( 'bad cf header ignored', '172.70.1.2' === WPNL_Crawl_Log::client_ip() );
$_SERVER['REMOTE_ADDR'] = '1.2.3.4; drop';
check( 'bad remote addr', '' === WPNL_Crawl_Log::client_ip() );
unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_CF_CONNECTING_IP'] );

// DNS budget: once 30 checks were made this hour, no further lookup and nothing cached.
$verify = new ReflectionMethod( 'WPNL_Crawl_Log', 'is_verified' );
if ( PHP_VERSION_ID < 80100 ) {
	$verify->setAccessible( true );
}
$GLOBALS['transients'] = array( 'wpnl_dns_' . gmdate( 'YmdH' ) => 30 );
check( 'dns budget used up', false === $verify->invoke( null, '66.249.66.1' ) && ! isset( $GLOBALS['transients'][ 'wpnl_gbv_' . md5( '66.249.66.1' ) ] ) );
$GLOBALS['transients'][ 'wpnl_gbv_' . md5( '66.249.66.2' ) ] = '1';
check( 'dns cache still used', true === $verify->invoke( null, '66.249.66.2' ) );
$GLOBALS['transients'] = array();

// AJAX buffer: opened, converted and closed by the plugin itself.
$F = WPNL_Frontend::instance();
ob_start();
$level = ob_get_level();
$F->start_ajax_buffer();
check( 'ajax buffer opened', ob_get_level() === $level + 1 && ! empty( $GLOBALS['actions']['shutdown'] ) );
echo '<div><a href="/shop/?filter_color=red">Red</a></div>';
$F->end_ajax_buffer();
check( 'ajax buffer closed', ob_get_level() === $level );
$out = ob_get_clean();
check( 'ajax output converted', false !== strpos( $out, 'data-wpnl' ) && false === strpos( $out, 'href=' ) );

// A buffer opened later by someone else is not closed by the plugin.
ob_start();
$level = ob_get_level();
$F->start_ajax_buffer();
ob_start();
$F->end_ajax_buffer();
check( 'foreign buffer left alone', ob_get_level() === $level + 2 );
ob_end_clean();
ob_end_clean();
ob_end_clean();
$F->end_ajax_buffer();

// The die handler hook closes the buffer and returns the handler unchanged.
ob_start();
$level = ob_get_level();
$F->start_ajax_buffer();
check( 'die hook returns handler', '_ajax_wp_die_handler' === $F->end_ajax_buffer_on_die( '_ajax_wp_die_handler' ) && ob_get_level() === $level );
ob_end_clean();

// Sitemap addresses come from WordPress (and the SEO plugin's index first).
$urls = WPNL_BgScan::sitemap_urls();
check( 'core sitemap from get_sitemap_url', in_array( 'https://www.ex.com/wp-sitemap.xml', $urls, true ) );
check( 'seo index first when an SEO plugin is active', ! class_exists( 'RankMath' ) || 'https://www.ex.com/sitemap_index.xml' === $urls[0] );

// Default rule comments are plain strings in the translation calls.
check( 'default rules text', false !== strpos( WPNL_Settings::default_custom_rules(), '# WooCommerce custom rules' ) );
