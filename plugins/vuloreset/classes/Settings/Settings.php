<?php
/**
 * Settings class file.
 *
 * @package VuloReset
 */

namespace VuloReset\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * The admin's choices, with their limits.
 */
class Settings {

	const INTERVALS = array( 'hourly', 'six_hours', 'daily', 'weekly', 'custom' );

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'auto_reset'   => false,
			'interval'     => 'daily',
			'custom_hours' => 12,
			'time'         => '03:00',
			'weekday'      => 1,
		);
	}

	/**
	 * Stored settings over the defaults.
	 *
	 * @return array
	 */
	public function all() {
		return array_merge( self::defaults(), (array) ( VuloReset()->store->read()['settings'] ?? array() ) );
	}

	/**
	 * Saves the given values.
	 *
	 * @param array $input Values.
	 * @return array The settings.
	 */
	public function save( array $input ) {
		$settings = $this->all();

		foreach ( array( 'auto_reset' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$settings[ $key ] = rest_sanitize_boolean( $input[ $key ] );
			}
		}

		if ( in_array( $input['interval'] ?? null, self::INTERVALS, true ) ) {
			$settings['interval'] = $input['interval'];
		}

		if ( isset( $input['custom_hours'] ) ) {
			$settings['custom_hours'] = min( 720, max( 1, (int) $input['custom_hours'] ) );
		}

		if ( isset( $input['time'] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $input['time'] ) ) {
			$settings['time'] = $input['time'];
		}

		if ( isset( $input['weekday'] ) ) {
			$settings['weekday'] = min( 6, max( 0, (int) $input['weekday'] ) );
		}

		VuloReset()->store->update( array( 'settings' => $settings ) );
		VuloReset()->scheduler->plan();

		return $settings;
	}
}
