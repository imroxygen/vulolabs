<?php
/**
 * Site reset class file.
 *
 * @package VuloReset
 */

namespace VuloReset\Reset;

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

		if ( ! $store->lock() || ! empty( $store->read()['job'] ) ) {
			$store->unlock();
			return new \WP_Error( 'vuloreset_busy', __( 'A save or restore is already running.', 'vuloreset' ), array( 'status' => 409 ) );
		}

		try {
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
	 */
	private function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		$user    = wp_get_current_user();
		$login   = $user->user_login;
		$email   = $user->user_email;
		$hash    = $user->user_pass;
		$title   = get_option( 'blogname' );
		$public  = (bool) get_option( 'blog_public' );
		$locale  = (string) get_option( 'WPLANG' );
		$siteurl = get_option( 'siteurl' );
		$home    = get_option( 'home' );
		$tables  = Database::site_tables();

		// A saved setup made by an earlier version does not say who owned it.
		$snapshot = VuloReset()->store->read()['snapshot'] ?? null;

		if ( $snapshot && empty( $snapshot['owner'] ) ) {
			$snapshot['owner'] = VuloReset()->access->owner();
			VuloReset()->store->update( array( 'snapshot' => $snapshot ) );
		}

		ignore_user_abort( true );

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		// Other plugins react to the new install before their own tables exist; keep that quiet.
		ob_start();
		add_filter( 'pre_wp_mail', '__return_false' );
		$suppressed = $wpdb->suppress_errors( true );

		Database::run( 'SET FOREIGN_KEY_CHECKS = 0' );

		foreach ( $tables as $table ) {
			Database::run( "DROP TABLE IF EXISTS `{$table}`" );
		}

		Database::run( 'SET FOREIGN_KEY_CHECKS = 1' );

		wp_cache_flush();
		// The roles in memory would stop WordPress from writing the default roles again.
		unset( $GLOBALS['wp_roles'] );
		wp_set_current_user( 0 );

		$installed = wp_install( $title, $login, $email, $public, '', wp_slash( wp_generate_password( 32 ) ), $locale );
		$user_id   = (int) $installed['user_id'];

		$wpdb->update( $wpdb->users, array( 'user_pass' => $hash ), array( 'ID' => $user_id ) );
		clean_user_cache( $user_id );
		update_option( 'siteurl', $siteurl );
		update_option( 'home', $home );

		wp_set_current_user( $user_id );

		if ( ! headers_sent() ) {
			wp_set_auth_cookie( $user_id, true );
		}

		// Auto restore is switched off, or the schedule would bring the old demo back over the new site.
		VuloReset()->store->update(
			array(
				'owner'    => $user_id,
				'settings' => array_merge( VuloReset()->settings->all(), array( 'auto_reset' => false ) ),
				'next'     => 0,
			)
		);

		activate_plugin( VuloReset()->plugin_base );

		$wpdb->suppress_errors( $suppressed );
		remove_filter( 'pre_wp_mail', '__return_false' );
		ob_end_clean();

		do_action( 'vuloreset_after_site_reset' );
	}
}
