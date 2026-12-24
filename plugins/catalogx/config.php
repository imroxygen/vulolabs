<?php
/**
 * CatalogX config file.
 *
 * @package CatalogX
 */

defined( 'ABSPATH' ) || exit;

define( 'CATALOGX_PLUGIN_VERSION', '6.2.4' );

define( 'CATALOGX_REQUIRED_PRO_VERSION', '1.2.1' );

define( 'CATALOGX_PRO_SHOP_URL', 'https://catalogx.com/pricing/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=catalogx' );

define( 'CATALOGX_PLUGIN_SLUG', 'catalogx' );

if ( ! defined( 'CATALOGX_VULOCLOUD_URL' ) ) {
	define( 'CATALOGX_VULOCLOUD_URL', 'https://store.vulolabs.com' );
}

if ( ! defined( 'CATALOGX_VULOCLOUD_ORGANIZATION_ID' ) ) {
	define( 'CATALOGX_VULOCLOUD_ORGANIZATION_ID', 'b3235308-51a9-48db-ba2b-be76b93663c8' );
}
