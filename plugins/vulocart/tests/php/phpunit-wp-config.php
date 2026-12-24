<?php
/**
 * WordPress test-suite configuration, read by wp-phpunit (`WP_PHPUNIT__TESTS_CONFIG` in phpunit.xml.dist).
 *
 * The test installer DROPS EVERY TABLE in the database it is given. The defaults are wp-env's own test database
 * (`tests-wordpress` on `tests-mysql`, what `pnpm test:php` runs against). To run elsewhere, set
 * VULOCART_TESTS_DB_NAME / _HOST / _USER / _PASSWORD and VULOCART_TESTS_ABSPATH. A database named `wordpress` is
 * refused, because that is wp-env's development site.
 *
 * @package VuloCart
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- the test suite reads $table_prefix from here.

$vulocart_tests_env = static function ( string $name, string $fallback ): string {
	$value = getenv( $name );

	return false === $value || '' === $value ? $fallback : (string) $value;
};

define( 'DB_NAME', $vulocart_tests_env( 'VULOCART_TESTS_DB_NAME', 'tests-wordpress' ) );
define( 'DB_USER', $vulocart_tests_env( 'VULOCART_TESTS_DB_USER', $vulocart_tests_env( 'WORDPRESS_DB_USER', 'root' ) ) );
define( 'DB_PASSWORD', $vulocart_tests_env( 'VULOCART_TESTS_DB_PASSWORD', $vulocart_tests_env( 'WORDPRESS_DB_PASSWORD', 'password' ) ) );
define( 'DB_HOST', $vulocart_tests_env( 'VULOCART_TESTS_DB_HOST', $vulocart_tests_env( 'WORDPRESS_DB_HOST', 'tests-mysql' ) ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

if ( 'wordpress' === strtolower( DB_NAME ) ) { // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- the database name, not the brand.
	fwrite( STDERR, "Refusing to run the tests against the database `wordpress`: the test installer empties it. Set VULOCART_TESTS_DB_NAME.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}

define( 'ABSPATH', rtrim( $vulocart_tests_env( 'VULOCART_TESTS_ABSPATH', '/var/www/html' ), '/' ) . '/' );

define( 'WP_DEFAULT_THEME', 'default' );
define( 'WP_DEBUG', true );
define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'VuloCart Tests' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WPLANG', '' );

$table_prefix = 'wptests_';
