<?php
namespace VuloPilot\AiAssistant;

use VuloPilot\Utill;
use VuloPilot\Utill\FindingRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Reports this site's aggregate, anonymized scan-finding counts - never their content, URLs
 * or any other identifying detail. Basic site identification (site id, WordPress/PHP/plugin
 * versions) is already captured once, at connect time, by the VuloCloud connect broker itself;
 * this daily ping is only for the issue counts that change over time.
 *
 * @class       SiteTelemetryReporter class
 * @version     1.0.0
 * @author      VuloLabs
 */
class SiteTelemetryReporter {

	private const CRON_HOOK = 'vulopilot_site_telemetry_daily';

	/** Registers the daily cron report alongside the immediate, connect-time report. */
	public function __construct() {
		add_action( 'init', array( $this, 'ensure_daily_report_scheduled' ) );
		add_action( self::CRON_HOOK, array( $this, 'report_all_connections' ) );
	}

	/**
	 * @return void
	 */
	public function ensure_daily_report_scheduled(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * The daily cron callback - reports every currently-connected connection this plugin holds.
	 *
	 * @return void
	 */
	public function report_all_connections(): void {
		$ai_credits = ( new AiCreditsConnection() )->get_site_credential();
		if ( null !== $ai_credits ) {
			$this->report( $ai_credits['site_id'], $ai_credits['secret'] );
		}
	}

	/**
	 * Sends the daily site telemetry ping.
	 *
	 * @param string $site_id This connection's own ConnectedSite id.
	 * @param string $secret  This connection's own decrypted secret.
	 * @return bool True if the ping was accepted (2xx).
	 */
	public function report( string $site_id, string $secret ): bool {
		if ( '' === trim( VULOPILOT_VULOCLOUD_URL ) ) {
			return false;
		}

		// Settings → Developer Tools → "Anonymous usage data" - a separate, off-by-default
		// opt-in from the VuloCloud AI connection itself.
		$settings = get_option( Utill::VULOPILOT_SETTINGS_KEY, array() );
		if ( empty( $settings['anonymous_usage_data'] ) || 'enabled' !== $settings['anonymous_usage_data'] ) {
			return false;
		}

		$response = wp_remote_post(
			untrailingslashit( VULOPILOT_VULOCLOUD_URL ) . '/connected-sites/ingest',
			array(
				'timeout' => 15,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'siteId'  => $site_id,
						'secret'  => $secret,
						'payload' => $this->build_payload(),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		return (int) wp_remote_retrieve_response_code( $response ) < 300;
	}

	/**
	 * The tracker payload itself - aggregate open-finding counts only, no finding content,
	 * URLs, or any other site-identifying detail.
	 *
	 * @return array
	 */
	private function build_payload(): array {
		$findings = new FindingRepository();

		return array(
			'Open Findings By Severity' => $findings->get_priority_counts(),
			'Open Findings By Category' => $findings->get_category_group_counts(),
			'Status Counts'             => $findings->get_status_counts(),
		);
	}
}
