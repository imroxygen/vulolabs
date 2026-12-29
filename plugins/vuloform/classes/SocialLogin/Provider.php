<?php
/**
 * Social login provider contract.
 *
 * @package VuloForm
 */

namespace VuloForm\SocialLogin;

defined( 'ABSPATH' ) || exit;

/**
 * Base contract for a social login provider.
 */
abstract class Provider {

	/**
	 * @return string Provider id.
	 */
	abstract public function id();

	/**
	 * @return string Human-readable provider name.
	 */
	abstract public function label();

	/**
	 * Whether this provider is currently enabled.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return false;
	}

	/**
	 * Builds the URL that starts provider authentication.
	 *
	 * @param string $return_url URL to return to after authentication.
	 * @return string|\WP_Error
	 */
	abstract public function authorization_url( $return_url );

	/**
	 * Handles the provider callback and authenticates the visitor.
	 *
	 * @param array $request Callback request parameters.
	 * @return int|\WP_Error WordPress user id or an error.
	 */
	abstract public function handle_callback( $request );
}
