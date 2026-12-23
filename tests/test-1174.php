<?php
// 1.17.4: right to left only when the texts are translated.

wpnl_test_reset( WPNL_Settings::defaults() );
$dir = static function ( $ui, $rtl, $loaded ) {
	update_option( WPNL_OPTION, array( 'ui_language' => $ui ) );
	$GLOBALS['is_rtl']    = $rtl;
	$GLOBALS['td_loaded'] = $loaded;
	return wpnl_ui_dir();
};
check( 'direction: Persian chosen and translated', 'rtl' === $dir( 'fa_IR', false, true ) );
check( 'direction: Persian chosen, no translation installed', 'ltr' === $dir( 'fa_IR', false, false ) );
check( 'direction: Persian site, translated', 'rtl' === $dir( '', true, true ) );
check( 'direction: Persian site, no translation installed', 'ltr' === $dir( '', true, false ) );
check( 'direction: English site with loaded texts', 'ltr' === $dir( '', false, true ) );
check( 'direction: English chosen on a Persian site', 'ltr' === $dir( 'en_US', true, true ) );
unset( $GLOBALS['is_rtl'], $GLOBALS['td_loaded'] );
wpnl_test_reset( WPNL_Settings::defaults() );
