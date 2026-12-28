<?php
/**
 * Install class file.
 *
 * @package VuloReset
 */

namespace VuloReset;

use VuloReset\Snapshot\Database;
use VuloReset\Snapshot\Files;
use VuloReset\Snapshot\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Activation, deactivation and uninstall.
 */
class Install {

	/**
	 * Records who owns VuloReset: the administrator who activated it.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( is_multisite() ) {
			wp_die( esc_html__( 'VuloReset does not support multisite.', 'vuloreset' ), '', array( 'back_link' => true ) );
		}

		$store = new Store( VULORESET_DATA_DIR );
		$state = $store->read();

		if ( empty( $state['owner'] ) && get_current_user_id() ) {
			$store->update( array( 'owner' => get_current_user_id() ) );
		}
	}

	/**
	 * Stops the schedule. The saved copy and settings are kept.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Scheduler::clear();
	}

	/**
	 * Removes the saved copy, its tables and the settings.
	 *
	 * @return void
	 */
	public static function uninstall() {
		Scheduler::clear();

		$state = ( new Store( VULORESET_DATA_DIR ) )->read();

		// A missing or empty token is ignored.
		Database::drop_by_token( $state['snapshot']['token'] ?? '' );
		Database::drop_by_token( $state['pending'] ?? '' );
		// Left only if the server stopped a site reset halfway.
		global $wpdb;
		Database::drop_by_token( substr( md5( $wpdb->base_prefix . 'site' ), 0, 12 ), 'b' );

		// Only what VuloReset made: the folder is configurable and may hold other things.
		$made = array_merge(
			(array) glob( VULORESET_DATA_DIR . '/copy-*' ),
			(array) glob( VULORESET_DATA_DIR . '/export-*' ),
			(array) glob( VULORESET_DATA_DIR . '/state.*' )
		);

		foreach ( array_merge( $made, array( VULORESET_DATA_DIR . '/job.lock', VULORESET_DATA_DIR . '/index.php', VULORESET_DATA_DIR . '/.htaccess' ) ) as $path ) {
			Files::delete( $path );
		}

		@rmdir( VULORESET_DATA_DIR ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions
	}
}
