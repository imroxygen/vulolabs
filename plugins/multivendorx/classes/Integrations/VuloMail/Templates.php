<?php
/**
 * Templates class file.
 *
 * @package MultiVendorX
 */

namespace MultiVendorX\Integrations\VuloMail;

defined( 'ABSPATH' ) || exit;

/**
 * Registers MultiVendorX's remaining one-off admin emails with VuloMail.
 */
class Templates {

    const SITE_INFORMATION  = 'multivendorx/site-information';
    // const PLUGIN_DEACTIVATED = 'multivendorx/plugin-deactivated';

    /**
     * Templates constructor.
     */
    public function __construct() {
        add_filter( 'vulomail_email_templates', array( $this, 'add_templates' ) );
        add_filter( 'vulomail_email_template_categories', array( $this, 'add_category' ) );
    }

    /**
     * @param array $templates Existing templates, `plugin/name` => {title, description, category, ...}.
     * @return array
     */
    public function add_templates( $templates ) {
        return array_merge( $templates, self::defaults() );
    }

    /**
     * @param array $categories Existing categories, slug => label.
     * @return array
     */
    public function add_category( $categories ) {
        $categories['multivendorx'] = __( 'MultiVendorX', 'dc-woocommerce-multi-vendor' );

        return $categories;
    }

    /**
     * The default subject/content for every email `Integration::send()` knows how to send -- used
     * to register them with VuloMail, and as the fallback when VuloMail isn't active.
     *
     * @return array `plugin/name` => {title, description, category, group, recipients, subject, content}
     */
    public static function defaults() {
        return array(
            self::SITE_INFORMATION   => array(
                'title'       => __( 'Site information shared', 'dc-woocommerce-multi-vendor' ),
                'description' => __( 'Sent to the site owner after they agree to share site information and usage data on plugin deactivation.', 'dc-woocommerce-multi-vendor' ),
                'category'    => 'multivendorx',
                'group'       => __( 'Deactivation', 'dc-woocommerce-multi-vendor' ),
                'recipients'  => array( 'customer' ),
                'subject'     => __( 'Thanks for sharing your site information, {user_name}', 'dc-woocommerce-multi-vendor' ),
                'content'     => '<h2>' . esc_html__( 'Thank you!', 'dc-woocommerce-multi-vendor' ) . '</h2><p>' . esc_html__( 'We received your site information and usage data. As a thank you, we have created a discount coupon for your next purchase.', 'dc-woocommerce-multi-vendor' ) . '</p><p>' . esc_html__( 'This was sent to {user_email}.', 'dc-woocommerce-multi-vendor' ) . '</p>',
            ),
        );
    }
}
