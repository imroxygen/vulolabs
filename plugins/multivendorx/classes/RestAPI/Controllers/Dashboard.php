<?php
/**
 * Class Dashboard
 *
 * @package MultiVendorX
 */

namespace MultiVendorX\RestAPI\Controllers;

use MultiVendorX\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * MultiVendorX REST API Dashboard Controller.
 *
 * @class       Dashboard class
 * @version     5.0.0
 * @author      MultiVendorX
 */
class Dashboard extends \WP_REST_Controller {

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'dashboard-menu';

    /**
     * Register the routes for the objects of the controller.
     */
    public function register_routes() {
        register_rest_route(
            MultiVendorX()->rest_namespace,
            '/' . $this->rest_base,
            array(
                array(
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_items' ),
                    'permission_callback' => array( $this, 'multivendorx_get_items_permissions_check' ),
                ),
            )
        );
    }

    /**
     * Check if a given request has access to get items.
     *
     * @param object $request Full details about the request.
     */
    public function multivendorx_get_items_permissions_check( $request ) {
        return Utill::current_user_has_capability( array( 'create_stores' ) );
    }

    /**
     * Get all items.
     *
     * @param object $request Full details about the request.
     */
    public function get_items( $request ) {
        $menu_only = $request->get_param( 'menuOnly' );

        $endpoints = $this->all_endpoints( $menu_only );

        $other_endpoints = apply_filters(
            'multivendorx_dashboard_other_endpoints',
            array(
                'profile'            => array(
                    'name'       => '',
                    'icon'       => '',
                    'slug'       => 'profile',
                    'submenu'    => array(),
                    'capability' => array( 'read_products', 'read_shop_earning', 'view_transactions', 'edit_withdrawl_request' ),
                    'filename'   => 'profile',
                ),
                'view-notifications' => array(
                    'name'       => '',
                    'icon'       => '',
                    'slug'       => 'view-notifications',
                    'submenu'    => array(),
                    'capability' => array( 'read_products' ),
                    'filename'   => 'view-notifications',
                ),
                'setup-wizard'       => array(
					'name'       => '',
					'icon'       => '',
					'slug'       => 'setup-wizard',
					'submenu'    => array(),
					'capability' => array( 'read_products' ),
					'filename'   => 'setup-wizard',
				),
            )
        );

        if ( ! $menu_only ) {
            $endpoints = array_merge( $endpoints, $other_endpoints );
        }
        return rest_ensure_response( $endpoints );
    }

    /**
     * Get all endpoints.
     *
     * @param bool $menu_only Whether the function is called from the admin settings or the dashboard.
     * @return array
     */
    public function all_endpoints( $menu_only = false ) {
        // Default endpoints.
        $all_endpoints = array(
            'dashboard'     => array(
                'name'       => __( 'Dashboard', 'dc-woocommerce-multi-vendor' ),
                'icon'       => 'module',
                'slug'       => '',
                'submenu'    => array(),
                'capability' => array( 'create_stores', 'manage_store_settings' ),
            ),
            'products'      => array(
                'name'       => __( 'Products', 'dc-woocommerce-multi-vendor' ),
                'slug'       => 'products',
                'icon'       => 'single-product',
                'submenu'    => array(),
                'capability' => array( 'read_products', 'add_products', 'publish_products', 'edit_published_products', 'upload_files' ),
            ),
            'coupons'       => array(
                'name'       => __( 'Coupons', 'dc-woocommerce-multi-vendor' ),
                'slug'       => 'coupons',
                'icon'       => 'coupon',
                'capability' => array( 'read_shop_coupons', 'add_shop_coupons', 'publish_coupons' ),
            ),
            'sales'         => array(
                'name'       => __( 'Sales', 'dc-woocommerce-multi-vendor' ),
                'slug'       => 'sales',
                'icon'       => 'sales',
                'submenu'    => array(
                    array(
                        'key'        => 'orders',
                        'name'       => __( 'Orders', 'dc-woocommerce-multi-vendor' ),
                        'slug'       => 'orders',
                        'capability' => array( 'view_shop_orders', 'edit_shop_orders', 'delete_shop_orders', 'add_shop_orders_note' ),
                    ),
                    array(
                        'key'        => 'refund',
                        'name'       => __( 'Refund', 'dc-woocommerce-multi-vendor' ),
                        'slug'       => 'refund',
                        'capability' => array( 'view_shop_orders', 'edit_shop_orders' ),
                        'module'     => array( 'marketplace-refund' ),
                    ),
                    array(
                        'key'        => 'commissions',
                        'name'       => __( 'Commissions', 'dc-woocommerce-multi-vendor' ),
                        'slug'       => 'commissions',
                        'capability' => array( 'view_commission_history' ),
                    ),
                ),
                'capability' => array( 'view_shop_orders', 'view_commission_history' ),

            ),
            'wallet'        => array(
                'name'       => __( 'Wallet', 'dc-woocommerce-multi-vendor' ),
                'icon'       => 'wallet',
                'slug'       => 'wallet',
                'submenu'    => array(
                    array(
                        'key'        => 'transactions',
                        'name'       => __( 'Transactions', 'dc-woocommerce-multi-vendor' ),
                        'slug'       => 'transactions',
                        'capability' => array( 'read_shop_earning', 'view_transactions' ),
                    ),
                    array(
                        'key'        => 'withdrawals',
                        'name'       => __( 'Withdrawals', 'dc-woocommerce-multi-vendor' ),
                        'slug'       => 'withdrawals',
                        'capability' => array( 'read_shop_earning', 'edit_withdrawl_request' ),
                    ),
                ),
                'capability' => array( 'edit_withdrawl_request' ),
            ),

            'store_support' => array(
                'name'    => __( 'Store Support', 'dc-woocommerce-multi-vendor' ),
                'icon'    => 'customer-service',
                'slug'    => 'store-support',
                'submenu' => array(
                    array(
                        'key'        => 'support-tickets',
                        'name'       => __( 'Support Tickets', 'dc-woocommerce-multi-vendor' ),
                        'slug'       => 'support-tickets',
                        'capability' => array( 'view_support_tickets', 'reply_support_tickets' ),
                        'module'     => array( 'store-support' ),
                    ),
                    array(
                        'key'        => 'customer-questions',
                        'name'       => __( 'Product Questions', 'dc-woocommerce-multi-vendor' ),
                        'slug'       => 'customer-questions',
                        'capability' => array( 'view_customer_questions', 'reply_customer_questions','store_support' ),
                        'module'     => array( 'customer-queries' ),
                    ),
                    array(
                        'key'        => 'store-followers',
                        'name'       => __( 'Followers', 'dc-woocommerce-multi-vendor' ),
                        'slug'       => 'store-followers',
                        'capability' => array( 'view_store_followers','store_support' ),
                        'module'     => array( 'follow-store' ),
                    ),
                    array(
                        'key'        => 'store-review',
                        'name'       => __( 'Customer Reviews', 'dc-woocommerce-multi-vendor' ),
                        'slug'       => 'store-review',
                        'capability' => array( 'view_store_reviews', 'reply_store_reviews','store_support' ),
                        'module'     => array( 'store-review' ),
                    ),
                ),
            ),
            'resources'     => array(
                'name'       => __( 'Resources', 'dc-woocommerce-multi-vendor' ),
                'icon'       => 'resources',
                'slug'       => 'resources',
                'submenu'    => array(
                    array(
                        'key'        => 'documentation',
                        'name'       => __( 'Documentation', 'dc-woocommerce-multi-vendor' ),
                        'slug'       => 'documentation',
                        'capability' => array( 'view_documentation' ),
                        'module'     => array( 'knowledgebase' ),
                    ),
                    array(
                        'key'        => 'tools',
                        'name'       => __( 'Tools', 'dc-woocommerce-multi-vendor' ),
                        'slug'       => 'tools',
                        'capability' => array( 'access_tools' ),
                    ),
                ),
                'capability' => array( 'view_documentation' ),
            ),
            'settings'      => array(
                'name'       => __( 'Settings', 'dc-woocommerce-multi-vendor' ),
                'slug'       => 'settings',
                'icon'       => 'setting',
                'capability' => array( 'manage_store_settings' ),
            ),
        );

        $saved_endpoints = MultiVendorX()->setting->get_setting( 'menu_manager' );

        if ( $menu_only && ! empty( $saved_endpoints ) ) {
            return $saved_endpoints;
        }

        if ( is_array( $saved_endpoints ) ) {
            $visible_endpoints = array();
            foreach ( $saved_endpoints as $key => $endpoint ) {
                if ( ! empty( $endpoint['visible'] && $endpoint['visible'] ) ) {
                    $visible_endpoints[ $key ] = array_merge(
                        $all_endpoints[ $key ] ?? array(),
                        $endpoint
                    );
                }
            }
            return $visible_endpoints;
        }

        return apply_filters( 'multivendorx_dashboard_menu', $all_endpoints );
    }
}
