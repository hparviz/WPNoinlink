<?php
// Hidden mistakes in robots.txt.

wpnl_test_reset( array( 'enabled' => 1, 'presets' => array(), 'custom_rules' => "?orderby\n/cart*" ) );
$bad = static function ( $txt ) {
	return WPNL_Robots_Fix::mistakes( $txt );
};
$own = static function ( $txt ) use ( $bad ) {
	return array_values( array_filter( $bad( $txt ), static function ( $m ) { return 'own' === $m[0]; } ) );
};
$star = "User-agent: *\nDisallow: /private/\nDisallow: /wp-admin/\n\n";

check( 'robots mistakes: none', array() === $bad( $star ) && array() === $bad( '' ) && array() === $bad( null ) && array() === $bad( str_repeat( '<p>404</p>', 60000 ) ) );

// 1. Size.
$pad = str_repeat( "Disallow: /old-page/\n", 24380 );
$big = "User-agent: *\n" . $pad . $pad . "Disallow: /late/\n";
$r   = $bad( $big );
check( 'robots mistakes: size with the line', 'size' === $r[0][0] && 1 === preg_match( '~line 24[,.]?38\d~', $r[0][2] ) );
check( 'robots mistakes: exactly at the limit', array() === $bad( str_pad( $star, 512000, "#\n" ) ) && 'size' === $bad( str_pad( $star, 512001, "#\n" ) )[0][0] );
check( 'robots: lines after the limit do not count', null === WPNL_Robots::blocked_by( WPNL_Robots::parse( $big ), '/late/' ) );

check( 'robots mistakes: no new text for a file that is too long', null === WPNL_Robots_Fix::suggest( $big ) );

// 2. Rules that belong to no robot.
$txt = "\xEF\xBB\xBF# Shop\r\nDisallow: /tmp/\r\nCrawl-delay: 5\r\nSitemap: https://www.ex.com/s.xml\r\nUser-agent: *\r\nDisallow: /private/\r\n\r\nUser-agent: AhrefsBot\r\nDisallow: /\r\n";
$r   = $bad( $txt );
check( 'robots mistakes: lost lines', 1 === count( $r ) && 'lost' === $r[0][0] && "2: Disallow: /tmp/\n3: Crawl-delay: 5" === $r[0][1] );
$fix = WPNL_Robots_Fix::suggest( $txt );
check( 'robots mistakes: lost lines join no robot in the new text', false === strpos( $fix['text'], '/tmp/' ) && array( 'lost', 'Disallow: /tmp/' ) === $fix['changes'][0] && '' !== WPNL_Robots_Fix::reason( 'lost' ) );
check( 'robots mistakes: the new text is right', array() === $bad( $fix['text'] ) && array() === WPNL_Robots_Fix::suggest( $fix['text'] )['changes'] );
check( 'robots mistakes: no robot at all', 'lost' === $bad( "Disallow: /a/\n" )[0][0] && null === WPNL_Robots_Fix::suggest( "Disallow: /a/\n" ) );
check( 'robots mistakes: many lost lines', 11 === count( explode( "\n", $bad( str_repeat( "Disallow: /a/\n", 30 ) )[0][1] ) ) );
check( 'robots: BOM does not hide the first block', '/cart' === WPNL_Robots::conflicts( "\xEF\xBB\xBFUser-agent: *\nDisallow: /cart\n" )[0]['disallow'] );

// 3. Robots with a block of their own.
$r = $own( $star . "User-agent: Googlebot\nDisallow: /tmp/\n\nUser-agent: GPTBot\nUser-agent: CCBot\nAllow: /\n" );
check( 'robots mistakes: own block', 1 === count( $r ) && "User-agent: Googlebot, GPTBot, CCBot\nDisallow: /private/" === $r[0][1] );
foreach (
	array(
		'closed robot'             => "User-agent: GPTBot\nDisallow: /",
		'line repeated'            => "User-agent: GPTBot\nDisallow: /private/",
		'wider line'               => "User-agent: GPTBot\nDisallow: /priv",
		'opened on purpose'        => "User-agent: GPTBot\nAllow: /private/",
		'second block of a robot'  => "User-agent: Googlebot\nDisallow: /tmp/\n\nUser-agent: googlebot/2.1\nDisallow: /private/",
		'ads robots of Google'     => "User-agent: AdsBot-Google\nAllow: /\n\nUser-agent: Mediapartners-Google\nDisallow:",
	) as $name => $block
) {
	check( 'robots mistakes: fine, ' . $name, array() === $own( $star . $block . "\n" ) );
}
check( 'robots mistakes: only some robots let in', array() === $own( "User-agent: *\nDisallow: /private/\nDisallow: /\n\nUser-agent: Googlebot\nAllow: /\n" ) );
check( 'robots mistakes: hidden URLs may be open', array() === $own( "User-agent: *\nDisallow: /cart/\nDisallow: /*?orderby=\nDisallow: /*?add-to-cart=\n\nUser-agent: Googlebot\nAllow: /\n" ) );
check( 'robots mistakes: number and empty name', array( "User-agent: 360\nDisallow: /private/" ) === array_column( $own( $star . "User-agent: 360\nAllow: /\n\nUser-agent:\nAllow: /\n" ), 1 ) );

// Site Health: only what is surely a mistake.
$h = WPNL_Health::robots_test( array(), $bad( $txt ) );
check( 'robots mistakes: Site Health', 'recommended' === $h['status'] && false !== strpos( $h['description'], '/tmp/' ) );
check( 'robots mistakes: Site Health leaves own blocks alone', 'good' === WPNL_Health::robots_test( array(), $bad( $star . "User-agent: GPTBot\nAllow: /\n" ) )['status'] );
wpnl_test_reset();
