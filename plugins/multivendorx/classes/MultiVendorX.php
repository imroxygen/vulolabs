<?php
/**
 * MultiVendorX class file
 *
 * @package MultiVendorX
 */

namespace MultiVendorX;

defined( 'ABSPATH' ) || exit;
use Automattic\WooCommerce\Utilities\FeaturesUtil;
use MultiVendorX\Utill;
use MultiVendorX\Abilities\Abilities;
use VuloLabs\PluginLifecycle\PluginLifecycle;

/**
 * MultiVendorX Class.
 *
 * @class       Module class
 * @version     5.0.0
 * @author      MultiVendorX
 */
final class MultiVendorX {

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
     * Container for dependency injection or shared resources.
     *
     * @var array
     */
    private $container = array();

    /**
     * Class constructor
     *
     * @param object $file file.
     */
    public function __construct( $file ) {
        require_once trailingslashit( dirname( $file ) ) . '/config.php';

        $this->file                               = $file;
        $this->container['plugin_url']            = trailingslashit( plugins_url( '', $plugin = $file ) );
        $this->container['plugin_path']           = trailingslashit( dirname( $file ) );
        $this->container['plugin_base']           = plugin_basename( $file );
        $this->container['multivendorx_logs_dir'] = ( trailingslashit( wp_upload_dir( null, false )['basedir'] ) . 'mw-logs' );
        $this->container['version']               = MULTIVENDORX_PLUGIN_VERSION;
        $this->container['rest_namespace']        = 'multivendorx/v1';
        $this->container['plugin_slug']           = MULTIVENDORX_WORDPRESS_SLUG;
        $this->container['block_paths']           = array();
        $this->container['is_dev']                = defined( 'WP_ENV' ) && WP_ENV === 'development';
        $this->container['date_format']           = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
        $this->container['logger']                = new \VuloLabs\Logging\Logger( 'multivendorx' );
        $this->container['log_cleanup']           = new \VuloLabs\Logging\LogCleanup( $this->container['logger'] );
        $this->container['webhooks']              = new \VuloLabs\Webhooks\Webhooks(
            array(
                'table_name'     => Utill::TABLES['webhooks'],
                'rest_namespace' => $this->container['rest_namespace'],
                'plugin_slug'    => 'multivendorx',
                'logger'         => $this->container['logger'],
            )
        );

        // "Advanced" log level: off by default, toggled in Settings > Log.
        $this->container['logger']->set_advanced_resolver(
            function () {
                return in_array( 'multivendorx_adv_log', (array) MultiVendorX()->setting->get_setting( 'multivendorx_adv_log', array() ), true );
            }
        );

        register_activation_hook( $file, array( $this, 'activate' ) );
        register_deactivation_hook( $file, array( $this, 'deactivate' ) );

        add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );
        add_action( 'woocommerce_loaded', array( $this, 'init_plugin' ) );
        add_action( 'plugins_loaded', array( $this, 'is_woocommerce_loaded' ) );
        add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );
        // Major update notice.
		add_action( 'in_plugin_update_message-dc-woocommerce-multi-vendor/dc_product_vendor.php', array( $this, 'multivendorx_plugin_update_message' ) );
    }

    /**
     * Show a plugin update message on the plugin update screen for major versions.
     *
     * This is hooked to display a custom admin notice when the installed version is less than 5.0.0.
     *
     * @return void
     */
    public function multivendorx_plugin_update_message() {
        if ( version_compare( MULTIVENDORX_PLUGIN_VERSION, '5.0.0', '<' ) ) {
            echo '<p><strong>Heads up!</strong> 5.0.0 is a major update. Make a full site backup before upgrading your marketplace to avoid any undesirable situations.</p>';
            return;
        }
    }

    /**
     * Placeholder for activation function.
     *
     * @return void
     */
    public function activate() {
        add_option( Utill::MULTIVENDORX_OTHER_SETTINGS['run_installer'], true );
        if ( ! get_option( Utill::MULTIVENDORX_OTHER_SETTINGS['installed'] ) ) {
            add_option( Utill::MULTIVENDORX_OTHER_SETTINGS['installed'], true );
            add_option( Utill::MULTIVENDORX_OTHER_SETTINGS['plugin_activated'], true );
        }
        flush_rewrite_rules();
    }

    /**
     * Placeholder for deactivation function.
     *
     * @return void
     */
    public function deactivate() {
        delete_option( Utill::MULTIVENDORX_OTHER_SETTINGS['installed'] );
        delete_option( Utill::MULTIVENDORX_OTHER_SETTINGS['plugin_page_install'] );
        flush_rewrite_rules();

        $this->container['log_cleanup']->unschedule();
    }

    /**
     * Add High Performance Order Storage Support.
     *
     * @return void
     */
    public function declare_compatibility() {
        FeaturesUtil::declare_compatibility( 'custom_order_tables', plugin_basename( $this->file ), true );
    }

    /**
     * Initilizing plugin on WP init.
     *
     * @return void
     */
    public function init_plugin() {
        add_action( 'init', array( $this, 'init_classes' ), 0 );
        if ( get_option( Utill::MULTIVENDORX_OTHER_SETTINGS['run_installer'] ) ) {
            new Install();
            delete_option( Utill::MULTIVENDORX_OTHER_SETTINGS['run_installer'] );
        }

        add_action( 'init', array( $this, 'multivendorx_register_setup_wizard' ) );
    }


    /**
     * Init all MultiVendorX classess.
     * Access this classes using magic method.
     *
     * @return void
     */
    public function init_classes() {
        $this->container['current_user']    = wp_get_current_user();
        $this->container['current_user_id'] = get_current_user_id();

        $this->container['util']            = new Utill();
        $this->container['setting']         = new Setting();
        $this->container['admin']           = new Admin();
        $this->container['frontendScripts'] = new FrontendScripts();
        $this->container['shortcode']       = new Shortcode();
        $this->container['frontend']        = new Frontend();
        $this->container['roles']           = new Roles();
        $this->container['filters']         = new Deprecated\DeprecatedFilterHooks();
        $this->container['actions']         = new Deprecated\DeprecatedActionHooks();
        $this->container['commission']      = new Commission\CommissionManager();
        $this->container['order']           = new Order\OrderManager();
        // Keep the daily-logs retention sweep scheduled even for a site that was already active
        // before this cron was introduced (wp_next_scheduled() inside schedule() prevents a duplicate).
        $this->container['log_cleanup']->schedule();
        $this->container['rest']            = new RestAPI\Rest();
        $this->container['payments']        = new Payments\Payments();
        $this->container['store']           = new Store\Store();
        $this->container['transaction']     = new Transaction\Transaction();
        $this->container['modules']         = new Modules();
        $this->container['status']          = new Status();
        $this->container['product']         = new Product();
        $this->container['coupon']          = new Coupon();
        $this->container['cron']            = new Cron();
        $this->container['block']           = new Block();
        $this->container['notifications']   = new Notifications\Notifications();
        $this->container['widgets']         = new Widgets();
        $this->container['pattern']         = new Pattern();
        $this->container['migration']       = new Migration\Cron();
        // Own option/action/hooks, scoped to this plugin - see VuloLabs\PluginLifecycle\PluginLifecycle.
        $this->container['migration_notice'] = PluginLifecycle::instance()->deactivation( 'multivendorx' );
        $this->container['vulomail']        = new Integrations\VuloMail\Integration();
        $this->container['vuloform']        = new Integrations\VuloForm\Integration();
        $this->container['abilities']       = new Abilities();
        $this->container['engagement_provider'] = new EngagementProvider();
        $this->container['webhooks_panel']      = new \MultiVendorX\Webhooks();

        // Load all active modules.
        $this->container['modules']->load_active_modules();

        $this->container['active_store'] = get_user_meta( get_current_user_id(), Utill::USER_SETTINGS_KEYS['active_store'], true );

        do_action( 'multivendorx_loaded' );
    }

    /**
     * Register setup wizard.
     *
     * @return void
     */
    public function multivendorx_register_setup_wizard() {
        new SetupWizard();
        if ( get_option( Utill::MULTIVENDORX_OTHER_SETTINGS['plugin_activated'] ) ) {
            delete_option( Utill::MULTIVENDORX_OTHER_SETTINGS['plugin_activated'] );
            wp_safe_redirect( admin_url( 'index.php?page=multivendorx-setup' ) );
            exit;
        }
    }

    /**
     * Take action based on if woocommerce is not loaded.
     *
     * @return void
     */
    public function is_woocommerce_loaded() {
        if ( did_action( 'woocommerce_loaded' ) || ! is_admin() ) {
            $previous_version = get_option( Utill::MULTIVENDORX_OTHER_SETTINGS['plugin_db_version'], '' );
            if ( version_compare( $previous_version, MultiVendorX()->version, '<' ) ) {
                new Install();
            }
            return;
        }
    }

    /**
     * Add metadata links (e.g. documentation, support) to the plugin row on the Plugins screen.
     *
     * @param array  $links An array of the plugin's metadata links.
     * @param string $file  The path to the plugin file relative to the plugins directory.
     *
     * @return array Modified array of metadata links.
     */
    public function plugin_row_meta( $links, $file ) {
        if ( MultiVendorX()->plugin_base === $file ) {
            $row_meta = array(
                'docs'    => '<a href="https://multivendorx.com/docs/?utm_source=wpadmin&utm_medium=pluginsettings&utm_campaign=multivendorx" aria-label="' . esc_attr__( 'View WooCommerce documentation', 'dc-woocommerce-multi-vendor' ) . '" target="_blank">' . esc_html__( 'Docs', 'dc-woocommerce-multi-vendor' ) . '</a>',
                'support' => '<a href="https://wordpress.org/support/plugin/dc-woocommerce-product-vendor/" aria-label="' . esc_attr__( 'Visit community forums', 'dc-woocommerce-multi-vendor' ) . '" target="_blank">' . esc_html__( 'Support', 'dc-woocommerce-multi-vendor' ) . '</a>',
            );

            if ( ! Utill::multivendorx_is_data_populated() ) {
                $row_meta['go_pro'] = '<a href="' . MULTIVENDORX_PRO_SHOP_URL . '" class="multivendorx-pro-plugin" target="_blank" style="font-weight: 700;background: linear-gradient(110deg, rgb(63, 20, 115) 0%, 25%, rgb(175 59 116) 50%, 75%, rgb(219 75 84) 100%);-webkit-background-clip: text;-webkit-text-fill-color: transparent;">' . __( 'Upgrade to Pro', 'dc-woocommerce-multi-vendor' ) . '</a>';
            }

            return array_merge( $links, $row_meta );
        }

        return $links;
    }

    /**
     * Queue a legacy marketplace plugin (Dokan/WC Vendors/WCFM) for admin-confirmed
     * deactivation, once its order/commission data has already been migrated into
     * MultiVendorX. Called by the Migration\* classes in place of deactivating it directly -
     * see VuloLabs\PluginLifecycle\Deactivation. Keeps MultiVendorX's own notice copy in one
     * place, since the shared package knows nothing about this migration.
     *
     * @param string $basename Plugin basename, e.g. 'dokan-lite/dokan.php'.
     * @return void
     */
    public function request_legacy_plugin_deactivation( $basename ) {
        $this->migration_notice->request(
            $basename,
            array(
                'source'            => 'multivendorx',
                'title'              => __( 'MultiVendorX migration complete', 'dc-woocommerce-multi-vendor' ),
                'description'        => __( 'Your order and commission data has been migrated to MultiVendorX. The previous marketplace plugin is still active - deactivate it now?', 'dc-woocommerce-multi-vendor' ),
                'deactivate_label'   => __( 'Deactivate now', 'dc-woocommerce-multi-vendor' ),
                'dismiss_label'      => __( 'Not now', 'dc-woocommerce-multi-vendor' ),
                'forbidden_message'  => __( 'You do not have permission to do this.', 'dc-woocommerce-multi-vendor' ),
            )
        );
    }

    /**
     * Magic getter function to get the reference of class.
     * Accept class name, If valid return reference, else Wp_Error.
     *
     * @param  mixed $class_name all classes.
     */
    public function __get( $class_name ) {
     // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.classFound
        if ( array_key_exists( $class_name, $this->container ) ) {
            return $this->container[ $class_name ];
        }

        return new \WP_Error( sprintf( 'Call to unknown class %s.', $class_name ) );
    }

    /**
     * Magic setter function to store a reference of a class.
     * Accepts a class name as the key and stores the instance in the container.
     *
     * @param string $class_name The class name or key to store the instance.
     * @param object $value The instance of the class to store.
     */
    public function __set( $class_name, $value ) {
     // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.classFound
        $this->container[ $class_name ] = $value;
    }

    /**
     * Initializes the Multivendorx class.
     * Checks for an existing instance
     * And if it doesn't find one, create it.
     *
     * @param  mixed $file file.
     * @return object | null
     */
    public static function init( $file ) {
        if ( null === self::$instance ) {
            self::$instance = new self( $file );
        }

        return self::$instance;
    }
}
