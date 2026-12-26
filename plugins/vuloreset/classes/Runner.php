<?php
/**
 * Runner class file.
 *
 * @package VuloReset
 */

namespace VuloReset;

use VuloReset\Snapshot\Database;
use VuloReset\Snapshot\Files;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are sent as JSON and escaped by React.

// phpcs:disable WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.DB.DirectDatabaseQuery

/**
 * Saves the copy ("setup") and puts it back ("reset").
 *
 * A restore prepares everything beside the live site first. The live database and uploads are only
 * touched at the end, by a rename of each.
 */
class Runner {

	/**
	 * Saves the site as the setup to return to.
	 *
	 * @return true|\WP_Error True when it ran; how it went is the last result.
	 */
	public function setup() {
		return $this->run( 'setup', 'manual' );
	}

	/**
	 * Puts the saved setup back.
	 *
	 * @param string $trigger manual or schedule.
	 * @return true|\WP_Error True when it ran; how it went is the last result.
	 */
	public function restore( $trigger = 'manual' ) {
		return $this->run( 'reset', $trigger );
	}

	/**
	 * Runs one save or restore, never two at once.
	 *
	 * @param string $type    setup or reset.
	 * @param string $trigger manual or schedule.
	 * @return true|\WP_Error
	 */
	private function run( $type, $trigger ) {
		$store = VuloReset()->store;

		if ( ! $store->lock() ) {
			return new \WP_Error( 'vuloreset_busy', __( 'A save or restore is already running.', 'vuloreset' ), array( 'status' => 409 ) );
		}

		if ( 'reset' === $type && empty( $store->read()['snapshot'] ) ) {
			$store->unlock();
			return new \WP_Error( 'vuloreset_no_copy', __( 'There is no saved copy yet. Click Setup Done first.', 'vuloreset' ), array( 'status' => 400 ) );
		}

		ignore_user_abort( true );
		wp_raise_memory_limit( 'admin' );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		$message = '';

		try {
			// Recorded before the work, so a PHP process killed halfway is reported, and a due restore is not retried at once.
			$this->record( $type, $trigger, __( 'Not finished. If this stays, the server stopped it: PHP\'s time or memory limit is probably too low.', 'vuloreset' ) );

			if ( 'setup' === $type ) {
				$this->save();
			} else {
				$this->put_back();
			}
		} catch ( \Throwable $error ) {
			$message = $error->getMessage();
		}

		$this->record( $type, $trigger, $message );
		$store->unlock();

		return true;
	}

	/**
	 * Copies the tables and uploads. The previous copy goes only once the new one is recorded.
	 *
	 * @return void
	 * @throws \Throwable On failure, with nothing of the new copy left.
	 */
	private function save() {
		$store = VuloReset()->store;
		$state = $store->read();
		// Unguessable: it also names the folder of the saved files, inside wp-content.
		$token  = bin2hex( random_bytes( 16 ) );
		$path   = Files::uploads();
		$tables = Database::site_tables();
		$keys   = array();

		// Noted before copying, so that what a killed save left behind can be removed.
		$this->discard( $state['pending'] ?? '' );
		$store->update( array( 'pending' => $token ) );

		$folder = $store->directory() . '/copy-' . $token;

		try {
			$this->require_space( Files::measure( $path )['bytes'] );

			foreach ( $tables as $index => $table ) {
				Database::copy( $table, Database::name( 's', $token, $index ) );

				$found = Database::foreign_keys( $table );

				if ( $found ) {
					$keys[ $table ] = $found;
				}
			}

			Files::copy( $path, $folder );

			$store->update(
				array(
					'pending'  => '',
					'snapshot' => array(
						'token'        => $token,
						'created'      => time(),
						'site_url'     => get_option( 'siteurl' ),
						'owner'        => VuloReset()->access->owner(),
						'path'         => $path,
						'tables'       => $tables,
						'foreign_keys' => $keys,
						'files'        => Files::measure( $folder ),
					),
				)
			);
		} catch ( \Throwable $error ) {
			$this->discard( $token );
			throw $error;
		}

		$this->discard( $state['snapshot']['token'] ?? '' );
	}

	/**
	 * Restores the saved copy.
	 *
	 * @return void
	 * @throws \RuntimeException On failure.
	 */
	private function put_back() {
		global $wpdb;

		$snapshot = VuloReset()->store->read()['snapshot'];
		$folder   = VuloReset()->store->directory() . '/copy-' . $snapshot['token'];

		$this->check_copy( $snapshot, $folder );

		// The uploads folder as it was at setup; the current setting is not trusted.
		$live    = Files::replaceable( $snapshot['path'] );
		$staging = $live . '.vuloreset-new';
		// Per install, so sites sharing a database do not collide.
		$token = substr( md5( $wpdb->base_prefix ), 0, 12 );

		// Leftovers of a restore that was killed.
		Database::drop_by_token( $token, 'no' );
		Files::delete( $staging );
		Files::delete( $live . '.vuloreset-old' );

		$this->require_space( $snapshot['files']['bytes'] );

		try {
			foreach ( array_keys( $snapshot['tables'] ) as $index ) {
				Database::copy( Database::name( 's', $snapshot['token'], $index ), Database::name( 'n', $token, $index ) );
			}

			// Nothing uploaded or removed since the setup: no need to copy everything again.
			if ( ! Files::same( $folder, $live ) ) {
				Files::copy( $folder, $staging );
			}

			$this->commit( $snapshot, $token, $live );
		} finally {
			// The replaced tables, or what was prepared and not used. "-old" uploads are not
			// removed here: after a failure they may be the only copy of the live ones.
			Database::drop_by_token( $token, 'no' );
			Files::delete( $staging );
		}

		// Added last: the replaced tables held the same constraint names.
		foreach ( $snapshot['foreign_keys'] as $table => $keys ) {
			foreach ( $keys as $key ) {
				Database::run( "ALTER TABLE `{$table}` ADD {$key}" );
			}
		}

		Files::delete( $live . '.vuloreset-old' );
		VuloReset()->store->update( array( 'reset_time' => time() ) );
	}

	/**
	 * Refuses to restore from a copy that is not whole.
	 *
	 * @param array  $snapshot Saved copy.
	 * @param string $folder   Its uploads.
	 * @return void
	 * @throws \RuntimeException If the site address changed.
	 * @throws \RuntimeException If something is missing.
	 */
	private function check_copy( array $snapshot, $folder ) {
		$damaged = __( 'The saved copy is incomplete, so nothing was changed. Click Update Setup to save a new one.', 'vuloreset' );

		if ( get_option( 'siteurl' ) !== $snapshot['site_url'] ) {
			throw new \RuntimeException( __( 'The site address changed since the copy was saved, so nothing was changed. Click Update Setup.', 'vuloreset' ) );
		}

		foreach ( array_keys( $snapshot['tables'] ) as $index ) {
			if ( ! Database::exists( Database::name( 's', $snapshot['token'], $index ) ) ) {
				throw new \RuntimeException( $damaged );
			}
		}

		if ( empty( $snapshot['path'] ) || ! is_dir( $folder ) || Files::measure( $folder ) !== $snapshot['files'] ) {
			throw new \RuntimeException( $damaged );
		}
	}

	/**
	 * Swaps the prepared uploads and tables in.
	 *
	 * @param array  $snapshot Saved copy.
	 * @param string $token    Token of the prepared tables.
	 * @param string $live     Uploads folder.
	 * @return void
	 * @throws \RuntimeException On failure, with the live site as it was.
	 * @throws \Throwable A failed table swap, after the uploads are put back.
	 */
	private function commit( array $snapshot, $token, $live ) {
		global $wpdb;

		$staging = $live . '.vuloreset-new';
		$old     = $live . '.vuloreset-old';
		$changed = is_dir( $staging );

		if ( $changed ) {
			$blocked = __( 'The uploads folder could not be replaced. Check the permissions of wp-content.', 'vuloreset' );

			if ( ! @rename( $live, $old ) ) {
				throw new \RuntimeException( $blocked );
			}

			// A visitor may have made WordPress create the folder again in between.
			Files::delete( $live );

			if ( ! @rename( $staging, $live ) ) {
				@rename( $old, $live );
				throw new \RuntimeException( $blocked );
			}
		}

		$tables = array();

		foreach ( $snapshot['tables'] as $index => $table ) {
			$tables[ $table ] = Database::name( 'n', $token, $index );
		}

		// The owner stays logged in; everyone else is logged out.
		$user     = get_userdata( VuloReset()->access->owner() );
		$sessions = $user ? get_user_meta( $user->ID, 'session_tokens', true ) : '';

		try {
			Database::swap( $tables, $token );
		} catch ( \Throwable $error ) {
			if ( $changed ) {
				Files::delete( $live );
				@rename( $old, $live );
			}

			throw $error;
		}

		wp_cache_flush();
		$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => 'session_tokens' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		wp_cache_flush();

		// The restored users may number the owner differently, for example after a site reset.
		VuloReset()->store->update( array( 'owner' => $snapshot['owner'] ) );

		$owner = get_userdata( VuloReset()->access->owner() );

		if ( $sessions && $owner && $owner->user_login === $user->user_login ) {
			update_user_meta( $owner->ID, 'session_tokens', $sessions );
		}

		// VuloReset must stay active, or there is no next restore.
		$active = (array) get_option( 'active_plugins', array() );

		if ( ! in_array( VuloReset()->plugin_base, $active, true ) ) {
			$active[] = VuloReset()->plugin_base;
			update_option( 'active_plugins', $active );
		}
	}

	/**
	 * Removes a saved copy.
	 *
	 * @param string $token Token of the copy, or empty.
	 * @return void
	 */
	private function discard( $token ) {
		if ( $token ) {
			Database::drop_by_token( $token );
			Files::delete( VuloReset()->store->directory() . '/copy-' . $token );
		}
	}

	/**
	 * Stores the outcome and plans the next restore.
	 *
	 * @param string $type    setup or reset.
	 * @param string $trigger manual or schedule.
	 * @param string $message Error message, empty when it worked.
	 * @return void
	 */
	private function record( $type, $trigger, $message ) {
		VuloReset()->store->update(
			array(
				'last' => array(
					'type'    => $type,
					'trigger' => $trigger,
					'time'    => time(),
					'ok'      => '' === $message,
					'message' => $message,
				),
			)
		);

		VuloReset()->scheduler->plan();
	}

	/**
	 * Stops early when the disk is too full.
	 *
	 * @param int $bytes Bytes needed.
	 * @return void
	 * @throws \RuntimeException If there is not enough space.
	 */
	private function require_space( $bytes ) {
		$free = function_exists( 'disk_free_space' ) ? @disk_free_space( WP_CONTENT_DIR ) : false;

		if ( false !== $free && $free < $bytes * 1.1 + 50 * MB_IN_BYTES ) {
			throw new \RuntimeException( __( 'There is not enough free disk space.', 'vuloreset' ) );
		}
	}
}
