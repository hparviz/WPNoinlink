<?php
/**
 * Sample data for the pictures in docs/ (see shots.mjs). Runs in WordPress Playground only.
 */

require_once '/wordpress/wp-load.php';
require_once WPNL_DIR . 'includes/class-wpnl-exports.php';

$s                 = WPNL_Settings::get();
$s['ui_language']  = 'fa_IR';
$s['bg_scan']      = 1;
$s['custom_rules'] = "# رنگ و سایز\n?color\n?size=*\n# برچسب محصول\n/product-tag/*\nregex:/shop/page/\\d+/\\?";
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
update_option( WPNL_Crawl_Log::OPTION, $log, false );

// Requests of the site to itself are visits without a login; Playground would log them in with a redirect.
wp_mkdir_p( WPMU_PLUGIN_DIR );
file_put_contents( WPMU_PLUGIN_DIR . '/shots.php', "<?php\nadd_filter( 'http_request_args', static function ( \$a ) {\n\t\$a['cookies'][] = new WP_Http_Cookie( array( 'name' => 'playground_auto_login_already_happened', 'value' => '1' ) );\n\treturn \$a;\n} );\n" );
