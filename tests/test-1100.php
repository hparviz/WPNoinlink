<?php
// 1.10.0: rule suggestions from what verified Googlebot crawls.

$today = gmdate( 'Y-m-d' );
$old   = gmdate( 'Y-m-d', time() - 40 * DAY_IN_SECONDS );

$u = WPNL_Crawl_Log::track_uncovered( array(), 'https://www.ex.com/shop/?brandx=nike', $today );
$u = WPNL_Crawl_Log::track_uncovered( $u, 'https://www.ex.com/shop/?brandx=puma', $today );
check( 'uncovered parameter counted', isset( $u['?brandx'] ) && 2 === $u['?brandx']['d'][ $today ] && 'param' === $u['?brandx']['t'] );
check( 'latest example kept', false !== strpos( $u['?brandx']['s'], 'puma' ) );

$n = count( $u );
$u = WPNL_Crawl_Log::track_uncovered( $u, 'https://www.ex.com/shop/?orderby=price', $today );
check( 'covered url not counted', $n === count( $u ) && ! isset( $u['?orderby'] ) );
$u = WPNL_Crawl_Log::track_uncovered( $u, 'https://www.ex.com/blog/hello-world/', $today );
check( 'plain page not counted (no section rules)', $n === count( $u ) );

$u['?stale'] = array( 't' => 'param', 's' => 'https://www.ex.com/?stale=1', 'd' => array( $old => 9 ) );
$u = WPNL_Crawl_Log::track_uncovered( $u, 'https://www.ex.com/shop/?brandx=adidas', $today );
check( 'days older than 30 dropped', ! isset( $u['?stale'] ) && 3 === $u['?brandx']['d'][ $today ] );

// Suggestions: most requested first, WordPress query variables left out, covered rules gone.
$u['?colorx'] = array( 't' => 'param', 's' => 'https://www.ex.com/shop/?colorx=red', 'd' => array( $today => 7, $old => 50 ) );
$u['?page_id'] = array( 't' => 'param', 's' => 'https://www.ex.com/?page_id=2', 'd' => array( $today => 99 ) );
$GLOBALS['opts']['wpnl_crawl_log'] = array( 'days' => array(), 'recent' => array(), 'uncovered' => $u );
$s = WPNL_Crawl_Log::suggestions();
check( 'sorted by requests in 30 days', 2 === count( $s ) && '?colorx' === $s[0]['rule'] && 7 === $s[0]['count'] && '?brandx' === $s[1]['rule'] && 3 === $s[1]['count'] );
check( 'query variables not suggested', ! in_array( '?page_id', array_column( $s, 'rule' ), true ) );
check( 'last request day', $today === $s[0]['last'] );

wpnl_test_reset( array_merge( WPNL_Settings::defaults(), array( 'custom_rules' => '?colorx' ) ) );
$GLOBALS['opts']['wpnl_crawl_log'] = array( 'days' => array(), 'recent' => array(), 'uncovered' => $u );
$s = WPNL_Crawl_Log::suggestions();
check( 'rule added later disappears', array( '?brandx' ) === array_column( $s, 'rule' ) );
wpnl_test_reset();
