<?php
/**
 * Settings class file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI\Controllers;

use VuloCart\RestAPI\Routes;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * `GET` / `POST /vulocart/v1/settings`: reads and saves the settings shown on src/pages/Settings/Settings.tsx.
 *
 * Settings are stored as one flat option (`Utill::SETTINGS_KEY`). `update_item()` merges the submitted `{ setting,
 * settingName }` subset into the stored option instead of replacing it, because the settings screens save one field
 * at a time.
 *
 * @class       Settings class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Settings extends \WP_REST_Controller {

    use Routes;

    /**
     * REST base for this controller's routes.
     *
     * @var string
     */
    protected $rest_base = 'settings';

    /**
     * Registers this controller's REST routes.
     *
     * @return void
     */
    public function register_routes() {
        $this->add_routes(
            array(
                array( \WP_REST_Server::READABLE, '/' . $this->rest_base, 'get_items', 'permissions_check' ),
                array( \WP_REST_Server::EDITABLE, '/' . $this->rest_base, 'update_item', 'permissions_check' ),
            )
        );
    }

    /**
     * Checks whether the current user can view/edit settings.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return bool
     */
    public function permissions_check( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        return current_user_can( 'manage_options' );
    }

    /**
     * Settings typed in a textarea, whose line breaks are kept.
     *
     * @var string[]
     */
    const MULTILINE_KEYS = array( 'bank_transfer_instructions', 'local_pickup_details' );

    /**
     * Number separators, where a space is a real choice: kept as typed, up to three characters.
     *
     * @var string[]
     */
    const SEPARATOR_KEYS = array( 'thousand_separator', 'decimal_separator' );

    /**
     * Returns the stored settings, merged over the defaults.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_items( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        /**
         * `vulocart_settings_defaults` - what the settings screen shows for a module's own settings until they are saved.
         *
         * @param array<string, mixed> $defaults Value by setting key.
         */
        $settings = Utill::settings() + (array) apply_filters( 'vulocart_settings_defaults', array() );

        // Customer and Payment are always part of checkout; a stored list (disabled boxes are never posted back) may
        // lack them, which would draw those two boxes unticked.
        if ( isset( $settings['checkout_steps'] ) && is_array( $settings['checkout_steps'] ) ) {
            $settings['checkout_steps'] = array_values( array_unique( array_merge( array( 'customer' ), $settings['checkout_steps'], array( 'payment' ) ) ) );
        }

        return rest_ensure_response( $settings );
    }

    /**
     * Merges the posted field subset into the stored settings.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function update_item( $request ) {
        $fields = $request->get_param( 'setting' );

        // Fall back to treating the whole body as the field set when no
        // `setting` wrapper is present (a direct API call rather than
        // InputRenderer's own auto-save) - still merged, never a
        // wholesale replace either way.
        if ( ! is_array( $fields ) ) {
            $fields = $request->get_json_params();
        }

        if ( ! is_array( $fields ) ) {
            $fields = array();
        }

        $sanitized = array();

        foreach ( $fields as $key => $value ) {
            $key = sanitize_key( (string) $key );

            if ( in_array( $key, self::SEPARATOR_KEYS, true ) && is_scalar( $value ) ) {
                $sanitized[ $key ] = mb_substr( (string) preg_replace( '/[<>&"\'\r\n\t]/', '', (string) $value ), 0, 3 );
                continue;
            }

            $sanitized[ $key ] = in_array( $key, self::MULTILINE_KEYS, true ) && is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : $this->sanitize_field_value( $value );
        }

        $updated = array_merge( Utill::settings(), $sanitized );

        update_option( Utill::SETTINGS_KEY, $updated );

        /**
         * Fires after the settings were saved, so a plugin can react (VuloCart Pro keeps its modules in step with them).
         *
         * @param array $updated The full stored settings.
         */
        do_action( 'vulocart_settings_updated', $updated );

        return rest_ensure_response(
            array(
                'success' => true,
                'message' => __( 'Settings saved.', 'vulocart' ),
            )
        );
    }

    /**
     * Sanitizes one posted field value, array-aware.
     *
     * `type: 'checkbox', look: 'toggle'` fields (src/components/Settings/*.ts) post an
     * array (zyra's MultiCheckboxInput - the selected option's own value
     * when on, `[]` when off; Utill::SETTINGS_DEFAULTS' docblock explains
     * why this isn't a literal bool). Casting an array straight to string
     * (the previous, scalar-only version of this method) silently
     * corrupted every toggle field into the literal string `"Array"` on
     * first save - caught live via a real save/reload round trip on the
     * Email/MCP tabs.
     *
     * @param mixed $value Raw posted value for one field.
     * @return string|string[]
     */
    private function sanitize_field_value( $value ) {
        if ( is_array( $value ) ) {
            return array_values( array_map( 'sanitize_text_field', array_map( 'strval', $value ) ) );
        }

        return sanitize_text_field( (string) $value );
    }
}
