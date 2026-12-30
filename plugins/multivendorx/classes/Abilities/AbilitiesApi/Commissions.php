<?php
/**
 * MultiVendorX Commission Abilities controller.
 *
 * @package MultiVendorX
 */

namespace MultiVendorX\Abilities\AbilitiesApi;

use MultiVendorX\Commission\CommissionUtil;
use MultiVendorX\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Commission Abilities controller.
 *
 * @class       Commissions class
 * @version     5.0.22
 * @author      MultiVendorX
 */
class Commissions {

    /**
     * Register MultiVendorX commission abilities.
     *
     * @return void
     */
    public function register_abilities() {
        // The Abilities API ships with WordPress 6.9.
        if ( ! function_exists( 'wp_register_ability' ) ) {
            return;
        }

        wp_register_ability(
            'multivendorx/get-commission-summary',
            array(
                'label'               => __( 'Get Commission Summary', 'dc-woocommerce-multi-vendor' ),
                'description'         => __( 'Commission summary for a specific store, or every store when store_id is omitted.', 'dc-woocommerce-multi-vendor' ),
                'category'            => 'multivendorx',
                'input_schema'        => array(
                    'type'       => 'object',
                    'properties' => array(
                        'store_id'   => array(
                            'type'        => 'integer',
                            'description' => __( 'Store ID. Omit for every store (admin only).', 'dc-woocommerce-multi-vendor' ),
                        ),
                        'start_date' => array(
                            'type'        => 'string',
                            'description' => __( 'Start date (Y-m-d).', 'dc-woocommerce-multi-vendor' ),
                        ),
                        'end_date'   => array(
                            'type'        => 'string',
                            'description' => __( 'End date (Y-m-d).', 'dc-woocommerce-multi-vendor' ),
                        ),
                    ),
                ),
                'output_schema'       => array( 'type' => 'object' ),
                'execute_callback'    => array( $this, 'get_commission_summary' ),
                'permission_callback' => static function ( $input ) {
                    return Utill::store_permissions_check( $input, 'view_commission_history' );
                },
                'meta'                => array( 'public' => true ),
            )
        );
    }

    /**
     * Retrieve a commission summary - a specific store's, or every store's.
     *
     * @param array $input Ability input.
     * @return array
     */
    public function get_commission_summary( $input ) {
        $input['store_id'] = Utill::resolve_ability_store_id( $input );

        $args = array_filter(
            array(
                'start_date' => $input['start_date'] ?? null,
                'end_date'   => $input['end_date'] ?? null,
            )
        );

        $response = CommissionUtil::get_commission_summary_for_store( (int) $input['store_id'], false, false, 3, $args );

        return Utill::ability_response( $response );
    }
}
