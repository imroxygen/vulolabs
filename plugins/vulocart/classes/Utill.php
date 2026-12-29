<?php
/**
 * Utill class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

defined( 'ABSPATH' ) || exit;

/**
 * Central registry of table names, option keys and setting defaults used across the plugin.
 *
 * @class       Utill class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Utill {

    /**
     * Every table VuloCart Free creates, core and modules, keyed by its name without `vulocart_`. The site's prefix goes
     * in front: `$wpdb->prefix . Utill::TABLES['orders']`. VuloCart Pro's are in its own Utill class.
     *
     * Install::uninstall() drops them all, so a new table is added here.
     *
     * @var array<string, string>
     */
    const TABLES = array(
        'products'                  => 'vulocart_products',
        'product_variants'          => 'vulocart_product_variants',
        'product_variant_options'   => 'vulocart_product_variant_options',
        'product_variant_stock_log' => 'vulocart_product_variant_stock_log',
        'terms'                     => 'vulocart_terms',
        'attributes'                => 'vulocart_attributes',
        'attribute_values'          => 'vulocart_attribute_values',
        'reviews'                   => 'vulocart_reviews',
        'carts'                     => 'vulocart_carts',
        'cart_items'                => 'vulocart_cart_items',
        'checkout_sessions'         => 'vulocart_checkout_sessions',
        'orders'                    => 'vulocart_orders',
        'order_items'               => 'vulocart_order_items',
        'payment_transactions'      => 'vulocart_payment_transactions',
        'customers'                 => 'vulocart_customers',
        'customer_addresses'        => 'vulocart_customer_addresses',
        'customer_notes'            => 'vulocart_customer_notes',
        'coupons'                   => 'vulocart_coupons',
        'download_grants'           => 'vulocart_download_grants',
        'shipping_zones'            => 'vulocart_shipping_zones',
        'shipping_rates'            => 'vulocart_shipping_rates',
        'tax_rates'                 => 'vulocart_tax_rates',
        'ai_usage_log'              => 'vulocart_ai_usage_log',
        'migration_map'             => 'vulocart_migration_map',
    );

    /**
     * Option keys used by the bootstrap/Install flow.
     *
     * @var array
     */
    const OTHER_SETTINGS = array(
        'run_installer'     => 'vulocart_run_installer',
        'plugin_db_version' => 'vulocart_version',
    );

    /**
     * Option name the list of active module ids is stored under (see Modules::load_active_modules()).
     *
     * @var string
     */
    const ACTIVE_MODULES_DB_KEY = 'vulocart_all_active_module_list';

    /**
     * Option name the Settings screens read and write: a single flat `wp_options` row.
     *
     * @var string
     */
    const SETTINGS_KEY = 'vulocart_settings';

    /**
     * Kilograms in one of each weight unit a product can be edited in. Weights are always stored in kg; a product's
     * `meta.weight_unit` is only the unit it is shown and typed in (src/services/weight.ts converts in the editor).
     *
     * @var array<string, float>
     */
    const KG_PER_WEIGHT_UNIT = array(
        'kg' => 1.0,
        'g'  => 0.001,
        'lb' => 0.45359237,
        'oz' => 0.028349523125,
    );

    /**
     * Every known setting key and its default, so a missing or never-saved key still has a sensible value. Grouped by
     * the Settings tabs (src/components/Settings/*.ts).
     *
     * On/off toggle fields (`type: 'checkbox', look: 'toggle'`) are stored as an array, not a boolean: the array
     * holds the one selected option's value when on and is empty when off. Every toggle default follows that shape.
     *
     * Most values are read by Shipping\Application\ShippingService, Taxes\Application\TaxService,
     * Payment\PaymentService and Order\OrderService::create_from_cart(), which use them to
     * work out the shipping cost, tax amount and initial payment status on the server. Checkout options (guest
     * checkout, terms, phone number) are sent to the checkout block by Block::enqueue_frontend_config() and checked
     * again on the server by Order\Rest::create_item().
     *
     * There is no on/off key for MCP or AI: turning those on is done by activating their module on the Modules
     * screen. Only MCP's API key (`mcp_api_key`) is stored here, and AI has no stored setting at all (it is a
     * VuloCloud connection, see classes/AI/VuloCloudConnection.php).
     *
     * @var array
     */
    const SETTINGS_DEFAULTS = array(
        // General.
        'default_currency'              => 'USD',
        // How prices are written (Storefront\ProductView::money(), src/blocks/shared/money.ts). `auto` and empty
        // separators follow the site language.
        'currency_position'             => 'auto',
        'thousand_separator'            => '',
        'decimal_separator'             => '',
        // Where the store sells (billing country): all, specific (selling_countries) or all_except (selling_countries_except).
        'selling_locations'             => 'all',
        'selling_countries'             => array(),
        'selling_countries_except'      => array(),
        // Where it ships: selling (the same countries), all, or specific (shipping_countries).
        'shipping_locations'            => 'selling',
        'shipping_countries'            => array(),
        // Store location (Settings → General). Country and state are also what tax falls back to.
        'store_address'                 => '',
        'store_city'                    => '',
        'store_postcode'                => '',

        // Frontend.
        // Storefront listing template (Storefront::render_collection()): grid|compact|list|showcase.
        'listing_template'              => 'grid',
        'listing_columns'               => '4',

        // Catalog.
        'low_stock_threshold'           => 5,
        // Sold-out products are left out of the shop's lists; their own page still opens.
        'hide_out_of_stock'             => array(),
        // Adding a product starts on the "What are you selling?" screen; off = pick the type on the product page.
        'ask_product_type'              => array( 'ask_product_type' ),

        // Cart.
        'cart_expiry_days'              => 14,

        // Checkout.
        'guest_checkout_enabled'        => array( 'guest_checkout_enabled' ),
        'account_registration_enabled'  => array( 'account_registration_enabled' ),
        'require_terms_acceptance'      => array(),
        'checkout_terms_url'            => '',
        // Whether the checkout asks for a phone number: hidden, optional or required.
        'checkout_phone'                => 'optional',
        // Checkout\CheckoutMode::free() - which of the two free
        // delivery modes Checkout.tsx mounts CheckoutEngine in.
        'checkout_mode'                 => \VuloCart\Checkout\CheckoutMode::MULTI_STEP,

        // Where "Proceed to checkout" / "Buy now" lead: page, or (VuloCart Pro) popup, drawer, hosted, one_click.
        'checkout_delivery'             => 'page',

        // The steps the checkout shows, in their natural order. Customer and Payment are always kept.
        'checkout_steps'                => array( 'customer', 'address', 'shipping', 'payment', 'review' ),
        // The optional fields the checkout shows: the buyer's name and the address's second line.
        'checkout_fields'               => array( 'name', 'address_2' ),

        // Checkout extras (VuloCart Pro): any of order_notes, address_autocomplete.
        'checkout_extras'               => array(),

        // Payments.
        'enable_manual_payment'         => array( 'enable_manual_payment' ),
        'default_payment_status'        => 'pending',
        'enable_bank_transfer'          => array(),
        'bank_transfer_account_name'    => '',
        'bank_transfer_bank_name'       => '',
        'bank_transfer_account_number'  => '',
        'bank_transfer_routing_number'  => '',
        'bank_transfer_iban'            => '',
        'bank_transfer_bic'             => '',
        'bank_transfer_instructions'    => '',
        'enable_cash_on_delivery'       => array(),
        'enable_stripe'                 => array(),
        // `live` or `sandbox`: which key set below StripeGateway uses.
        'stripe_mode'                   => 'live',
        'stripe_publishable_key'        => '',
        'stripe_secret_key'             => '',
        'stripe_webhook_secret'         => '',
        'stripe_test_publishable_key'   => '',
        'stripe_test_secret_key'        => '',
        'stripe_test_webhook_secret'    => '',
        'enable_paypal'                 => array(),
        // `live` or `sandbox`: which credentials below PaypalGateway uses.
        'paypal_mode'                   => 'live',
        'paypal_client_id'              => '',
        'paypal_client_secret'          => '',
        'paypal_webhook_id'             => '',
        'paypal_test_client_id'         => '',
        'paypal_test_client_secret'     => '',
        'paypal_test_webhook_id'        => '',
        'payment_capture_mode'          => 'immediate',

        // Shipping.
        'flat_rate_shipping_cost'       => 0,
        // Local pickup, offered next to the other shipping methods. The label falls back to "Local pickup".
        'local_pickup_enabled'          => array(),
        'local_pickup_label'            => '',
        'local_pickup_cost'             => 0,
        'local_pickup_details'          => '',

        // Taxes.
        'default_tax_rate_percent'      => 0,
        'prices_include_tax'            => array(),
        // Where tax is worked out for: the `shipping` or `billing` address, or the `store`'s own. Shipping can be taxed too.
        'tax_based_on'                  => 'shipping',
        'tax_shipping'                  => array( 'tax_shipping' ),
        'store_country'                 => '',
        'store_state'                   => '',
        // Prices in the shop and in the cart/checkout: incl or excl tax; `auto` shows them as they are entered.
        'tax_display_shop'              => 'auto',
        'tax_display_cart'              => 'auto',
        // Text after a price in the shop, e.g. "incl. VAT".
        'price_display_suffix'          => '',

        // Email.
        'send_order_confirmation_email' => array( 'send_order_confirmation_email' ),
        'send_status_update_email'      => array( 'send_status_update_email' ),
        'notification_from_email'       => '',
        // Emails to the store itself (Notifications\StoreEmails): any of new_order, low_stock, out_of_stock.
        'store_emails'                  => array( 'new_order', 'low_stock', 'out_of_stock' ),
        // Where they go: one or more addresses, comma-separated; '' is the site's admin email.
        'store_email_recipient'         => '',

        // MCP.
        'mcp_api_key'                   => '',

        // Advanced.
        'enable_debug_logging'          => array(),
        // What deleting the plugin does with the store's data: keep_data or delete_everything (Install::uninstall()).
        'keep_data_uninstall'           => 'keep_data',
    );

    /**
     * The saved settings, with the default for every key that was never saved.
     *
     * @return array
     */
    public static function settings(): array {
        $saved = get_option( self::SETTINGS_KEY, array() );

        return wp_parse_args( is_array( $saved ) ? $saved : array(), self::SETTINGS_DEFAULTS );
    }

    /**
     * Whether customers get an email when their order's status changes.
     *
     * @return bool
     */
    public static function status_emails_on(): bool {
        return ! empty( self::settings()['send_status_update_email'] );
    }

    /**
     * Whether VuloCart Pro is installed, active and licensed. Asks Pro through the `vulocart_is_data_populated` filter
     * (false when Pro is not present) instead of checking for the plugin directly.
     *
     * @return bool
     */
    public function vulocart_is_data_populated(): bool {
        return (bool) apply_filters( 'vulocart_has_populated_data', false );
    }
}
