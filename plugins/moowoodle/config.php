<?php
/**
 * MooWoodle config file.
 *
 * @package MooWoodle
 */

defined( 'ABSPATH' ) || exit;

define( 'MOOWOODLE_PLUGIN_VERSION', '3.5.3' );

define( 'MOOWOODLE_REQUIRED_PRO_VERSION', '1.4.1' );
define( 'MOOWOODLE_PRO_SHOP_URL', 'https://dualcube.com/product/moowoodle-pro/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=moowoodle' );
define( 'MOOWOODLE_PLUGIN_SLUG', 'moowoodle' );

if ( ! defined( 'MOOWOODLE_VULOCLOUD_URL' ) ) {
	define( 'MOOWOODLE_VULOCLOUD_URL', 'https://store.dualcube.com' );
}

if ( ! defined( 'MOOWOODLE_VULOCLOUD_ORGANIZATION_ID' ) ) {
	define( 'MOOWOODLE_VULOCLOUD_ORGANIZATION_ID', '9507511d-b4e6-467f-abc7-4974f68f0b4c' );
}
