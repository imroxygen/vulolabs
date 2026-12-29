<?php
/**
 * Social login service.
 *
 * @package VuloForm
 */

namespace VuloForm\SocialLogin;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and exposes social login providers.
 */
class SocialLogin {

	/**
	 * @var array<string, Provider>
	 */
	private $providers = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->register( new Providers\Google() );
		$this->register( new Providers\Facebook() );
	}

	/**
	 * Registers a provider.
	 *
	 * @param Provider $provider Provider instance.
	 * @return void
	 */
	public function register( Provider $provider ) {
		$this->providers[ $provider->id() ] = $provider;
	}

	/**
	 * @param string $id Provider id.
	 * @return Provider|null
	 */
	public function get( $id ) {
		return $this->providers[ $id ] ?? null;
	}

	/**
	 * @return array<string, Provider>
	 */
	public function all() {
		return $this->providers;
	}

	/**
	 * @return array<string, Provider>
	 */
	public function enabled() {
		return array_filter(
			$this->providers,
			static function ( Provider $provider ) {
				return $provider->is_enabled();
			}
		);
	}
}
