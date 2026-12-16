<?php
/**
 * Notifima config file.
 *
 * @package Notifima
 */

defined( 'ABSPATH' ) || exit;

define( 'NOTIFIMA_PRO_SHOP_URL', 'https://notifima.com/pricing/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=notifima' );

define( 'NOTIFIMA_PLUGIN_VERSION', '3.2.3' );

define( 'NOTIFIMA_REQUIRED_PRO_VERSION', '1.2.1' );

define( 'NOTIFIMA_PLUGIN_SLUG', 'woocommerce-product-stock-alert' );

if ( ! defined( 'NOTIFIMA_VULOCLOUD_URL' ) ) {
	define( 'NOTIFIMA_VULOCLOUD_URL', 'https://store.vulolabs.com' );
}

if ( ! defined( 'NOTIFIMA_VULOCLOUD_ORGANIZATION_ID' ) ) {
	define( 'NOTIFIMA_VULOCLOUD_ORGANIZATION_ID', 'b3235308-51a9-48db-ba2b-be76b93663c8' );
}
