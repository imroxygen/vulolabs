<?php
/**
 * Setup class file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI\Controllers;

use VuloCart\Setup as SetupService;

defined( 'ABSPATH' ) || exit;

/**
 * The setup wizard's routes, all for administrators:
 *
 * - `GET /setup`: whether setup is finished, and the store's pages.
 * - `POST /setup/pages`: creates the missing pages named in `pages`.
 * - `POST /setup/done`: marks setup finished, so the Dashboard stops offering the wizard.
 *
 * @class       Setup class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Setup extends \WP_REST_Controller {

    /**
     * REST base for this controller's routes.
     *
     * @var string
     */
    protected $rest_base = 'setup';

    /**
     * Registers this controller's REST routes.
     *
     * @return void
     */
    public function register_routes() {
        $namespace = VuloCart()->rest_namespace;

        register_rest_route(
            $namespace,
            '/' . $this->rest_base,
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_state' ),
                'permission_callback' => array( $this, 'permissions_check' ),
            )
        );

        register_rest_route(
            $namespace,
            '/' . $this->rest_base . '/pages',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'create_pages' ),
                'permission_callback' => array( $this, 'permissions_check' ),
                'args'                => array(
                    'pages' => array(
                        'type'     => 'array',
                        'required' => true,
                        'items'    => array(
                            'type' => 'string',
                            'enum' => array( 'shop', 'cart', 'checkout', 'account' ),
                        ),
                    ),
                ),
            )
        );

        register_rest_route(
            $namespace,
            '/' . $this->rest_base . '/done',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'finish' ),
                'permission_callback' => array( $this, 'permissions_check' ),
            )
        );
    }

    /**
     * Checks whether the current user can set up the store.
     *
     * @return bool
     */
    public function permissions_check() {
        return current_user_can( 'manage_options' );
    }

    /**
     * Returns how far the store is set up.
     *
     * @return \WP_REST_Response
     */
    public function get_state() {
        return rest_ensure_response(
            array(
                'done'  => SetupService::is_done(),
                'pages' => VuloCart()->setup->pages(),
            )
        );
    }

    /**
     * Creates the chosen pages.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function create_pages( $request ) {
        $result = VuloCart()->setup->create_pages( (array) $request->get_param( 'pages' ) );

        return is_wp_error( $result ) ? $result : $this->get_state();
    }

    /**
     * Marks setup finished.
     *
     * @return \WP_REST_Response
     */
    public function finish() {
        update_option( SetupService::DONE_OPTION, true );

        return $this->get_state();
    }
}
