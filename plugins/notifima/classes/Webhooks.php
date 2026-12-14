<?php
/**
 * Notifima webhooks integration.
 *
 * @package Notifima
 */

namespace Notifima;

defined( 'ABSPATH' ) || exit;

/**
 * Registers Notifima webhook topics and admin localization data.
 */
class Webhooks {

    /**
     * Constructor.
     */
    public function __construct() {
        add_filter( 'notifima_webhooks_topics', array( $this, 'register_topics' ) );
        add_filter( 'notifima_localize_scripts', array( $this, 'localize_topics' ) );
    }

    /**
     * Register available Notifima webhook topics.
     *
     * @param array $topics Existing webhook topics.
     * @return array
     */
    public function register_topics( $topics ) {
        $topics['subscriber.subscribed'] = array(
            'label' => __( 'Subscriber Subscribed', 'notifima' ),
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
        if ( ! isset( $scripts['notifima-admin-script']['data'] ) ) {
            return $scripts;
        }

        $topics = apply_filters( 'notifima_webhooks_topics', array() );

        $scripts['notifima-admin-script']['data']['webhooks'] = array(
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
