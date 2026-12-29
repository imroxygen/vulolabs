<?php
/**
 * FrontendScripts class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and enqueues VuloCart's scripts and styles, and the data they are localized with: the React admin bundle
 * (`vulocartLocalizer`) and the storefront blocks' scripts and stylesheet.
 *
 * Blocks built from `src/blocks/` register their own scripts through their block.json (Block.php), which also prints
 * the storefront's `vulocartFrontendData`.
 *
 * @class       FrontendScripts class
 * @version     1.0.0
 * @author      VuloLabs
 */
class FrontendScripts {

    /**
     * The admin pages the React bundle loads on, by their `page` query value.
     *
     * @var string[]
     */
    const ADMIN_PAGES = array( 'vulocart', 'orders', 'products', 'customers', 'inventory', 'shipping', 'ai', 'workflows', 'marketing' );

    /**
     * FrontendScripts constructor.
     */
    public function __construct() {
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_load_scripts' ) );
    }

    /**
     * The build folder (`assets/`), as a URL or a file path.
     *
     * @param string $path_type `url` or `file`.
     * @return string
     */
    public static function get_asset_path( $path_type = 'url' ) {
        return ( 'file' === $path_type ? VuloCart()->plugin_path : VuloCart()->plugin_url ) . 'assets/';
    }

    /**
     * Registers a script, with its strings translatable.
     *
     * @param string   $handle     Script handle.
     * @param string   $path       Script URL.
     * @param string[] $deps       Dependencies.
     * @param string   $version    Version.
     * @param string   $textdomain Text domain of its strings.
     * @return void
     */
    public static function register_script( $handle, $path, $deps = array(), $version = '', $textdomain = 'vulocart' ) {
        wp_register_script( $handle, $path, $deps, $version, true );
        wp_set_script_translations( $handle, $textdomain );
    }

    /**
     * Registers a stylesheet.
     *
     * @param string   $handle  Style handle.
     * @param string   $path    Style URL.
     * @param string[] $deps    Dependencies.
     * @param string   $version Version.
     * @return void
     */
    public static function register_style( $handle, $path, $deps = array(), $version = '' ) {
        wp_register_style( $handle, $path, $deps, $version );
    }

    /**
     * A built script's `.asset.php` (its dependencies and version), or an empty one when it has not been built.
     *
     * @param string $file Path under `assets/`, e.g. `js/index.asset.php`.
     * @return array{dependencies: string[], version: string}
     */
    private static function asset( $file ) {
        $path = self::get_asset_path( 'file' ) . $file;

        return file_exists( $path ) ? require $path : array(
            'dependencies' => array(),
            'version'      => VuloCart()->version,
        );
    }

    /**
     * Registers the React admin bundle. webpack's splitChunks puts every node_modules dependency the entry uses
     * (react-router-dom, zyra, @tanstack/react-query, axios) into a separate vendors.js, which index.js needs
     * registered first; without it, index.js runs without an error but renders nothing.
     *
     * @return void
     */
    public static function register_admin_scripts() {
        $index   = self::asset( 'js/index.asset.php' );
        $vendors = self::asset( 'js/vendors.asset.php' );

        /**
         * `vulocart_admin_register_scripts` - the admin scripts to register, by handle. `textdomain` defaults to
         * `vulocart`.
         *
         * @param array<string, array{src: string, deps: string[], version: string, textdomain?: string}> $scripts Scripts.
         */
        $scripts = apply_filters(
            'vulocart_admin_register_scripts',
            array(
                'vulocart-admin-vendors' => array(
                    'src'     => self::get_asset_path() . 'js/vendors.js',
                    'deps'    => $vendors['dependencies'],
                    'version' => $vendors['version'],
                ),
                'vulocart-admin'         => array(
                    'src'     => self::get_asset_path() . 'js/index.js',
                    'deps'    => array_merge( $index['dependencies'], array( 'vulocart-admin-vendors' ) ),
                    'version' => $index['version'],
                ),
            )
        );

        foreach ( $scripts as $handle => $props ) {
            self::register_script( $handle, $props['src'], $props['deps'], $props['version'] ?? VuloCart()->version, $props['textdomain'] ?? 'vulocart' );
        }
    }

    /**
     * Registers the admin stylesheet.
     *
     * @return void
     */
    public static function register_admin_styles() {
        /**
         * `vulocart_admin_register_styles` - the admin stylesheets to register, by handle.
         *
         * @param array<string, array{src: string, deps?: string[], version: string}> $styles Stylesheets.
         */
        $styles = apply_filters(
            'vulocart_admin_register_styles',
            array(
                'vulocart-admin' => array(
                    'src'     => self::get_asset_path() . 'styles/index.css',
                    'version' => self::asset( 'js/index.asset.php' )['version'],
                ),
            )
        );

        foreach ( $styles as $handle => $props ) {
            self::register_style( $handle, $props['src'], $props['deps'] ?? array(), $props['version'] ?? VuloCart()->version );
        }
    }

    /**
     * Enqueues the React admin bundle on VuloCart's own screens only, with `vulocartLocalizer`.
     *
     * Every top-level screen (main, Orders, Products, Customers and so on) loads the same bundle; src/index.tsx
     * decides which app to render from the root element id present in the page.
     *
     * The check reads the `page` query value, not the hook suffix. A Pro module registers its pages as separate submenu
     * pages (for example `products&view=suppliers`), and WordPress turns that whole string into a hook suffix like
     * `admin_page_products&view=suppliers`, never `toplevel_page_products`, so a hook suffix check would never match
     * those pages and the app would not load on them. The `page` value is always the plain page slug.
     *
     * @return void
     */
    public function admin_load_scripts() {
        $current_page = sanitize_key( (string) filter_input( INPUT_GET, 'page', FILTER_UNSAFE_RAW ) );

        if ( ! in_array( $current_page, self::ADMIN_PAGES, true ) ) {
            return;
        }

        // `wp.media()`: the product page's Featured image and Gallery fields (zyra's FileInput) open the media library.
        wp_enqueue_media();

        if ( ! file_exists( self::get_asset_path( 'file' ) . 'js/index.asset.php' ) ) {
            return;
        }

        self::register_admin_scripts();
        self::register_admin_styles();

        wp_enqueue_script( 'vulocart-admin' );
        wp_enqueue_style( 'vulocart-admin' );
        self::localize_scripts( 'vulocart-admin' );
    }

    /**
     * A minified file built from `public/` into `assets/`, with its modification time as the version.
     *
     * @param string $file Path under `assets/`, e.g. `js/public/vulocart-view.min.js`.
     * @return array{0: string, 1: string} URL and version.
     */
    private static function public_asset( $file ) {
        $path = self::get_asset_path( 'file' ) . $file;

        return array( self::get_asset_path() . $file, file_exists( $path ) ? (string) filemtime( $path ) : VuloCart()->version );
    }

    /**
     * Registers the storefront blocks' scripts and stylesheet, built from `public/js` and `public/styles`. The
     * server-rendered blocks' block.json files (Storefront, Discovery) name these handles. Called by Storefront before
     * it registers those blocks.
     *
     * @return void
     */
    public static function register_storefront_scripts() {
        list( $src, $version ) = self::public_asset( 'styles/public/' . VULOCART_PLUGIN_SLUG . '-storefront.min.css' );
        wp_register_style( 'vulocart-storefront', $src, array(), $version );

        $scripts = array(
            'launch' => array(),
            'view'   => array( 'vulocart-storefront-launch' ),
            'cart'   => array( 'wp-i18n', 'vulocart-storefront-launch' ),
            'editor' => array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
        );

        foreach ( $scripts as $name => $deps ) {
            list( $src, $version ) = self::public_asset( 'js/public/' . VULOCART_PLUGIN_SLUG . '-' . $name . '.min.js' );
            // The editor script loads in the block editor only; the rest wait for the page.
            $args = 'editor' === $name ? array( 'in_footer' => true ) : array(
                'in_footer' => true,
                'strategy'  => 'defer',
            );

            wp_register_script( 'vulocart-storefront-' . $name, $src, $deps, $version, $args );
        }

        wp_set_script_translations( 'vulocart-storefront-cart', 'vulocart' );
        wp_set_script_translations( 'vulocart-storefront-editor', 'vulocart' );
    }

    /**
     * Localizes a registered script with its data, if it has any.
     *
     * @param string $handle Script handle.
     * @return void
     */
    public static function localize_scripts( $handle ) {
        /**
         * `vulocart_localize_scripts` - the data each script is localized with, by handle.
         *
         * @param array<string, array{object_name: string, data: array}> $scripts Data by handle.
         */
        $scripts = apply_filters(
            'vulocart_localize_scripts',
            array(
                'vulocart-admin' => array(
                    'object_name' => 'vulocartLocalizer',
                    'data'        => self::admin_localize_data(),
                ),
            )
        );

        if ( isset( $scripts[ $handle ] ) ) {
            wp_localize_script( $handle, $scripts[ $handle ]['object_name'], $scripts[ $handle ]['data'] );
        }
    }

    /**
     * `vulocartLocalizer`, a plugin-own global (not a generic shared name). Its shape is what zyra's `configureZyra()`
     * expects: `apiUrl` is the bare REST root and `restUrl` is the namespace, because zyra builds links as
     * `${apiUrl}/${restUrl}/${endpoint}`.
     *
     * @return array<string, mixed>
     */
    private static function admin_localize_data() {
        $settings = Utill::settings();

        return array(
            'apiUrl'                 => untrailingslashit( esc_url_raw( rest_url() ) ),
            'restUrl'                => VuloCart()->rest_namespace,
            'nonce'                  => wp_create_nonce( 'wp_rest' ),
            'adminUrl'               => esc_url_raw( admin_url() ),
            'active_modules'         => VuloCart()->modules->get_active_modules(),
            'is_data_populated'      => VuloCart()->util->vulocart_is_data_populated(),
            'tab_name'               => 'VuloCart',
            'disabled_product_types' => array_values( array_unique( array_merge( RestAPI\Controllers\ProductTypes::disabled_types(), RestAPI\Controllers\ProductTypes::locked_types() ) ) ),
            'ask_product_type'       => ! empty( $settings['ask_product_type'] ),
            'version'                => VuloCart()->version,
            'pro_version'            => defined( 'VULOCART_PRO_PLUGIN_VERSION' ) ? VULOCART_PRO_PLUGIN_VERSION : null,
            // The store's own country: address forms in the admin start from it.
            'store_country'          => (string) $settings['store_country'],
            // For totals that carry no currency of their own, such as what a customer spent.
            'store_currency'         => (string) $settings['default_currency'],
            // Currency position and separators (Settings → General), for src/blocks/shared/money.ts.
            'price_format'           => Storefront\ProductView::price_format(),
            'active_plugins'         => get_option( 'active_plugins', array() ),
            'vulomail'               => Integrations\VuloMail\Integration::get_admin_localize_data(),
            'shop_url'               => defined( 'VULOCART_PRO_SHOP_URL' ) ? VULOCART_PRO_SHOP_URL : '',
            'site_url'               => esc_url_raw( site_url() ),
            'user_display_name'      => wp_get_current_user()->display_name,
            // Settings → Inventory: at or under this many units a tracked product reads "Low" in the lists.
            'low_stock_threshold'    => (int) ( $settings['low_stock_threshold'] ?? 5 ),
            // Settings → General date/time format (PHP `date()` syntax) and timezone as a minute offset from UTC;
            // services/formatWpDate.ts formats every date the admin shows with them.
            'date_format'            => get_option( 'date_format' ),
            'time_format'            => get_option( 'time_format' ),
            'gmt_offset_minutes'     => (int) round( wp_timezone()->getOffset( new \DateTime( 'now', new \DateTimeZone( 'UTC' ) ) ) / 60 ),
        );
    }
}
