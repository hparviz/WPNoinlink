<?php
// 1.19.1: sections the SEO plugin has on noindex are no "important pages hidden", and the warning says where the rule is.
// Runs after test-170.php, which defines the RankMath class.

if ( ! class_exists( 'WP_Term' ) ) {
	eval( 'class WP_Term { public $term_id; public $slug; }' );
}
if ( ! function_exists( 'get_term_by' ) ) {
	function get_term_by( $field, $value, $tax ) {
		$ids = array( 'news' => 11, 'tips' => 12 );
		if ( 'category' !== $tax || ! isset( $ids[ $value ] ) ) {
			return false;
		}
		$t          = new WP_Term();
		$t->term_id = $ids[ $value ];
		return $t;
	}
	function get_term_meta( $id, $key, $single = false ) { return $GLOBALS['tmeta'][ $id ][ $key ] ?? ''; }
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['pmeta'][ $id ][ $key ] ?? ''; }
}

$u        = 'https://www.ex.com';
$old_tax  = $GLOBALS['taxes'] ?? array();
$old_type = $GLOBALS['ptypes'] ?? array();

$GLOBALS['taxes']  = array( 'category' => (object) array( 'name' => 'category', 'labels' => (object) array( 'name' => 'Categories' ), 'rewrite' => array( 'slug' => 'category' ), 'query_var' => 'category_name' ) );
$GLOBALS['ptypes'] = array( 'product' => (object) array( 'name' => 'product', 'labels' => (object) array( 'name' => 'Products' ), 'rewrite' => array( 'slug' => 'product' ), 'query_var' => 'product' ) );
$GLOBALS['tmeta']  = array();
$GLOBALS['pmeta']  = array();

/** Settings, Rank Math options and an empty cache of the SEO rules. */
function wpnl_t91( array $settings, array $rm ) {
	wpnl_test_reset( $settings );
	$GLOBALS['opts']['rank-math-options-titles'] = $rm;
	$p = new ReflectionProperty( 'WPNL_SEO', 'cache' );
	PHP_VERSION_ID < 80100 && $p->setAccessible( true );
	$p->setValue( null, null );
	$p = new ReflectionProperty( 'WPNL_Guard', 'urls' );
	PHP_VERSION_ID < 80100 && $p->setAccessible( true );
	$p->setValue( null, null );
	$GLOBALS['transients']['wpnl_guard_urls'] = array(
		'https://www.ex.com/'               => 'Home page',
		'https://www.ex.com/product/a/'     => 'Product: A',
		'https://www.ex.com/category/news/' => 'Category: News',
		'https://www.ex.com/category/tips/' => 'Category: Tips',
	);
}
$cat = array( 'tax_category_custom_robots' => 'on', 'tax_category_robots' => array( 'noindex' ) );

// The SEO plugin decides: a note, no warning.
wpnl_t91( array( 'enabled' => 1, 'presets' => array( 'seo_noindex' ) ), $cat );
$g = WPNL_Guard::check();
check( 'guard seo: rule is active', '/category/*' === WPNL_Rules::instance()->matched_rule( "$u/category/news/" ) );
check( 'guard seo: no warning', array() === $g['risky'] && array() === WPNL_Guard::risky() );
check( 'guard seo: section named once', array( 'Rank Math' => array( 'Categories' => 'Categories' ) ) === $g['seo'] );
$m = WPNL_Guard::seo_message( $g['seo'] );
check( 'guard seo: note', false !== strpos( $m, 'In Rank Math' ) && false !== strpos( $m, 'too: Categories.' ) );
check( 'guard seo: no note without sections', '' === WPNL_Guard::seo_message( array() ) );

// Another rule still warns, with the place of the rule.
wpnl_t91( array( 'enabled' => 1, 'presets' => array( 'seo_noindex' ), 'custom_rules' => '/product/*' ), $cat );
$g = WPNL_Guard::check();
check( 'guard: other rule still warns', array( 'Product: A' ) === array_column( $g['risky'], 'label' ) && $g['seo'] );
check( 'guard: warning says where', false !== strpos( WPNL_Guard::message( $g['risky'] ), 'These rules are in: Custom rules' ) );

// The same rule without noindex in the SEO plugin is a mistake.
wpnl_t91( array( 'enabled' => 1, 'presets' => array(), 'custom_rules' => '/category/*' ), array() );
$g = WPNL_Guard::check();
check( 'guard: categories without noindex warn', 2 === count( $g['risky'] ) && array() === $g['seo'] );
// With the noindex the rule by hand says the same as the SEO plugin.
wpnl_t91( array( 'enabled' => 1, 'presets' => array(), 'custom_rules' => '/category/*' ), $cat );
check( 'guard: own rule for a noindex section', array() === WPNL_Guard::risky() );
// Unsaved settings.
wpnl_t91( array( 'enabled' => 1, 'presets' => array() ), $cat );
$g = WPNL_Guard::check( array_merge( WPNL_Settings::defaults(), array( 'presets' => array( 'seo_noindex' ), 'custom_rules' => '/product/*' ) ) );
check( 'guard: draft', 1 === count( $g['risky'] ) && $g['seo'] && 'Custom rules' === $g['risky'][0]['source'] );
$g = WPNL_Guard::check();
check( 'guard: draft not saved', array() === $g['risky'] && array() === $g['seo'] );

// One category set to index by itself: hiding it is a mistake.
wpnl_t91( array( 'enabled' => 1, 'presets' => array( 'seo_noindex' ) ), $cat );
$GLOBALS['tmeta'][12]['rank_math_robots'] = array( 'index' );
$g = WPNL_Guard::check();
check( 'guard: category set to index warns', array( 'Category: Tips' ) === array_column( $g['risky'], 'label' ) && $g['seo'] );
check( 'guard: preset named', false !== strpos( $g['risky'][0]['source'], 'Follow the noindex settings' ) );
$GLOBALS['tmeta'][12]['rank_math_robots'] = array( 'noindex' );
check( 'guard: category set to noindex does not', array() === WPNL_Guard::risky() );
$GLOBALS['tmeta'] = array();

// A product set to index by itself.
wpnl_t91( array( 'enabled' => 1, 'presets' => array( 'seo_noindex' ) ), array( 'pt_product_custom_robots' => 'on', 'pt_product_robots' => array( 'noindex' ) ) );
check( 'guard: noindex products', array() === WPNL_Guard::risky() );
$GLOBALS['pmeta'][1]['rank_math_robots'] = array( 'index' );
check( 'guard: product set to index warns', ! function_exists( 'url_to_postid' ) || array( 'Product: A' ) === array_column( WPNL_Guard::risky(), 'label' ) );
$GLOBALS['pmeta'] = array();

// The site check speaks the same way.
wpnl_t91( array( 'enabled' => 1, 'presets' => array( 'seo_noindex' ) ), $cat );
$GLOBALS['opts']['blog_public'] = 1;
$page = array( 'label' => 'Category: News', 'url' => "$u/category/news/", 'hidden' => false );
$f    = WPNL_Checkup::from_browser( array( 'code' => 200, 'sec' => 0.5, 'url' => $page['url'], 'robots' => 'noindex', 'hidden' => 2, 'links' => array() ) );
$r    = WPNL_Checkup::check( 'category', $page, $f );
check( 'checkup: noindex category is no problem', 'ok' === $r['state'] && false !== strpos( wp_json_encode( $r['rows'] ), 'Categories' ) );
wpnl_t91( array( 'enabled' => 1, 'presets' => array(), 'custom_rules' => '/category/*' ), array() );
$r = WPNL_Checkup::check( 'category', $page, $f );
check( 'checkup: hidden by mistake is one', 'bad' === $r['state'] );

$GLOBALS['taxes']  = $old_tax;
$GLOBALS['ptypes'] = $old_type;
unset( $GLOBALS['transients']['wpnl_guard_urls'] );
wpnl_t91( array(), array() );
unset( $GLOBALS['transients']['wpnl_guard_urls'] );
wpnl_test_reset();
