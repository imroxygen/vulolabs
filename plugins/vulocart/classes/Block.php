<?php
/**
 * Block class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

defined( 'ABSPATH' ) || exit;

/**
 * Discovers and registers every Gutenberg block VuloCart ships.
 *
 * Each `src/blocks/{name}/` folder is built into `assets/js/block/{name}/` (with its block.json copied alongside).
 * This class `glob()`s that built directory at runtime instead of listing blocks by hand, so a new block folder is
 * picked up after a build with no PHP change. The storefront's server-rendered blocks are left to Storefront.
 *
 * @class       Block class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Block {

    /**
     * Discovered blocks, cached for the lifetime of one request.
     *
     * @var array<int, array{name: string, path: string}>|null
     */
    private $blocks;

    /**
     * Block constructor.
     */
    public function __construct() {
        add_action( 'init', array( $this, 'register_blocks' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_config' ), 1 );
        add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_config' ), 1 );
        add_action( 'wp_head', array( $this, 'announce_frontend_config' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_shared_vendors_chunk' ), 20 );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_storefront_bootstrap' ), 21 );
        add_action( 'save_post', array( $this, 'clear_block_page_url_cache' ) );
        add_action( 'deleted_post', array( $this, 'clear_block_page_url_cache' ) );
        // The cached URLs are permalinks, which change with Settings → Permalinks.
        add_action( 'permalink_structure_changed', array( $this, 'clear_block_page_url_cache' ) );
    }

    /**
     * Adds the small `vulocartFrontendData` global to every frontend page, as an inline script on its own source-less
     * handle (`vulocart-frontend-data`) - deliberately not `wp_localize_script()` against a specific block's
     * auto-generated view-script handle (fragile to depend on WordPress's exact handle-naming convention). The handle
     * prints in the head, so the global exists before any block's `viewScript` (footer) runs. Cheap and harmless on
     * pages with no VuloCart block - same tradeoff Cart/Order's public REST routes already accept.
     *
     * @return void
     */
    public function enqueue_frontend_config(): void {
        $settings = Utill::settings();

        $config = $this->checkout_display( $settings ) + array(
            'apiUrl'               => untrailingslashit( esc_url_raw( rest_url() ) ),
            'restUrl'              => VuloCart()->rest_namespace,
            'compareUrl'           => VuloCart()->storefront->url_for_block( 'vulocart/product-compare' ),
            'compareLabel'         => __( 'Compare', 'vulocart' ),
            // Checkout tab settings (src/components/Settings/Checkout.ts) - real
            // storefront behavior now, not just saved-and-unread values:
            // src/blocks/checkout/Checkout.tsx enforces both client-side,
            // and Order\Rest::create_item() enforces guestCheckoutEnabled
            // again server-side (a client-side-only check isn't real
            // enforcement against a direct API call).
            'guestCheckoutEnabled' => ! empty( $settings['guest_checkout_enabled'] ),
            // The account page's "Create an account" form (Customer\Registration), for somebody not signed in.
            'canSignUp'            => ! is_user_logged_in() && ! empty( $settings['account_registration_enabled'] ),
            'addressRules'         => \VuloCart\Checkout\AddressService::country_rules(),
            // Settings → General → Where you sell; Order\Rest::create_item() refuses the rest.
            'allowedCountries'     => array(
                'billing'  => \VuloCart\Checkout\AddressService::allowed_countries( 'billing' ),
                'shipping' => \VuloCart\Checkout\AddressService::allowed_countries( 'shipping' ),
            ),
            'checkoutTermsUrl'     => (string) $settings['checkout_terms_url'],
            // Where "Proceed to checkout" / "Buy now" lead: the Checkout page (`page`), or one of vulocart-pro's
            // delivery styles (popup, drawer, hosted page, one-click). Pro answers the filter; Free alone is `page`.
            'checkoutDelivery'     => $this->resolve_checkout_delivery(),
            'checkoutExtras'       => $this->checkout_list( $settings['checkout_extras'], array( 'order_notes', 'address_autocomplete' ), array() ),
            'homeUrl'              => esc_url_raw( home_url( '/' ) ),
            // Only the signed-in shopper's own address, so one-click checkout can offer it as the default.
            'userEmail'            => is_user_logged_in() ? (string) wp_get_current_user()->user_email : '',
            'isLoggedIn'           => is_user_logged_in(),
            // The WordPress session, so the checkout can say who is signed in and offer sign out / log in (returning to this page).
            'currentUser'          => $this->current_user_payload(),
            // Layout the public products listing renders in; anything unknown falls back to the grid.
            'listingTemplate'      => in_array( $settings['listing_template'], array( 'grid', 'compact', 'list', 'showcase' ), true ) ? (string) $settings['listing_template'] : 'grid',
            'listingColumns'       => in_array( (string) $settings['listing_columns'], array( '2', '3', '4', '5' ), true ) ? (int) $settings['listing_columns'] : 4,
            // Cross-links between the storefront blocks - see
            // find_page_url_with_block()'s own docblock for why this is
            // auto-discovered rather than a settings field the merchant
            // has to fill in by hand.
            'checkoutPageUrl'      => $this->find_page_url_with_block( 'vulocart/checkout' ),
            'cartPageUrl'          => $this->find_page_url_with_block( 'vulocart/cart' ),
            'accountPageUrl'       => $this->find_page_url_with_block( 'vulocart/account' ),
            // The signed-in shopper's own REST calls (the account page) need a nonce for WordPress to see the session.
            'restNonce'            => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
            'shopPageUrl'          => $this->find_page_url_with_block( 'vulocart/product-collection' ),
        );

        wp_register_script( 'vulocart-frontend-data', false, array(), VULOCART_PLUGIN_VERSION, false );
        wp_enqueue_script( 'vulocart-frontend-data' );
        wp_add_inline_script( 'vulocart-frontend-data', 'window.vulocartFrontendData = ' . wp_json_encode( $config ) . ';' );
    }

    /**
     * Fires `vulocart_frontend_config_printed` on `wp_head`, once the config above is on the page.
     *
     * @return void
     */
    public function announce_frontend_config(): void {
        /**
         * Fires unconditionally on every `wp_head`, same "cheap and
         * harmless" posture this whole method already has - lets
         * vulocart-pro enqueue its own storefront bundle (e.g. Order
         * Notes/Coupons/Gift Cards' checkout-step extensions,
         * `window.vulocartCheckoutEngine`'s own registrants -
         * `src/blocks/checkout-engine/registry.ts`'s own docblock on why
         * a *storefront* Pro bundle, distinct from the wp-admin one
         * `VuloCartPro\Admin::enqueue_admin_script()` already handles, is
         * needed at all) without this class knowing vulocart-pro exists.
         * A registrant is expected to call `has_block('vulocart/checkout')`
         * itself before actually enqueueing anything, same as this method
         * would if it needed to conditionally skip pages with no
         * checkout block.
         */
        do_action( 'vulocart_frontend_config_printed' );
    }

    /**
     * The signed-in WordPress user as the storefront needs them, or null for a guest. The logout link returns to the
     * page it was clicked on; the login link does the same, so a shopper lands back in their checkout.
     *
     * @return array<string, string>|null
     */
    private function current_user_payload(): ?array {
        $here = is_singular() ? (string) get_permalink( get_queried_object_id() ) : home_url( '/' );

        if ( ! is_user_logged_in() ) {
            return array(
                'loginUrl' => esc_url_raw( wp_specialchars_decode( wp_login_url( $here ) ) ),
            );
        }

        $user = wp_get_current_user();

        return array(
            'name'      => (string) $user->display_name,
            'email'     => (string) $user->user_email,
            'avatar'    => (string) get_avatar_url( $user->ID, array( 'size' => 80 ) ),
            'logoutUrl' => esc_url_raw( wp_specialchars_decode( wp_logout_url( $here ) ) ),
        );
    }

    /**
     * The checkout layout to render: the Settings → Checkout layout value, unless something more specific overrides
     * it (a checkout block can force its own layout). Anything that is not one of the
     * free layouts falls back to the setting.
     *
     * @param string $configured The Settings value.
     * @return string `single_page` or `multi_step`.
     */
    private function resolve_checkout_mode( string $configured ): string {
        /**
         * Filters the checkout layout (`single_page` or `multi_step`).
         *
         * @param string $configured The layout chosen in Settings → Commerce → Checkout.
         */
        $mode = (string) apply_filters( 'vulocart_checkout_mode', $configured );

        return in_array( $mode, \VuloCart\Checkout\CheckoutMode::free(), true ) ? $mode : \VuloCart\Checkout\CheckoutMode::MULTI_STEP;
    }

    /**
     * How the shopper reaches checkout from the cart or a product page.
     *
     * @return string One of page|popup|drawer|hosted|one_click.
     */
    public function resolve_checkout_delivery(): string {
        $settings   = Utill::settings();
        $configured = (string) $settings['checkout_delivery'];

        // A delivery style only takes effect when the module that draws it is switched on.
        $modules = array(
            'popup'     => 'popup-checkout',
            'drawer'    => 'drawer-checkout',
            'hosted'    => 'hosted-checkout',
            'one_click' => 'one-click-checkout',
        );

        if ( ! isset( $modules[ $configured ] ) || ! VuloCart()->modules->is_active( $modules[ $configured ] ) ) {
            $configured = 'page';
        }

        /**
         * Filters the checkout delivery style.
         *
         * @param string $delivery The style chosen in Settings → Checkout (`page` unless its module is on).
         */
        $delivery = (string) apply_filters( 'vulocart_checkout_delivery', $configured );

        return in_array( $delivery, array( 'popup', 'drawer', 'hosted', 'one_click' ), true ) ? $delivery : 'page';
    }

    /**
     * A saved checkout list (steps, fields) cleaned to known values, keeping the natural order, and always including
     * the `$required` ones. Anything unsaved or malformed is every known value.
     *
     * @param mixed         $saved    The stored setting.
     * @param array<string> $known    Every valid value, in natural order.
     * @param array<string> $required Values that cannot be turned off.
     * @return array<string>
     */
    private function checkout_list( $saved, array $known, array $required ): array {
        if ( ! is_array( $saved ) ) {
            return $known;
        }

        return array_values( array_filter( $known, fn( $value ) => in_array( $value, $saved, true ) || in_array( $value, $required, true ) ) );
    }

    /**
     * Finds the first published page or post that contains a given block and returns its permalink. Backs
     * `checkoutPageUrl` and `shopPageUrl` in `vulocartFrontendData`, so storefront blocks can link to each other
     * (for example the "Go to checkout" link) without the merchant entering a page URL in Settings.
     *
     * The result is cached in a transient and cleared on every `save_post` and `deleted_post` (clear_block_page_url_cache()). It only
     * needs to be roughly fresh: a page's blocks rarely change, and a stale URL for one save is harmless.
     *
     * @param string $block_name Registered block name, e.g. 'vulocart/checkout'.
     * @return string|null Permalink, or null if no published page/post has this block.
     */
    private function find_page_url_with_block( string $block_name ): ?string {
        $cache_key = self::page_url_cache_key( $block_name );
        $cached    = get_transient( $cache_key );

        if ( false !== $cached ) {
            return '' === $cached ? null : $cached;
        }

        global $wpdb;

        $post_id = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time lookup, result cached in a transient immediately below.
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page', 'post') AND post_content LIKE %s ORDER BY ID ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $wpdb->posts, not user input.
                '%<!-- wp:' . $wpdb->esc_like( $block_name ) . ' %'
            )
        );

        $url = $post_id ? get_permalink( (int) $post_id ) : null;

        set_transient( $cache_key, $url ? $url : '', HOUR_IN_SECONDS );

        return $url ? $url : null;
    }

    /**
     * The transient key a block's page URL is cached under. Shared with `Storefront::page_url_with()`, which caches
     * the same lookup.
     *
     * The key carries a version number (the `vulocart_page_url_cache_version` option) so that
     * clear_block_page_url_cache() can drop every cached URL at once, whatever block it was for: the Storefront caches
     * any block a page asks about (a Compare page, for example), so there is no fixed list of keys to delete. Keys of
     * an older version are never read again and expire within the hour.
     *
     * @param string $block_name Registered block name, e.g. 'vulocart/checkout'.
     * @return string
     */
    public static function page_url_cache_key( string $block_name ): string {
        return 'vulocart_page_url_' . (int) get_option( 'vulocart_page_url_cache_version', 0 ) . '_' . str_replace( '/', '_', $block_name );
    }

    /**
     * Drops every cached block page URL whenever a post or page is saved (which includes trashing and restoring) or
     * deleted. Cheap and broad rather than working out which save could have added or removed a block: saves are
     * admin-only and infrequent.
     *
     * @return void
     */
    public function clear_block_page_url_cache(): void {
        update_option( 'vulocart_page_url_cache_version', (int) get_option( 'vulocart_page_url_cache_version', 0 ) + 1, true );
    }

    /**
     * Scans `assets/js/block/` for built block folders containing a `block.json`, except the server-rendered
     * storefront blocks, which Storefront and Discovery register with their render callbacks.
     *
     * @return array<int, array{name: string, path: string}>
     */
    private function get_blocks(): array {
        if ( null !== $this->blocks ) {
            return $this->blocks;
        }

        $this->blocks = array();

        $block_base_path = VuloCart()->plugin_path . 'assets/js/block/';

        if ( ! is_dir( $block_base_path ) ) {
            return $this->blocks;
        }

        $folders = glob( $block_base_path . '*', GLOB_ONLYDIR );
        $skip    = Storefront\Storefront::server_rendered_blocks();

        foreach ( $folders as $folder ) {
            if ( file_exists( $folder . '/block.json' ) && ! in_array( basename( $folder ), $skip, true ) ) {
                $this->blocks[] = array(
                    'name' => basename( $folder ),
                    'path' => $folder,
                );
            }
        }

        return $this->blocks;
    }

    /**
     * Registers every discovered block.
     *
     * @return void
     */
    public function register_blocks(): void {
        $this->register_block_styles();

        foreach ( $this->get_blocks() as $block ) {
            register_block_type( $block['path'] );
        }
    }

    /**
     * Registers the built stylesheets of the checkout and the account page; order tracking uses the account's. The
     * blocks' block.json names these handles as `editorStyle`, so the previews in the block editor look like the page;
     * the page itself enqueues them in enqueue_storefront_bootstrap().
     *
     * @return void
     */
    private function register_block_styles(): void {
        $styles = array(
            'vulocart-checkout-engine' => 'assets/styles/block/checkout/view.css',
            'vulocart-account'         => 'assets/styles/block/account/view.css',
        );

        foreach ( $styles as $handle => $file ) {
            $path = VuloCart()->plugin_path . $file;

            if ( file_exists( $path ) ) {
                wp_register_style( $handle, VuloCart()->plugin_url . $file, array(), (string) filemtime( $path ) );
            }
        }
    }

    /**
     * Adds `window.vulocartEditorData` to the block editor: what the previews of the cart, checkout and account blocks
     * need to look like this store (its currency, checkout choices, steps, payment methods and account tabs). The
     * lists come from the same REST routes the page asks, so a module that is off is missing here too.
     *
     * @return void
     */
    public function enqueue_editor_config(): void {
        $settings = Utill::settings();
        $account  = $this->rest_data( '/customer/me/account' );

        $config = array_merge(
            $this->checkout_display( $settings ),
            array(
                'currency'       => Currency::code(),
                'steps'          => $this->rest_data( '/checkout/steps' ),
                'paymentMethods' => $this->rest_data( '/payment/methods' ),
                'accountTabs'    => $account['tabs'] ?? array(),
                'canSignUp'      => ! empty( $settings['account_registration_enabled'] ),
            )
        );

        wp_register_script( 'vulocart-editor-data', false, array(), VULOCART_PLUGIN_VERSION, false );
        wp_enqueue_script( 'vulocart-editor-data' );
        wp_add_inline_script( 'vulocart-editor-data', 'window.vulocartEditorData = ' . wp_json_encode( $config ) . ';' );
    }

    /**
     * What one of our own REST routes answers the current user, without a request over the network.
     *
     * @param string $route Route below the plugin's namespace, with its slash.
     * @return array<mixed> Empty when the route is missing (its module is off) or refuses.
     */
    private function rest_data( string $route ): array {
        $response = rest_do_request( new \WP_REST_Request( 'GET', '/' . VuloCart()->rest_namespace . $route ) );

        return $response->is_error() ? array() : (array) $response->get_data();
    }

    /**
     * What the checkout shows by default (Settings → Checkout). A checkout block can override the layout, steps and
     * fields for its page.
     *
     * @param array<string, mixed> $settings The plugin's settings, defaults included.
     * @return array<string, mixed>
     */
    private function checkout_display( array $settings ): array {
        return array(
            'requireTermsAcceptance' => ! empty( $settings['require_terms_acceptance'] ),
            'requirePhoneNumber'     => 'required' === $settings['checkout_phone'],
            // Checkout\CheckoutMode::free(): the checkout engine gets it as its `mode` and knows nothing of this setting.
            'checkoutMode'           => $this->resolve_checkout_mode( (string) $settings['checkout_mode'] ),
            'checkoutSteps'          => $this->checkout_list( $settings['checkout_steps'], array( 'customer', 'address', 'shipping', 'payment', 'review' ), array( 'customer', 'payment' ) ),
            'checkoutFields'         => $this->checkout_list( array_merge( (array) $settings['checkout_fields'], 'hidden' === $settings['checkout_phone'] ? array() : array( 'phone' ) ), array( 'name', 'phone', 'address_2' ), array() ),
            // The order summary's coupon field, while the Coupons module ("Marketing" card) is on.
            'couponsEnabled'         => VuloCart()->modules->is_active( 'coupons' ),
            // Settings → General currency position and separators, for src/blocks/shared/money.ts.
            'priceFormat'            => \VuloCart\Storefront\ProductView::price_format(),
        );
    }

    /**
     * Makes every block's `viewScript` depend on the shared `vendors.js` chunk that webpack's `splitChunks` produces.
     * Any npm dependency a block's view.js imports that WordPress does not provide (for example `axios` in
     * `src/blocks/checkout/Checkout.tsx`) ends up in `vendors.js`, and the generated `.asset.php` only lists
     * WordPress script handles, so `register_block_type()` would enqueue the view script without it. The block would
     * then silently fail to mount, with no error in the console. The admin bundle needs the same chunk (see
     * FrontendScripts::admin_load_scripts()).
     *
     * @return void
     */
    public function enqueue_shared_vendors_chunk(): void {
        $vendors_asset_file = VuloCart()->plugin_path . 'assets/js/vendors.asset.php';

        if ( ! file_exists( $vendors_asset_file ) ) {
            return;
        }

        $vendors_asset = require $vendors_asset_file;

        wp_register_script(
            'vulocart-block-vendors',
            VuloCart()->plugin_url . 'assets/js/vendors.js',
            $vendors_asset['dependencies'],
            $vendors_asset['version'],
            true
        );

        foreach ( $this->get_blocks() as $block ) {
            $handle = 'vulocart-' . $block['name'] . '-view-script';

            if ( wp_script_is( $handle, 'registered' ) ) {
                wp_scripts()->registered[ $handle ]->deps[] = 'vulocart-block-vendors';
            }
        }
    }

    /**
     * Enqueues `src/storefront/index.tsx`'s built output
     * (`assets/js/storefront.js`) - see that file's own docblock for why
     * this exists as an independent entry from the `vulocart/checkout`
     * block's own view script, and why that independence matters for
     * vulocart-pro's Popup/Embedded delivery modes specifically. Not gated on
     * `has_block()` - unlike a block's own
     * view script, this has nothing to do with which blocks are on THIS
     * page, so a page-content check would be the wrong gate entirely.
     *
     * @return void
     */
    public function enqueue_storefront_bootstrap(): void {
        $settings = Utill::settings();

        // The checkout engine's stylesheet: the engine runs on the Checkout page and, through vulocart-pro's popup,
        // drawer and embedded modes, on any page - the same reach as the bootstrap script below.
        if ( wp_style_is( 'vulocart-checkout-engine', 'registered' ) ) {
            wp_enqueue_style( 'vulocart-checkout-engine' );
        }

        // The stylesheet of the customer account and order tracking blocks, only where one of them is.
        if ( wp_style_is( 'vulocart-account', 'registered' ) && is_singular() && ( has_block( 'vulocart/account', get_post() ) || has_block( 'vulocart/order-tracking', get_post() ) ) ) {
            wp_enqueue_style( 'vulocart-account' );
        }

        $asset_file = VuloCart()->plugin_path . 'assets/js/storefront.asset.php';

        if ( ! file_exists( $asset_file ) ) {
            return;
        }

        $asset = require $asset_file;

        $dependencies = array_unique( array_merge( $asset['dependencies'], array( 'vulocart-block-vendors' ) ) );

        wp_enqueue_script(
            'vulocart-storefront-bootstrap',
            VuloCart()->plugin_url . 'assets/js/storefront.js',
            $dependencies,
            $asset['version'],
            true
        );
    }
}
