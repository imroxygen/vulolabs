<?php
/**
 * Sdk class file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI\Controllers;

use VuloCart\RestAPI\Routes;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * `GET /vulocart/v1/sdk/config`: the first call `@vulocart/sdk` makes to learn how the store is set up.
 *
 * A page the SDK runs on may be on another domain (a landing page, a Next.js app, plain HTML) and never receives the
 * config that WordPress prints inline for its own pages, so it asks for it over REST instead. The response has one
 * flag per feature: the Buy Button, Embedded Cart and basic Embedded Checkout on every install, plus what other
 * plugins add through `vulocart_sdk_config`.
 *
 * @class       Sdk class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Sdk extends \WP_REST_Controller {

    use Routes;

    /**
     * Registers this controller's REST routes.
     *
     * @return void
     */
    public function register_routes() {
        $this->add_routes(
            array(
                array( \WP_REST_Server::READABLE, '/sdk/config', 'get_config', '__return_true' ),
            )
        );
    }

    /**
     * Returns the SDK's own bootstrap config: where to call, what currency to render and which features it offers.
     *
     * @return \WP_REST_Response
     */
    public function get_config() {
        $settings = Utill::settings();

        $config = array(
            'siteUrl'   => home_url( '/' ),
            'restUrl'   => rest_url( VuloCart()->rest_namespace ),
            'currency'  => $settings['default_currency'],
            'proActive' => false,
            'proSdkUrl' => null,
            'features'  => array(
                'buyButton'        => true,
                'embeddedCart'     => true,
                'embeddedCheckout' => true,
            ),
        );

        /**
         * Filters the SDK config. A plugin that adds delivery modes turns its features on here, and sets `proActive`
         * and `proSdkUrl` when the SDK should load its bundle.
         *
         * @param array $config The config above.
         */
        return rest_ensure_response( (array) apply_filters( 'vulocart_sdk_config', $config ) );
    }
}
