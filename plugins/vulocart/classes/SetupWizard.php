<?php
/**
 * SetupWizard class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

use VuloCart\Storefront\Storefront;

defined( 'ABSPATH' ) || exit;

/**
 * First-time setup: opens the setup wizard once after a new install, and creates the pages a store needs.
 *
 * The wizard itself is `src/pages/SetupWizard/SetupWizard.tsx` (`vulocart#&tab=setup`). Its settings are saved through
 * the Settings route, its pages through RestAPI\Controllers\Setup.
 *
 * @class       SetupWizard class
 * @version     1.0.0
 * @author      VuloLabs
 */
class SetupWizard {

    /**
     * Option set once the merchant finished the wizard.
     *
     * @var string
     */
    const DONE_OPTION = 'vulocart_setup_done';

    /**
     * Option that makes the next admin page load open the wizard, once.
     *
     * @var string
     */
    const REDIRECT_OPTION = 'vulocart_activation_redirect';

    /**
     * SetupWizard constructor.
     */
    public function __construct() {
        add_action( 'admin_init', array( $this, 'maybe_open_wizard' ) );
    }

    /**
     * Asks for the wizard on activation, for a new store only: activating VuloCart again on a store that already runs
     * must not interrupt anybody. Neither must activating several plugins at once; the Dashboard offers the wizard then.
     *
     * @return void
     */
    public static function on_activation(): void {
        $is_new = ! get_option( 'vulocart_modules_seeded' ) && ! get_option( Utill::SETTINGS_KEY );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only: core's own bulk activation variable.
        if ( $is_new && ! isset( $_GET['activate-multi'] ) && ! is_network_admin() ) {
            update_option( self::REDIRECT_OPTION, true );
        }
    }

    /**
     * Opens the wizard on the first admin page load after activation. WP-CLI runs `admin_init` too, and a redirect there
     * would silently end the next command.
     *
     * @return void
     */
    public function maybe_open_wizard(): void {
        if ( ! get_option( self::REDIRECT_OPTION ) || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }

        delete_option( self::REDIRECT_OPTION );
        wp_safe_redirect( admin_url( 'admin.php?page=vulocart#&tab=setup' ) );
        exit;
    }

    /**
     * Whether the merchant finished the wizard.
     *
     * @return bool
     */
    public static function is_done(): bool {
        return (bool) get_option( self::DONE_OPTION );
    }

    /**
     * The pages a store needs, each with the block that makes it that page.
     *
     * @return array<string, array{title: string, description: string, block: string, content: string}>
     */
    private function definitions(): array {
        return array(
            'shop'     => array(
                'title'       => __( 'Shop', 'vulocart' ),
                'description' => __( 'Your products, with search and filters', 'vulocart' ),
                'block'       => 'vulocart/product-collection',
                'content'     => Storefront::shop_markup(),
            ),
            'cart'     => array(
                'title'       => __( 'Cart', 'vulocart' ),
                'description' => __( 'What the shopper is about to buy', 'vulocart' ),
                'block'       => 'vulocart/cart',
                'content'     => Storefront::cart_markup(),
            ),
            'checkout' => array(
                'title'       => __( 'Checkout', 'vulocart' ),
                'description' => __( 'Address, shipping and payment', 'vulocart' ),
                'block'       => 'vulocart/checkout',
                'content'     => Storefront::checkout_markup(),
            ),
            'account'  => array(
                'title'       => __( 'My account', 'vulocart' ),
                'description' => __( 'Orders, downloads and addresses. Order emails link to it', 'vulocart' ),
                'block'       => 'vulocart/account',
                'content'     => Storefront::account_markup(),
            ),
        );
    }

    /**
     * The store's pages. A page counts as there when any published page holds its block, whoever made it.
     *
     * @return array<int, array{id: string, title: string, description: string, url: string}> `url` is empty when missing.
     */
    public function pages(): array {
        $pages = array();

        foreach ( $this->definitions() as $id => $page ) {
            $pages[] = array(
                'id'          => $id,
                'title'       => $page['title'],
                'description' => $page['description'],
                'url'         => VuloCart()->storefront->url_for_block( $page['block'] ),
            );
        }

        return $pages;
    }

    /**
     * Creates and publishes the chosen pages. One that is already there is left alone.
     *
     * @param string[] $ids Page ids: shop, cart, checkout, account.
     * @return true|\WP_Error
     */
    public function create_pages( array $ids ) {
        foreach ( $this->definitions() as $id => $page ) {
            if ( ! in_array( $id, $ids, true ) || '' !== VuloCart()->storefront->url_for_block( $page['block'] ) ) {
                continue;
            }

            $created = wp_insert_post(
                array(
                    'post_type'      => 'page',
                    'post_status'    => 'publish',
                    'post_title'     => $page['title'],
                    'post_name'      => 'account' === $id ? 'my-account' : $id,
                    // wp_insert_post() removes one level of slashes, which block attributes may need.
                    'post_content'   => wp_slash( $page['content'] ),
                    'comment_status' => 'closed',
                ),
                true
            );

            if ( is_wp_error( $created ) ) {
                return $created;
            }
        }

        return true;
    }
}
