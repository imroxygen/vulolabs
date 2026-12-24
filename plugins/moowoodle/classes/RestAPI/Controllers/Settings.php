<?php
/**
 * MooWoodle REST API Settings controller.
 *
 * @package MooWoodle
 */

namespace MooWoodle\RestAPI\Controllers;

use MooWoodle\Util;

defined( 'ABSPATH' ) || exit;

/**
 * MooWoodle REST API Settings controller.
 *
 * @version     3.4.0
 */
class Settings extends \WP_REST_Controller {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'settings';

	/**
	 * Register the routes for settings.
	 */
	public function register_routes() {
		register_rest_route(
			MooWoodle()->rest_namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => array( $this, 'moowoodle_update_item_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Check if a given request has access to update settings.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 */
	public function moowoodle_update_item_permissions_check( $request ) {
		return Util::current_user_has_capability( array( 'manage_options' ) );
	}

	/**
	 * Update settings.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 */
	public function update_item( $request ) {
		$nonce_check = Util::validate_nonce( $request );

		if ( is_wp_error( $nonce_check ) ) {
			return $nonce_check;
		}
		try {
			$settings    = $request->get_param( 'setting' );
			$option_name = $request->get_param( 'settingName' );
			$option_name = str_replace( '-', '_', 'moowoodle_' . $option_name . '_settings' );

			// The whole SSO trust rests on this secret (AES-GCM key and HMAC key are both
			// derived from it) - a short one is brute-forceable offline from a captured
			// passkey, so a weak value is rejected here rather than silently accepted.
			if ( is_array( $settings ) && array_key_exists( 'moowoodle_sso_secret_key', $settings ) ) {
				$sso_secret = (string) $settings['moowoodle_sso_secret_key'];

				if ( '' !== $sso_secret && strlen( $sso_secret ) < 32 ) {
					return new \WP_Error(
						'moowoodle_weak_sso_secret',
						__( 'The SSO secret key must be at least 32 characters.', 'moowoodle' ),
						array( 'status' => 400 )
					);
				}
			}

			// save the settings in database.
			MooWoodle()->setting->update_option( $option_name, $settings );

			/**
			 * Moodle after setting save.
			 *
			 * @var $option_name option_name.
			 * @var $settings settings.
			 */
			do_action( 'moowoodle_after_setting_save', $option_name, $settings );

			return array(
				'message' => __( 'Settings saved.', 'moowoodle' ),
			);
		} catch ( \Exception $e ) {
			return Util::server_error( $e );
		}
	}
}
