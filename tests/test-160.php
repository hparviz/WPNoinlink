<?php
// 1.6.0: one-click rules from Site Health, CSV of the background scan, "scan finished" flag.

$u = 'https://www.ex.com';

// ---- Site Health: add the suggested rules in one click -----------------------------

wpnl_test_reset( array( 'enabled' => 1 ) );
$r = WPNL_Health::detector_test(
	array(
		array( 'name' => 'Woodmart', 'missing' => array( '?filter_*', '?stock_status' ) ),
		array( 'name' => 'YITH', 'missing' => array( '?filter_*' ) ),
		array( 'name' => 'Other', 'missing' => array() ),
	)
);
$a = $r['actions'];
check( 'health form: posts to the add-rules handler', false !== strpos( $a, 'name="action" value="wpnl_add_rules"' ) && false !== strpos( $a, 'admin-post.php' ) );
check( 'health form: nonce of that handler', false !== strpos( $a, 'value="nonce-wpnl_add_rules"' ) );
check( 'health form: each missing rule once', 1 === substr_count( $a, 'name="rules[]" value="?filter_*"' ) && 1 === substr_count( $a, 'name="rules[]" value="?stock_status"' ) );
check( 'health form: settings link kept', false !== strpos( $a, 'page=wpnoinlink' ) );
check( 'health form: none when nothing is missing', false === strpos( WPNL_Health::detector_test( array() )['actions'], '<form' ) );
check( 'health form: rules escaped', false !== strpos( WPNL_Health::add_rules_form( array( '"><b>' ) ), 'value="&quot;&gt;&lt;b&gt;"' ) );

// ---- Background scan: CSV and the "finished" flag ----------------------------------

$site = static function ( $url ) use ( $u ) {
	if ( "$u/wp-sitemap.xml" === $url ) {
		return array( 200, "<urlset><url><loc>$u/a/</loc></url><url><loc>$u/%D9%81/</loc></url></urlset>" );
	}
	return array( 200, '<a href="/shop/?orderby=price">p</a><a href="/other/">o</a>' );
};
wpnl_test_reset( array( 'bg_scan' => 1, 'presets' => array( 'wc_filters' ), 'custom_rules' => '' ) );
$GLOBALS['transients'] = array();
$GLOBALS['http']       = $site;
check( 'seen: nothing before a scan', false === WPNL_BgScan::unseen() );
WPNL_BgScan::start();
WPNL_BgScan::tick( 1, 20 );
check( 'seen: not while running', false === WPNL_BgScan::unseen() );
WPNL_BgScan::tick( 5, 20 );
check( 'seen: finished scan waits', 'done' === WPNL_BgScan::state()['status'] && true === WPNL_BgScan::unseen() );
WPNL_BgScan::mark_seen();
check( 'seen: looked at', false === WPNL_BgScan::unseen() );
WPNL_BgScan::start();
check( 'seen: a new scan starts unseen-free', false === WPNL_BgScan::unseen() );
$s = WPNL_BgScan::state();
unset( $s['seen'] );
$s['status'] = 'done';
update_option( WPNL_BgScan::OPTION, $s );
check( 'seen: scans from 1.5 do not nag', false === WPNL_BgScan::unseen() );

// CSV from a finished scan.
WPNL_BgScan::start();
WPNL_BgScan::tick( 5, 20 );
$rows = WPNL_BgScan::csv_rows();
check( 'csv: header', array( 'link', 'found_on', 'hidden_by', 'new' ) === $rows[0] );
$by = array();
foreach ( array_slice( $rows, 1 ) as $row ) {
	$by[ $row[0] ] = $row;
}
check( 'csv: every link once', 2 === count( $rows ) - 1 && isset( $by["$u/shop/?orderby=price"], $by["$u/other/"] ) );
check( 'csv: found on', "$u/a/" === $by["$u/other/"][1] );
check( 'csv: covered link names its rule', 0 === strpos( $by["$u/shop/?orderby=price"][2], 'Matches the rule:' ) );
check( 'csv: visible link has no rule', '' === $by["$u/other/"][2] );

// Persian page addresses are decoded; formula-like cells are neutralised.
$s          = WPNL_BgScan::state();
$s['links'] = array(
	"$u/x/"    => "$u/%D9%81/",
	'=HYPERLINK("x")' => '',
);
update_option( WPNL_BgScan::OPTION, $s );
$rows = WPNL_BgScan::csv_rows();
check( 'csv: persian decoded', "$u/ف/" === $rows[1][1] );
check( 'csv: formula neutralised', "'=HYPERLINK(\"x\")" === $rows[2][0] );
check( 'csv: 1.4 scans have no source', '' === $rows[2][1] );
