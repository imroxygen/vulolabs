<?php
/**
 * VuloReset config file.
 *
 * @package VuloReset
 */

defined( 'ABSPATH' ) || exit;

define( 'VULORESET_PLUGIN_VERSION', '1.0.0' );

// Where the settings and the saved copy live. Kept outside the database, which a reset replaces.
if ( ! defined( 'VULORESET_DATA_DIR' ) ) {
	define( 'VULORESET_DATA_DIR', WP_CONTENT_DIR . '/vuloreset-data' );
}
