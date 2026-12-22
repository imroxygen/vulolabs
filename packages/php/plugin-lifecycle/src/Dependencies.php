<?php
/**
 * Dependencies class file.
 *
 * @package VuloLabs\PluginLifecycle
 */

namespace VuloLabs\PluginLifecycle;

defined( 'ABSPATH' ) || exit;

/**
 * Stateless checks for whether a plugin's own required plugins are active.
 */
class Dependencies {

	/**
	 * @param string[] $required Plugin basenames that must all be active.
	 * @return string[] The ones that are not active, in the order given.
	 */
	public static function missing( array $required ) {
		return array_values(
			array_filter(
				$required,
				static function ( $basename ) {
					return ! Deactivation::is_active( $basename );
				}
			)
		);
	}

	/**
	 * @param string[] $required Plugin basenames that must all be active.
	 * @return bool
	 */
	public static function all_active( array $required ) {
		return array() === self::missing( $required );
	}
}
