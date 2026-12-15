<?php
/**
 * Integration class file.
 *
 * @package Notifima
 */

namespace Notifima\Integrations\VuloForm;

use Notifima\Utill;
use VuloLabs\Integrations\VuloFormIntegration;
use VuloLabs\Integrations\VuloFormMigration;

defined( 'ABSPATH' ) || exit;

/**
 * Wires VuloForm in as Notifima's subscription form builder, when VuloForm happens to be active,
 * auto-creating the form from the starter template on first use. Notifima never installs/activates
 * VuloForm itself -- the default email field works without it, and the admin opts in via the
 * "Install VuloForm" prompt on the Subscription Form Designer tab. Resolves/auto-creates the form
 * id and localizes the install state for that tab's `FormPreview`.
 */
class Integration extends VuloFormIntegration {

    /**
     * Integration constructor.
     */
    public function __construct() {
        new Templates();

        add_filter( 'notifima_subscribe_form_localize_data', array( $this, 'localize_data' ) );
    }

    /**
     * @param array $data Data already localized to the `subscription` object.
     * @return array
     */
    public function localize_data( $data ) {
        // "Installed" (active) means VuloForm's classes autoload -- they only do while active.
        $data['vuloform_installed']      = class_exists( '\VuloForm\VuloForm' );
        $data['vuloform_form_id']        = (int) Notifima()->setting->get_setting( 'vuloform_subscription_form_id', 0 );
        $data['vuloform_rest_namespace'] = 'vuloform/v1';

        return $data;
    }

    /**
     * The install-state/form-id data the Subscription Form Designer settings tab's `FormPreview`
     * needs, localized into `notifimaAppLocalizer` rather than fetched over REST.
     *
     * @return array {installed, plugin_url, can_activate, form_id}
     */
    public static function get_admin_localize_data() {
        return self::build_install_state( array( self::class, 'resolve_form_id' ) );
    }

    /**
     * The form to use: the one already configured, or a freshly created one from the starter
     * template.
     *
     * @return int 0 on failure.
     */
    public static function resolve_form_id() {
        $stored_id = (int) Notifima()->setting->get_setting( 'vuloform_subscription_form_id', 0 );

        if ( $stored_id && vuloform_get_form( $stored_id ) ) {
            return $stored_id;
        }

        return self::create_default_form();
    }

    /**
     * @return int 0 when VuloForm's template classes aren't available or creation failed.
     */
    private static function create_default_form() {
        $form_id = VuloFormMigration::create_form_from_template( Templates::TEMPLATE_ID );

        if ( $form_id ) {
            // Explicit option key -- Setting::get_option_key() can't find one for a key saved
            // for the first time.
            Notifima()->setting->update_setting(
                'vuloform_subscription_form_id',
                $form_id,
                Utill::NOTIFIMA_SETTINGS['subscription-form-designer']
            );
        }

        return $form_id;
    }
}
