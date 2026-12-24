<?php
// 1.18.3: "Hide all other parameters too" keeps product variations and warns about hidden products.

if ( ! function_exists( 'post_type_exists' ) ) {
	function post_type_exists( $t ) { return 'product' === $t; }
	function url_to_postid( $u ) { return array( '/product/a/' => 1, '/product/b/' => 2, '/about/' => 3 )[ parse_url( $u, PHP_URL_PATH ) ] ?? 0; }
	function get_post_type( $id ) { return $id < 3 ? 'product' : 'page'; }
}
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $id ) { return 'Shoe &amp; ' . $id; }
}
$site = 'https://www.ex.com';
$on   = array_merge( WPNL_Settings::defaults(), array( 'other_params' => 1 ) );
wpnl_test_reset( $on );
$GLOBALS['opts']['permalink_structure'] = '/%postname%/';
$rules = WPNL_Rules::instance();
check( 'variations: product with a chosen variation stays', null === $rules->matched_rule( "$site/product/a/?attribute_pa_size=m&attribute_pa_color=navy" ) );
check( 'variations: with another parameter still hidden', '?*' === $rules->matched_rule( "$site/product/a/?attribute_pa_size=m&brandx=1" ) );
check( 'variations: own rule still hides them', '?attribute_*' === ( static function () use ( $on, $site ) {
	wpnl_test_reset( array_merge( $on, array( 'custom_rules' => '?attribute_*' ) ) );
	return WPNL_Rules::instance()->matched_rule( "$site/product/a/?attribute_pa_size=m" );
} )() );
wpnl_test_reset( $on );
$GLOBALS['opts']['permalink_structure'] = '/%postname%/';
check( 'unknown parameters named', array( 'x', 'y' ) === WPNL_Rules::instance()->unknown_params( "$site/product/a/?x=1&lang=en&y=2&x=3&attribute_z=1" ) );

$run = static function ( $html ) {
	$c      = new WPNL_Converter();
	$c->dry = false;
	$c->convert( $html );
	return WPNL_Guard::hidden_products( $html, array_values( array_unique( $c->hrefs ) ) );
};
$r = $run( '<a href="' . $site . '/product/a/?tone=1&amp;model=2">A</a><a href="/product/b/?tone=1">B</a><a href="/product/b/">B</a><a href="/about/?tone=1">x</a><a href="/product/a/?attribute_pa_size=m&amp;add-to-cart=1">+</a>' );
check( 'hidden product: only the one without a normal link', 1 === count( $r ) && 'Product: Shoe & 1' === $r[0]['label'] && array( 'tone', 'model' ) === $r[0]['params'], $r );
check( 'hidden product: message', false !== strpos( WPNL_Guard::products_message( $r ), 'tone model' ) && '' === WPNL_Guard::products_message( array() ) );
check( 'hidden product: relative address', 1 === count( $run( '<a href="/product/b/?tone=1">B</a>' ) ) );
check( 'hidden product: button is no link to it', array() === $run( '<a href="/product/a/?my_add_to_list=1">+</a>' ) );
check( 'hidden product: normal variation link', array() === $run( '<a href="/product/a/?tone=1">A</a><a href="/product/a/?attribute_pa_size=m">A</a>' ) );
wpnl_test_reset( WPNL_Settings::defaults() );
check( 'hidden product: nothing while the switch is off', array() === $run( '<a href="/product/a/?tone=1">A</a>' ) );
wpnl_test_reset();
