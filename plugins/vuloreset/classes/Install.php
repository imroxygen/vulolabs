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
		Schedule\Scheduler::clear();
	}

	/**
	 * Removes the saved copy, its tables and the settings.
	 *
	 * @return void
	 */
	public static function uninstall() {
		Schedule\Scheduler::clear();

		$state = ( new Store( VULORESET_DATA_DIR ) )->read();

		foreach ( array( $state['snapshot'] ?? null, $state['job'] ?? null ) as $item ) {
			if ( ! empty( $item['token'] ) ) {
				Database::drop_by_token( $item['token'] );
			}
		}

		Files::delete( VULORESET_DATA_DIR );
	}
}
