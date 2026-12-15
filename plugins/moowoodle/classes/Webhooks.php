<?php
/**
 * MooWoodle Webhooks integration.
 *
 * @package MooWoodle
 */

namespace MooWoodle;

defined( 'ABSPATH' ) || exit;

/**
 * Handles webhook topics and localization.
 */
class Webhooks {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'moowoodle_webhooks_topics', array( $this, 'moowoodle_register_webhook_topics' ) );
		add_filter( 'moowoodle_localize_scripts', array( $this, 'moowoodle_localize_webhook_topics' ) );
	}

	/**
	 * Register MooWoodle webhook topics.
	 *
	 * @param array $topics Existing webhook topics.
	 * @return array
	 */
	public function moowoodle_register_webhook_topics( $topics ) {
		$topics['student.enrolled'] = array(
			'label' => __( 'Student Enrolled', 'moowoodle' ),
		);

		return $topics;
	}

	/**
	 * Add webhook topics to admin localization data.
	 *
	 * @param array $scripts Localization scripts.
	 * @return array
	 */
	public function moowoodle_localize_webhook_topics( $scripts ) {
		if ( ! isset( $scripts['moowoodle-admin']['data'] ) ) {
			return $scripts;
		}

		$topics = apply_filters( 'moowoodle_webhooks_topics', array() );

		$scripts['moowoodle-admin']['data']['webhooks'] = array(
			'topics' => array_map(
				function ( $key, $topic ) {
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
