<?php
/**
 * Plugin Name: MultiVendorX
 * Plugin URI: https://multivendorx.com/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=multivendorx
 * Description: An AI-powered WooCommerce multivendor marketplace solution to build, manage, and scale your platform.
 * Version: 5.1.4
 * Author: VuloLabs
 * Author URI: https://vulolabs.com/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=multivendorx
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * WC requires at least: 8.2.0
 * WC tested up to: 11.4.1
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: dc-woocommerce-multi-vendor
 * Domain Path: /languages/
 * Requires Plugins: woocommerce
 *
 * @package MultiVendorX
 */

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

require_once __DIR__ . '/vendor/autoload.php';

/**
 * Main MultiVendorX Class
 */
function MultiVendorX() {
    return \MultiVendorX\MultiVendorX::init( __FILE__ );
}

MultiVendorX();
