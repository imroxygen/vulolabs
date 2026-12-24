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

// WooCommerce, for the migration tests (test-woocommerce-migration.php): only when VULOCART_TESTS_WOOCOMMERCE names
// its main file, e.g. /tmp/vc-woo/woocommerce/woocommerce.php. Those tests are skipped otherwise.
$vulocart_woocommerce = (string) getenv( 'VULOCART_TESTS_WOOCOMMERCE' );
$vulocart_woocommerce = '' !== $vulocart_woocommerce && file_exists( $vulocart_woocommerce ) ? $vulocart_woocommerce : '';

if ( $vulocart_woocommerce ) {
	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $vulocart_woocommerce ) {
			define( 'WC_TAX_ROUNDING_MODE', 'auto' );
			define( 'WC_USE_TRANSACTIONS', false );

			require $vulocart_woocommerce;
		}
	);

	tests_add_filter(
		'setup_theme',
		static function () {
			// Creates WooCommerce's tables, roles and options in the test database.
			\WC_Install::install();

			$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reload the roles WooCommerce just added.
			wp_roles();
		}
	);
}

// Easy Digital Downloads, the same way (test-edd-migration.php), with VULOCART_TESTS_EDD.
$vulocart_edd = (string) getenv( 'VULOCART_TESTS_EDD' );

if ( '' !== $vulocart_edd && file_exists( $vulocart_edd ) ) {
	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $vulocart_edd ) {
			require $vulocart_edd;
		}
	);

	tests_add_filter(
		'init',
		static function () {
			// EDD makes its tables on `admin_init`, which tests never reach.
			edd_install_component_database_tables();
			edd_run_install();
		},
		20
	);
}

// SureCart (test-surecart-migration.php), with VULOCART_TESTS_SURECART. Its data is on SureCart's servers: the tests
// answer the plugin's requests themselves, and nothing leaves this machine.
$vulocart_surecart = (string) getenv( 'VULOCART_TESTS_SURECART' );

if ( '' !== $vulocart_surecart && file_exists( $vulocart_surecart ) ) {
	tests_add_filter(
		'muplugins_loaded',
		static function () use ( $vulocart_surecart ) {
			require $vulocart_surecart;
		}
	);
}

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
