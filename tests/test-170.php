<?php
// 1.7.0: SEO sections behind the "SEO plugin noindex" preset, "no rules needed" items,
// monthly background scan with new links and e-mail.

$u = 'https://www.ex.com';

// ---- Rank Math sections ------------------------------------------------------------

if ( ! class_exists( 'RankMath' ) ) {
	eval( 'class RankMath {}' ); // Defined at run time so the tests before this file do not see it.
}
$GLOBALS['taxes']  = array(
	'product_tag' => (object) array( 'name' => 'product_tag', 'labels' => (object) array( 'name' => 'Product tags' ), 'rewrite' => array( 'slug' => 'product-tag' ), 'query_var' => 'product_tag' ),
	'product_cat' => (object) array( 'name' => 'product_cat', 'labels' => (object) array( 'name' => 'Product categories' ), 'rewrite' => array( 'slug' => 'product-category' ), 'query_var' => 'product_cat' ),
);
$GLOBALS['ptypes'] = array(
	'post' => (object) array( 'name' => 'post', 'labels' => (object) array( 'name' => 'Posts' ), 'rewrite' => false ),
);
$rm = array(
	'tax_product_tag_custom_robots' => 'on',
	'tax_product_tag_robots'        => array( 'noindex' ),
	'tax_product_cat_custom_robots' => 'off', // Custom robots off: the category stays indexed.
	'tax_product_cat_robots'        => array( 'noindex' ),
	'pt_post_custom_robots'         => 'on', // Posts have no URL prefix: cannot be followed.
	'pt_post_robots'                => array( 'noindex' ),
	'disable_author_archives'       => 'on',
);
wpnl_test_reset( array( 'enabled' => 1 ) );
$GLOBALS['opts']['rank-math-options-titles'] = $rm;
$sec = WPNL_SEO::sections( 'rankmath' );
check( 'seo: noindex tag and authors followed', array( 'Product tags', 'Author archives' ) === array_column( $sec, 'label' ) );
check( 'seo: tag rules', array( '/product-tag/*', '?product_tag' ) === $sec[0]['rules'] );
check( 'seo: other plugin filtered out', array() === WPNL_SEO::sections( 'yoast' ) );
check( 'seo: settings page', false !== strpos( WPNL_SEO::settings_url( 'rankmath' ), 'page=rank-math-options-titles' ) );

$item = array( 'key' => 'seo-by-rank-math', 'name' => 'Rank Math', 'rules' => array(), 'missing' => array() );
$st   = WPNL_Detector::seo_status( $item );
check( 'seo status: preset on by default', true === $st['on'] );
check( 'seo status: sections', array( 'Product tags', 'Author archives' ) === $st['sections'] );
check( 'seo status: none for other plugins', null === WPNL_Detector::seo_status( array( 'key' => 'elementor' ) + $item ) );
wpnl_test_reset( array( 'enabled' => 1, 'presets' => array( 'wc_filters' ) ) );
$GLOBALS['opts']['rank-math-options-titles'] = array();
$st = WPNL_Detector::seo_status( $item );
check( 'seo status: preset off', false === $st['on'] );
check( 'seo status: nothing noindex', array() === $st['sections'] );

// ---- Background scan: new links, monthly repeat, e-mail ----------------------------

$pages = array( "$u/a/" => '<a href="/x/?orderby=price">p</a><a href="/old/">o</a>' );
$site  = static function ( $url ) use ( $u, &$pages ) {
	if ( "$u/wp-sitemap.xml" === $url ) {
		$locs = '';
		foreach ( array_keys( $pages ) as $p ) {
			$locs .= "<url><loc>$p</loc></url>";
		}
		return array( 200, "<urlset>$locs</urlset>" );
	}
	return isset( $pages[ $url ] ) ? array( 200, $pages[ $url ] ) : array( 404, '' );
};
wpnl_test_reset( array( 'bg_scan' => 1, 'bg_monthly' => 1, 'presets' => array( 'wc_filters' ), 'custom_rules' => '', 'report_email' => 'shop@ex.com' ) );
$GLOBALS['transients'] = array();
$GLOBALS['mails']      = array();
$GLOBALS['http']       = $site;
WPNL_BgScan::start();
WPNL_BgScan::tick( 5, 20 );
check( 'new: none on the first scan', array() === WPNL_BgScan::new_links() && ! WPNL_BgScan::is_new( "$u/old/" ) );
check( 'monthly: next scan in 30 days', abs( WPNL_BgScan::next_auto() - ( time() + 30 * DAY_IN_SECONDS ) ) < 5 );
check( 'monthly: not restarted early', false === WPNL_BgScan::maybe_restart() );
check( 'mail: manual scan sends nothing', array() === $GLOBALS['mails'] );

// A month later the site has a new filter link and a new normal page.
$pages["$u/b/"] = '<a href="/x/?filter_color=red">f</a><a href="/new-page/">n</a><a href="/x/?orderby=date">s</a>';
$s              = WPNL_BgScan::state();
$s['finished'] -= 31 * DAY_IN_SECONDS;
update_option( WPNL_BgScan::OPTION, $s );
WPNL_BgScan::tick(); // The cron step starts the repeat ...
check( 'monthly: restarted by cron', 'running' === WPNL_BgScan::state()['status'] || 'done' === WPNL_BgScan::state()['status'] );
check( 'monthly: marked automatic', 1 === WPNL_BgScan::state()['auto'] );
for ( $i = 0; $i < 5 && 'done' !== WPNL_BgScan::state()['status']; $i++ ) {
	WPNL_BgScan::tick();
}
$new = WPNL_BgScan::new_links();
sort( $new );
check( 'new: links not seen last time', array( "$u/new-page/", "$u/x/?filter_color=red", "$u/x/?orderby=date" ) === $new );
check( 'new: old link is not new', ! WPNL_BgScan::is_new( "$u/old/" ) && WPNL_BgScan::is_new( "$u/new-page/" ) );
check( 'new: hidden links are not mailed', ! in_array( "$u/x/?orderby=date", WPNL_BgScan::new_visible(), true ) );
check( 'mail: one e-mail after the automatic scan', 1 === count( $GLOBALS['mails'] ) && 'shop@ex.com' === $GLOBALS['mails'][0]['to'] );
$body = $GLOBALS['mails'][0]['body'] ?? '';
check( 'mail: only new links the rules do not hide', false !== strpos( $body, '/new-page/' ) && false === strpos( $body, 'filter_color' ) && false === strpos( $body, 'orderby=date' ) );
check( 'mail: says where it was found', false !== strpos( $body, "$u/b/" ) );
check( 'csv: new column', 'yes' === array_values( array_filter( WPNL_BgScan::csv_rows(), static function ( $r ) use ( $u ) { return "$u/new-page/" === $r[0]; } ) )[0][3] );

// Repeat with nothing new: no e-mail.
$GLOBALS['mails'] = array();
$s                = WPNL_BgScan::state();
$s['finished']   -= 31 * DAY_IN_SECONDS;
update_option( WPNL_BgScan::OPTION, $s );
for ( $i = 0; $i < 6 && ( 0 === $i || 'done' !== WPNL_BgScan::state()['status'] ); $i++ ) {
	WPNL_BgScan::tick();
}
check( 'mail: nothing new, no e-mail', array() === $GLOBALS['mails'] && array() === WPNL_BgScan::new_links() );

// Repeat off: no restart.
wpnl_test_reset( array( 'bg_scan' => 1, 'bg_monthly' => 0 ) );
$s             = WPNL_BgScan::state();
$s['finished'] = time() - 90 * DAY_IN_SECONDS;
update_option( WPNL_BgScan::OPTION, $s );
check( 'monthly: off, no restart', false === WPNL_BgScan::maybe_restart() && 0 === WPNL_BgScan::next_auto() );
