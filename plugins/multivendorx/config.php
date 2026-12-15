<?php
/**
 * MultivendorX config file.
 *
 * @package MultivendorX
 */

defined( 'ABSPATH' ) || exit;

define( 'MULTIVENDORX_PLUGIN_TEXTDOMAIN', 'dc-woocommerce-multi-vendor' );

define( 'MULTIVENDORX_PLUGIN_VERSION', '5.1.3' );

define( 'MULTIVENDORX_REQUIRED_PRO_VERSION', '2.1.1' );

define( 'MULTIVENDORX_PRO_SHOP_URL', 'https://multivendorx.com/pricing/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=multivendorx' );

define( 'MULTIVENDORX_PLUGIN_SLUG', 'multivendorx' );

define( 'MULTIVENDORX_WORDPRESS_SLUG', 'dc-woocommerce-multi-vendor' );

if ( ! defined( 'MULTIVENDORX_VULOCLOUD_URL' ) ) {
	define( 'MULTIVENDORX_VULOCLOUD_URL', 'https://store.vulolabs.com' );
}

if ( ! defined( 'MULTIVENDORX_VULOCLOUD_ORGANIZATION_ID' ) ) {
	define( 'MULTIVENDORX_VULOCLOUD_ORGANIZATION_ID', 'b3235308-51a9-48db-ba2b-be76b93663c8' );
}
