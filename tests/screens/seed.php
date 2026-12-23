<?php
/**
 * Sample data for the pictures in docs/ (see shots.mjs). Runs in WordPress Playground only.
 */

require_once '/wordpress/wp-load.php';
require_once WPNL_DIR . 'includes/class-wpnl-exports.php';

$s                 = WPNL_Settings::get();
$s['ui_language']  = defined( 'WPNL_SHOTS_EN' ) ? '' : 'fa_IR';
$s['bg_scan']      = 1;
$s['noindex_check'] = 1;
$s['custom_rules'] = "# رنگ و سایز\n?color\n?size=*\n# برچسب محصول\n/product-tag/*\nregex:/shop/page/\\d+/\\?";
if ( defined( 'WPNL_SHOTS_EN' ) ) {
	$s['custom_rules'] = str_replace( array( 'رنگ و سایز', 'برچسب محصول' ), array( 'Colour and size', 'Product tags' ), $s['custom_rules'] );
}
$s['exclude_rules'] = "?filter_brand=samsung\n/product-category/*";
update_option( WPNL_OPTION, $s );
WPNL_Settings::flush();

// Old URLs, 420 of 1123 seen by Googlebot.
$urls = array();
foreach ( array( 'filter_color', 'filter_size', 'orderby', 'min_price' ) as $p ) {
	for ( $i = 1; $i <= 281; $i++ ) {
		$urls[] = home_url( "/shop/?$p=$i" );
	}
}
$urls = array_slice( $urls, 0, 1123 );
WPNL_Cleanup::add( $urls );
$c          = get_option( WPNL_Cleanup::OPTION );
$c['token'] = '1a2b3c4d5e6f7a8b';
$c['read']  = time() - DAY_IN_SECONDS;
$c['t']     = time() - 12 * DAY_IN_SECONDS;
update_option( WPNL_Cleanup::OPTION, $c, false );
$i = 0;
foreach ( array( 6, 14, 22, 31, 27, 38, 44, 41, 52, 47, 55, 43 ) as $d => $n ) {
	WPNL_Cleanup::mark( array_fill_keys( array_slice( $urls, $i, $n ), time() - ( 11 - $d ) * DAY_IN_SECONDS - 60 ) );
	$i += $n;
}

// Requests for the sitemap, and visits of Googlebot that a CDN hides.
$rows = array();
foreach ( array( array( 1, 'google', 200, 703, 1240 ), array( 26, 'other', 200, 741, 980 ), array( 49, 'google', 200, 790, 1130 ), array( 97, 'claim', 200, 854, 1310 ), array( 290, 'google', 404, 0, 0 ) ) as $r ) {
	$rows[] = array( 't' => time() - $r[0] * HOUR_IN_SECONDS, 'w' => $r[1], 'c' => $r[2], 'n' => $r[3], 'ms' => $r[4] );
}
update_option( WPNL_Cleanup::LOG, $rows, false );
update_option( WPNL_Crawl_Log::SEEN_OPTION, array( 'days' => array( gmdate( 'Y-m-d' ) => array( 0, 38 ) ), 'header' => 'X-Real-Ip', 'proxies' => array( '203.0.113.7' => 1, '203.0.113.12' => 2 ) ), false );

// Two Search Console exports, five weeks apart.
$chart = array();
for ( $d = 90; $d >= 0; $d-- ) {
	$chart[ gmdate( 'Y-m-d', time() - $d * DAY_IN_SECONDS ) ] = $d > 40 ? 1128 : 657 + (int) round( 471 * pow( $d / 40, 1.4 ) );
}
$report = array(
	'issue' => 'Crawled - currently not indexed',
	'scope' => 'All known pages',
);
WPNL_Exports::record( $report + array( 'chart' => array_slice( $chart, 0, 56, true ), 'urls' => array_slice( $urls, 0, 850 ) ) );
WPNL_Exports::record( $report + array( 'chart' => $chart, 'urls' => array_merge( array_slice( $urls, 210, 640 ), array( home_url( '/shop/?page_view=grid' ), home_url( '/product/old-phone/' ) ) ) ) );

$excluded = array();
foreach ( $chart as $day => $n ) {
	$excluded[ $day ] = 180 + (int) round( ( 1128 - $n ) * 0.8 );
}
WPNL_Exports::record( array( 'issue' => 'Excluded by ‘noindex’ tag', 'scope' => $report['scope'], 'chart' => $excluded, 'urls' => array_slice( $urls, 0, 196 ) ) );

// Clicks: two filter pages bring visitors although the rules hide them.
require_once WPNL_DIR . 'includes/class-wpnl-clicks.php';
$clicks = array( array( home_url( '/' ), 2140, 31800 ), array( home_url( '/product/old-phone/' ), 655, 9120 ), array( home_url( '/shop/?filter_brand=xiaomi' ), 184, 2960 ), array( home_url( '/product-tag/gaming/' ), 73, 1410 ), array( home_url( '/shop/?filter_color=black' ), 6, 240 ), array( home_url( '/my-account/' ), 21, 180 ) );
WPNL_Clicks::record( array( 'from' => gmdate( 'Y-m-d', time() - 92 * DAY_IN_SECONDS ), 'to' => gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ), 'urls' => $clicks ) );
update_option( WPNL_Watch::OPTION, array( 't' => time() - 2 * DAY_IN_SECONDS, 'n' => 5, 'failed' => 0, 'bad' => array() ), false );

// Googlebot: fewer and fewer requests to hidden URLs.
$log = array( 'days' => array(), 'recent' => array() );
for ( $d = 44; $d >= 0; $d-- ) {
	$hidden = (int) round( 12 + 110 * pow( $d / 44, 1.5 ) + ( $d * 7 ) % 9 );
	$other  = 52 + ( $d * 5 ) % 13;
	$log['days'][ gmdate( 'Y-m-d', time() - $d * DAY_IN_SECONDS ) ] = array(
		'all'     => $hidden + $other,
		'matched' => $hidden,
		'rules'   => array(
			'?filter_*' => (int) ( $hidden * 0.6 ),
			'?orderby'  => (int) ( $hidden * 0.4 ),
		),
	);
}
$log['uncovered'] = array();
foreach ( array( '?mode_view' => array( 41, '/shop/?mode_view=list' ), '?tab_style' => array( 27, '/shop/?tab_style=grid' ), '?sort_dir' => array( 12, '/product-category/shoes/?sort_dir=asc' ) ) as $rule => $u ) {
	$log['uncovered'][ $rule ] = array(
		't' => 'param',
		's' => home_url( $u[1] ),
		'd' => array( gmdate( 'Y-m-d', time() - 2 * DAY_IN_SECONDS ) => $u[0] ),
	);
}
update_option( WPNL_Crawl_Log::OPTION, $log, false );

// Three changes of the settings.
$now     = WPNL_Settings::get();
$history = array();
foreach ( array( "\n?tab_style", "\n?mode_view\n/brand/*", "\n/product-tag/*" ) as $i => $rules ) {
	$new = array_merge( $now, array( 'custom_rules' => '?color' . $rules ) );
	$history[] = array(
		't'      => time() - ( 3 + 9 * $i ) * DAY_IN_SECONDS,
		'user'   => 1,
		'source' => $i ? 'settings' : 'rules',
		'old'    => array_merge( $now, array( 'custom_rules' => '?color' ) ),
		'new'    => $new,
	);
}
update_option( WPNL_History::OPTION, $history, false );

// Requests of the site to itself are visits without a login; Playground would log them in with a redirect.
wp_mkdir_p( WPMU_PLUGIN_DIR );
file_put_contents( WPMU_PLUGIN_DIR . '/shots.php', "<?php\nadd_filter( 'http_request_args', static function ( \$a ) {\n\t\$a['cookies'][] = new WP_Http_Cookie( array( 'name' => 'playground_auto_login_already_happened', 'value' => '1' ) );\n\treturn \$a;\n} );\n// A shop with a theme and a wishlist plugin that the plugin knows.\nif ( isset( \$_COOKIE['shots_detect'] ) ) {\n\tadd_filter( 'wpnl_detected', static function ( \$f ) {\n\t\treturn \$f + array( 'theme:woodmart' => 'theme', 'woocommerce-products-filter' => 'plugin', 'yith-woocommerce-wishlist' => 'plugin', 'litespeed-cache' => 'plugin' );\n\t} );\n}\n" );
