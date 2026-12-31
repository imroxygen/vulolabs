<?php
/**
 * VuloCloudConnection class file.
 *
 * @package VuloCart
 */

namespace VuloCart\AI;

defined( 'ABSPATH' ) || exit;

/**
 * This site's connection to the VuloCloud AI gateway.
 *
 * A passwordless connect flow gives the site a ConnectedSite id and secret (the secret is stored encrypted). After
 * that, prompts are sent to VuloCloud and run on the connected Organization's AI key and credits. No AI provider or
 * key is stored on this site.
 *
 * @class       VuloCloudConnection class
 * @version     1.0.0
 * @author      VuloLabs
 */
class VuloCloudConnection {

	/** Not `vulocart_vulocloud_connection`: the shared VuloCloudTracker keeps the usage-diagnostics credential there. */
	const OPTION_KEY = 'vulocart_ai_connection';

	const NONCE_ACTION = 'vulocart_connect_broker';

	/**
	 * Registers the admin-post endpoint VuloCloud redirects the browser back to after the site is approved
	 * (`get_redirect_uri()`), so the connect flow begins and ends on this class.
	 */
	public function __construct() {
		add_action( 'admin_post_vulocart_connect_broker_callback', array( $this, 'handle_callback' ) );
	}

	/**
	 * The connect broker's redirect back to this site: verifies `state`, redeems `code` for a site credential,
	 * then returns to Settings → Integrations with `connect_status=connected|error`.
	 *
	 * @return void
	 */
	public function handle_callback(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'vulocart' ) );
		}

		$redirect_base = admin_url( 'admin.php?page=vulocart#&tab=settings&subtab=integrations' );

		if ( ! wp_verify_nonce( sanitize_text_field( (string) filter_input( INPUT_GET, 'state' ) ), self::NONCE_ACTION ) ) {
			wp_safe_redirect( $redirect_base . '&connect_status=error' );
			exit;
		}

		$error = sanitize_text_field( (string) filter_input( INPUT_GET, 'error' ) );
		$code  = sanitize_text_field( (string) filter_input( INPUT_GET, 'code' ) );

		if ( '' !== $error || '' === $code ) {
			wp_safe_redirect( $redirect_base . '&connect_status=error' );
			exit;
		}

		$result = $this->exchange_code( $code );

		wp_safe_redirect( $redirect_base . '&connect_status=' . ( is_wp_error( $result ) ? 'error' : 'connected' ) );
		exit;
	}

	/**
	 * Reads the stored connection record (site id, encrypted secret, credits) with defaults filled in.
	 *
	 * @return array<string, mixed>
	 */
	private function get_connection(): array {
		return wp_parse_args(
			get_option( self::OPTION_KEY, array() ),
			array(
				'site_id'         => '',
				'secret_enc'      => '',
				'credits'         => 0,
				'buy_credits_url' => '',
				'connected_at'    => '',
				'last_synced_at'  => '',
			)
		);
	}

	/**
	 * Merges the given fields into the stored connection record.
	 *
	 * @param array<string, mixed> $data Partial fields to merge into the stored connection.
	 * @return void
	 */
	private function save_connection( array $data ): void {
		update_option( self::OPTION_KEY, array_merge( $this->get_connection(), $data ), false );
	}

	/**
	 * Records what VuloCloud last told us about credits, and when.
	 *
	 * @param float       $credits Credits remaining.
	 * @param string|null $buy_url Where to buy more; null leaves the stored URL alone.
	 * @return void
	 */
	private function sync_credits( float $credits, ?string $buy_url = null ): void {
		$data = array(
			'credits'        => $credits,
			'last_synced_at' => current_time( 'mysql' ),
		);

		if ( null !== $buy_url ) {
			$data['buy_credits_url'] = esc_url_raw( $buy_url );
		}

		$this->save_connection( $data );
	}

	/**
	 * Whether this build knows the VuloCloud URL it should talk to.
	 *
	 * @return bool
	 */
	private function is_build_configured(): bool {
		return defined( 'VULOCART_VULOCLOUD_URL' ) && '' !== trim( VULOCART_VULOCLOUD_URL );
	}

	/**
	 * The error returned when this build has no VuloCloud URL.
	 *
	 * @param array<string, mixed> $data Optional WP_Error data, e.g. array( 'status' => 400 ).
	 * @return \WP_Error
	 */
	private function not_configured( array $data = array() ): \WP_Error {
		return new \WP_Error( 'vulocart_vulocloud_not_configured', __( 'VuloCloud isn’t configured for this build yet.', 'vulocart' ), $data );
	}

	/**
	 * POSTs a JSON body to a VuloCloud path and decodes the reply. `body` is null when the reply wasn't JSON, so
	 * each caller keeps its own wording for that case; a transport failure comes back as wp_remote_post()'s own error.
	 *
	 * @param string               $path    e.g. '/plugin/ai/status'.
	 * @param array<string, mixed> $body    Request body, JSON-encoded.
	 * @param int                  $timeout Request timeout in seconds.
	 * @param array<string, mixed> $data    Optional WP_Error data for the not-configured error.
	 * @return array{http_status: int, body: array<string, mixed>|null}|\WP_Error
	 */
	private function request( string $path, array $body, int $timeout, array $data = array() ) {
		if ( ! $this->is_build_configured() ) {
			return $this->not_configured( $data );
		}

		$response = wp_remote_post(
			untrailingslashit( VULOCART_VULOCLOUD_URL ) . $path,
			array(
				'timeout' => $timeout,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		return array(
			'http_status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'        => is_array( $decoded ) ? $decoded : null,
		);
	}

	/**
	 * Whether this site holds a ConnectedSite credential.
	 *
	 * @return bool
	 */
	public function is_connected(): bool {
		$connection = $this->get_connection();

		return '' !== $connection['site_id'] && '' !== $connection['secret_enc'];
	}

	/**
	 * The decrypted credential, or null if not connected.
	 *
	 * @return array{site_id: string, secret: string}|null
	 */
	private function get_site_credential(): ?array {
		if ( ! $this->is_connected() ) {
			return null;
		}

		$connection = $this->get_connection();
		$secret     = CredentialEncryption::decrypt( $connection['secret_enc'] );

		return null !== $secret
			? array(
				'site_id' => $connection['site_id'],
				'secret'  => $secret,
			)
			: null;
	}

	/**
	 * Connection status for the settings panel; never includes the secret.
	 * Asks VuloCloud whether the Organization has an AI key configured.
	 *
	 * @return array{connected: bool, configured: bool, credits: float, buy_credits_url: string}
	 */
	public function get_status(): array {
		$status = array(
			'connected'       => false,
			'configured'      => false,
			'credits'         => 0.0,
			'buy_credits_url' => '',
		);

		$credential = $this->get_site_credential();

		if ( ! $credential ) {
			return $status;
		}

		$status['connected'] = true;

		$result = $this->post( '/plugin/ai/status', $credential );

		if ( ! is_wp_error( $result ) && $result['http_status'] >= 200 && $result['http_status'] < 300 ) {
			$body                 = $result['body'];
			$status['configured'] = ! empty( $body['configured'] );

			$this->sync_credits( (float) ( $body['credits'] ?? 0 ), (string) ( $body['buyCreditsUrl'] ?? '' ) );
		}

		$connection                = $this->get_connection();
		$status['credits']         = round( (float) $connection['credits'], 3 );
		$status['buy_credits_url'] = (string) $connection['buy_credits_url'];

		return $status;
	}

	/**
	 * Returns the admin-post URL VuloCloud sends the browser back to once the connection is approved.
	 *
	 * @return string
	 */
	public function get_redirect_uri(): string {
		return admin_url( 'admin-post.php?action=vulocart_connect_broker_callback' );
	}

	/**
	 * The URL that starts the connect flow, or null if this build has no VuloCloud URL.
	 *
	 * @return string|null
	 */
	public function get_authorize_url(): ?string {
		if ( ! $this->is_build_configured() ) {
			return null;
		}

		$params = array(
			'domain'             => home_url(),
			'returnUri'          => $this->get_redirect_uri(),
			'state'              => wp_create_nonce( self::NONCE_ACTION ),
			'soloOrganizationId' => defined( 'VULOCART_VULOCLOUD_HOST_ORGANIZATION_ID' ) ? trim( VULOCART_VULOCLOUD_HOST_ORGANIZATION_ID ) : '',
		);

		if ( '' === $params['soloOrganizationId'] ) {
			unset( $params['soloOrganizationId'] );
		}

		return untrailingslashit( VULOCART_VULOCLOUD_URL ) . '/plugin/connect/authorize?' . http_build_query( $params );
	}

	/**
	 * Redeems the broker's single-use code and stores the resulting credential.
	 *
	 * @param string $code Single-use exchange code from the broker's redirect.
	 * @return true|\WP_Error
	 */
	public function exchange_code( string $code ) {
		$result = $this->request(
			'/plugin/connect/exchange',
			array(
				'domain' => home_url(),
				'code'   => $code,
			),
			15
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$status = $result['http_status'];
		$body   = $result['body'];

		if ( null === $body ) {
			return new \WP_Error(
				'vulocart_vulocloud_unparseable_response',
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'VuloCloud returned a non-JSON response (HTTP %d).', 'vulocart' ),
					$status
				)
			);
		}

		if ( $status < 200 || $status >= 300 || empty( $body['siteId'] ) || empty( $body['siteSecret'] ) ) {
			return new \WP_Error(
				'vulocart_vulocloud_exchange_failed',
				$body['message'] ?? $body['error'] ?? __( 'VuloCloud could not complete the connection.', 'vulocart' )
			);
		}

		$this->save_connection(
			array(
				'site_id'        => (string) $body['siteId'],
				'secret_enc'     => CredentialEncryption::encrypt( (string) $body['siteSecret'] ),
				'credits'        => (float) ( $body['credits'] ?? 0 ),
				'connected_at'   => current_time( 'mysql' ),
				'last_synced_at' => current_time( 'mysql' ),
			)
		);

		return true;
	}

	/**
	 * Revokes the credential on VuloCloud (best effort) and clears it locally.
	 *
	 * @return void
	 */
	public function disconnect(): void {
		$credential = $this->get_site_credential();

		if ( $credential ) {
			$result = $this->post( '/plugin/ai-credits/disconnect', $credential );

			if ( is_wp_error( $result ) ) {
				error_log( sprintf( '[VuloCart] Could not revoke ConnectedSite %s on disconnect: %s', $credential['site_id'], $result->get_error_message() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate: a remote secret left un-revoked after a local disconnect is worth a site owner's server log.
			}
		}

		delete_option( self::OPTION_KEY );
	}

	/**
	 * Sends one prompt to the VuloCloud AI gateway.
	 *
	 * @param string      $feature    Surface name (e.g. 'catalog.draft') - the reporting category.
	 * @param string      $prompt     The full prompt text.
	 * @param string      $request_id Idempotency key.
	 * @param string|null $label      Human task name for the credit history.
	 * @return array{response: string, credits_used: float, credits_remaining: float}|\WP_Error
	 */
	public function execute( string $feature, string $prompt, string $request_id, ?string $label = null ) {
		if ( ! $this->is_build_configured() ) {
			return $this->not_configured( array( 'status' => 400 ) );
		}

		$credential = $this->get_site_credential();

		if ( ! $credential ) {
			return new \WP_Error( 'vulocart_vulocloud_not_connected', __( 'This site is not connected to VuloCloud. Connect it under Settings → Integrations.', 'vulocart' ), array( 'status' => 400 ) );
		}

		$body = array(
			'siteId'    => $credential['site_id'],
			'secret'    => $credential['secret'],
			'feature'   => substr( $feature, 0, 100 ),
			'prompt'    => $prompt,
			'requestId' => $request_id,
		);

		if ( null !== $label && '' !== trim( $label ) ) {
			$body['label'] = mb_substr( trim( $label ), 0, 120 );
		}

		$result = $this->request( '/plugin/ai/prompt', $body, 60, array( 'status' => 400 ) );

		if ( is_wp_error( $result ) ) {
			return new \WP_Error(
				'vulocart_vulocloud_unreachable',
				sprintf(
					/* translators: %s: underlying error message. */
					__( 'Could not reach VuloCloud: %s', 'vulocart' ),
					$result->get_error_message()
				),
				array( 'status' => 503 )
			);
		}

		$status  = $result['http_status'];
		$decoded = $result['body'];

		if ( null === $decoded ) {
			return new \WP_Error( 'vulocart_vulocloud_unparseable_response', __( 'VuloCloud returned an unexpected response.', 'vulocart' ), array( 'status' => 502 ) );
		}

		if ( $status < 200 || $status >= 300 ) {
			$error = (string) ( $decoded['error'] ?? '' );

			if ( 'AI_PROVIDER_NOT_CONFIGURED' === $error ) {
				return new \WP_Error( 'vulocart_vulocloud_ai_not_configured', __( 'Your Organization hasn’t configured an AI key yet.', 'vulocart' ), array( 'status' => $status ) );
			}

			if ( 'CONNECTED_SITE_REVOKED' === $error ) {
				delete_option( self::OPTION_KEY );

				return new \WP_Error( 'vulocart_vulocloud_site_revoked', __( 'This site’s VuloCloud connection was revoked. Please reconnect under Settings → Integrations.', 'vulocart' ), array( 'status' => $status ) );
			}

			return new \WP_Error( 'vulocart_vulocloud_gateway_error', __( 'VuloCloud could not process this AI request right now.', 'vulocart' ), array( 'status' => $status ) );
		}

		$remaining = (float) ( $decoded['creditsRemaining'] ?? 0 );

		if ( empty( $decoded['success'] ) ) {
			$this->sync_credits( $remaining, (string) ( $decoded['buyCreditsUrl'] ?? '' ) );

			return new \WP_Error( 'vulocart_ai_insufficient_credits', __( 'You don’t have enough AI credits to complete this request.', 'vulocart' ), array( 'status' => 402 ) );
		}

		$this->sync_credits( $remaining );

		return array(
			'response'          => (string) ( $decoded['response'] ?? '' ),
			'credits_used'      => (float) ( $decoded['creditsUsed'] ?? 0 ),
			'credits_remaining' => $remaining,
		);
	}

	/**
	 * Site-secret-authenticated POST used by the status/disconnect endpoints.
	 *
	 * @param string                                 $path       e.g. '/plugin/ai/status'.
	 * @param array{site_id: string, secret: string} $credential Decrypted credential.
	 * @return array{http_status: int, body: array<string, mixed>}|\WP_Error
	 */
	private function post( string $path, array $credential ) {
		$result = $this->request(
			$path,
			array(
				'siteId' => $credential['site_id'],
				'secret' => $credential['secret'],
			),
			15
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( null === $result['body'] ) {
			return new \WP_Error( 'vulocart_vulocloud_unparseable_response', __( 'VuloCloud returned a non-JSON response.', 'vulocart' ) );
		}

		return $result;
	}
}
