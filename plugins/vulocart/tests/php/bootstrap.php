<?php
/**
 * PHPUnit bootstrap: installs WordPress in the test database and loads VuloCart with the modules the tests cover.
 *
 * Runs inside a wp-env container (`pnpm test:php:env`), where WordPress lives at /var/www/html. See
 * phpunit-wp-config.php for the database it uses.
 *
 * @package VuloCart
 */

$vulocart_root = dirname( __DIR__, 2 );

require_once $vulocart_root . '/vendor/autoload.php';

if ( ! defined( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH' ) ) {
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $vulocart_root . '/vendor/yoast/phpunit-polyfills' );
}

$vulocart_tests_dir = getenv( 'WP_PHPUNIT__DIR' );

if ( ! $vulocart_tests_dir || ! file_exists( $vulocart_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "wp-phpunit is missing. Run `composer install` in the plugin folder.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 1 );
}

require_once $vulocart_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $vulocart_root ) {
		// The modules a new store gets, plus Downloads; not AI or MCP, which talk to other services.
		update_option(
			'vulocart_all_active_module_list',
			array( 'cart', 'order', 'customer', 'address', 'shipping', 'taxes', 'payment', 'review', 'confirmation', 'coupons', 'product-variants', 'product-reviews', 'downloads' )
		);
		update_option( 'vulocart_modules_seeded', true );

		require $vulocart_root . '/vulocart.php';
	}
);

require $vulocart_tests_dir . '/includes/bootstrap.php';

require_once __DIR__ . '/src/TestCase.php';
