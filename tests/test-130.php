<?php
// 1.3.0: dry run, unconvert / live preview, stats, detector.

$html = '<a href="/shop/?orderby=price">sort</a> <a href="/product/a/">p</a> <a href="/cart/">cart</a>';

// Dry run: links stay, but are counted.
wpnl_test_reset( array( 'dry_run' => 1 ) );
$c   = new WPNL_Converter();
$out = $c->convert( $html );
check( 'dry run keeps links', $out === $html );
check( 'dry run counts', 2 === $c->count && isset( $c->rule_hits['?orderby'] ) );
check( 'dry run records hrefs', array( '/shop/?orderby=price', '/cart/' ) === $c->hrefs );
$c           = new WPNL_Converter();
$c->annotate = true;
$out         = $c->convert( $html );
check( 'dry run annotates for admins', 2 === substr_count( $out, 'data-wpnl-dry=' ) && 3 === substr_count( $out, 'href=' ) );

// Dry-run stats.
WPNL_Stats::reset_dry();
WPNL_Stats::record_dry( 5, array( '?orderby' => 3, '/cart*' => 2 ) );
WPNL_Stats::record_dry( 1, array( '?orderby' => 1 ) );
WPNL_Stats::record_dry( 0, array() );
$d = WPNL_Stats::dry();
check( 'dry stats pages/links', 3 === $d['pages'] && 6 === $d['links'] && 4 === $d['rules']['?orderby'] );

// Unconvert: base64, raw, span and button output.
wpnl_test_reset();
$conv = ( new WPNL_Converter() )->convert( $html );
check( 'unconvert restores a', WPNL_Converter::unconvert( $conv ) === $html );
foreach ( array( 'span', 'button' ) as $tag ) {
	wpnl_test_reset( array( 'output_tag' => $tag, 'encode' => 0 ) );
	$back = WPNL_Converter::unconvert( ( new WPNL_Converter() )->convert( $html ) );
	check( "unconvert restores $tag", $back === $html );
}

// Live preview: the same page counted with saved and draft settings.
wpnl_test_reset();
$c = new WPNL_Converter();
$c->convert( $html );
$saved = $c->count;
WPNL_Settings::override( array( 'custom_rules' => '/product/*' ) );
WPNL_Rules::reset();
$c = new WPNL_Converter();
$c->dry = false;
$c->convert( $html );
check( 'preview draft rules apply', 2 === $saved && 3 === $c->count && in_array( '/product/a/', $c->hrefs, true ) );
WPNL_Settings::flush();
WPNL_Rules::reset();
check( 'override is not saved', ! WPNL_Rules::instance()->matches( '/product/a/' ) );

// Events.
wpnl_test_reset();
WPNL_Stats::event( 'settings' );
WPNL_Stats::event( 'settings' );
WPNL_Stats::event( 'dry_on' );
check( 'one settings event per day', array( 'settings', 'dry_on' ) === array_column( WPNL_Stats::events(), 'e' ) );
WPNL_Stats::activated();
check( 'activation sets welcome + installed', get_option( 'wpnl_welcome' ) && WPNL_Stats::installed() > 0 );

// Before / after.
check( 'compare needs data', null === WPNL_Stats::compare( array( '2026-01-01' => array( 'all' => 5, 'matched' => 2 ) ) ) );
$days = array();
for ( $i = 1; $i <= 20; $i++ ) {
	$days[ sprintf( '2026-01-%02d', $i ) ] = array( 'all' => 100, 'matched' => $i <= 7 ? 40 : ( $i >= 14 ? 10 : 25 ) );
}
$cmp = WPNL_Stats::compare( $days );
check( 'compare span', 7 === $cmp['span'] );
check( 'compare first/last', 40.0 === (float) $cmp['first']['matched'] && 10.0 === (float) $cmp['last']['matched'] && 40.0 === (float) $cmp['first']['share'] );
check( 'compare change', -75.0 === (float) $cmp['change'] && 210.0 === (float) $cmp['saved'] );

// Detector.
wpnl_test_reset();
$GLOBALS['theme']                  = 'woodmart';
$GLOBALS['opts']['active_plugins'] = array( 'jet-smart-filters/jet-smart-filters.php', 'elementor/elementor.php', 'hello/hello.php' );
$found                             = WPNL_Detector::detect();
$keys                              = array_column( $found, 'key' );
check( 'detects theme + plugins', array( 'theme:woodmart', 'jet-smart-filters', 'elementor' ) === $keys );
check( 'elementor has a tip', '' !== $found[2]['tip'] );
check( 'missing rules', in_array( '*/jsf/*', WPNL_Detector::missing_rules( $found ), true ) );
wpnl_test_reset( array( 'custom_rules' => '*/jsf/*' ) );
check( 'added rules are not missing', ! in_array( '*/jsf/*', WPNL_Detector::missing_rules(), true ) );
$GLOBALS['theme'] = 'twentytwentyfive';
