<?php
/**
 * Routes trait file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI;

defined( 'ABSPATH' ) || exit;

/**
 * Registers REST routes from a short list, and answers requests to delete. Free's and Pro's controllers use it.
 *
 * @version 1.0.0
 * @author  VuloLabs
 */
trait Routes {

    /**
     * Registers routes in the plugin's namespace.
     *
     *     $this->add_routes(
     *         array(
     *             array( \WP_REST_Server::READABLE, '/things', 'get_items' ),
     *             array( \WP_REST_Server::READABLE, '/things/latest', 'get_latest', '__return_true' ),
     *         )
     *     );
     *
     * A route is for the store's admins unless its fourth part names another check: a method of the class, or
     * `__return_true` for everyone.
     *
     * @param array<int, array{0: string, 1: string, 2: string, 3?: string, 4?: array<string, mixed>}> $routes HTTP methods,
     *                                       path, the method of the class that answers, who may ask, and its arguments.
     * @return void
     */
    protected function add_routes( array $routes ): void {
        foreach ( $routes as $route ) {
            $check = $route[3] ?? 'admin_permissions_check';

            register_rest_route(
                VuloCart()->rest_namespace,
                $route[1],
                array(
                    'methods'             => $route[0],
                    'callback'            => array( $this, $route[2] ),
                    'permission_callback' => '__return_true' === $check ? $check : array( $this, $check ),
                    'args'                => $route[4] ?? array(),
                )
            );
        }
    }

    /**
     * Answers a request to delete something.
     *
     * @param bool   $deleted Whether it was there and is gone.
     * @param string $code    Error code when it was not.
     * @param string $message Error message when it was not.
     * @return \WP_REST_Response|\WP_Error
     */
    protected function deleted( bool $deleted, string $code, string $message ) {
        return $deleted ? rest_ensure_response( array( 'deleted' => true ) ) : new \WP_Error( $code, esc_html( $message ), array( 'status' => 404 ) );
    }
}
