<?php
/**
 * Plugin Name: VuloReset
 * Plugin URI: https://vulolabs.com/
 * Description: Keep demo sites clean. Save your finished setup once, and VuloReset puts the database, plugins, themes and uploads back on a schedule.
 * Version: 1.0.0
 * Author: VuloLabs
 * Author URI: https://vulolabs.com/
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * Text Domain: vuloreset
 * Domain Path: /languages/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package VuloReset
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/vendor/autoload.php';

/**
 * Returns the main instance of the VuloReset plugin.
 *
 * @return \VuloReset\VuloReset
 */
function VuloReset() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid -- PascalCase global accessor, same as VuloBackup().
	return \VuloReset\VuloReset::init( __FILE__ );
}

VuloReset();
