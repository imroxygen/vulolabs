<?php
/**
 * MultiVendorX Store Review Abilities.
 *
 * @package MultiVendorX
 */

namespace MultiVendorX\StoreReview;

use MultiVendorX\Store\StoreUtil;
use MultiVendorX\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Store Review Abilities. Registered on the shared 'multivendorx' category, only while this module is active.
 *
 * @class       Abilities class
 * @version     5.0.22
 * @author      MultiVendorX
 */
class Abilities {

    /**
     * Abilities constructor.
     */
    public function __construct() {
        add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
    }

    /**
     * Register store-review abilities.
     *
     * @return void
     */
    public function register_abilities() {
        // The Abilities API ships with WordPress 6.9.
        if ( ! function_exists( 'wp_register_ability' ) ) {
            return;
        }

        wp_register_ability(
            'multivendorx/get-reviews',
            array(
                'label'               => __( 'Get Reviews', 'dc-woocommerce-multi-vendor' ),
                'description'         => __( 'Reviews for a specific store, or every store when store_id is omitted.', 'dc-woocommerce-multi-vendor' ),
                'category'            => 'multivendorx',
                'input_schema'        => array(
                    'type'       => 'object',
                    'properties' => array(
                        'store_id' => array(
                            'type'        => 'integer',
                            'description' => __( 'Store ID. Omit for every store (admin only).', 'dc-woocommerce-multi-vendor' ),
                        ),
                        'limit'    => array(
                            'type'        => 'integer',
                            'description' => __( 'Number of reviews to return.', 'dc-woocommerce-multi-vendor' ),
                        ),
                    ),
                ),
                'output_schema'       => array( 'type' => 'array' ),
                'execute_callback'    => array( $this, 'get_reviews' ),
                'permission_callback' => static function ( $input ) {
                    return Utill::store_permissions_check( $input, 'view_store_reviews' );
                },
                'meta'                => array( 'public' => true ),
            )
        );

        wp_register_ability(
            'multivendorx/reply-to-store-review',
            array(
                'label'               => __( 'Reply To Store Review', 'dc-woocommerce-multi-vendor' ),
                'description'         => __( 'Reply to a customer review on a store.', 'dc-woocommerce-multi-vendor' ),
                'category'            => 'multivendorx',
                'input_schema'        => array(
                    'type'                 => 'object',
                    'properties'           => array(
                        'id'    => array(
                            'type'        => 'integer',
                            'description' => __( 'Review ID.', 'dc-woocommerce-multi-vendor' ),
                        ),
                        'reply' => array(
                            'type'        => 'string',
                            'description' => __( 'Reply text.', 'dc-woocommerce-multi-vendor' ),
                        ),
                    ),
                    'required'             => array( 'id', 'reply' ),
                    'additionalProperties' => false,
                ),
                'output_schema'       => array( 'type' => 'boolean' ),
                'execute_callback'    => array( $this, 'reply_to_store_review' ),
                'permission_callback' => array( $this, 'review_permissions_check' ),
                'meta'                => array( 'public' => true ),
            )
        );
    }

    /**
     * Check whether the current user can manage the review's store.
     *
     * @param array $input Ability input.
     * @return bool
     */
    public function review_permissions_check( $input ) {
        $reviews = Util::query_reviews( array( 'review_id' => (int) ( $input['id'] ?? 0 ) ) );
        $review  = reset( $reviews );

        return $review && StoreUtil::current_user_can_manage_store( $review['store_id'] ?? 0 );
    }

    /**
     * Retrieve reviews - a specific store's, or every store's.
     *
     * @param array $input Ability input.
     * @return array|\WP_Error
     */
    public function get_reviews( $input ) {
        $input['store_id'] = Utill::resolve_ability_store_id( $input );

        $response = Module::init()->rest->prepare_get_items_response( (array) $input );

        return Utill::ability_response( $response );
    }

    /**
     * Reply to a store review.
     *
     * @param array $input Ability input.
     * @return bool|\WP_Error
     */
    public function reply_to_store_review( $input ) {
        $id = (int) $input['id'];

        if ( ! Util::query_reviews( array( 'review_id' => $id ) ) ) {
            return new \WP_Error( 'multivendorx_review_not_found', __( 'Review not found.', 'dc-woocommerce-multi-vendor' ) );
        }

        return (bool) Util::update_review(
            $id,
            array(
                'reply'      => sanitize_textarea_field( (string) $input['reply'] ),
                'reply_date' => current_time( 'mysql' ),
            )
        );
    }
}
