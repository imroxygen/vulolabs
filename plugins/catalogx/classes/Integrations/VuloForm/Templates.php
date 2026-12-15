<?php
/**
 * Templates class file.
 *
 * @package CatalogX
 */

namespace CatalogX\Integrations\VuloForm;

defined( 'ABSPATH' ) || exit;

/**
 * CatalogX's starter template for the enquiry form, added via VuloForm's `vuloform_templates` filter.
 */
class Templates {

    const TEMPLATE_ID = 'catalogx_enquiry';

    /**
     * Templates constructor.
     */
    public function __construct() {
        add_filter( 'vuloform_templates', array( $this, 'add_templates' ) );
    }

    /**
     * @param array $templates Existing templates, id => {title, desc, icon, category, schema}.
     * @return array
     */
    public function add_templates( $templates ) {
        if ( ! class_exists( '\VuloForm\Forms\Schema' ) || ! class_exists( '\VuloForm\Forms\Templates' ) ) {
            return $templates;
        }

        $settings                    = \VuloForm\Forms\Schema::default_settings();
        $settings['submit_label']    = __( 'Send enquiry', 'woocommerce-catalog-enquiry' );
        $settings['notifications'][] = \VuloForm\Forms\Templates::admin_notification( 'email' );

        $templates[ self::TEMPLATE_ID ] = array(
            'title'    => __( 'Enquiry form (CatalogX)', 'woocommerce-catalog-enquiry' ),
            'desc'     => __( 'Name, email and a message for a product enquiry.', 'woocommerce-catalog-enquiry' ),
            'icon'     => 'contact-form',
            'category' => __( 'CatalogX', 'woocommerce-catalog-enquiry' ),
            'schema'   => \VuloForm\Forms\Schema::sanitize(
                array(
                    'fields'   => array_merge(
                        array(
                            array(
                                'type'     => 'text',
                                'key'      => 'name',
                                'label'    => __( 'Name', 'woocommerce-catalog-enquiry' ),
                                'required' => true,
                                'default'  => '{user:name}',
                            ),
                            array(
                                'type'     => 'email',
                                'key'      => 'email',
                                'label'    => __( 'Email', 'woocommerce-catalog-enquiry' ),
                                'required' => true,
                                'default'  => '{user:email}',
                            ),
                            array(
                                'type'              => 'phone',
                                'key'               => 'phone',
                                'label'             => __( 'Phone (optional)', 'woocommerce-catalog-enquiry' ),
                                // Without this, VuloForm mishandles the field's nested value as a plain string.
                                'show_country_code' => true,
                            ),
                            array(
                                'type'     => 'textarea',
                                'key'      => 'message',
                                'label'    => __( 'Message', 'woocommerce-catalog-enquiry' ),
                                'required' => true,
                            ),
                        ),
                        self::infrastructure_fields()
                    ),
                    'settings' => $settings,
                )
            ),
        );

        return $templates;
    }

    /**
     * Hidden fields the enquiry flow depends on regardless of which fields the admin put in the
     * form -- `SubmissionBridge`/the embed's `forceHiddenFieldValues()` always look for these by
     * key. Shared with `FieldMapper::schema()` so a form built from a site's legacy field list
     * (which has nothing equivalent to convert) still gets them.
     *
     * @return array
     */
    public static function infrastructure_fields() {
        return array(
            array(
                'type'    => 'hidden',
                'key'     => 'product_id',
                'label'   => __( 'Product', 'woocommerce-catalog-enquiry' ),
                // From the `?product_id=` param the embed call is made with.
                'default' => '{query:product_id}',
            ),
            array(
                'type'    => 'hidden',
                'key'     => 'quantity',
                'label'   => __( 'Quantity', 'woocommerce-catalog-enquiry' ),
                'default' => '{query:quantity}',
            ),
            array(
                'type'    => 'hidden',
                'key'     => 'user_id',
                'label'   => __( 'User', 'woocommerce-catalog-enquiry' ),
                // VuloForm's own submission never carries cookies, so the logged-in
                // user's real id is staged into the page URL at embed time instead.
                'default' => '{query:user_id}',
            ),
        );
    }
}
