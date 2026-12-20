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

// WooCommerce (for order document tests). Override with PGFW_TESTS_WC_FILE; skipped when missing.
$pgfw_tests_wc_file = getenv( 'PGFW_TESTS_WC_FILE' ) ? getenv( 'PGFW_TESTS_WC_FILE' ) : dirname( __DIR__, 2 ) . '/woocommerce/woocommerce.php';

// Form plugins for adapter tests: PGFW_TESTS_FORM_PLUGINS = colon separated plugin main files. Tests skip when missing.
$pgfw_tests_form_plugins = array_filter( explode( ':', (string) getenv( 'PGFW_TESTS_FORM_PLUGINS' ) ) );

tests_add_filter(
	'muplugins_loaded',
	function () use ( $pgfw_tests_wc_file, $pgfw_tests_form_plugins ) {
		if ( file_exists( $pgfw_tests_wc_file ) ) {
			define( 'WC_TAX_ROUNDING_MODE', 'auto' );
			define( 'WC_USE_TRANSACTIONS', false );
			require $pgfw_tests_wc_file;
		}
		foreach ( $pgfw_tests_form_plugins as $pgfw_tests_form_plugin ) {
			if ( file_exists( $pgfw_tests_form_plugin ) ) {
				// Plugins outside wp-content/plugins: make plugin_basename() resolve them like installed ones.
				$GLOBALS['wp_plugin_paths'][ WP_PLUGIN_DIR . '/' . basename( dirname( $pgfw_tests_form_plugin ) ) ] = dirname( $pgfw_tests_form_plugin );
				require $pgfw_tests_form_plugin;
			}
		}
		require dirname( __DIR__ ) . '/pdf-generator-for-wp.php';
	}
);

tests_add_filter(
	'setup_theme',
	function () {
		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::install();
			$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			wp_roles();
		}
	}
);

require $pgfw_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/class-pgfw-woo-testcase.php';
require_once __DIR__ . '/class-pgfw-ai-mock.php';
require_once __DIR__ . '/fixtures/class-pgfw-test-form-adapter.php';
