<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

foreach ( glob( __DIR__ . '/test-*.php' ) as $file ) {
	echo basename( $file ) . "\n";
	require $file;
}

$r = $GLOBALS['ptv_tests'];
echo "\n{$r['passed']} passed, {$r['failed']} failed\n";
exit( $r['failed'] > 0 ? 1 : 0 );
