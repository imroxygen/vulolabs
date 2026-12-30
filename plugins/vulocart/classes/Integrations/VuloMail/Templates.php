<?php
/**
 * Templates class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Integrations\VuloMail;

use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Registers every email customers get with VuloMail (`vulomail_email_templates`), so a merchant changes its words and
 * switches it on or off there. The words themselves stay in the code that sends the email, because most depend on the
 * order; in a template they are `{text}`.
 *
 * @class       Templates class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Templates {

    /**
     * Start of every template name in VuloMail, and the category they are listed under.
     */
    const CATEGORY = 'vulocart';

    /**
     * What each `about` adds to the tags of an email. `{text}`, `{subject}` and `{store_name}` work in every email.
     */
    const TAGS = array(
        'name'    => array( '{customer_name}' ),
        'link'    => array( '{link}' ),
        'product' => array( '{product}' ),
        'order'   => array( '{order_number}', '{order_total}', '{order_items}', '{order_link}' ),
    );

    /**
     * Templates constructor.
     */
    public function __construct() {
        add_filter( 'vulomail_email_templates', array( $this, 'add_templates' ) );
        add_filter( 'vulomail_email_template_categories', array( $this, 'add_category' ) );
    }

    /**
     * Adds VuloCart's emails to VuloMail's list.
     *
     * @param array<string, array<string, mixed>> $templates Templates by name.
     * @return array<string, array<string, mixed>>
     */
    public function add_templates( $templates ) {
        return array_merge( (array) $templates, self::defaults() );
    }

    /**
     * Adds VuloCart to the filter above VuloMail's list.
     *
     * @param array<string, string> $categories Names by category.
     * @return array<string, string>
     */
    public function add_category( $categories ) {
        $categories[ self::CATEGORY ] = 'VuloCart';

        return $categories;
    }

    /**
     * The emails this store can send, by id.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function emails(): array {
        $orders = __( 'Orders', 'vulocart' );

        /**
         * `vulocart_email_templates` - the emails a merchant can change in VuloMail. Add one that is sent with
         * `VuloCart\Notifications\Mailer::send()` under the same id.
         *
         * @param array<string, array<string, mixed>> $emails By id: `title`; `when` (one sentence); `group`; `about`, what
         *        Mailer::send() is told (`name`, `order`, `product`, `link`); `keep`, what the customer always gets even when the
         *        merchant leaves it out (`text`, `link` or ''); `required` (cannot be switched off); `setting` (the VuloCart setting that
         *        switches it, if any).
         */
        $emails = (array) apply_filters(
            'vulocart_email_templates',
            array(
                'order_confirmation' => array(
                    'title'   => __( 'Order confirmation', 'vulocart' ),
                    'when'    => __( 'Right after an order is placed.', 'vulocart' ),
                    'group'   => $orders,
                    'about'   => array( 'name', 'order', 'link' ),
                    'keep'    => 'text',
                    'setting' => 'send_order_confirmation_email',
                ),
                'order_status'       => array(
                    'title'   => __( 'Order update', 'vulocart' ),
                    'when'    => __( 'When the payment or delivery status of an order changes.', 'vulocart' ),
                    'group'   => $orders,
                    'about'   => array( 'name', 'order', 'link' ),
                    'keep'    => 'text',
                    'setting' => 'send_status_update_email',
                ),
                'payment_request'    => array(
                    'title'    => __( 'Payment request', 'vulocart' ),
                    'when'     => __( 'When you ask a customer to pay an order.', 'vulocart' ),
                    'group'    => $orders,
                    'about'    => array( 'name', 'order', 'link' ),
                    'keep'     => 'text',
                    'required' => true,
                ),
                'downloads'          => array(
                    'title'    => __( 'Downloads', 'vulocart' ),
                    'when'     => __( 'When an order has files to download, or you send the links again.', 'vulocart' ),
                    'group'    => __( 'Downloads and licenses', 'vulocart' ),
                    'about'    => array( 'name', 'order', 'link' ),
                    'keep'     => 'text',
                    'required' => true,
                ),
                // Without its link the shopper cannot set a password, so it cannot be switched off.
                'account_created'    => array(
                    'title'    => __( 'New account', 'vulocart' ),
                    'when'     => __( 'When a shopper creates an account on the account page: the link to set their password.', 'vulocart' ),
                    'group'    => __( 'Accounts', 'vulocart' ),
                    'about'    => array( 'name', 'link' ),
                    'keep'     => 'link',
                    'required' => true,
                ),
            )
        );

        foreach ( $emails as $id => $email ) {
            $emails[ $id ] = wp_parse_args(
                $email,
                array(
                    'title'    => $id,
                    'when'     => '',
                    'group'    => $orders,
                    'about'    => array( 'name' ),
                    'keep'     => '',
                    'required' => false,
                    'setting'  => '',
                )
            );
        }

        return $emails;
    }

    /**
     * The emails as VuloMail templates, by template name.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function defaults(): array {
        $templates = array();

        foreach ( self::emails() as $id => $email ) {
            $name = self::CATEGORY . '/' . $id;
            $tags = array( '{text}', '{store_name}' );

            foreach ( $email['about'] as $about ) {
                $tags = array_merge( $tags, self::TAGS[ $about ] ?? array() );
            }

            $templates[ $name ] = array(
                'title'       => $email['title'],
                'description' => implode(
                    ' ',
                    array_filter(
                        array(
                            $email['when'],
                            $email['required'] ? __( 'Always sent, because customers need it.', 'vulocart' ) : '',
                            /* translators: 1: "{text}", 2: more words in curly brackets. */
                            sprintf( __( '%1$s is VuloCart’s own text with the details. You can also use %2$s.', 'vulocart' ), '{text}', implode( ', ', array_slice( $tags, 1 ) ) ),
                        )
                    )
                ),
                'category'    => self::CATEGORY,
                'group'       => $email['group'],
                'recipients'  => array( 'customer' ),
                // Subjects name an order or product, so the template only says where VuloCart's goes.
                'subject'     => '{subject}',
                'content'     => self::content( $email ),
            );

            if ( $email['required'] || '' !== $email['setting'] ) {
                $templates[ $name ]['enabled_callback'] = static fn() => self::is_on( $email );
                $templates[ $name ]['toggle_callback']  = static fn( $name, $enabled ) => self::set_on( $email, (bool) $enabled );
            }
        }

        return $templates;
    }

    /**
     * What a template starts with: a greeting, and VuloCart's text under it. Written exactly as VuloMail's editor writes
     * it, because that saves an email as soon as somebody clicks in it, and then it must still count as unchanged.
     *
     * @param array<string, mixed> $email The email.
     * @return string
     */
    private static function content( array $email ): string {
        $paragraph = '<div style="margin-top:0px;margin-bottom:16px">%s</div>';
        $greeting  = in_array( 'name', $email['about'], true )
            /* translators: keep {customer_name} as it is. */
            ? sprintf( $paragraph, esc_html__( 'Hi {customer_name},', 'vulocart' ) )
            : '';

        return $greeting . sprintf( $paragraph, '{text}' );
    }

    /**
     * Whether an email is sent that is always sent, or that has its switch in VuloCart's settings.
     *
     * @param array<string, mixed> $email The email.
     * @return bool
     */
    private static function is_on( array $email ): bool {
        $settings = Utill::settings();

        return $email['required'] || ! empty( $settings[ $email['setting'] ] );
    }

    /**
     * Switches such an email in VuloCart's settings, so there is only one switch.
     *
     * @param array<string, mixed> $email   The email.
     * @param bool                 $enabled Whether to send it.
     * @return bool Whether it is as asked now.
     */
    private static function set_on( array $email, bool $enabled ): bool {
        if ( $email['required'] ) {
            return $enabled;
        }

        $settings                      = (array) get_option( Utill::SETTINGS_KEY, array() );
        $settings[ $email['setting'] ] = $enabled ? array( $email['setting'] ) : array();

        update_option( Utill::SETTINGS_KEY, $settings );

        /** This action is documented in classes/RestAPI/Controllers/Settings.php */
        do_action( 'vulocart_settings_updated', $settings );

        return true;
    }
}
