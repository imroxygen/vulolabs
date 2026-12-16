<?php
/**
 * Plugin Name: MooWoodle
 * Plugin URI: https://dualcube.com/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=moowoodle
 * Description: The MooWoodle plugin is an extention of WooCommerce that acts as a bridge between WordPress/Woocommerce and Moodle.
 * Version: 3.5.2
 * Author: DualCube
 * Author URI: https://dualcube.com/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=moowoodle
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * WC requires at least: 8.4.0
 * WC tested up to: 11.3.1
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: moowoodle
 * Domain Path: /languages/
 * Requires Plugins: woocommerce
 *
 * @package MooWoodle
 */

defined( 'ABSPATH' ) || exit;

// autoload classes.
require_once __DIR__ . '/vendor/autoload.php';

/**
 * Returns the main instance of the MooWoodle plugin.
 *
 * @return \MooWoodle\MooWoodle
 */
function MooWoodle() {
    return \MooWoodle\MooWoodle::init( __FILE__ );
}

MooWoodle();
