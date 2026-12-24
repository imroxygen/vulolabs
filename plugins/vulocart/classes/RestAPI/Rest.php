<?php
/**
 * Rest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI;

use VuloLabs\Logging\LogsController;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin-level REST dispatcher: creates the core controllers and calls `register_routes()` on each at
 * `rest_api_init`.
 *
 * Module controllers (for example `modules/Cart/Rest.php`, `modules/Order/Rest.php` and the vulocart-pro modules)
 * register themselves instead. The `vulocart_rest_controllers` filter lets anything else add a controller to this
 * dispatcher.
 *
 * @class       Rest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Rest {

    /**
     * Every registered controller, keyed by a short id.
     *
     * @var array<string, \WP_REST_Controller>
     */
    private array $controllers = array();

    /**
     * Rest constructor.
     */
    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
        add_filter( 'rest_post_dispatch', array( $this, 'plain_error_messages' ), 10, 3 );
    }

    /**
     * Error messages are HTML-escaped where they are made (`esc_html__()`, `esc_html()` when an exception is thrown),
     * because a message can also end up on an HTML page. A REST response is JSON, read as text by the admin, the
     * storefront, the SDK and other clients, so for this plugin's own routes the escaping is undone here: a shopper
     * sees "Ada's mug", not "Ada&#039;s mug". Nothing reads these messages as HTML.
     *
     * @param \WP_HTTP_Response $response The response about to be sent.
     * @param \WP_REST_Server   $server   The REST server.
     * @param \WP_REST_Request  $request  The request.
     * @return \WP_HTTP_Response
     */
    public function plain_error_messages( $response, $server, $request ) {
        unset( $server );

        if ( ! $response instanceof \WP_HTTP_Response || $response->get_status() < 400 || ! $request instanceof \WP_REST_Request ) {
            return $response;
        }

        if ( 0 !== strpos( ltrim( $request->get_route(), '/' ), VuloCart()->rest_namespace . '/' ) ) {
            return $response;
        }

        $data = $response->get_data();

        if ( ! is_array( $data ) || ! isset( $data['message'] ) || ! is_string( $data['message'] ) ) {
            return $response;
        }

        $data['message'] = wp_specialchars_decode( $data['message'], ENT_QUOTES );

        if ( isset( $data['additional_errors'] ) && is_array( $data['additional_errors'] ) ) {
            foreach ( $data['additional_errors'] as $index => $error ) {
                if ( is_array( $error ) && isset( $error['message'] ) && is_string( $error['message'] ) ) {
                    $data['additional_errors'][ $index ]['message'] = wp_specialchars_decode( $error['message'], ENT_QUOTES );
                }
            }
        }

        $response->set_data( $data );

        return $response;
    }

    /**
     * Instantiates every controller (own + filtered-in) and registers its
     * routes. A filtered-in controller that isn't already an instance, or
     * doesn't extend \WP_REST_Controller, is silently skipped.
     *
     * @return void
     */
    public function register_routes(): void {
        $this->controllers = array(
            'products'      => new Controllers\Products(),
            'modules'        => new Controllers\Modules(),
            'settings'       => new Controllers\Settings(),
            'setup'          => new Controllers\Setup(),
            'terms'          => new Controllers\Terms(),
            'attributes'     => new Controllers\Attributes(),
            'inventory'      => new Controllers\Inventory(),
            'dashboard'      => new Controllers\Dashboard(),
            'reports'        => new Controllers\Reports(),
            'product_types' => new Controllers\ProductTypes(),
            'checkout'       => new Controllers\Checkout(),
            'sdk'            => new Controllers\Sdk(),
            'migration'      => new \VuloCart\Migration\Rest(),
            'logs'           => new LogsController( \VuloCart()->logger, \VuloCart()->rest_namespace ),
        );

        $extra_controllers = apply_filters( 'vulocart_rest_controllers', array() );

        foreach ( $extra_controllers as $key => $controller ) {
            if ( $controller instanceof \WP_REST_Controller ) {
                $this->controllers[ $key ] = $controller;
            }
        }

        foreach ( $this->controllers as $controller ) {
            $controller->register_routes();
        }
    }
}
