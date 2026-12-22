<?php
// 1.13.0: Search Console exports compared over time, state of the clean-up everywhere.

$tmp  = ( is_writable( sys_get_temp_dir() ) ? sys_get_temp_dir() : __DIR__ ) . '/wpnl-test-' . getmypid() . '.tmp';
$site = 'https://www.ex.com';
$use  = static function ( array $s = array() ) {
	wpnl_test_reset( array_merge( WPNL_Settings::defaults(), array( 'enabled' => 1, 'noindex_header' => 1, 'dry_run' => 0 ), $s ) );
};
$use();

// The description on the Plugins screen is HTML: a tag in it became a link to the screen itself.
preg_match( '~Description:\s*(.+)~', file_get_contents( WPNL_FILE ), $m );
check( 'plugin description has no HTML', false === strpos( $m[1], '<' ) );

// Reading a report.
if ( class_exists( 'ZipArchive' ) ) {
	$make = static function ( array $files ) use ( $tmp ) {
		@unlink( $tmp );
		$z = new ZipArchive();
		$z->open( $tmp, ZipArchive::CREATE );
		foreach ( $files as $n => $b ) {
			$z->addFromString( $n, $b );
		}
		$z->close();
	};
	$strings = array( 'Date', 'Affected pages', '2026-12-01', 'URL', 'Last crawled', "$site/shop/?filter_color=red,blue&amp;orderby=price", 'Property', 'Value', 'Sitemap', 'All known pages', 'Issue', 'Crawled - currently not indexed' );
	$sheet   = static function ( array $rows ) {
		$x = '<worksheet><sheetData>';
		foreach ( $rows as $r ) {
			$x .= '<row r="1">';
			foreach ( $r as $c ) {
				$x .= is_string( $c ) ? '<c r="A1" t="s" s="0"><v>' . $c . '</v></c>' : '<c r="B1" t="n" s="0"><v>' . sprintf( '%.1F', $c ) . '</v></c>';
			}
			$x .= '</row>';
		}
		return $x . '</sheetData></worksheet>';
	};
	$xlsx = array(
		'xl/sharedStrings.xml'     => '<sst><si><t>' . implode( '</t></si><si><t>', $strings ) . '</t></si></sst>',
		'xl/worksheets/sheet1.xml' => $sheet( array( array( '0', '1' ), array( '2', 1081 ), array( 46358, 657 ) ) ),
		'xl/worksheets/sheet2.xml' => $sheet( array( array( '3', '4' ), array( '5', 46344 ) ) ),
		'xl/worksheets/sheet3.xml' => $sheet( array( array( '6', '7' ), array( '8', '9' ), array( '10', '11' ) ) ),
	);
	$want = array( 'issue' => 'Crawled - currently not indexed', 'scope' => 'All known pages', 'chart' => array( '2026-12-01' => 1081, '2026-12-02' => 657 ), 'urls' => array( "$site/shop/?filter_color=red,blue&orderby=price" ) );
	$make( $xlsx );
	check( 'report: xlsx', $want === WPNL_Import::report( $tmp ) );
	$csv = array( 'Chart.csv' => "Date,Affected pages\n2026-12-01,1081\n2026-12-02,657\n", 'Table.csv' => "URL,Last crawled\n\"$site/shop/?filter_color=red,blue&orderby=price\",2026-11-18\n", 'Metadata.csv' => "Property,Value\nSitemap,All known pages\nIssue,Crawled - currently not indexed\n" );
	$make( $csv );
	check( 'report: zip of csv files', $want === WPNL_Import::report( $tmp ) );
	$make( array( 'Chart.csv' => "Date,Clicks,Impressions\n2026-12-01,3,9\n" ) + $csv );
	check( 'report: performance report is not one', null === WPNL_Import::report( $tmp ) );
	$make( array_diff_key( $csv, array( 'Metadata.csv' => 1 ) ) );
	check( 'report: without the reason', null === WPNL_Import::report( $tmp ) );
}
file_put_contents( $tmp, "URL,Last crawled\n$site/shop/?orderby=price,2026-11-18\n" );
check( 'report: single csv is not remembered', null === WPNL_Import::report( $tmp ) && '' === WPNL_Exports::record( null ) );
@unlink( $tmp );

// Comparing.
$rep = static function ( array $paths, array $chart, $issue = 'Crawled' ) use ( $site ) {
	return array( 'issue' => $issue, 'scope' => 'All known pages', 'chart' => $chart, 'urls' => array_map( static function ( $p ) use ( $site ) { return 0 === strpos( $p, 'http' ) ? $p : $site . $p; }, $paths ) );
};
check( 'exports: other site', '' === WPNL_Exports::record( $rep( array( 'https://other.com/?a=1' ), array( '2026-11-01' => 5 ) ) ) && array() === WPNL_Exports::all() );
$k = WPNL_Exports::record( $rep( array( '/shop/?orderby=price', '/shop/?orderby=date', '/product/a/' ), array( '2026-11-01' => 200, '2026-11-02' => 150 ) ) );
$e = WPNL_Exports::all()[ $k ];
check( 'exports: first one has no comparison', ! isset( $e['prev'] ) && '2026-11-02' === $e['date'] && 3 === count( $e['urls'] ) );
WPNL_Exports::record( $rep( array( 'http://ex.com/shop/?orderby=price', '/shop/?min_price=1', '/product/b/' ), array( '2026-11-02' => 140, '2026-11-20' => 50 ) ) );
$e = WPNL_Exports::all()[ $k ];
check( 'exports: left and new', array( "$site/shop/?orderby=date", "$site/product/a/" ) === array_values( $e['gone'] ) && array( "$site/shop/?min_price=1", "$site/product/b/" ) === array_values( $e['new'] ) && '2026-11-02' === $e['prev'] && $e['gone_ok'] && $e['new_ok'] );
check( 'exports: charts are joined, the newer one wins', array( '2026-11-01' => 200, '2026-11-02' => 140, '2026-11-20' => 50 ) === $e['chart'] );
$t = WPNL_Exports::trend( $e );
check( 'exports: trend', 200 === $t['first'] && 50 === $t['last'] && -75.0 === (float) $t['change'] );
$b = WPNL_Exports::by_rule( $e['new'] );
check( 'exports: new ones by rule', 1 === array_sum( $b['rules'] ) && array( "$site/product/b/" ) === $b['open'] );
WPNL_Exports::record( $rep( array( '/shop/?orderby=price', '/shop/?min_price=1', '/product/b/' ), array( '2026-11-20' => 50 ) ) );
check( 'exports: the same export again keeps the comparison', $e['gone'] === WPNL_Exports::all()[ $k ]['gone'] );
WPNL_Exports::record( $rep( array( '/x/?a=1' ), array( '2026-10-01' => 300, '2026-11-01' => 1 ) ) );
$o = WPNL_Exports::all()[ $k ];
check( 'exports: an older export only extends the chart', $e['urls'] === $o['urls'] && 300 === reset( $o['chart'] ) && 200 === $o['chart']['2026-11-01'] );
$many = array();
for ( $i = 0; $i < 1000; $i++ ) {
	$many[] = "/shop/?orderby=$i";
}
WPNL_Exports::record( $rep( $many, array( '2026-12-01' => 4000 ) ) );
$o = WPNL_Exports::all()[ $k ];
check( 'exports: full list makes "left" inexact', ! $o['gone_ok'] && $o['new_ok'] && 1000 === count( $o['urls'] ) );
check( 'exports: svg', 1 === substr_count( WPNL_Exports::svg( $o['chart'], 'a "b"' ), '<polyline' ) && '' === WPNL_Exports::svg( array( '2026-01-01' => 1 ), '' ) && false !== strpos( WPNL_Exports::svg( array( '2026-01-01' => 0, '2026-01-02' => 0 ), '' ), 'polyline' ) );
for ( $i = 0; $i < 9; $i++ ) {
	WPNL_Exports::record( $rep( array( '/a/?b=1' ), array( '2026-11-01' => 1 ), "Reason $i" ) );
}
check( 'exports: number of reasons is limited, the oldest goes', 8 === count( WPNL_Exports::all() ) && ! isset( WPNL_Exports::all()[ $k ] ) && 'Reason 8' === current( WPNL_Exports::all() )['issue'] );
foreach ( array_keys( WPNL_Exports::all() ) as $key ) {
	WPNL_Exports::forget( $key );
}
check( 'exports: deleted', false === get_option( 'wpnl_exports' ) );

// State of the clean-up.
$use();
check( 'state: none', null === WPNL_Cleanup::status() && null === WPNL_Report::data()['cleanup'] && ! isset( WPNL_Health::tests( array() )['direct']['wpnl_cleanup'] ) );
WPNL_Cleanup::add( array( "$site/product/a/" ) );
check( 'state: empty', 'empty' === WPNL_Cleanup::status()['state'] );
WPNL_Cleanup::add( array( "$site/shop/?orderby=price", "$site/shop/?orderby=date" ) );
check( 'state: running, nothing to do', array( 'state' => 'running', 'seen' => 0, 'total' => 2 ) === WPNL_Cleanup::status() && '' === WPNL_Cleanup::message( 'running' ) );
check( 'state: health is good', 'good' === WPNL_Health::cleanup_test()['status'] && isset( WPNL_Health::tests( array() )['direct']['wpnl_cleanup'] ) );
check( 'state: weekly report', false !== strpos( WPNL_Report::body(), '0 of 2' ) && false === strpos( WPNL_Report::body(), '#wpnl-cleanup' ) );
check( 'state: dashboard', '0 of 2' === ( WPNL_Dashboard::rows( WPNL_Report::data(), null )['Clean-up: old URLs Googlebot visited again'] ?? '' ) );
$c = WPNL_Cleanup::get();
$at = static function ( array $change ) use ( $c ) {
	update_option( WPNL_Cleanup::OPTION, array_merge( $c, $change ) );
	return WPNL_Cleanup::status()['state'];
};
check( 'state: not read for two weeks', 'unread' === $at( array( 't' => time() - 15 * DAY_IN_SECONDS ) ) );
check( 'state: health and report ask for a look', 'recommended' === WPNL_Health::cleanup_test()['status'] && false !== strpos( WPNL_Report::body(), '#wpnl-cleanup' ) );
check( 'state: read', 'running' === $at( array( 't' => time() - 15 * DAY_IN_SECONDS, 'read' => time() ) ) );
check( 'state: ended', 'ended' === $at( array( 'until' => time() - 1 ) ) );
$at( array() );
WPNL_Cleanup::mark( array( "$site/shop/?orderby=price" => time(), "$site/shop/?orderby=date" => time() ) );
check( 'state: finished', array( 'state' => 'finished', 'seen' => 2, 'total' => 2 ) === WPNL_Cleanup::status() );
$opt = $GLOBALS['opts'][ WPNL_Cleanup::OPTION ];
$use( array( 'dry_run' => 1 ) );
$GLOBALS['opts'][ WPNL_Cleanup::OPTION ] = $opt;
check( 'state: paused', 'dry_run' === WPNL_Cleanup::status()['state'] && '' !== WPNL_Cleanup::message( 'dry_run' ) );
