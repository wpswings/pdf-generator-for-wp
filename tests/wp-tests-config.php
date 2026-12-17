<?php
/**
 * WordPress test-suite config. Every value can be overridden with an environment variable.
 *
 * WARNING: the test database is emptied on every run. Never point it at a real site database.
 *
 * @package Pdf_Generator_For_Wp
 */

$pgfw_env = function ( $name, $fallback ) {
	$value = getenv( $name );
	return false === $value ? $fallback : $value;
};

define( 'ABSPATH', rtrim( $pgfw_env( 'WP_CORE_DIR', dirname( __DIR__, 4 ) ), '/' ) . '/' );
define( 'DB_NAME', $pgfw_env( 'WP_TESTS_DB_NAME', 'pgfw_tests' ) );
define( 'DB_USER', $pgfw_env( 'WP_TESTS_DB_USER', 'root' ) );
define( 'DB_PASSWORD', $pgfw_env( 'WP_TESTS_DB_PASSWORD', 'root' ) );
define( 'DB_HOST', $pgfw_env( 'WP_TESTS_DB_HOST', 'localhost' ) );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'PGFW Tests' );
define( 'WP_PHP_BINARY', $pgfw_env( 'WP_PHP_BINARY', 'php' ) );
define( 'WPLANG', '' );
define( 'WP_DEBUG', true );
