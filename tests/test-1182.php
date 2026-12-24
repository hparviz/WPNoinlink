<?php
// 1.18.2: pages with a very long script (1.5 MB of JSON-LD) are converted too.

wpnl_test_reset( array_merge( WPNL_Settings::defaults(), array( 'custom_rules' => '?hide_me' ) ) );
$limit = ini_get( 'pcre.backtrack_limit' );
$jit   = ini_get( 'pcre.jit' );
ini_set( 'pcre.backtrack_limit', '1000000' );
ini_set( 'pcre.jit', '0' );

$link   = '<a href="/x/?hide_me=1">x</a>';
$json   = '<script type="application/ld+json">{"u":"' . home_url( '/?hide_me=2' ) . '","d":"' . str_repeat( 'text <b> ', 180000 ) . '"}</script>';
$page   = '<html><head>' . $json . '</head><body>' . $link . '<!-- ' . $link . ' --></body></html>';
$conv   = WPNL_Converter::instance();
$result = $conv->convert( $page );
check( 'large page: link hidden', false !== strpos( $result, 'data-wpnl=' ) && 1 === substr_count( $result, $link ) );
check( 'large page: script untouched', false !== strpos( $result, $json ) );
check( 'large page: back to normal links', false === strpos( WPNL_Converter::unconvert( $result ), 'data-wpnl=' ) );
$long = '<a href="/x/?hide_me=1">' . str_repeat( 'text <b>b</b> ', 120000 ) . '</a>';
check( 'large page: link with a very long content', false !== strpos( $conv->convert( $long ), 'data-wpnl=' ) );
$found = WPNL_Analyzer::leaks( $page, home_url( '/' ) );
check( 'large page: address in JSON-LD found', in_array( 'JSON-LD', $found, true ) );
ini_set( 'pcre.backtrack_limit', $limit );
ini_set( 'pcre.jit', $jit );

// Same parts as the pattern used before.
$old = '~(<script\b.*?</script\s*>|<style\b.*?</style\s*>|<textarea\b.*?</textarea\s*>|<template\b.*?</template\s*>|<!--.*?-->)~is';
$n   = 0;
$bad = 0;
$bit = array( '<script>', '</script >', '<SCRIPT src="a">', '</script>', '<style>', '</style>', '<textarea>', '</textarea>', '<template>', '</template>', '<!--', '-->', '--', '<scripts>', '<a href="/?hide_me">', '</a>', '<', "t\n" );
mt_srand( 1182 );
while ( $n < 3000 ) {
	$s = '';
	for ( $i = mt_rand( 1, 14 ); $i > 0; $i-- ) {
		$s .= $bit[ mt_rand( 0, count( $bit ) - 1 ) ];
	}
	$bad += preg_split( $old, $s, -1, PREG_SPLIT_DELIM_CAPTURE ) === WPNL_Converter::split_blocks( $s ) ? 0 : 1;
	++$n;
}
check( 'blocks: same as before on 3000 random pages', 0 === $bad );
