<?php
// noindex for pages 2 and later of the chosen sections.

if ( ! class_exists( 'WP_Term' ) ) {
	#[AllowDynamicProperties]
	class WP_Term {}
}
function wpnl_t_is( $what ) { return in_array( $what, $GLOBALS['q'] ?? array(), true ); }
function is_paged() { return wpnl_t_is( 'paged' ); }
function is_404() { return wpnl_t_is( '404' ); }
function is_search() { return wpnl_t_is( 'search' ); }
function is_home() { return wpnl_t_is( 'home' ); }
function is_author() { return wpnl_t_is( 'author' ); }
function is_category() { return wpnl_t_is( 'category' ); }
function is_tag() { return wpnl_t_is( 'tag' ); }
function is_tax( $t = '' ) { return $t ? wpnl_t_is( $t ) : (bool) array_intersect( array( 'product_cat', 'product_brand', 'genre' ), $GLOBALS['q'] ); }
function get_queried_object() { $t = new WP_Term(); $t->taxonomy = end( $GLOBALS['q'] ); return $t; }
function is_object_in_taxonomy( $type, $tax ) { return 'product' === $type && 0 === strpos( $tax, 'product_' ); }
function is_post_type_archive( $t = '' ) { return wpnl_t_is( 'archive-' . $t ); }

// Meta robots of [WordPress, Yoast, Rank Math] for a page.
$robots = static function ( array $q, array $sections, array $more = array(), $uri = '/x/page/2/' ) {
	wpnl_test_reset( $more + array( 'enabled' => 1, 'dry_run' => 0, 'noindex_header' => 1, 'presets' => array(), 'custom_rules' => '?orderby', 'paged_noindex' => $sections ) );
	$GLOBALS['q']           = $q;
	$_SERVER['REQUEST_URI'] = $uri;
	$f                      = ( new ReflectionClass( 'WPNL_Frontend' ) )->newInstanceWithoutConstructor();
	$wp                     = $f->filter_wp_robots( array( 'index' => true, 'max-image-preview' => 'large' ) );
	return array( ! empty( $wp['noindex'] ) && ! empty( $wp['follow'] ) && ! isset( $wp['index'] ), 'noindex, follow' === $f->filter_robots_string( 'index, follow' ), 'noindex' === $f->filter_rank_math_robots( array( 'index' => 'index' ) )['index'] );
};
$yes = array( true, true, true );
$no  = array( false, false, false );
$all = array_keys( WPNL_Settings::paged_sections() );

foreach ( array( 'blog' => 'home', 'author' => 'author', 'category' => 'category', 'tag' => 'tag', 'shop' => 'archive-product', 'product_cat' => 'product_cat', 'product_tax' => 'product_brand' ) as $key => $is ) {
	check( "paged: $key", $yes === $robots( array( 'paged', $is ), array( $key ) ) );
	check( "paged: page 1 of $key", $no === $robots( array( $is ), $all, array(), '/x/' ) );
	check( "paged: $key not chosen", $no === $robots( array( 'paged', $is ), array_diff( $all, array( $key ) ) ) );
}
check( 'paged: off by default', array() === WPNL_Settings::defaults()['paged_noindex'] && $no === $robots( array( 'paged', 'author' ), array() ) );
check( 'paged: other archive', $no === $robots( array( 'paged', 'genre' ), $all ) );
check( 'paged: page that is not found', $no === $robots( array( 'paged', 'author', '404' ), $all ) );
check( 'paged: search', $no === $robots( array( 'paged', 'search', 'archive-product' ), $all ) );
check( 'paged: exception', $no === $robots( array( 'paged', 'author' ), $all, array( 'exclude_rules' => '/x/*' ) ) );
check( 'paged: without noindex of hidden URLs', $yes === $robots( array( 'paged', 'author' ), $all, array( 'noindex_header' => 0 ) ) );
check( 'paged: hidden URL still noindex', $yes === $robots( array( 'author' ), array(), array(), '/x/?orderby=price' ) );
check( 'paged: hidden URL, its noindex off', $no === $robots( array( 'author' ), $all, array( 'noindex_header' => 0 ), '/x/?orderby=price' ) );
$robots( array( 'paged', 'author' ), $all );
check( 'paged: links are not hidden', null === WPNL_Rules::instance()->matched_rule( 'https://www.ex.com/x/page/2/' ) );

// robots.txt must not keep Google from seeing the noindex.
check( 'paged: robots.txt conflict', '*/page/*' === ( WPNL_Robots::conflicts( "User-agent: *\nDisallow: /*/page/\n" )[0]['rule'] ?? '' ) );
check( 'paged: suggested robots.txt', false === strpos( WPNL_Robots_Fix::suggest( "User-agent: *\nDisallow: /*/page/\nDisallow: /wp-admin/\n" )['text'], '/page/' ) );
$robots( array( 'paged', 'author' ), array() );
check( 'paged: no conflict while off', array() === WPNL_Robots::conflicts( "User-agent: *\nDisallow: /*/page/\n" ) );
check( 'paged: page cache purged', in_array( 'paged_noindex', WPNL_Cache::html_keys(), true ) );
$_SERVER['REQUEST_URI'] = '/shop/';
