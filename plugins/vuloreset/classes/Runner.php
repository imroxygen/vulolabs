<?php
/**
 * Runner class file.
 *
 * @package VuloReset
 */

namespace VuloReset;

use VuloReset\Snapshot\Content;
use VuloReset\Snapshot\Database;
use VuloReset\Snapshot\Files;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are sent as JSON and escaped by React.

// phpcs:disable WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.DB.DirectDatabaseQuery

/**
 * Saves the copy ("setup") and puts it back ("reset").
 *
 * The copy holds the database tables, the uploads and the rest of wp-content. A restore prepares
 * everything beside the live site first. The live site is only touched at the end, by renames.
 */
class Runner {

	/**
	 * Lets a long job finish, even if the browser leaves.
	 *
	 * @return void
	 */
	public static function allow_long_run() {
		ignore_user_abort( true );
		wp_raise_memory_limit( 'admin' );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}
	}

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

		try {
			$locked = $store->lock();
		} catch ( \RuntimeException $error ) {
			return new \WP_Error( 'vuloreset_failed', $error->getMessage(), array( 'status' => 500 ) );
		}

		if ( ! $locked ) {
			return new \WP_Error( 'vuloreset_busy', __( 'A save or restore is already running.', 'vuloreset' ), array( 'status' => 409 ) );
		}

		if ( 'reset' === $type && empty( $store->read()['snapshot'] ) ) {
			$store->unlock();
			return new \WP_Error( 'vuloreset_no_copy', __( 'There is no saved copy yet. Click Setup Done first.', 'vuloreset' ), array( 'status' => 400 ) );
		}

		self::allow_long_run();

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
	 * Copies the tables and files. The previous copy goes only once the new one is complete.
	 *
	 * @return void
	 * @throws \Throwable On failure, with nothing of the new copy left.
	 */
	private function save() {
		$store = VuloReset()->store;
		$state = $store->read();
		// Unguessable, as it names the folder of the saved files, inside wp-content.
		$token  = bin2hex( random_bytes( 16 ) );
		$old    = $state['snapshot'] ?? null;
		$path   = Files::uploads();
		$tables = Database::site_tables();
		$keys   = array();

		// What a killed save left behind.
		$this->discard( $state['pending'] ?? '' );
		Database::drop( 't' );
		Database::drop( 'o' );

		// Noted before copying, so that it can be removed if this save is killed too.
		$store->update( array( 'pending' => $token ) );

		$folder = $store->directory() . '/copy-' . $token;

		try {
			$this->require_space( Files::measure( $path )['bytes'] + Content::bytes() );

			foreach ( $tables as $table ) {
				Database::copy( $table, Database::name( 't', $table ) );

				$found = Database::foreign_keys( $table );

				if ( $found ) {
					$keys[ $table ] = $found;
				}
			}

			Files::copy( $path, $folder . '/uploads' );
			Content::save( $folder );

			$snapshot = array(
				'token'        => $token,
				'created'      => time(),
				'site_url'     => get_option( 'siteurl' ),
				'owner'        => VuloReset()->access->owner(),
				'path'         => $path,
				'content'      => true,
				'tables'       => $tables,
				'foreign_keys' => $keys,
				'files'        => Files::measure( $folder ),
			);

			// Refused by a restore if the server stops between here and the end.
			$store->update( array( 'snapshot' => $snapshot + array( 'unfinished' => true ) ) );

			try {
				$this->keep( $tables );
			} catch ( \Throwable $error ) {
				$store->update( array( 'snapshot' => $old ) );
				throw $error;
			}

			$store->update(
				array(
					'pending'  => '',
					'snapshot' => $snapshot,
				)
			);
		} catch ( \Throwable $error ) {
			Database::drop( 't' );
			$this->discard( $token );
			throw $error;
		}

		Database::drop( 'o' );
		$this->discard( $old['token'] ?? '' );
	}

	/**
	 * Gives the tables just copied the saved names, in place of the previous ones.
	 *
	 * @param string[] $tables Tables that were copied.
	 * @return void
	 * @throws \RuntimeException If it fails. The previous ones are kept then.
	 */
	private function keep( array $tables ) {
		$moves = array();

		foreach ( Database::copies( 's' ) as $name => $saved ) {
			$moves[ $saved ] = '_vro_' . $name;
		}

		foreach ( $tables as $table ) {
			$moves[ Database::name( 't', $table ) ] = Database::name( 's', $table );
		}

		Database::rename( $moves );
	}

	/**
	 * Restores the saved copy.
	 *
	 * @return void
	 * @throws \RuntimeException On failure.
	 */
	private function put_back() {
		$snapshot = VuloReset()->store->read()['snapshot'];
		$folder   = VuloReset()->store->directory() . '/copy-' . $snapshot['token'];

		$this->check_copy( $snapshot, $folder );

		// The uploads folder as it was at setup; the current setting is not trusted.
		$live    = Files::replaceable( $snapshot['path'] );
		$staging = $live . '.vuloreset-new';

		// Leftovers of a restore that was killed.
		Database::drop( 'n' );
		Database::drop( 'o' );
		Files::delete( $staging );
		Files::delete( $live . '.vuloreset-old' );
		Content::clean();

		$this->require_space( $snapshot['files']['bytes'] );

		// Live path => what was prepared to replace it, empty to remove it.
		$changes = array();

		try {
			foreach ( $snapshot['tables'] as $table ) {
				Database::copy( Database::name( 's', $table ), Database::name( 'n', $table ) );
			}

			// Nothing uploaded or removed since the setup: no need to copy everything again.
			if ( ! Files::same( $folder . '/uploads', $live ) ) {
				$changes[ $live ] = $staging;
				Files::copy( $folder . '/uploads', $staging );
			}

			Content::prepare( $folder, $changes );

			$this->commit( $snapshot, $changes );
		} finally {
			// The replaced tables, or what was prepared and not used. "-old" files are not
			// removed here: after a failure they may be the only copy of the live ones.
			Database::drop( 'n' );
			Database::drop( 'o' );

			foreach ( array_filter( $changes ) as $prepared ) {
				Files::delete( $prepared );
			}
		}

		// Added last: the replaced tables held the same constraint names.
		foreach ( $snapshot['foreign_keys'] as $table => $keys ) {
			foreach ( $keys as $key ) {
				Database::run( "ALTER TABLE `{$table}` ADD {$key}" );
			}
		}

		foreach ( array_keys( $changes ) as $path ) {
			Files::delete( $path . '.vuloreset-old' );
		}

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

		if ( ! empty( $snapshot['unfinished'] ) ) {
			throw new \RuntimeException( $damaged );
		}

		if ( get_option( 'siteurl' ) !== $snapshot['site_url'] ) {
			throw new \RuntimeException( __( 'The site address changed since the copy was saved, so nothing was changed. Click Update Setup.', 'vuloreset' ) );
		}

		foreach ( $snapshot['tables'] as $table ) {
			if ( ! Database::exists( Database::name( 's', $table ) ) ) {
				throw new \RuntimeException( $damaged );
			}
		}

		// A copy saved without plugins and themes would remove them all.
		if ( empty( $snapshot['content'] ) ) {
			throw new \RuntimeException( __( 'The saved copy has no plugins and themes in it, so nothing was changed. Click Update Setup.', 'vuloreset' ) );
		}

		if ( ! is_dir( $folder ) || Files::measure( $folder ) !== $snapshot['files'] ) {
			throw new \RuntimeException( $damaged );
		}
	}

	/**
	 * Swaps the prepared files and tables in.
	 *
	 * @param array $snapshot Saved copy.
	 * @param array $changes  Live path => prepared path, empty to remove.
	 * @return void
	 * @throws \Throwable On failure, with the live site as it was.
	 */
	private function commit( array $snapshot, array $changes ) {
		global $wpdb;

		$moves = array();

		// Every live table moves out, also those added since the copy was saved.
		foreach ( Database::site_tables() as $table ) {
			$moves[ $table ] = Database::name( 'o', $table );
		}

		foreach ( $snapshot['tables'] as $table ) {
			$moves[ Database::name( 'n', $table ) ] = $table;
		}

		// The owner stays logged in; everyone else is logged out.
		$user     = get_userdata( VuloReset()->access->owner() );
		$sessions = $user ? get_user_meta( $user->ID, 'session_tokens', true ) : '';

		// Live path => whether it was there before.
		$done = array();
		// Visitors get WordPress's maintenance page instead of a half-swapped site. WordPress
		// ignores the file after ten minutes, should the server stop us here.
		$notice = ABSPATH . '.maintenance';
		$shown  = ! file_exists( $notice ) && @file_put_contents( $notice, '<?php $upgrading = ' . time() . ';' ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		try {
			foreach ( $changes as $path => $prepared ) {
				$this->replace( $path, $prepared, $done );
			}

			Database::rename( $moves );
		} catch ( \Throwable $error ) {
			$this->undo( $done );
			throw $error;
		} finally {
			if ( $shown ) {
				unlink( $notice ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}

		// PHP may still hold the compiled code of the replaced files.
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset();
		}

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
	 * Moves a live file or folder aside and the prepared one into its place.
	 *
	 * @param string $live     Live path.
	 * @param string $prepared Prepared path, empty to only remove.
	 * @param array  $done     Notes what was touched, for undo().
	 * @return void
	 * @throws \RuntimeException If it cannot be moved.
	 */
	private function replace( $live, $prepared, array &$done ) {
		/* translators: %s: file or folder name. */
		$blocked = sprintf( __( '%s could not be replaced. Check the permissions of wp-content.', 'vuloreset' ), basename( $live ) );
		$existed = file_exists( $live ) || is_link( $live );

		$done[ $live ] = $existed;

		if ( $existed && ! @rename( $live, $live . '.vuloreset-old' ) ) {
			throw new \RuntimeException( $blocked );
		}

		if ( $prepared ) {
			// A visitor may have made WordPress create the folder again in between.
			Files::delete( $live );

			if ( ! @rename( $prepared, $live ) ) {
				throw new \RuntimeException( $blocked );
			}
		}
	}

	/**
	 * Puts back what replace() moved.
	 *
	 * @param array $done Live path => whether it was there before.
	 * @return void
	 */
	private function undo( array $done ) {
		foreach ( array_reverse( $done, true ) as $live => $existed ) {
			$old = $live . '.vuloreset-old';

			if ( ! $existed ) {
				Files::delete( $live );
			} elseif ( file_exists( $old ) || is_link( $old ) ) {
				Files::delete( $live );
				@rename( $old, $live );
			}
		}
	}

	/**
	 * Removes the saved files of a copy.
	 *
	 * @param string $token Folder of its files, or empty.
	 * @return void
	 */
	private function discard( $token ) {
		if ( $token ) {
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
