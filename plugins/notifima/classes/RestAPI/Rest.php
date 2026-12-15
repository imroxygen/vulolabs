<?php
/**
 * Notifima Rest API
 *
 * @package Notifima
 */

namespace Notifima\RestAPI;

use Notifima\RestAPI\Controllers\Settings;
use Notifima\RestAPI\Controllers\Subscribers;
use Notifima\RestAPI\Controllers\Dashboard;
use Notifima\Utill;
use VuloLabs\Logging\LogsController;


defined( 'ABSPATH' ) || exit;

/**
 * Notifima Main Rest class
 *
 * @version     PRODUCT_VERSION
 * @class       Rest class
 * @author      MultiVendorX
 */
class Rest {

    /**
     * Container for all our classes
     *
     * @var array
     */
    private $container = array();
    /**
     * Constructor
     */
    public function __construct() {
        $this->init_classes();
        add_action( 'rest_api_init', array( $this, 'register_rest_api_routes' ), 10 );
    }

    /**
     * Initialize all REST API controller classes.
     */
    public function init_classes() {
        $this->container = array(
            'settings'   => new Settings(),
            'subscriber' => new Subscribers(),
            'dashboard'  => new Dashboard(),
            'logs'       => new LogsController( Notifima()->logger, Notifima()->rest_namespace ),
        );
    }
    /**
     * Register REST API routes.
     */
    public function register_rest_api_routes() {
        foreach ( $this->container as $controller ) {
            if ( method_exists( $controller, 'register_routes' ) ) {
                $controller->register_routes();
            }
        }

        register_rest_route(
            Notifima()->rest_namespace,
            '/stock-notification-form',
            array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_stock_notification_form' ),
				'permission_callback' => array( $this, 'notifima_permissions_check' ),
			)
        );
    }

    /**
     * Check if a given request has access to get items.
     */
    public function notifima_permissions_check() {
        return Utill::current_user_has_capability( 'manage_options' );
    }

    /**
     * Get stock notification form
     *
     * @param \WP_REST_Request $request The REST request object.
     */
    public function get_stock_notification_form( $request ) {
        $nonce_check = Utill::validate_nonce( $request );

        if ( is_wp_error( $nonce_check ) ) {
            return $nonce_check;
        }
        $product_id = $request->get_param( 'product_id' );

        ob_start();

        try {
            Notifima()->frontend->display_product_subscription_form( intval( $product_id ) );

            return rest_ensure_response( array( 'html' => ob_get_clean() ) );
        } catch ( \Exception $e ) {
            if ( ob_get_level() > 0 ) {
                ob_end_clean();
            }

			return new \WP_Error(
                'server_error',
                __( 'Unexpected server error', 'woocommerce-product-stock-alert' ),
                array( 'status' => 500 )
            );
        }
    }
}
