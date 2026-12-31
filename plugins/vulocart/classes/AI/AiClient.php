<?php
/**
 * AiClient class file.
 *
 * @package VuloCart
 */

namespace VuloCart\AI;

use VuloCart\VuloCartException;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * The single entry point every VuloCart AI feature calls -
 * `VuloCart()->ai_client`. Requests go to the VuloCloud AI gateway via
 * VuloCloudConnection and run on the connected Organization's key and
 * credits; callers never see a provider, model or API key.
 *
 * The gateway takes one prompt string, so `$system` and `$user_message`
 * are joined, and `$temperature`/`$max_tokens` (kept so existing callers
 * don't change) are not forwarded. Image generation and embeddings have no
 * gateway endpoint yet and throw.
 *
 * This class also owns the insert-only usage log in
 * `vulocart_ai_usage_log`: every call above writes one row per attempt,
 * successful or not (`success` distinguishes), and the AI top-level menu's
 * own Usage view reads them back through get_summary()/list_recent().
 * `feature` is a short dotted tag the caller supplies (e.g.
 * `'catalog.description'`, `'checkout.fraud'`, `'support.merchant'`) - the
 * only per-feature attribution the table carries, since usage isn't split
 * into a table-per-module.
 *
 * @class       AiClient class
 * @version     2.1.0
 * @author      VuloLabs
 */
class AiClient {

	/**
	 * @var VuloCloudConnection
	 */
	private $connection;

	/**
	 * Receives the VuloCloud connection used to send AI requests.
	 *
	 * @param VuloCloudConnection $connection VuloCloud gateway connection.
	 */
	public function __construct( VuloCloudConnection $connection ) {
		$this->connection = $connection;
	}

	/**
	 * Whether this site is connected to VuloCloud.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return $this->connection->is_connected();
	}

	/**
	 * Whether AI can be used now: the Ai module is on and the store is connected.
	 *
	 * @return bool
	 */
	public static function is_ready(): bool {
		return isset( VuloCart()->ai_client ) && VuloCart()->ai_client->is_configured();
	}

	/**
	 * Sends a system + user message and returns the reply text.
	 *
	 * @param string         $feature      Short label for the usage log/credit history.
	 * @param string         $system       System prompt.
	 * @param string         $user_message User message.
	 * @param float|int|null $temperature  Unused; kept for caller compatibility.
	 * @param int|null       $max_tokens   Unused; kept for caller compatibility.
	 * @return string
	 * @throws VuloCartException When not connected, or VuloCloud rejects/fails the request.
	 */
	public function prompt( string $feature, string $system, string $user_message, $temperature = null, $max_tokens = null ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$prompt = '' === trim( $system )
			? $user_message
			: "Instructions:\n" . $system . "\n\nRequest:\n" . $user_message;

		$result = $this->connection->execute( $feature, $prompt, wp_generate_uuid4() );

		if ( is_wp_error( $result ) ) {
			$this->log( $feature, false, $result->get_error_message() );

			throw new VuloCartException( esc_html( $result->get_error_message() ) );
		}

		$this->log( $feature, true );

		return $result['response'];
	}

	/**
	 * Like prompt(), but expects (and returns) a decoded JSON object.
	 *
	 * @param string $feature      Short label for the usage log.
	 * @param string $system       System prompt.
	 * @param string $user_message User message.
	 * @return array
	 * @throws VuloCartException When the reply isn't valid JSON.
	 */
	public function prompt_json( string $feature, string $system, string $user_message ): array {
		$content = $this->prompt( $feature, $system . "\n\nRespond with ONLY a single valid JSON object, no prose, no markdown code fences.", $user_message );
		$content = trim( $content );
		$content = preg_replace( '/^```(?:json)?|```$/m', '', $content );
		$decoded = json_decode( trim( (string) $content ), true );

		if ( ! is_array( $decoded ) ) {
			throw new VuloCartException( esc_html__( 'The AI service did not return valid JSON.', 'vulocart' ) );
		}

		return $decoded;
	}

	/**
	 * Image generation is not offered through VuloCloud AI yet; logs the failed attempt and always throws
	 * VuloCartException.
	 *
	 * @param string $feature Short label for the usage log.
	 * @param string $prompt  Image prompt.
	 * @return string
	 * @throws VuloCartException Always - not available through VuloCloud AI yet.
	 */
	public function generate_image( string $feature, string $prompt ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$message = __( 'Image generation is not available through VuloCloud AI yet.', 'vulocart' );

		$this->log( $feature, false, $message );

		throw new VuloCartException( esc_html( $message ) );
	}

	/**
	 * Embeddings are not offered through VuloCloud AI yet; logs the failed attempt and always throws
	 * VuloCartException.
	 *
	 * @param string $feature Short label for the usage log.
	 * @param string $text    Text to embed.
	 * @return array
	 * @throws VuloCartException Always - not available through VuloCloud AI yet.
	 */
	public function embed( string $feature, string $text ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$message = __( 'Embeddings are not available through VuloCloud AI yet.', 'vulocart' );

		$this->log( $feature, false, $message );

		throw new VuloCartException( esc_html( $message ) );
	}

	/**
	 * Returns the most recent AI usage log rows, newest first.
	 *
	 * @param int $limit Max rows to return, most recent first.
	 * @return array<int, array<string, mixed>>
	 */
	public function list_recent( int $limit = 50 ): array {
		global $wpdb;

		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->get_table()} ORDER BY id DESC LIMIT %d", $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Returns lifetime totals for the usage log: number of calls, prompt and completion tokens, and how many
	 * calls failed.
	 *
	 * @return array{total_calls: int, total_prompt_tokens: int, total_completion_tokens: int, failed_calls: int}
	 */
	public function get_summary(): array {
		global $wpdb;

		$row = $wpdb->get_row( "SELECT COUNT(*) as total_calls, SUM(prompt_tokens) as total_prompt_tokens, SUM(completion_tokens) as total_completion_tokens, SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failed_calls FROM {$this->get_table()}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array(
			'total_calls'             => (int) ( $row['total_calls'] ?? 0 ),
			'total_prompt_tokens'     => (int) ( $row['total_prompt_tokens'] ?? 0 ),
			'total_completion_tokens' => (int) ( $row['total_completion_tokens'] ?? 0 ),
			'failed_calls'            => (int) ( $row['failed_calls'] ?? 0 ),
		);
	}

	/**
	 * Returns the full name of the AI usage log table, including the site's table prefix.
	 *
	 * @return string
	 */
	private function get_table(): string {
		global $wpdb;
		return $wpdb->prefix . Utill::TABLES['ai_usage_log'];
	}

	/**
	 * Writes one row to the AI usage log for a request: which feature made it and whether it succeeded.
	 *
	 * @param string      $feature Feature label.
	 * @param bool        $success Whether the call succeeded.
	 * @param string|null $error   Error message for a failed call.
	 * @return void
	 */
	private function log( string $feature, bool $success, ?string $error = null ): void {
		global $wpdb;

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->get_table(),
			array(
				'provider'          => 'vulocloud',
				'model'             => '',
				'feature'           => $feature,
				'prompt_tokens'     => 0,
				'completion_tokens' => 0,
				'success'           => $success ? 1 : 0,
				'error_message'     => $error,
			)
		);
	}
}
