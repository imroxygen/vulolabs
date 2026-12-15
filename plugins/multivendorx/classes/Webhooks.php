<?php
/**
 * MultiVendorX webhooks integration.
 *
 * @package MultiVendorX
 */

namespace MultiVendorX;

defined( 'ABSPATH' ) || exit;

/**
 * Registers MultiVendorX webhook topics and admin localization data.
 */
class Webhooks {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'multivendorx_webhooks_topics', array( $this, 'register_topics' ) );
		add_filter( 'multivendorx_localize_scripts', array( $this, 'localize_topics' ) );
	}

	/**
	 * Register available MultiVendorX webhook topics.
	 *
	 * @param array $topics Existing webhook topics.
	 * @return array
	 */
	public function register_topics( $topics ) {
		return $topics;
	}

	/**
	 * Add webhook topics to admin localization data.
	 *
	 * @param array $scripts Localization scripts.
	 * @return array
	 */
	public function localize_topics( $scripts ) {
		if ( ! isset( $scripts['multivendorx-admin-script']['data'] ) ) {
			return $scripts;
		}

		$topics = apply_filters( 'multivendorx_webhooks_topics', array() );

		$scripts['multivendorx-admin-script']['data']['webhooks'] = array(
			'topics' => array_map(
				static function ( $key, $topic ) {
					return array(
						'value' => $key,
						'label' => $topic['label'],
					);
				},
				array_keys( $topics ),
				$topics
			),
		);

		return $scripts;
	}
}
