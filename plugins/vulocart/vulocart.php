<?php
/**
 * Plugin Name: VuloCart
 * Plugin URI: https://vulolabs.com/vulocart/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=vulocart
 * Description: An AI-native, API-first commerce engine - products, cart, checkout, orders and payments, as a headless-ready REST core for WordPress.
 * Version: 1.0.0
 * Author: VuloLabs
 * Author URI: https://vulolabs.com/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=vulocart
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: vulocart
 * Domain Path: /languages/
 *
 * @package VuloCart
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/vendor/autoload.php';

/**
 * Returns the main instance of the VuloCart plugin.
 *
 * @return \VuloCart\VuloCart
 */
function VuloCart() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- PascalCase global accessor, a deliberate exception to the snake_case function naming rule.
    return \VuloCart\VuloCart::init( __FILE__ );
}

VuloCart();
