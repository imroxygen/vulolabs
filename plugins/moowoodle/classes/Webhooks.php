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
		add_filter( 'moowoodle_webhooks_topics', array( $this, 'register_topics' ) );
		add_filter( 'moowoodle_localize_scripts', array( $this, 'localize_topics' ) );
	}

	/**
	 * Register MooWoodle webhook topics.
	 *
	 * @param array $topics Existing webhook topics.
	 * @return array
	 */
	public function register_topics( $topics ) {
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
	public function localize_topics( $scripts ) {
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
