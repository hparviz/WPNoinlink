<?php
// 1.4.0: robots.txt check, risky-rule warning, cache purge trigger, sitemap parsing.

// robots.txt: Googlebot group wins over *, longest match wins, Allow wins ties.
$txt   = "User-agent: *\nDisallow: /wp-admin/\nDisallow: /*?orderby=\nAllow: /wp-admin/admin-ajax.php\n\nUser-agent: Googlebot\nDisallow: /cart/\nDisallow: /*?add-to-cart=\nAllow: /cart/public$\n# comment\nDisallow:\n";
$rules = WPNL_Robots::parse( $txt );
check( 'robots: googlebot group used', 3 === count( $rules ) );
check( 'robots: blocked by googlebot rule', '/cart/' === WPNL_Robots::blocked_by( $rules, '/cart/x' ) );
check( 'robots: wildcard', '/*?add-to-cart=' === WPNL_Robots::blocked_by( $rules, '/shop/?add-to-cart=5' ) );
check( 'robots: allow with $ wins', null === WPNL_Robots::blocked_by( $rules, '/cart/public' ) );
check( 'robots: * group ignored for googlebot', null === WPNL_Robots::blocked_by( $rules, '/shop/?orderby=price' ) );
$star = WPNL_Robots::parse( "User-agent: *\nDisallow: /*?orderby=\nAllow: /wp-admin/admin-ajax.php\nDisallow: /wp-admin/\n" );
check( 'robots: * group', '/*?orderby=' === WPNL_Robots::blocked_by( $star, '/shop/?orderby=price' ) );
check( 'robots: allow longer than disallow', null === WPNL_Robots::blocked_by( $star, '/wp-admin/admin-ajax.php' ) );
check( 'robots: samples', '/shop/?orderby=1' === WPNL_Robots::sample( '?orderby' ) && '/cart' === WPNL_Robots::sample( '/cart*' ) && null === WPNL_Robots::sample( 'regex:x' ) );

// robots.txt conflicts with the active rules (cached body).
wpnl_test_reset( array( 'presets' => array(), 'custom_rules' => "?orderby\n/cart*\n?filter_*" ) );
$GLOBALS['transients']['wpnl_robots_txt'] = array( 'body' => "User-agent: *\nDisallow: /cart\n" );
$c = WPNL_Robots::conflicts();
check( 'robots: conflict found', 1 === count( $c ) && '/cart*' === $c[0]['rule'] );
$GLOBALS['transients']['wpnl_robots_txt'] = array( 'body' => "User-agent: *\nDisallow: /*?*add-to-cart=\n" );
wpnl_test_reset( array( 'presets' => array(), 'custom_rules' => '?add-to-cart' ) );
check( 'robots: WooCommerce add-to-cart line ignored', array() === WPNL_Robots::conflicts() );
$GLOBALS['transients']['wpnl_robots_txt'] = array( 'body' => null );
check( 'robots: unreadable', null === WPNL_Robots::conflicts() );

// Risky rules: important URLs hidden by draft settings.
$GLOBALS['transients']['wpnl_guard_urls'] = array(
	'https://www.ex.com/'               => 'Home page',
	'https://www.ex.com/shop/'          => 'Shop',
	'https://www.ex.com/product/shoe/'  => 'Product: Shoe',
	'https://www.ex.com/category/news/' => 'Category: News',
);
wpnl_test_reset();
check( 'risky: defaults are safe', array() === WPNL_Guard::risky() );
$r = WPNL_Guard::risky( array_merge( WPNL_Settings::defaults(), array( 'custom_rules' => "/product/*\n/shop*" ) ) );
check( 'risky: draft rules flagged', 2 === count( $r ) && 'Shop' === $r[0]['label'] && '/product/*' === $r[1]['rule'] );
check( 'risky: draft not saved', array() === WPNL_Guard::risky() );
check( 'risky: message', false !== strpos( WPNL_Guard::message( $r ), "Product: Shoe (\u{2068}/product/*\u{2069})" ) );

// Cache purge: only when page HTML settings change and the switch is on.
$GLOBALS['actions']['litespeed_purge_all'] = 1;
$GLOBALS['fired'] = array();
$old = WPNL_Settings::defaults();
WPNL_Cache::on_save( $old, array_merge( $old, array( 'crawl_log' => 0 ) ) );
check( 'purge: not for unrelated settings', array() === $GLOBALS['fired'] );
WPNL_Cache::on_save( $old, array_merge( $old, array( 'custom_rules' => '?x' ) ) );
check( 'purge: on rule change', in_array( 'litespeed_purge_all', $GLOBALS['fired'], true ) && array( 'LiteSpeed Cache' ) === get_transient( 'wpnl_purged_1' ) );
$GLOBALS['fired'] = array();
WPNL_Cache::on_save( $old, array_merge( $old, array( 'custom_rules' => '?x', 'auto_purge' => 0 ) ) );
check( 'purge: switched off', array() === $GLOBALS['fired'] );
unset( $GLOBALS['actions']['litespeed_purge_all'] );

// Sitemaps: index and url set, CDATA and entities.
list( $maps, $pages ) = WPNL_BgScan::parse_sitemap( '<?xml version="1.0"?><sitemapindex><sitemap><loc>https://www.ex.com/wp-sitemap-posts-post-1.xml</loc></sitemap></sitemapindex>' );
check( 'sitemap: index', array( 'https://www.ex.com/wp-sitemap-posts-post-1.xml' ) === $maps && array() === $pages );
list( $maps, $pages ) = WPNL_BgScan::parse_sitemap( '<urlset><url><loc> https://www.ex.com/a/?x=1&amp;y=2 </loc></url><url><loc><![CDATA[https://www.ex.com/b/]]></loc></url></urlset>' );
check( 'sitemap: urls', array( 'https://www.ex.com/a/?x=1&y=2', 'https://www.ex.com/b/' ) === $pages && array() === $maps );

// New switches are plain 0/1 settings with safe defaults.
$d = WPNL_Settings::defaults();
check( 'defaults: background tools off', 0 === $d['weekly_email'] && 0 === $d['bg_scan'] && 1 === $d['auto_purge'] && 1 === $d['risk_warning'] && 1 === $d['robots_check'] );
