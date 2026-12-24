<?php
// 1.19.0: site check, and links sent as data instead of HTML.

$html = WPNL_Converter::links_html( array( array( '/a/?x="><b>', 2, '' ), array( '/b/', 'x', 'wpnl' ), 'no', array( array( 1 ) ), array( '/c/', 99999 ) ) );
check( 'links_html: repeated and escaped', 2 === substr_count( $html, '/a/?x=&quot;' ) && false === strpos( $html, '<b>' ) );
check( 'links_html: class, junk left out, limit', 1 === substr_count( $html, 'class="wpnl"' ) && 300 === substr_count( $html, '"/c/"' ) && 303 === substr_count( $html, '<a ' ) );

function wpnl_t_facts( array $links, array $more = array() ) {
	return WPNL_Checkup::from_browser( $more + array( 'code' => 200, 'sec' => 0.5, 'url' => '', 'headers' => array(), 'robots' => '', 'hidden' => 3, 'links' => $links ) );
}
function wpnl_t_has( $r, $state, $text ) {
	foreach ( $r['rows'] ?? array() as $row ) {
		if ( $state === $row[0] && false !== strpos( $row[1], $text ) ) {
			return true;
		}
	}
	return false;
}
$page = array( 'label' => 'A', 'url' => 'https://www.ex.com/product/a/', 'hidden' => false );
$sort = array( 'label' => 'S', 'url' => 'https://www.ex.com/shop/?orderby=price', 'hidden' => true );
$on   = array( 'enabled' => 1, 'dry_run' => 0, 'noindex_header' => 1 );
$good = array( array( '/product/b/', 1, '' ) );
$left = array( array( '/shop/?orderby=price', 2, '' ), array( '/product/b/', 1, '' ) );

wpnl_test_reset( $on );
$r = WPNL_Checkup::check( 'single1', $page, wpnl_t_facts( $good ) );
check( 'checkup: fine page', 'ok' === $r['state'] && wpnl_t_has( $r, 'ok', '3 links are hidden' ) );

$r = WPNL_Checkup::check( 'single1', $page, wpnl_t_facts( $left ) );
check( 'checkup: asks for a fresh copy', isset( $r['fresh'] ) && 0 === strpos( $r['fresh'], $page['url'] ) && false !== strpos( $r['fresh'], 'wpnl_check=' ) );
$hit = array( 'headers' => array( 'x-litespeed-cache' => 'hit', 'x-cache' => 'HIT', 'x-other' => 'hit' ) );
$r   = WPNL_Checkup::check( 'single1', $page, wpnl_t_facts( $left, $hit ), wpnl_t_facts( $good ) );
check( 'checkup: old copy named', 'bad' === $r['state'] && wpnl_t_has( $r, 'bad', '2 links that should' ) && wpnl_t_has( $r, 'warn', 'LiteSpeed. The cache of a host' ) );
$r = WPNL_Checkup::check( 'single1', $page, wpnl_t_facts( $left ), wpnl_t_facts( $left ) );
check( 'checkup: not the cache', wpnl_t_has( $r, 'warn', 'It is not the cache' ) );
$r = WPNL_Checkup::check( 'single1', $page, wpnl_t_facts( $left ), wpnl_t_facts( array(), array( 'code' => 500 ) ) );
check( 'checkup: fresh copy failed', wpnl_t_has( $r, 'warn', 'Purge all caches and check again' ) );

$r = WPNL_Checkup::check( 'single1', $page, wpnl_t_facts( $good, array( 'robots' => 'noindex, follow' ) ) );
check( 'checkup: noindex of somebody else', 'warn' === $r['state'] && wpnl_t_has( $r, 'warn', 'does not come from WPNoinlink' ) );
$r = WPNL_Checkup::check( 'single1', $page, wpnl_t_facts( $good, array( 'sec' => 12.3 ) ) );
check( 'checkup: slow', 'warn' === $r['state'] && wpnl_t_has( $r, 'warn', '12 seconds' ) );
$r = WPNL_Checkup::check( 'single1', $page, wpnl_t_facts( array(), array( 'code' => 403 ) ) );
check( 'checkup: error page', 'bad' === $r['state'] && 1 === count( $r['rows'] ) && wpnl_t_has( $r, 'bad', '403' ) );

$r = WPNL_Checkup::check( 'sort', $sort, wpnl_t_facts( $good, array( 'headers' => array( 'x-robots-tag' => 'noindex, follow' ) ) ) );
check( 'checkup: hidden page with noindex', 'ok' === $r['state'] );
$r = WPNL_Checkup::check( 'sort', $sort, wpnl_t_facts( $good ) );
check( 'checkup: hidden page without noindex asks again', isset( $r['fresh'] ) );
$r = WPNL_Checkup::check( 'sort', $sort, wpnl_t_facts( $good ), wpnl_t_facts( $good, array( 'robots' => 'noindex' ) ) );
check( 'checkup: noindex missing in an old copy', wpnl_t_has( $r, 'bad', 'Has no noindex' ) && wpnl_t_has( $r, 'warn', 'An old copy' ) );
$r = WPNL_Checkup::check( 'sort', $sort, wpnl_t_facts( $good, array( 'url' => 'https://www.ex.com/shop/' ) ) );
check( 'checkup: redirect', 'ok' === $r['state'] && wpnl_t_has( $r, 'info', 'Leads to' ) );

// The server opens the page when the browser could not.
$GLOBALS['http'] = static function ( $url ) {
	return array( 200, '<script>"<a href=\"/shop/?orderby=price\">"</script><a data-wpnl="eA==">x</a>' . ( strpos( $url, 'wpnl_check' ) ? '' : '<a href="/shop/?orderby=price">x</a>' ) );
};
$r = WPNL_Checkup::check( 'single1', $page );
check( 'checkup: by the server, past the cache', wpnl_t_has( $r, 'bad', '1 link that' ) && wpnl_t_has( $r, 'warn', 'An old copy' ) && 2 === count( $GLOBALS['requests'] ) );
$sum = WPNL_Checkup::summary();
check( 'checkup: summary without address', false !== strpos( $sum['single1'], '1 hidden, 1 missed (0 past the cache)' ) && false === strpos( implode( ' ', $sum ), 'ex.com' ) );
unset( $GLOBALS['http'] );
$r = WPNL_Checkup::check( 'single1', $page );
check( 'checkup: server failed', 'bad' === $r['state'] );

wpnl_test_reset( array( 'enabled' => 1, 'dry_run' => 1 ) );
$r = WPNL_Checkup::check( 'single1', $page, wpnl_t_facts( $left ) );
check( 'checkup: dry run only counts', 'ok' === $r['state'] && wpnl_t_has( $r, 'info', '2 links on this page match' ) );
wpnl_test_reset( array( 'enabled' => 1, 'custom_rules' => '/product/*' ) );
$r = WPNL_Checkup::check( 'single1', $page, wpnl_t_facts( array() ) );
check( 'checkup: own rule hides an important page', wpnl_t_has( $r, 'bad', 'Your rule /product/*' ) );
