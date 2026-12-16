<?php
namespace VuloPilot\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Real Google Tag Manager API v2 client (read-only).
 *
 * @class       GoogleTagManagerClient class
 * @version     1.0.0
 * @author      VuloLabs
 */
class GoogleTagManagerClient {

	private const ACCOUNTS_URL = 'https://www.googleapis.com/tagmanager/v2/accounts';

	private const CONTAINERS_URL = 'https://www.googleapis.com/tagmanager/v2/%s/containers';

	/**
	 * @var GoogleServicesConnection
	 */
	private GoogleServicesConnection $connection;

	/**
	 * @param GoogleServicesConnection|null $connection Defaults to a new instance (injectable for tests).
	 */
	public function __construct( ?GoogleServicesConnection $connection = null ) {
		$this->connection = $connection ?? new GoogleServicesConnection();
	}

	/**
	 * Real `GET .../tagmanager/v2/accounts`.
	 *
	 * @return array|\WP_Error
	 */
	public function list_accounts() {
		$token = $this->connection->get_valid_access_token();

		if ( ! $token ) {
			return new \WP_Error( 'vulopilot_gtm_not_connected', __( 'Not connected to Google.', 'vulopilot' ), array( 'status' => 400 ) );
		}

		$response = wp_remote_get(
			self::ACCOUNTS_URL,
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'vulopilot_gtm_accounts_failed', __( 'Could not fetch your Google Tag Manager accounts.', 'vulopilot' ), array( 'status' => 502 ) );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		return array_map(
			static fn( $account ) => array(
				'account_id'   => (string) ( $account['accountId'] ?? '' ),
				'account_name' => $account['name'] ?? '',
				'account_path' => (string) ( $account['path'] ?? '' ), // e.g. "accounts/123" - what the containers endpoint needs.
			),
			$body['account'] ?? array()
		);
	}

	/**
	 * Lists an account's containers.
	 *
	 * @param string $account_path A real `account_path` from `list_accounts()` (e.g. "accounts/123").
	 * @return array|\WP_Error
	 */
	public function list_containers( string $account_path ) {
		$token = $this->connection->get_valid_access_token();

		if ( ! $token ) {
			return new \WP_Error( 'vulopilot_gtm_not_connected', __( 'Not connected to Google.', 'vulopilot' ), array( 'status' => 400 ) );
		}

		$response = wp_remote_get(
			sprintf( self::CONTAINERS_URL, $account_path ),
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new \WP_Error( 'vulopilot_gtm_containers_failed', __( 'Could not fetch this account’s containers.', 'vulopilot' ), array( 'status' => 502 ) );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		return array_map(
			static fn( $container ) => array(
				'container_id'   => (string) ( $container['containerId'] ?? '' ),
				'container_name' => $container['name'] ?? '',
				// The real "GTM-XXXXXXX" string GTM's own install snippet uses - distinct from the internal numeric containerId above.
				'public_id'      => $container['publicId'] ?? '',
			),
			$body['container'] ?? array()
		);
	}
}
