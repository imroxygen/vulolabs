<?php
/**
 * Front to the WordPress application. Until the site is installed, it goes to install.php.
 *
 * @package WordPress
 */

if ( ! file_exists( __DIR__ . '/wp-config.php' ) && file_exists( __DIR__ . '/install.php' ) ) {
	header( 'Cache-Control: no-store' );
	header( 'Location: ' . rtrim( str_replace( '\\', '/', dirname( $_SERVER['SCRIPT_NAME'] ) ), '/' ) . '/install.php' );
	exit;
}

define( 'WP_USE_THEMES', true );

require __DIR__ . '/wp-blog-header.php';
