<?php
/**
 * MultiVendorX Abilities API
 *
 * @package MultiVendorX
 */

namespace MultiVendorX\Abilities;

use MultiVendorX\Abilities\AbilitiesApi\Stores;
use MultiVendorX\Abilities\AbilitiesApi\Commissions;
use MultiVendorX\Abilities\AbilitiesApi\Transactions;
use MultiVendorX\Utill;
use Automattic\WooCommerce\Abilities\ExtensibleAbilities;
use MultiVendorX\Store\StoreUtil;

defined( 'ABSPATH' ) || exit;

/**
 * MultiVendorX Abilities main class.
 *
 * @class       Abilities class
 * @version     5.0.22
 * @author      MultiVendorX
 */
class Abilities {

    /**
     * Container for all abilities controller classes.
     *
     * @var array
     */
    private $container = array();

    /**
     * Abilities constructor.
     */
    public function __construct() {
        $this->init_classes();

        add_action( 'wp_abilities_api_categories_init', array( $this, 'register_categories' ) );
        add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
        add_action( 'woocommerce_extensible_abilities_init', array( $this, 'multivendorx_register_store_filters' ) );
        add_filter( 'wp_ability_normalize_input', array( $this, 'multivendorx_validate_store_filters' ), 10, 2);
    }

    /**
     * Initialize all abilities controller classes.
     *
     * @return void
     */
    public function init_classes() {
        $this->container = array(
            'store'       => new Stores(),
            'commission'  => new Commissions(),
            'transaction' => new Transactions(),
        );
    }

    /**
     * Register the MultiVendorX ability category.
     *
     * @return void
     */
    public function register_categories() {
        // The Abilities API ships with WordPress 6.9.
        if ( ! function_exists( 'wp_register_ability_category' ) ) {
            return;
        }

        wp_register_ability_category(
            'multivendorx',
            array(
                'label'       => __( 'MultiVendorX', 'dc-woocommerce-multi-vendor' ),
                'description' => __( 'MultiVendorX marketplace abilities.', 'dc-woocommerce-multi-vendor' ),
            )
        );
    }

    /**
     * Register abilities for each controller in the container.
     *
     * @return void
     */
    public function register_abilities() {
        foreach ( $this->container as $controller ) {
            if ( method_exists( $controller, 'register_abilities' ) ) {
                $controller->register_abilities();
            }
        }
    }

    /**
     * Register MultiVendorX store query filters for WooCommerce abilities.
     *
     * @return void
     */
    public function multivendorx_register_store_filters() {
        foreach ( array( 'product', 'order' ) as $resource ) {
            ExtensibleAbilities::register_query_filter(
                array(
                    'resource'  => $resource,
                    'namespace' => 'multivendorx',
                    'filter'    => 'store_id',
                    'schema' => array(
                        'type'        => 'integer',
                        'description' => 'Optional store ID. Administrators can query all stores or select a specific store. Store owners are restricted to stores they manage.',
                        'default'     => 0,
                    ),
                    'callback'  => array( $this, 'multivendorx_build_store_query_args' ),
                )
            );
        }
    }

    /**
     * Automatically scope WooCommerce product and order queries by store.
     *
     * @param array  $input        Ability input.
     * @param string $ability_name Ability name.
     * @return array
     */
    public function multivendorx_validate_store_filters( $input, $ability_name ) {
        if ( ! in_array( $ability_name, array( 'woocommerce/products-query', 'woocommerce/orders-query' ), true ) ) {
            return $input;
        }

        $args  = $input['filters']['extensions']['multivendorx'] ?? array();
        $store_id = Utill::resolve_ability_store_id( $args );
        
        $input['filters']['extensions']['multivendorx']['store_id'] = $store_id;

        return $input;
    }

    /**
     * Get query arguments scoped to a vendor store.
     *
     * @param int $store_id Vendor store ID.
     * @return array|\WP_Error
     */
    public function multivendorx_build_store_query_args( $store_id ) {

        if( empty( $store_id ) && Utill::current_user_has_capability( array( 'manage_options' ) ) ) {
            return array();
        }

        if ( ! StoreUtil::current_user_can_manage_store( $store_id ) ) {
            return new \WP_Error(
                'multivendorx_store_not_found',
                __( 'Unable to resolve the store.', 'dc-woocommerce-multi-vendor' )
            );
        }

        return array(
            'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- products belong to a store through this meta.
                array(
                    'key'     => Utill::POST_META_SETTINGS['store_id'],
                    'value'   => (string) $store_id,
                    'compare' => '=',
                ),
            ),
        );
    }
}
