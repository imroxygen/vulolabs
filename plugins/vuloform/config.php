<?php
/**
 * VuloForm config file.
 *
 * @package VuloForm
 */

defined( 'ABSPATH' ) || exit;

define( 'VULOFORM_PLUGIN_TEXTDOMAIN', 'vuloform' );
define( 'VULOFORM_PLUGIN_VERSION', '1.0.4' );
define( 'VULOFORM_PLUGIN_SLUG', 'vuloform' );
define( 'VULOFORM_PLUGIN_NAME', 'VuloForm' );

// Version of the stored form schema (Forms\Schema). Bumped when its shape changes; older forms are
// upgraded on read by Forms\Schema::upgrade().
define( 'VULOFORM_SCHEMA_VERSION', 1 );

if ( ! defined( 'VULOFORM_VULOCLOUD_URL' ) ) {
	define( 'VULOFORM_VULOCLOUD_URL', 'https://store.vulolabs.com' );
}

if ( ! defined( 'VULOFORM_VULOCLOUD_ORGANIZATION_ID' ) ) {
	define( 'VULOFORM_VULOCLOUD_ORGANIZATION_ID', 'b3235308-51a9-48db-ba2b-be76b93663c8' );
}
