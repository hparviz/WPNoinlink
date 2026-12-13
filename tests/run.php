<?php
/**
 * Runs every tests/test-*.php file. Exit code 1 when an assertion fails.
 */

require __DIR__ . '/bootstrap.php';

foreach ( glob( __DIR__ . '/test-*.php' ) as $file ) {
	wpnl_test_reset();
	$before = $GLOBALS['fail'];
	require $file;
	echo ( $GLOBALS['fail'] === $before ? 'ok   ' : 'FAIL ' ) . basename( $file ) . "\n";
}

echo "\n" . $GLOBALS['count'] . ' assertions, ' . $GLOBALS['fail'] . " failed\n";
exit( $GLOBALS['fail'] ? 1 : 0 );
