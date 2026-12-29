<?php
/**
 * Google social login provider.
 *
 * @package VuloForm
 */

namespace VuloForm\SocialLogin\Providers;

use VuloForm\SocialLogin\Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Google provider scaffold.
 */
class Google extends Provider {

	/**
	 * @return string
	 */
	public function id() {
		return 'google';
	}

	/**
	 * @return string
	 */
	public function label() {
		return __( 'Google', 'vuloform' );
	}

	/**
	 * @param string $return_url URL to return to after authentication.
	 * @return \WP_Error
	 */
	public function authorization_url( $return_url ) {
		return new \WP_Error(
			'vuloform_social_login_not_implemented',
			__( 'Google social login is not implemented yet.', 'vuloform' )
		);
	}

	/**
	 * @param array $request Callback request parameters.
	 * @return \WP_Error
	 */
	public function handle_callback( $request ) {
		return new \WP_Error(
			'vuloform_social_login_not_implemented',
			__( 'Google social login is not implemented yet.', 'vuloform' )
		);
	}
}
