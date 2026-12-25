<?php
// Suggested robots.txt.

$fix = static function ( $txt, array $settings = array(), $actions = false ) {
	wpnl_test_reset( $settings + array( 'enabled' => 1, 'presets' => array(), 'custom_rules' => "?orderby\n/cart*\n?add-to-cart" ) );
	return WPNL_Robots_Fix::suggest( $txt, $actions );
};
$types = static function ( $r ) {
	return array_column( $r['changes'], 0 );
};
$map = "Sitemap: https://www.ex.com/sitemap_index.xml\n";
$wc  = "Disallow: /wp-content/uploads/wc-logs/\nDisallow: /*?add-to-cart=\nDisallow: /*?*add-to-cart=\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";
$ai  = "User-agent: GptBot\nAllow: /\nDisallow: /wp-admin/\n\n#CHATGPT search\nUser-agent: OAI-searchBot\nAllow: /\nDisallow: /wp-admin/\n\n";

// A real file: WooCommerce, the block of Yoast SEO and two robots by hand.
$real = "User-agent: *\n$wc\n# START YOAST BLOCK\n# ---------------------------\nUser-agent: *\nDisallow:\n\n$ai\n$map# ---------------------------\n# END YOAST BLOCK\n";
$r    = $fix( $real );
check( 'robots fix: real file', "User-agent: *\n$wc\n$map" === $r['text'] );
check( 'robots fix: reasons', array( 'merged', 'bot', 'bot' ) === $types( $r ) && 2 === count( $r['actions'] ) && ! $r['whole'] );
$r = $fix( $real, array(), true );
check( 'robots fix: without add to cart', "User-agent: *\nDisallow: /wp-content/uploads/wc-logs/\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\n$map" === $r['text'] );
check( 'robots fix: the result needs no change', array() === $fix( $r['text'] )['changes'] && $r['text'] === $fix( $r['text'] )['text'] );
$r = $fix( $real, array( 'custom_rules' => '?orderby' ) );
check( 'robots fix: add to cart only when the plugin hides it', array() === $r['actions'] );

// Lines that hide the noindex, also one behind another.
$r = $fix( "User-agent: *\nDisallow: /*?orderby=\nDisallow: /*orderby\nDisallow: /cart/\nDisallow: /cart\nDisallow: /private/ # mine\n\n$map" );
check( 'robots fix: blocking lines out', false === strpos( $r['text'], 'orderby' ) && ! preg_match( '~/cart$~m', $r['text'] ) && false !== strpos( $r['text'], 'Disallow: /private/ # mine' ) );
check( 'robots fix: no conflict left', array() === WPNL_Robots::conflicts( $r['text'] ) && in_array( 'noindex', $types( $r ), true ) );
$r = $fix( "User-agent: *\nDisallow: /cart\n\n$map" );
check( 'robots fix: empty block stays valid', "User-agent: *\nDisallow:\n\n$map" === $r['text'] );
$r = $fix( "User-agent: Googlebot\nDisallow: /cart\n\nUser-agent: *\nDisallow: /cart\n\n$map" );
check( 'robots fix: only the block Google obeys', "User-agent: Googlebot\nDisallow:\n\nUser-agent: *\nDisallow: /cart\n\n$map" === $r['text'] );

// Closed on purpose.
$r = $fix( "User-agent: *\nDisallow: /\n" );
check( 'robots fix: closed site', true === $r['whole'] && array() === $r['changes'] );

// Blocks of other robots that mean something.
foreach (
	array(
		'closed robot'       => "User-agent: AhrefsBot\nDisallow: /",
		'own delay'          => "User-agent: Bingbot\nCrawl-delay: 5\nDisallow: /wp-admin/",
		'robot of Google'    => "User-agent: AdsBot-Google\nAllow: /",
		'own folder allowed' => "User-agent: GPTBot\nAllow: /private/open/",
	) as $name => $block
) {
	$t = "User-agent: *\nDisallow: /wp-admin/\n\n$block\n\n$map";
	check( 'robots fix: kept, ' . $name, $t === $fix( $t )['text'] );
}
$t = "User-agent: *\nDisallow: /private/\n\nUser-agent: GPTBot\nAllow: /\n\n$map";
check( 'robots fix: a robot keeps what it may open', $t === $fix( $t )['text'] );
$t = "User-agent: *\nDisallow: /\n\nUser-agent: Googlebot\nAllow: /\n\nUser-agent: GPTBot\nAllow: /\n\n$map";
check( 'robots fix: only some robots allowed', $t === $fix( $t )['text'] );

// Comments, Windows line ends, no sitemap, no robots.txt.
$r = $fix( "\xEF\xBB\xBF# Shop\r\nUser-agent: *\r\n# Private\r\nDisallow: /private/\r\n# Cart\r\nDisallow: /cart\r\n" );
check( 'robots fix: comments', 0 === strpos( $r['text'], "# Shop\nUser-agent: *\n# Private\nDisallow: /private/\n\n" ) && false === strpos( $r['text'], '# Cart' ) );
check( 'robots fix: sitemap added', in_array( 'sitemap', $types( $r ), true ) && 1 === substr_count( $r['text'], 'Sitemap: https://www.ex.com/' ) );
check( 'robots fix: no robots.txt', null === $fix( '<!DOCTYPE html><title>404</title>' ) && null === $fix( '' ) );
wpnl_test_reset();
