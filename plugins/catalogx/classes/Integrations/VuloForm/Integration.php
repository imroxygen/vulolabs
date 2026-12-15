<?php
/**
 * Integration class file.
 *
 * @package CatalogX
 */

namespace CatalogX\Integrations\VuloForm;

use VuloLabs\Integrations\VuloFormIntegration;

defined( 'ABSPATH' ) || exit;

/**
 * Wires VuloForm in as the enquiry form builder, when VuloForm happens to be active. CatalogX
 * never installs/activates VuloForm itself -- the plain name/email fields work without it, and
 * the admin opts in via the "Install VuloForm" prompt on the Enquiry form settings tab.
 */
class Integration extends VuloFormIntegration {

    /**
     * Integration constructor.
     */
    public function __construct() {
        new Templates();

        add_action( 'vuloform_submission_created', array( $this, 'maybe_create_enquiry' ), 10, 3 );
    }

    /**
     * The install-state/form-id data the Enquiry form settings tab's `FormPreview` needs,
     * localized into `catalogxAppLocalizer` rather than fetched over REST.
     *
     * @return array {installed, plugin_url, can_activate, form_id}
     */
    public static function get_admin_localize_data() {
        return self::build_install_state( array( Migration::class, 'ensure_form' ) );
    }

    /**
     * @param int   $submission_id VuloForm submission id (unused -- matching is on form id).
     * @param array $values         Field key => submitted value.
     * @param array $form           The VuloForm form (id, title, status, schema, ...).
     * @return void
     */
    public function maybe_create_enquiry( $submission_id, $values, $form ) {
        $configured_form_id = (int) CatalogX()->setting->get_setting( 'vuloform_enquiry_form_id', 0 );

        if ( ! $configured_form_id || $configured_form_id !== (int) $form['id'] ) {
            return;
        }

        $product_id = isset( $values['product_id'] ) ? sanitize_text_field( (string) $values['product_id'] ) : 0;

        $body = array(
            'productId' => $product_id,
            'quantity'  => isset( $values['quantity'] ) ? absint( $values['quantity'] ) : 1,
        );

        foreach ( $values as $key => $value ) {
            if ( ! in_array( $key, array( 'product_id', 'quantity' ), true ) ) {
                $body[ $key ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $value;
            }
        }

        $request = new \WP_REST_Request( 'POST', '/' . CatalogX()->rest_namespace . '/enquiries' );
        // No X-WP-Nonce header available here, so issue one for this same request.
        $request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
        $request->set_body_params( $body );

        $response = rest_do_request( $request );

        if ( $response->is_error() ) {
            CatalogX()->logger->log( $response->as_error() );
        }

        CatalogX()->logger->log_advanced(
            'Enquiry submission ' . ( $response->is_error() ? 'failed' : 'created' ),
            array(
                'form_id'    => $form['id'],
                'product_id' => $product_id,
                'success'    => ! $response->is_error(),
            )
        );
    }
}
