<?php
/**
 * PHPUnit bootstrap (WordPress test suite via wp-phpunit/wp-phpunit).
 *
 * Setup: see tests/README.md.
 *
 * @package Pdf_Generator_For_Wp
 */

$pgfw_tests_vendor = __DIR__ . '/vendor';
if ( ! file_exists( $pgfw_tests_vendor . '/autoload.php' ) ) {
	fwrite( STDERR, "Run `composer install` in tests/ first.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}
require_once $pgfw_tests_vendor . '/autoload.php';
require_once $pgfw_tests_vendor . '/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';

if ( ! getenv( 'WP_PHPUNIT__TESTS_CONFIG' ) ) {
	putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );
}

$pgfw_tests_dir = getenv( 'WP_TESTS_DIR' ) ? getenv( 'WP_TESTS_DIR' ) : $pgfw_tests_vendor . '/wp-phpunit/wp-phpunit';

require_once $pgfw_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () {
		require dirname( __DIR__ ) . '/pdf-generator-for-wp.php';
	}
);

require $pgfw_tests_dir . '/includes/bootstrap.php';
