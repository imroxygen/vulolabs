<?php
/**
 * Deleting the plugin, and the opt-in usage diagnostics.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\AI\VuloCloudConnection;
use VuloCart\Downloads\PrivateFiles;
use VuloCart\Install;
use VuloLabs\Engagement\Engagement;

/**
 * Deleting VuloCart keeps the store unless the owner chose otherwise; diagnostics never leave without consent.
 */
class Test_Uninstall extends TestCase {

	/**
	 * Tables the uninstall routine drops. WordPress's test case turns DROP TABLE into a harmless temporary-table one,
	 * so this reads the queries instead.
	 *
	 * @return string[]
	 */
	private function uninstall(): array {
		$dropped = array();
		$watch   = static function ( $query ) use ( &$dropped ) {
			if ( preg_match( '/^DROP .*TABLE IF EXISTS `([^`]+)`/', $query, $match ) ) {
				$dropped[] = $match[1];
			}

			return $query;
		};

		add_filter( 'query', $watch, 99 );
		Install::uninstall();
		remove_filter( 'query', $watch, 99 );

		return $dropped;
	}

	/**
	 * Answers every outgoing request locally and records those to VuloCloud (WordPress checks for updates too).
	 *
	 * @param array $requests Filled with `url` and `body` of each request.
	 * @return void
	 */
	private function catch_requests( array &$requests ) {
		add_filter(
			'pre_http_request',
			static function ( $answer, $args, $url ) use ( &$requests ) {
				if ( 0 === strpos( $url, VULOCART_VULOCLOUD_URL ) ) {
					$requests[] = array(
						'url'  => $url,
						'body' => json_decode( (string) $args['body'], true ),
					);
				}

				return array(
					'headers'  => array(),
					'cookies'  => array(),
					'response' => array(
						'code'    => 201,
						'message' => 'Created',
					),
					'body'     => '{"siteId":"diagnostics-site","siteSecret":"diagnostics-secret"}',
				);
			},
			10,
			3
		);
	}

	/**
	 * Nothing goes when the owner did not ask for it.
	 *
	 * @return void
	 */
	public function test_data_is_kept_by_default() {
		$this->assertSame( array(), $this->uninstall() );
		$this->assertNotFalse( get_option( 'vulocart_settings' ) );
	}

	/**
	 * Usage-tracking state describes the install, not the store, so it goes even when the store's data stays -
	 * otherwise a deleted plugin leaves a VuloCloud connection behind and keeps reporting.
	 *
	 * @return void
	 */
	public function test_usage_tracking_state_goes_even_when_data_is_kept() {
		update_option( 'vulocart_vulocloud_connection', array( 'site_id' => 'leftover' ) );
		update_option( 'vulocart_engagement_activated_at', time() );
		update_option( 'vulocart_engagement_setup_dispatched', 1 );
		set_transient( 'vulocart_vulocloud_verification_token', 'leftover' );

		$this->uninstall();

		$this->assertNotFalse( get_option( 'vulocart_settings' ), 'The store\'s own data must still be kept.' );
		$this->assertFalse( get_option( 'vulocart_vulocloud_connection' ) );
		$this->assertFalse( get_option( 'vulocart_engagement_activated_at' ) );
		$this->assertFalse( get_option( 'vulocart_engagement_setup_dispatched' ) );
		$this->assertFalse( get_transient( 'vulocart_vulocloud_verification_token' ) );
	}

	/**
	 * "Delete everything" removes every table, option, scheduled task and private file, but not VuloCart Pro's.
	 *
	 * @return void
	 */
	public function test_delete_everything() {
		global $wpdb;

		$this->settings( array( 'keep_data_uninstall' => 'delete_everything' ) );
		update_option( 'vulocart_pro_example', 'kept' );
		update_option( 'vulocartish', 'kept' );
		set_transient( 'vulocart_example', 'gone' );
		$user = self::factory()->user->create();
		update_user_meta( $user, 'vulocart_phone', '5551234567' );
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'vulocart_cleanup_expired_carts' );

		PrivateFiles::ensure_folder();
		wp_mkdir_p( PrivateFiles::base_path() . 'ab/cd' );
		file_put_contents( PrivateFiles::base_path() . 'ab/cd/book.pdf', 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

		$dropped = $this->uninstall();

		$existing = array_filter(
			$wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'vulocart_' ) . '%' ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			static fn( $table ) => 0 !== strpos( $table, $wpdb->prefix . 'vulocart_pro_' )
		);
		$this->assertNotEmpty( $existing );
		$this->assertSame( array(), array_values( array_diff( $existing, $dropped ) ), 'A table is missing from Utill::TABLES.' );

		$this->assertFalse( get_option( 'vulocart_settings' ) );
		$this->assertFalse( get_option( 'vulocart_version' ) );
		$this->assertFalse( get_transient( 'vulocart_example' ) );
		$this->assertSame( 'kept', get_option( 'vulocart_pro_example' ) );
		$this->assertSame( 'kept', get_option( 'vulocartish' ) );
		$this->assertSame( '', get_user_meta( $user, 'vulocart_phone', true ) );
		$this->assertFalse( wp_next_scheduled( 'vulocart_cleanup_expired_carts' ) );
		$this->assertDirectoryDoesNotExist( PrivateFiles::base_path() );
	}

	/**
	 * Diagnostics are sent only after "Accept", without order or customer data, and never touch the AI connection.
	 *
	 * @return void
	 */
	public function test_diagnostics_need_consent_and_leave_ai_alone() {
		$ai = array(
			'site_id'    => 'ai-site',
			'secret_enc' => 'ai-secret',
		);
		update_option( VuloCloudConnection::OPTION_KEY, $ai );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$requests = array();
		$this->catch_requests( $requests );

		set_current_screen( 'dashboard' );
		// These two send headers, and PHPUnit has already printed something.
		remove_action( 'admin_init', 'wp_admin_headers' );
		remove_action( 'admin_init', 'send_frame_options_header' );
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$this->assertSame( array(), $requests, 'Something was sent without consent.' );

		Engagement::instance()->telemetry->accept();
		$this->assertCount( 1, $requests );
		$this->assertStringEndsWith( '/connected-sites/register', $requests[0]['url'] );
		$this->assertSame( 'vulocart', $requests[0]['body']['pluginId'] );
		$this->assertSame( 'VuloCart', $requests[0]['body']['payload']['Plugin'] );
		$this->assertSame( 'diagnostics-site', get_option( 'vulocart_vulocloud_connection' )['site_id'] );
		$this->assertSame( $ai, get_option( VuloCloudConnection::OPTION_KEY ) );

		Engagement::instance()->telemetry->revoke();
		$this->assertCount( 2, $requests );
		$this->assertStringEndsWith( '/connected-sites/disconnect', $requests[1]['url'] );
		$this->assertSame( 'diagnostics-site', $requests[1]['body']['siteId'] );
		$this->assertFalse( get_option( 'vulocart_vulocloud_connection' ) );
		$this->assertSame( $ai, get_option( VuloCloudConnection::OPTION_KEY ) );
	}
}
