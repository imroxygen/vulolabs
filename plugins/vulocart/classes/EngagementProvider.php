<?php
/**
 * EngagementProvider class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

defined( 'ABSPATH' ) || exit;

use VuloLabs\Engagement\Engagement;
use VuloLabs\Engagement\VuloCloudTracker;

/**
 * Registers VuloCart with the shared Engagement Framework: its admin notices and its opt-in usage diagnostics.
 * The diagnostics credential is separate from the AI connection (AI\VuloCloudConnection), so accepting or declining
 * one never touches the other.
 */
class EngagementProvider {

    /**
     * Registers the provider if the shared framework package is available.
     */
    public function __construct() {
        if ( ! class_exists( Engagement::class ) ) {
            return;
        }

        add_action( 'vulocart_loaded', array( $this, 'register' ) );
    }

    /**
     * Register this plugin with the shared framework and its opt-in usage diagnostics.
     */
    public function register() {
        Engagement::instance()->register_provider( 'vulocart', VuloCart()->rest_namespace );

        new VuloCloudTracker(
            array(
                'plugin_id'        => 'vulocart',
                'plugin_version'   => VuloCart()->version,
                'pro_version'      => defined( 'VULOCART_PRO_PLUGIN_VERSION' ) ? VULOCART_PRO_PLUGIN_VERSION : '',
                'vulocloud_url'    => VULOCART_VULOCLOUD_URL,
                'vulocloud_org_id' => VULOCART_VULOCLOUD_HOST_ORGANIZATION_ID,
                'rest_namespace'   => VuloCart()->rest_namespace,
                'plugin_label'     => 'VuloCart',
                'plugin_base'      => VuloCart()->plugin_base,
            )
        );
    }
}
