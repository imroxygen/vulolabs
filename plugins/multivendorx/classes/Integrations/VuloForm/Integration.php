<?php
/**
 * Integration class file.
 *
 * @package MultiVendorX
 */

namespace MultiVendorX\Integrations\VuloForm;

use VuloLabs\Integrations\VuloFormIntegration;

defined( 'ABSPATH' ) || exit;

/** Wires VuloForm in as the store registration form builder, when it's active; never installs it. */
class Integration extends VuloFormIntegration {

    /**
     * Integration constructor.
     */
    public function __construct() {
        new Templates();
        new LoginField();

        add_action( 'vuloform_submission_created', array( $this, 'maybe_register_store' ), 10, 4 );
    }

    /**
     * The install-state/form-id data the Registration settings tab's `FormPreview` needs,
     * localized into `appLocalizer` rather than fetched over REST.
     *
     * @return array {installed, plugin_url, can_activate, form_id}
     */
    public static function get_admin_localize_data() {
        return self::build_install_state( array( Migration::class, 'ensure_form' ) );
    }

    /**
     * @param int   $submission_id VuloForm submission id (unused -- matching is on form id).
     * @param array $values        Field key => submitted value.
     * @param array $form          The VuloForm form (id, title, status, schema, ...).
     * @param int   $user_id       `get_current_user_id()` as resolved by `PublicForms::submit()`
     *                             -- 0 unless the embed itself carried a `restNonce` (see
     *                             `Renderer::render()`/`registrationForm.tsx`'s `nonce` prop),
     *                             since VuloForm's submit request otherwise runs fully anonymous.
     * @return void
     */
    public function maybe_register_store( $submission_id, $values, $form, $user_id ) {
        $configured_form_id = (int) MultiVendorX()->setting->get_setting( 'vuloform_store_registration_form_id', 0 );

        if ( ! $configured_form_id || $configured_form_id !== (int) $form['id'] ) {
            return;
        }

        if ( ! $user_id ) {
            MultiVendorX()->logger->log( 'VuloForm store registration submitted while logged out; ignoring.' );
            return;
        }

        $current_user = wp_get_current_user();
        if ( (int) $user_id !== $current_user->ID ) {
            MultiVendorX()->logger->log( 'VuloForm store registration user does not match the current user; ignoring.' );
            return;
        }

        $body = array();

        foreach ( $values as $key => $value ) {
            $body[ $key ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $value;
        }

        // The container caches the user at bootstrap, before REST authentication settles it.
        MultiVendorX()->current_user    = $current_user;
        MultiVendorX()->current_user_id = $current_user->ID;

        $request = new \WP_REST_Request( 'POST', '/' . MultiVendorX()->rest_namespace . '/stores' );
        $request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
        // Matches the header the old FormViewer-based submission sent -- create_item() returns
        // the applicant's own existing registration data under this flag.
        $request->set_header( 'registrations', 'registrations' );
        $request->set_body_params( array( 'formData' => $body ) );

        $response = rest_do_request( $request );

        if ( $response->is_error() ) {
            MultiVendorX()->logger->log( $response->as_error() );
        }
    }
}
