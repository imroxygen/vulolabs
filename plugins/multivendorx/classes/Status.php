<?php
/**
 * Status class file
 *
 * @package MultiVendorX
 */

namespace MultiVendorX;

defined( 'ABSPATH' ) || exit;

/**
 * MultiVendorX Status.
 *
 * @class       Module class
 * @version     5.0.0
 * @author      MultiVendorX
 */
class Status {

    /**
     * Get system info.
     *
     * @return array
     */
    public static function get_system_info() {

        // Core debug data.
        if ( ! class_exists( 'WP_Debug_Data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-debug-data.php';
        }

        $active_modules = MultiVendorX()->modules->get_active_modules() ?? array();

        $multivendorx = array(
            'label'  => esc_html__( 'MultiVendorX', 'multivendorx' ),
            'fields' => array(
                'version'        => array(
                    'label' => esc_html__( 'Version', 'multivendorx' ),
                    'value' => MultiVendorX()->version,
                ),
                'plugin_plan'    => array(
                    'label' => esc_html__( 'Plugin subscription plan', 'multivendorx' ),
                    'value' => apply_filters( 'multivendorx_current_subscription_plan', __( 'Free', 'multivendorx' ) ),
                ),
                'active_modules' => array(
                    'label' => esc_html__( 'Active modules', 'multivendorx' ),
                    'value' => ! empty( $active_modules ) ? implode( ', ', $active_modules ) : __( 'None', 'multivendorx' ),
                ),
            ),
        );

        $core_data = \WP_Debug_Data::debug_data();

        // Keep only relevant data.
        $core_data = array_intersect_key(
            $core_data,
            array_flip(
                array(
                    'wp-core',
                    'wp-dropins',
                    'wp-active-theme',
                    'wp-parent-theme',
                    'wp-mu-plugins',
                    'wp-plugins-active',
                    'wp-plugins-inactive',
                    'wp-server',
                    'wp-database',
                    'wp-constants',
                    'wp-filesystem',
                )
            )
        );

        // Prepend multivendorx data.
        $core_data = array( 'multivendorx' => $multivendorx ) + $core_data;

        return apply_filters( 'multivendorx_system_info_response', $core_data );
    }
}
