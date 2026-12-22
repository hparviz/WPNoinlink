<?php
// 1.11.0: "Hide all other parameters too" with a list of allowed parameters.

$rule_of = static function ( $path ) { return WPNL_Rules::instance()->matched_rule( 0 === strpos( $path, 'http' ) ? $path : 'https://www.ex.com' . $path ); };
$use = static function ( array $s ) {
	wpnl_test_reset( array_merge( WPNL_Settings::defaults(), $s ) );
	$GLOBALS['opts']['permalink_structure'] = '/%postname%/';
};

check( 'other params: off by default', 0 === WPNL_Settings::defaults()['other_params'] );
$use( array() );
check( 'other params: off changes nothing', null === $rule_of( '/shop/?brandx=1' ) );

$use( array( 'other_params' => 1 ) );
foreach ( array( '/', '/shop/', '/?p=12', '/?page_id=2', '/x/?lang=en', '/shop/?product-page=2', '/blog/?query-page=2', '/blog/?query-7-page=2', '/x/?e-page-a1b2=3', '/shop/?paged=2&lang=en', '/shop/?', '/x/#a?b=1' ) as $path ) {
	check( "other params: visible $path", null === $rule_of( $path ) );
}
foreach ( array( '/shop/?brandx=1', '/shop/?anything', '/shop/?lang=en&brandx=1', '/shop/?brandx=1&lang=en', '/shop/?brandx=1&paged=2', '/shop/?langx=1', '/shop/?pp=1', '/shop/?%D8%B1%D9%86%DA%AF=1', '?brandx=1' ) as $path ) {
	check( "other params: hidden $path", '?*' === ( '?' === $path[0] ? WPNL_Rules::instance()->matched_rule( $path ) : $rule_of( $path ) ) );
}
check( 'other params: specific rule is reported first', '?filter_*' === $rule_of( '/shop/?filter_color=red&lang=en' ) );
$e = WPNL_Rules::instance()->explain( 'https://www.ex.com/shop/?lang=en&brandx=1' );
check( 'other params: tester names the parameter', true === $e[0] && false !== strpos( $e[1], 'brandx' ) );
$out = WPNL_Converter::instance()->convert( '<a href="/shop/?brandx=1">x</a><a href="/shop/?lang=en">y</a>' );
check( 'other params: link converted, allowed link kept', 1 === substr_count( $out, 'data-wpnl=' ) && false !== strpos( $out, 'href="/shop/?lang=en"' ) );

$use( array( 'other_params' => 1, 'external' => 1 ) );
check( 'other params: never for other sites', null === $rule_of( 'https://youtube.com/watch?v=1' ) );

$use( array( 'other_params' => 1, 'exclude_rules' => '?brandx=nike', 'allowed_params' => "?ref2=1, tour_*\n*" ) );
check( 'other params: exception rule wins', null === $rule_of( '/shop/?brandx=nike' ) && '?*' === $rule_of( '/shop/?brandx=puma' ) );
check( 'other params: own allowed list', null === $rule_of( '/x/?ref2=5' ) && null === $rule_of( '/x/?tour_id=5' ) && '?*' === $rule_of( '/x/?lang=en' ) );
check( 'allowed names cleaned, lone * dropped', array( 'ref2', 'tour_*', 'a' ) === WPNL_Settings::param_names( "?ref2=1, tour_*\n*  ** a a" ) );
$use( array( 'other_params' => 1, 'allowed_params' => '' ) );
check( 'other params: WordPress pages stay with an empty list', null === $rule_of( '/?p=12' ) && '?*' === $rule_of( '/x/?lang=en' ) );

// Plain permalinks: content types open through their own parameter.
$GLOBALS['ptypes'] = array( (object) array( 'query_var' => 'product' ) );
$GLOBALS['taxes']  = array( (object) array( 'query_var' => 'product_cat' ), (object) array( 'query_var' => false ) );
$use( array( 'other_params' => 1 ) );
check( 'pretty permalinks: ?product= hidden', '?*' === $rule_of( '/?product=a' ) );
$use( array( 'other_params' => 1 ) );
$GLOBALS['opts']['permalink_structure'] = '';
check( 'plain permalinks: product and category stay', null === $rule_of( '/?product=a' ) && null === $rule_of( '/?product_cat=b' ) && '?*' === $rule_of( '/?product=a&brandx=1' ) );
unset( $GLOBALS['ptypes'], $GLOBALS['taxes'] );

$d = WPNL_History::diff( WPNL_Settings::defaults(), array_merge( WPNL_Settings::defaults(), array( 'other_params' => 1 ) ) );
check( 'other params: named in the history', 1 === count( $d ) && false !== strpos( $d[0][1], 'other parameters switched on' ) );
check( 'other params: page cache purged', in_array( 'other_params', WPNL_Cache::html_keys(), true ) && in_array( 'allowed_params', WPNL_Cache::html_keys(), true ) );
$use( array( 'other_params' => 1 ) );
set_transient( 'wpnl_robots_txt', array( 'body' => "User-agent: *\nDisallow: /*?x" ) );
check( 'other params: robots.txt conflict found', in_array( '?*', array_column( WPNL_Robots::conflicts(), 'rule' ), true ) );
delete_transient( 'wpnl_robots_txt' );
wpnl_test_reset();
