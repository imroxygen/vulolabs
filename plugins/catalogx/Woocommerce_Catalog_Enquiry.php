<?php
/**
 * Plugin Name: CatalogX — Catalog Mode, Enquiry & Quotes for WooCommerce
 * Plugin URI: https://catalogx.com/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=catalogx
 * Description: Convert your WooCommerce store into a catalog website in a click.
 * Version: 6.2.4
 * Author: VuloLabs
 * Author URI: https://vulolabs.com/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=catalogx
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * WC requires at least: 8.2.0
 * WC tested up to: 11.4.1
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: woocommerce-catalog-enquiry
 * Domain Path: /languages/
 * Requires Plugins: woocommerce
 *
 * @package CatalogX
 */

defined( 'ABSPATH' ) || exit; // Exit if accessed directly.

require_once __DIR__ . '/vendor/autoload.php';

/**
 * Main MultiVendorX Class
 */
function CatalogX() {
    return \CatalogX\CatalogX::init( __FILE__ );
}

CatalogX();
