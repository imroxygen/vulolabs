<?php
/**
 * Job runner class file.
 *
 * @package VuloReset
 */

namespace VuloReset\Jobs;

use VuloReset\Snapshot\Database;
use VuloReset\Snapshot\Files;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are sent as JSON and escaped by React.

// phpcs:disable WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.DB.DirectDatabaseQuery

/**
 * Saves the copy ("setup") and puts it back ("reset"), in short slices.
 *
 * A reset prepares everything beside the live site first. The live database and uploads are only
 * touched by the last step, "commit", which is a rename of each.
 */
class Runner {

	const MAX_CRASHES = 4;

	/**
	 * Starts a job.
	 *
	 * @param string $type    setup or reset.
	 * @param string $trigger manual or schedule.
	 * @return true|\WP_Error
	 */
	public function start( $type, $trigger = 'manual' ) {
		$store = VuloReset()->store;

		try {
			if ( ! $store->lock() ) {
				return $this->busy();
			}

			$state = $store->read();

			if ( ! empty( $state['job'] ) ) {
				$store->unlock();
				return $this->busy();
			}

			if ( 'reset' === $type && empty( $state['snapshot'] ) ) {
				$store->unlock();
				return new \WP_Error( 'vuloreset_no_copy', __( 'There is no saved copy yet. Click Setup Done first.', 'vuloreset' ), array( 'status' => 400 ) );
			}

			$store->update(
				array(
					'job' => array(
						'type'    => 'reset' === $type ? 'reset' : 'setup',
						'trigger' => $trigger,
						'token'   => bin2hex( random_bytes( 3 ) ),
						'step'    => 'check',
						'index'   => 0,
						'crashes' => 0,
					),
				)
			);
			$store->unlock();
		} catch ( \Throwable $error ) {
			$store->unlock();
			return new \WP_Error( 'vuloreset_failed', $error->getMessage(), array( 'status' => 500 ) );
		}

		return true;
	}

	/**
	 * Works on the running job for one slice.
	 *
	 * @param int $seconds Time budget.
	 * @return void
	 * @throws \RuntimeException Caught here, and recorded as the job's failure.
	 */
	public function tick( $seconds = 15 ) {
		$store = VuloReset()->store;

		if ( empty( $store->read()['job'] ) || ! $store->lock() ) {
			return;
		}

		$job = $store->read()['job'] ?? null;

		if ( ! $job ) {
			$store->unlock();
			return;
		}

		ignore_user_abort( true );
		wp_raise_memory_limit( 'admin' );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		$deadline = microtime( true ) + $seconds;

		try {
			// Counted up before the work and cleared after it, so a PHP process killed again and
			// again at one place ends the job instead of looping.
			if ( $job['crashes'] >= self::MAX_CRASHES ) {
				throw new \RuntimeException( __( 'The server stopped the work several times. PHP\'s time or memory limit is probably too low.', 'vuloreset' ) );
			}

			do {
				++$job['crashes'];
				$store->update( array( 'job' => $job ) );

				$job = 'reset' === $job['type'] ? $this->reset_step( $job, $deadline ) : $this->setup_step( $job, $deadline );

				if ( $job ) {
					$job['crashes'] = 0;
					$store->update( array( 'job' => $job ) );
				}
			} while ( $job && microtime( true ) < $deadline );
		} catch ( \Throwable $error ) {
			$this->fail( $store->read()['job'], $error->getMessage() );
		}

		$store->unlock();
	}

	/**
	 * One step of saving the copy.
	 *
	 * @param array $job      Job.
	 * @param float $deadline Deadline.
	 * @return array|null The job, or null when finished.
	 * @throws \RuntimeException On failure.
	 */
	private function setup_step( array $job, $deadline ) {
		$folder = VuloReset()->store->directory() . '/copy-' . $job['token'];

		switch ( $job['step'] ) {
			case 'check':
				$this->require_space( Files::measure( Files::uploads() )['bytes'] );

				$job['tables']       = Database::site_tables();
				$job['foreign_keys'] = array();
				$job['step']         = 'tables';
				break;

			case 'tables':
				$table = $job['tables'][ $job['index'] ];

				Database::copy( $table, Database::name( 's', $job['token'], $job['index'] ) );

				$keys = Database::foreign_keys( $table );

				if ( $keys ) {
					$job['foreign_keys'][ $table ] = $keys;
				}

				if ( ++$job['index'] >= count( $job['tables'] ) ) {
					$job['step'] = 'files';
				}
				break;

			case 'files':
				if ( Files::copy( Files::uploads(), $folder, $deadline ) ) {
					$job['step'] = 'finish';
				}
				break;

			case 'finish':
				$old = VuloReset()->store->read()['snapshot'] ?? null;

				VuloReset()->store->update(
					array(
						'snapshot' => array(
							'token'        => $job['token'],
							'created'      => time(),
							'site_url'     => get_option( 'siteurl' ),
							'owner'        => VuloReset()->access->owner(),
							'tables'       => $job['tables'],
							'foreign_keys' => $job['foreign_keys'],
							'files'        => Files::measure( $folder ),
						),
					)
				);

				// The old copy goes only now that the new one is recorded.
				if ( $old ) {
					Database::drop_by_token( $old['token'] );
					Files::delete( VuloReset()->store->directory() . '/copy-' . $old['token'] );
				}

				$this->record( $job, true, '' );
				return null;
		}

		return $job;
	}

	/**
	 * One step of a reset.
	 *
	 * @param array $job      Job.
	 * @param float $deadline Deadline.
	 * @return array|null The job, or null when finished.
	 * @throws \RuntimeException On failure.
	 */
	private function reset_step( array $job, $deadline ) {
		$snapshot = VuloReset()->store->read()['snapshot'];
		$folder   = VuloReset()->store->directory() . '/copy-' . $snapshot['token'];

		switch ( $job['step'] ) {
			case 'check':
				$this->check_copy( $snapshot, $folder );

				$job['path'] = Files::uploads();

				$this->require_space( $snapshot['files']['bytes'] );
				Files::delete( $job['path'] . '.vuloreset-new' );
				Files::delete( $job['path'] . '.vuloreset-old' );

				$job['step'] = 'tables';
				break;

			case 'tables':
				Database::copy(
					Database::name( 's', $snapshot['token'], $job['index'] ),
					Database::name( 'n', $job['token'], $job['index'] )
				);

				if ( ++$job['index'] >= count( $snapshot['tables'] ) ) {
					$job['step'] = 'files';
				}
				break;

			case 'files':
				if ( Files::copy( $folder, $job['path'] . '.vuloreset-new', $deadline ) ) {
					$job['step'] = 'commit';
				}
				break;

			case 'commit':
				$this->commit( $job, $snapshot );
				$job['step'] = 'finish';
				break;

			case 'finish':
				Database::drop_by_token( $job['token'], 'no' );

				foreach ( $snapshot['foreign_keys'] as $table => $keys ) {
					foreach ( $keys as $key ) {
						Database::run( "ALTER TABLE `{$table}` ADD {$key}" );
					}
				}

				Files::delete( $job['path'] . '.vuloreset-old' );

				$this->record( $job, true, '' );
				do_action( 'vuloreset_after_reset', $job['trigger'] );
				return null;
		}

		return $job;
	}

	/**
	 * Refuses to reset from a copy that is not whole.
	 *
	 * @param array  $snapshot Saved copy.
	 * @param string $folder   Its uploads.
	 * @return void
	 * @throws \RuntimeException If something is missing.
	 * @throws \RuntimeException If the site address changed.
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

		if ( ! is_dir( $folder ) || Files::measure( $folder ) !== $snapshot['files'] ) {
			throw new \RuntimeException( $damaged );
		}
	}

	/**
	 * Swaps the prepared uploads and tables in. Safe to run again if it was interrupted.
	 *
	 * @param array $job      Job.
	 * @param array $snapshot Saved copy.
	 * @return void
	 * @throws \RuntimeException On failure, with the live site as it was.
	 * @throws \Throwable A failed table swap, after the uploads are put back.
	 */
	private function commit( array $job, array $snapshot ) {
		global $wpdb;

		$live = $job['path'];

		if ( is_dir( $live . '.vuloreset-new' ) ) {
			if ( ! is_dir( $live . '.vuloreset-old' ) && ! @rename( $live, $live . '.vuloreset-old' ) ) {
				throw new \RuntimeException( __( 'The uploads folder could not be replaced. Check the permissions of wp-content.', 'vuloreset' ) );
			}

			// A visitor may have made WordPress create the folder again in between.
			Files::delete( $live );

			if ( ! @rename( $live . '.vuloreset-new', $live ) ) {
				@rename( $live . '.vuloreset-old', $live );
				throw new \RuntimeException( __( 'The uploads folder could not be replaced. Check the permissions of wp-content.', 'vuloreset' ) );
			}
		}

		if ( ! Database::exists( Database::name( 'n', $job['token'], 0 ) ) ) {
			return;
		}

		$tables = array();

		foreach ( $snapshot['tables'] as $index => $table ) {
			$tables[ $table ] = Database::name( 'n', $job['token'], $index );
		}

		// The owner stays logged in; everyone else is logged out.
		$owner    = VuloReset()->access->owner();
		$user     = get_userdata( $owner );
		$login    = $user ? $user->user_login : '';
		$sessions = get_user_meta( $owner, 'session_tokens', true );

		try {
			Database::swap( $tables, $job['token'] );
		} catch ( \Throwable $error ) {
			if ( is_dir( $live . '.vuloreset-old' ) ) {
				Files::delete( $live );
				@rename( $live . '.vuloreset-old', $live );
			}

			throw $error;
		}

		wp_cache_flush();

		$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => 'session_tokens' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		wp_cache_flush();

		// The restored users may number the owner differently, for example after a site reset.
		if ( ! empty( $snapshot['owner'] ) ) {
			VuloReset()->store->update( array( 'owner' => $snapshot['owner'] ) );
		}

		$owner = VuloReset()->access->owner();
		$user  = get_userdata( $owner );

		if ( $sessions && $user && $user->user_login === $login ) {
			update_user_meta( $owner, 'session_tokens', $sessions );
		}

		// VuloReset must stay active, or there is no next reset.
		$active = (array) get_option( 'active_plugins', array() );

		if ( ! in_array( VuloReset()->plugin_base, $active, true ) ) {
			$active[] = VuloReset()->plugin_base;
			update_option( 'active_plugins', $active );
		}
	}

	/**
	 * Ends a job that failed and removes what it prepared.
	 *
	 * @param array  $job     Job.
	 * @param string $message Why.
	 * @return void
	 */
	private function fail( array $job, $message ) {
		if ( 'reset' === $job['type'] ) {
			Database::drop_by_token( $job['token'], 'no' );

			// Never remove "-old" here: after a failure it may be the only copy of the live uploads.
			if ( ! empty( $job['path'] ) ) {
				Files::delete( $job['path'] . '.vuloreset-new' );
			}
		} else {
			Database::drop_by_token( $job['token'], 's' );
			Files::delete( VuloReset()->store->directory() . '/copy-' . $job['token'] );
		}

		$this->record( $job, false, $message );
	}

	/**
	 * Stores the outcome and plans the next reset.
	 *
	 * @param array  $job     Job.
	 * @param bool   $ok      Whether it worked.
	 * @param string $message Error message.
	 * @return void
	 */
	private function record( array $job, $ok, $message ) {
		if ( $ok && 'reset' === $job['type'] ) {
			VuloReset()->store->update( array( 'reset_time' => time() ) );
		}

		VuloReset()->store->update(
			array(
				'job'  => null,
				'last' => array(
					'type'    => $job['type'],
					'trigger' => $job['trigger'],
					'time'    => time(),
					'ok'      => $ok,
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

	/**
	 * Error for a second job.
	 *
	 * @return \WP_Error
	 */
	private function busy() {
		return new \WP_Error( 'vuloreset_busy', __( 'A save or reset is already running.', 'vuloreset' ), array( 'status' => 409 ) );
	}
}
