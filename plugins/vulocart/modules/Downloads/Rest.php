<?php
/**
 * Rest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Downloads;

use VuloCart\Downloads\Application\PrivateFiles;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads REST controller.
 *
 * - `POST /downloads/upload` (admin): stores a digital product's file in the private folder; the editor saves the
 *   returned `vulocart-private://` reference as the product's `download_url`.
 * - `GET /orders/{id}/downloads` (admin): the order's grants, with counts and expiry.
 * - `POST /downloads/grants/{id}/reset` (admin): gives a grant its downloads and its time back.
 * - `POST /orders/{id}/downloads/resend` (admin): emails the buyer their links again.
 * - `GET /customer/me/downloads` (signed in): the customer's own downloads, with links.
 *
 * @class       Rest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Rest extends \WP_REST_Controller {

    /**
     * Rest constructor.
     */
    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Registers this module's REST routes.
     *
     * @return void
     */
    public function register_routes(): void {
        $namespace = VuloCart()->rest_namespace;

        register_rest_route(
            $namespace,
            '/downloads/upload',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'upload' ),
                'permission_callback' => array( $this, 'admin_permissions_check' ),
            )
        );

        register_rest_route(
            $namespace,
            '/orders/(?P<id>\d+)/downloads',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_order_downloads' ),
                'permission_callback' => array( $this, 'admin_permissions_check' ),
            )
        );

        register_rest_route(
            $namespace,
            '/orders/(?P<id>\d+)/downloads/resend',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'resend' ),
                'permission_callback' => array( $this, 'admin_permissions_check' ),
            )
        );

        register_rest_route(
            $namespace,
            '/downloads/grants/(?P<id>\d+)/reset',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'reset' ),
                'permission_callback' => array( $this, 'admin_permissions_check' ),
            )
        );

        register_rest_route(
            $namespace,
            '/customer/me/downloads',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_my_downloads' ),
                'permission_callback' => 'is_user_logged_in',
            )
        );
    }

    /**
     * Only store admins manage files and grants.
     *
     * @return bool
     */
    public function admin_permissions_check() {
        return current_user_can( 'manage_options' );
    }

    /**
     * Stores an uploaded file privately.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function upload( $request ) {
        $files = $request->get_file_params();

        if ( empty( $files['file'] ) || ! is_array( $files['file'] ) ) {
            return new \WP_Error( 'vulocart_upload_missing', __( 'Choose a file to upload.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $stored = PrivateFiles::store_upload( $files['file'] );

        return is_wp_error( $stored ) ? $stored : rest_ensure_response( $stored );
    }

    /**
     * Lists an order's grants for the admin (no links: those belong to the buyer).
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_order_downloads( $request ) {
        $service = VuloCart()->download_service;
        $grants  = $service->for_order( absint( $request->get_param( 'id' ) ) );

        return rest_ensure_response( array_map( fn( $grant ) => $service->present( $grant, false ), $grants ) );
    }

    /**
     * Resets one grant.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function reset( $request ) {
        $service = VuloCart()->download_service;
        $grant   = $service->reset( absint( $request->get_param( 'id' ) ) );

        if ( ! $grant ) {
            return new \WP_Error( 'vulocart_download_not_found', __( 'Download not found.', 'vulocart' ), array( 'status' => 404 ) );
        }

        return rest_ensure_response( $service->present( $grant, false ) );
    }

    /**
     * Emails the buyer their links again.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function resend( $request ) {
        $order = VuloCart()->order_service->get_order( absint( $request->get_param( 'id' ) ) );

        if ( ! $order ) {
            return new \WP_Error( 'vulocart_order_not_found', __( 'Order not found.', 'vulocart' ), array( 'status' => 404 ) );
        }

        if ( ! VuloCart()->download_service->email_links( $order ) ) {
            return new \WP_Error( 'vulocart_download_resend_failed', __( 'The email could not be sent: the order has no email address or no downloads that still work.', 'vulocart' ), array( 'status' => 400 ) );
        }

        return rest_ensure_response( array( 'sent' => true ) );
    }

    /**
     * The signed-in customer's own downloads.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_my_downloads( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $user    = wp_get_current_user();
        $service = VuloCart()->download_service;
        $grants  = $service->for_customer( (int) $user->ID, (string) $user->user_email );

        return rest_ensure_response( array_map( fn( $grant ) => $service->present( $grant, true ), $grants ) );
    }
}
