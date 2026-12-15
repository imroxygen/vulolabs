<?php
namespace VuloPilot\Settings;

use VuloPilot\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Outputs the real GTM install snippet on the front end for the container the site owner
 * picked after connecting Google Tag Manager, honoring the "Install tracking code" toggle
 * the same way GoogleAnalyticsTracker does for Analytics.
 *
 * @class       GoogleTagManagerInstaller class
 * @version     1.0.0
 * @author      VuloLabs
 */
class GoogleTagManagerInstaller {

	public function __construct() {
		add_action( 'wp_head', array( $this, 'maybe_output_head_snippet' ), 1 );
		add_action( 'wp_body_open', array( $this, 'maybe_output_body_snippet' ), 1 );
	}

	/**
	 * @return string Real "GTM-XXXXXXX" container id, or '' if nothing is selected/enabled.
	 */
	private function get_enabled_public_id(): string {
		$settings = wp_parse_args( get_option( Utill::VULOPILOT_SETTINGS_KEY, array() ), Utill::VULOPILOT_SETTINGS_DEFAULTS );

		if ( empty( $settings['gtm_install_tracking_code'] ) ) {
			return '';
		}

		return ( new GoogleServicesConnection() )->get_status()['gtm_public_id'] ?? '';
	}

	/**
	 * @return void
	 */
	public function maybe_output_head_snippet(): void {
		$public_id = $this->get_enabled_public_id();

		if ( '' === $public_id ) {
			return;
		}

		printf(
			"<!-- Google Tag Manager -->\n<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':\n new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],\n j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=\n'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);\n})(window,document,'script','dataLayer','%s');</script>\n<!-- End Google Tag Manager -->\n",
			esc_js( $public_id )
		);
	}

	/**
	 * @return void
	 */
	public function maybe_output_body_snippet(): void {
		$public_id = $this->get_enabled_public_id();

		if ( '' === $public_id ) {
			return;
		}

		printf(
			'<!-- Google Tag Manager (noscript) --><noscript><iframe src="https://www.googletagmanager.com/ns.html?id=%1$s" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript><!-- End Google Tag Manager (noscript) -->',
			esc_attr( $public_id )
		);
	}
}
