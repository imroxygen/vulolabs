<?php
/**
 * Site reset class file.
 *
 * @package VuloReset
 */

namespace VuloReset;

use VuloReset\Snapshot\Database;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.PHP.NoSilencedErrors.Discouraged -- drops this site's own tables, listed by the server.

/**
 * Turns the site into a fresh WordPress install. This is not the demo restore.
 *
 * Kept: the current administrator and their password, site title, address, language and search
 * visibility, every file (uploads, themes, plugins), and VuloReset's saved setup. The default theme
 * is switched on and every plugin but VuloReset is off, as on a new install.
 */
class Site {

	/**
	 * Resets the database to a new install.
	 *
	 * @return true|\WP_Error
	 */
	public function run() {
		$store = VuloReset()->store;

		try {
			if ( ! $store->lock() ) {
				return new \WP_Error( 'vuloreset_busy', __( 'A save or restore is already running.', 'vuloreset' ), array( 'status' => 409 ) );
			}

			$this->install();

			return true;
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'vuloreset_failed', $error->getMessage(), array( 'status' => 500 ) );
		} finally {
			$store->unlock();
		}
	}

	/**
	 * Does the reset.
	 *
	 * @return void
	 * @throws \Throwable On failure, with the database put back.
	 */
	private function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$user    = wp_get_current_user();
		$title   = get_option( 'blogname' );
		$visible = (bool) get_option( 'blog_public' );
		$locale  = (string) get_option( 'WPLANG' );
		$siteurl = get_option( 'siteurl' );
		$home    = get_option( 'home' );
		$tables  = Database::site_tables();

		Runner::allow_long_run();

		// A copy of every table first, so that a reset which fails halfway can be undone.
		$token = substr( md5( $wpdb->base_prefix . 'site' ), 0, 12 );
		$keys  = array();

		Database::drop_by_token( $token, 'b' );

		foreach ( $tables as $index => $table ) {
			Database::copy( $table, Database::name( 'b', $token, $index ) );
			$keys[ $table ] = Database::foreign_keys( $table );
		}

		// Other plugins react to the new install before their own tables exist; keep that quiet.
		ob_start();
		add_filter( 'pre_wp_mail', '__return_false' );
		$suppressed = $wpdb->suppress_errors( true );

		try {
			Database::run( 'SET FOREIGN_KEY_CHECKS = 0' );

			foreach ( $tables as $table ) {
				Database::run( "DROP TABLE IF EXISTS `{$table}`" );
			}

			Database::run( 'SET FOREIGN_KEY_CHECKS = 1' );

			wp_cache_flush();
			// The roles in memory would stop WordPress from writing the default roles again.
			unset( $GLOBALS['wp_roles'] );
			wp_set_current_user( 0 );

			$installed = wp_install( $title, $user->user_login, $user->user_email, $visible, '', wp_slash( wp_generate_password( 32 ) ), $locale );
			$user_id   = (int) $installed['user_id'];

			$wpdb->update( $wpdb->users, array( 'user_pass' => $user->user_pass ), array( 'ID' => $user_id ) );
			clean_user_cache( $user_id );
			update_option( 'siteurl', $siteurl );
			update_option( 'home', $home );

			wp_set_current_user( $user_id );

			if ( ! headers_sent() ) {
				wp_set_auth_cookie( $user_id, true );
			}

			activate_plugin( VuloReset()->plugin_base );

			// Auto restore is switched off, or the schedule would bring the old demo back over the new site.
			VuloReset()->store->update(
				array(
					'owner'    => $user_id,
					'settings' => array_merge( VuloReset()->settings->all(), array( 'auto_reset' => false ) ),
					'next'     => 0,
				)
			);

			Database::drop_by_token( $token, 'b' );
		} catch ( \Throwable $error ) {
			$this->put_back( $tables, $keys, $token );
			wp_set_current_user( $user->ID );

			throw $error;
		} finally {
			$wpdb->suppress_errors( $suppressed );
			remove_filter( 'pre_wp_mail', '__return_false' );
			ob_end_clean();
		}
	}

	/**
	 * Puts the tables copied before the reset back.
	 *
	 * @param string[] $tables Table names.
	 * @param array    $keys   Table => foreign keys, which the copies lack.
	 * @param string   $token  Token of the copies.
	 * @return void
	 * @throws \RuntimeException If a table cannot be put back. The copies are kept then.
	 */
	private function put_back( array $tables, array $keys, $token ) {
		global $wpdb;

		Database::run( 'SET FOREIGN_KEY_CHECKS = 0' );

		foreach ( $tables as $index => $table ) {
			$copy = Database::name( 'b', $token, $index );

			// Never drop a table without its copy in hand.
			if ( Database::exists( $copy ) ) {
				Database::run( "DROP TABLE IF EXISTS `{$table}`" );
				Database::run( "RENAME TABLE `{$copy}` TO `{$table}`" );
			}
		}

		// On again first, as in a restore: MariaDB refuses some keys while the checks are off.
		Database::run( 'SET FOREIGN_KEY_CHECKS = 1' );
		wp_cache_flush();
		unset( $GLOBALS['wp_roles'] );

		foreach ( $keys as $table => $definitions ) {
			foreach ( $definitions as $definition ) {
				Database::run( "ALTER TABLE `{$table}` ADD {$definition}" );
			}
		}
	}
}
