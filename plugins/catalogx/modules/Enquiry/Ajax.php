<?php
/**
 * Enquiry module Ajax class file
 *
 * @package CatalogX
 */

namespace CatalogX\Enquiry;

/**
 * CatalogX Enquiry Module Ajax class
 *
 * @class       Ajax class
 * @version     6.0.0
 * @author      MultiVendorX
 */
class Ajax {
    /**
     * Ajax class constructor function.
     */
    public function __construct() {
        add_action( 'wp_ajax_catalogx_add_variation_for_enquiry_mail', array( $this, 'add_variation_for_enquiry_mail' ) );
		add_action( 'wp_ajax_nopriv_catalogx_add_variation_for_enquiry_mail', array( $this, 'add_variation_for_enquiry_mail' ) );
    }

    /**
     * Handle Ajax request to store variation data for enquiry mail.
     *
     * @return void
     */
    public function add_variation_for_enquiry_mail() {
        if ( ! check_ajax_referer( 'catalogx-enquiry-frontend-script', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Security check failed.', 'woocommerce-catalog-enquiry' ) ), 403 );
        }

        $product_id = filter_input( INPUT_POST, 'product_id', FILTER_VALIDATE_INT );

        if ( $product_id && WC()->session ) {
            $variation_payload = (array) filter_input( INPUT_POST, 'variation_payload', FILTER_SANITIZE_FULL_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY );
            $variation_list    = array();

            foreach ( $variation_payload as $attribute => $value ) {
                if ( is_scalar( $value ) ) {
                    $variation_list[ sanitize_text_field( (string) $attribute ) ] = sanitize_text_field( html_entity_decode( (string) $value, ENT_QUOTES, 'UTF-8' ) );
                }
            }

            WC()->session->set( 'catalogx_variation_list', $variation_list );
        }
        wp_die();
    }
}
