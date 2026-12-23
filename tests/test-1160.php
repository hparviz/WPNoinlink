<?php
// 1.16.0: where the URLs of a Search Console reason went, chart with two lines, reminder.

$site = 'https://www.ex.com';
wpnl_test_reset( array_merge( WPNL_Settings::defaults(), array( 'enabled' => 1, 'noindex_header' => 1, 'dry_run' => 0 ) ) );
delete_option( WPNL_Exports::OPTION );
$rep = static function ( array $paths, $date, $issue = 'Crawled - currently not indexed', $scope = 'All known pages' ) use ( $site ) {
	return array( 'issue' => $issue, 'scope' => $scope, 'chart' => array( '2026-10-01' => 9, $date => count( $paths ) ), 'urls' => array_map( static function ( $p ) use ( $site ) { return $site . $p; }, $paths ) );
};
$no  = 'Excluded by ‘noindex’ tag';
$k   = WPNL_Exports::record( $rep( array( '/shop/?orderby=price', '/shop/?orderby=date', '/shop/?min_price=1', '/product/a/' ), '2026-11-01' ) );
$get = static function () use ( $k ) {
	$all = WPNL_Exports::all();
	$n   = WPNL_Exports::noindex_of( $all[ $k ], $all );
	return $n ? array_values( WPNL_Exports::moved( $all[ $k ], $n ) ) : null;
};
check( 'moved: no noindex report yet', null === $get() );
WPNL_Exports::record( $rep( array( '/x/?orderby=1' ), '2026-11-01', $no, 'Other sitemap' ) );
check( 'moved: other sitemap filter does not count', null === $get() );
$kn = WPNL_Exports::record( $rep( array( '/x/?orderby=1' ), '2026-11-01', $no ) );
check( 'moved: first day, nothing moved', array( 4, 0, 4, 0, 3, true, false ) === $get() );
// Four weeks later: one moved, one gone, two still there, one of them without a rule; one is new.
WPNL_Exports::record( $rep( array( '/shop/?orderby=date', '/product/a/', '/shop/?orderby=new' ), '2026-11-29' ) );
WPNL_Exports::record( $rep( array( '/x/?orderby=1', '/shop/?orderby=price' ), '2026-11-29', $no ) );
check( 'moved: after four weeks', array( 5, 1, 3, 1, 2, true, false ) === $get() );
WPNL_Exports::record( $rep( array( '/shop/?orderby=price', '/shop/?orderby=date', '/product/a/' ), '2026-12-20', $no ) );
check( 'moved: in both lists the newer one wins, old list is told', array( 5, 3, 1, 1, 1, true, true ) === $get() );
WPNL_Exports::record( $rep( array( '/shop/?orderby=price' ), '2026-12-25' ) );
check( 'moved: back in the reason', array( 5, 2, 1, 2, 1, true, false ) === $get() );
// Remembered by 1.13 to 1.15: no list of all URLs yet.
$all = WPNL_Exports::all();
unset( $all[ $k ]['ever'] );
$all[ $k ]['gone'] = array( WPNL_Cleanup::key( "$site/shop/?orderby=date" ) => "$site/shop/?orderby=date" );
update_option( WPNL_Exports::OPTION, $all );
check( 'moved: export of an earlier version', array( 2, 1, 1, 0, 1, true, false ) === $get() );
WPNL_Exports::record( $rep( array( '/shop/?orderby=z' ), '2026-12-26' ) );
check( 'moved: nothing of it is forgotten', 3 === $get()[0] );
check( 'moved: noindex in other languages', WPNL_Exports::is_noindex( array( 'issue' => 'با برچسب «noindex» مستثنی شده' ) ) && ! WPNL_Exports::is_noindex( array( 'issue' => 'Crawled - currently not indexed' ) ) );

// Chart.
$svg = WPNL_Exports::svg( array( '2026-01-01' => 10, '2026-01-11' => 0 ), 'x', array( '2026-01-06' => 0, '2026-01-21' => 20 ) );
check( 'chart: two lines on one scale', 2 === substr_count( $svg, '<polyline' ) && false !== strpos( $svg, 'points="0,63 300,120"' ) && false !== strpos( $svg, 'points="150,120 600,6"' ) && false !== strpos( $svg, 'points="0,120 0,63 300,120 300,120"' ) );
check( 'chart: one line as before', 1 === substr_count( WPNL_Exports::svg( array( '2026-01-01' => 1, '2026-01-02' => 2 ), 'x' ), '<polyline' ) );

// Reminder.
$age = static function ( $days, $full = false ) use ( $k, $kn ) {
	$all = WPNL_Exports::all();
	$all[ $k ]['t']    = time() - $days * DAY_IN_SECONDS - 60;
	$all[ $k ]['full'] = $full;
	update_option( WPNL_Exports::OPTION, $all );
	return WPNL_Exports::reminder();
};
check( 'reminder: not before four weeks', '' === $age( 27 ) && '' === WPNL_Report::data()['exports'] );
check( 'reminder: after four weeks, with the reason', false !== strpos( $age( 28 ), '28 days' ) && false !== strpos( $age( 28 ), 'Crawled' ) );
check( 'reminder: weekly report', false !== strpos( WPNL_Report::body(), '#wpnl-exports' ) );
check( 'reminder: gives up', '' === $age( 84 ) );
WPNL_Cleanup::add( array( "$site/shop/?orderby=price" ) );
check( 'reminder: clean-up not done', '' === $age( 10, true ) );
WPNL_Cleanup::mark( array( "$site/shop/?orderby=price" => time() ) );
check( 'reminder: clean-up done and list was full', false !== strpos( $age( 10, true ), 'almost done' ) );
check( 'reminder: not right after the upload, not for a short list', '' === $age( 6, true ) && '' === $age( 10 ) );
WPNL_Cleanup::clear();
delete_option( WPNL_Exports::OPTION );
check( 'reminder: without exports', '' === WPNL_Exports::reminder() );
