<?php
/**
 * VuloCart class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

use VuloCart\Cart\CartManager;
use VuloCart\Catalog\AttributeRepositoryInterface;
use VuloCart\Catalog\AttributeService;
use VuloCart\Catalog\ReviewRepositoryInterface;
use VuloCart\Catalog\TermRepositoryInterface;
use VuloCart\Catalog\TermService;
use VuloCart\Catalog\WPDBAttributeRepository;
use VuloCart\Catalog\WPDBReviewRepository;
use VuloCart\Catalog\WPDBTermRepository;
use VuloCart\Checkout\AddressStep;
use VuloCart\Checkout\CheckoutService;
use VuloCart\Checkout\CheckoutSessionRepositoryInterface;
use VuloCart\Checkout\ConfirmationStep;
use VuloCart\Checkout\ReviewStep;
use VuloCart\Checkout\WPDBCheckoutSessionRepository;
use VuloCart\Customer\CustomerManager;
use VuloCart\Downloads\DownloadsManager;
use VuloCart\Order\OrderManager;
use VuloCart\Payment\PaymentManager;
use VuloCart\Product\ProductRepositoryInterface;
use VuloCart\Product\ProductService;
use VuloCart\Product\ProductStock;
use VuloCart\Product\WPDBProductRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap singleton: a plain-array container with magic `__get` / `__set`, created once by the global
 * `VuloCart()` accessor. VuloCart does not depend on WooCommerce (it keeps its own tables), so it boots on
 * `plugins_loaded`.
 *
 * @class       VuloCart class
 * @version     1.0.0
 * @author      VuloLabs
 */
final class VuloCart {

    /**
     * Holds the single instance of the class (singleton pattern).
     *
     * @var self|null
     */
    private static $instance = null;

    /**
     * The main plugin file path.
     *
     * @var string
     */
    private $file = '';

    /**
     * Container for shared class instances and config values.
     *
     * @var array
     */
    private $container = array();

    /**
     * Class constructor.
     *
     * @param string $file Main plugin file path.
     */
    public function __construct( $file ) {
        require_once trailingslashit( dirname( $file ) ) . '/config.php';

        $this->file                        = $file;
        $this->container['plugin_url']     = trailingslashit( plugins_url( '', $file ) );
        $this->container['plugin_path']    = trailingslashit( dirname( $file ) );
        $this->container['plugin_base']    = plugin_basename( $file );
        $this->container['version']        = VULOCART_PLUGIN_VERSION;
        $this->container['rest_namespace'] = 'vulocart/v1';
        $this->container['plugin_slug']    = VULOCART_PLUGIN_SLUG;
        $this->container['logger']         = new \VuloLabs\Logging\Logger( 'vulocart' );
        $this->container['log_cleanup']    = new \VuloLabs\Logging\LogCleanup( $this->container['logger'] );
        $this->container['log_cleanup']->schedule();

        // "Advanced" log level: on top of the usual messages/errors, also logs detailed debug output for every
        // module. Off by default, toggled in Settings > Advanced > Logs.
        $this->container['logger']->set_advanced_resolver(
            function () {
                $settings = Utill::settings();

                return in_array( 'enable_debug_logging', (array) $settings['enable_debug_logging'], true );
            }
        );

        register_activation_hook( $file, array( $this, 'activate' ) );
        register_deactivation_hook( $file, array( $this, 'deactivate' ) );

        // uninstall.php isn't in the shared release script's file list, so the routine is registered as a hook.
        register_uninstall_hook( $file, array( Install::class, 'uninstall' ) );

        add_action( 'plugins_loaded', array( $this, 'init_plugin' ) );
    }

    /**
     * Runs on plugin activation. Sets a flag instead of creating tables, because `register_activation_hook()` fires
     * before `plugins_loaded`, when the `dbDelta()` include is not guaranteed to be available. The tables are created
     * later, in init_plugin().
     *
     * @return void
     */
    public function activate() {
        add_option( Utill::OTHER_SETTINGS['run_installer'], true );
        SetupWizard::on_activation();
        flush_rewrite_rules();
    }

    /**
     * Runs on plugin deactivation.
     *
     * @return void
     */
    public function deactivate() {
        flush_rewrite_rules();
        $this->container['log_cleanup']->unschedule();
    }

    /**
     * Boots the plugin once every other active plugin has loaded.
     *
     * @return void
     */
    public function init_plugin() {
        add_action( 'init', array( $this, 'init_classes' ), 0 );

        if ( get_option( Utill::OTHER_SETTINGS['run_installer'] ) ) {
            new Install();
            delete_option( Utill::OTHER_SETTINGS['run_installer'] );
        }
    }

    /**
     * Initializes VuloCart's classes and fires `vulocart_loaded`, the action VuloCart Pro and third-party extensions
     * wait for before booting.
     *
     * @return void
     */
    public function init_classes() {
        $this->container['util'] = new Utill();

        // Each repository interface is bound to its concrete class here, and only here. Every other class asks the
        // container for the interface, so switching storage engines is a change to this binding.
        $this->container['service_container'] = new ServiceContainer();
        $this->container['service_container']->singleton(
            ProductRepositoryInterface::class,
            function () {
                return new WPDBProductRepository();
            }
        );
        $this->container['service_container']->singleton(
            TermRepositoryInterface::class,
            function () {
                return new WPDBTermRepository();
            }
        );
        $this->container['service_container']->singleton(
            AttributeRepositoryInterface::class,
            function () {
                return new WPDBAttributeRepository();
            }
        );
        $this->container['service_container']->singleton(
            ReviewRepositoryInterface::class,
            function () {
                return new WPDBReviewRepository();
            }
        );
        $this->container['service_container']->singleton(
            CheckoutSessionRepositoryInterface::class,
            function () {
                return new WPDBCheckoutSessionRepository();
            }
        );

        $this->container['event_dispatcher'] = new EventDispatcher();

        $this->container['product_service'] = new ProductService(
            $this->container['service_container']->make( ProductRepositoryInterface::class ),
            $this->container['event_dispatcher']
        );

        // Categories/Brands/Collections/Attributes/Reviews (Products menu)
        // - core, always-loaded infrastructure the same way Product is, not
        // a toggleable module (Install.php's own docblock).
        $this->container['term_service']      = new TermService(
            $this->container['service_container']->make( TermRepositoryInterface::class ),
            $this->container['event_dispatcher']
        );
        $this->container['attribute_service'] = new AttributeService(
            $this->container['service_container']->make( AttributeRepositoryInterface::class ),
            $this->container['event_dispatcher']
        );
        // Reviews are the ProductReviews module (modules/ProductReviews): it builds `review_service` when it is on.

        // The Checkout Engine's own orchestration core (Application\
        // CheckoutService's own docblock) - core infrastructure like
        // Product/Term/Attribute/Review above, not a toggleable module:
        // every checkout delivery mode (the free block, vulocart-pro's
        // Popup/Embedded/Hosted modes) needs session tracking to exist
        // regardless of which step modules happen to be active.
        $this->container['checkout_service'] = new CheckoutService(
            $this->container['service_container']->make( CheckoutSessionRepositoryInterface::class ),
            $this->container['event_dispatcher']
        );

        // The module loader is created before the REST dispatcher, so a module constructor can register REST
        // controllers (`vulocart_rest_controllers`) or react to `vulocart_activated_module_{id}` before those hooks
        // fire.
        $this->container['modules'] = new Modules();

        // The store itself, always on: the cart, orders and the checkout steps. They boot before the modules, which
        // build on them.
        $this->container['cart']         = new CartManager();
        $this->container['order']        = new OrderManager();
        $this->container['customer']     = new CustomerManager();
        $this->container['address']      = new AddressStep();
        $this->container['payment']      = new PaymentManager();
        $this->container['review']       = new ReviewStep();
        $this->container['confirmation'] = new ConfirmationStep();
        $this->container['downloads']    = new DownloadsManager();

        // Shipping, Taxes, Marketing, Product Variants and Product Reviews are activated once on a new install. The flag
        // is stored, so switching a module off later is respected and it is never turned back on.
        // `$modules_activated_now` stops load_active_modules() from running a second time in the same request, because
        // activate_modules() already calls it.
        $modules_activated_now = false;

        if ( ! get_option( 'vulocart_modules_seeded' ) ) {
            $this->container['modules']->activate_modules(
                array( 'shipping', 'taxes', 'marketing', 'product-variants', 'product-reviews' )
            );
            update_option( 'vulocart_modules_seeded', true );
            $modules_activated_now = true;
        }

        if ( ! $modules_activated_now ) {
            $this->container['modules']->load_active_modules();
        }

        $this->container['admin']           = new Admin();
        $this->container['frontendscripts'] = new FrontendScripts();
        $this->container['setup']           = new SetupWizard();
        $this->container['rest']            = new RestAPI\Rest();
        $this->container['cors']            = new RestAPI\Cors();
        $this->container['block']           = new Block();
        $this->container['storefront']      = new Storefront\Storefront();
        $this->container['permalinks']      = new Storefront\Permalinks();
        $this->container['discovery']       = new Storefront\Discovery();
        $this->container['theme_compat']    = new Storefront\ThemeCompat();
        $this->container['order_emails']    = new Notifications\OrderEmails();
        $this->container['store_emails']    = new Notifications\StoreEmails();
        $this->container['vulomail']        = new Integrations\VuloMail\Integration();
        $this->container['product_stock']   = new ProductStock();
        $this->container['privacy']         = new Privacy();
        $this->container['engagement']      = new EngagementProvider();

        $previous_version = get_option( Utill::OTHER_SETTINGS['plugin_db_version'], '' );
        if ( version_compare( $previous_version, $this->container['version'], '<' ) ) {
            new Install();
        }

        do_action( 'vulocart_loaded' );
    }

    /**
     * Magic getter for the container.
     *
     * @param string $class_name Container key to retrieve.
     * @return mixed
     * @throws \Exception If the requested key does not exist in the container.
     */
    public function __get( $class_name ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.classFound
        if ( array_key_exists( $class_name, $this->container ) ) {
            return $this->container[ $class_name ];
        }

        throw new \Exception( sprintf( 'Call to unknown class %s.', esc_html( $class_name ) ) );
    }

    /**
     * Whether the container holds a key, so `isset( VuloCart()->product_service )` works. Without this, isset() on
     * a container key was always false (TaxService then taxed every product at the standard class).
     *
     * @param string $class_name Container key.
     * @return bool
     */
    public function __isset( $class_name ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.classFound
        return isset( $this->container[ $class_name ] );
    }

    /**
     * Magic setter for the container.
     *
     * @param string $class_name Container key to store under.
     * @param mixed  $value      Value to store.
     * @return void
     */
    public function __set( $class_name, $value ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.classFound
        $this->container[ $class_name ] = $value;
    }

    /**
     * Returns the single instance of this class, creating it if necessary.
     *
     * @param string $file Main plugin file path.
     * @return self
     */
    public static function init( $file ) {
        if ( null === self::$instance ) {
            self::$instance = new self( $file );
        }

        return self::$instance;
    }
}
