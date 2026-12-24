<?php
/**
 * ProductTypes class file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI\Controllers;

use VuloCart\Domain\Product\ProductType;

defined( 'ABSPATH' ) || exit;

/**
 * Product Types REST controller: backs the "Product Types" page of the Products menu (`src/pages/ProductTypes/`).
 *
 * A product type is not a merchant-created record. The list is a closed, PHP-registered set
 * (Domain\Product\ProductType) that drives per-type behaviour in the editor (`TYPE_FIELD_CONFIG`) and in
 * Controllers\Products (`TYPE_DETAIL_FIELDS`). The page shows the real number of products per type and lets an admin
 * switch a type off, which only stops it being offered when creating a product; the option
 * `vulocart_disabled_product_types` stores the switched-off types.
 *
 * @class       ProductTypes class
 * @version     1.0.0
 * @author      VuloLabs
 */
class ProductTypes extends \WP_REST_Controller {

    /**
     * REST base for this controller's routes.
     *
     * @var string
     */
    protected $rest_base = 'product-types';

    /**
     * One short, merchant-facing description per ProductType constant -
     * same hand-maintained-list convention every other small, stable
     * lookup table in this codebase already uses (e.g.
     * src/modules-config.ts's module descriptions).
     *
     * @var array<string, string>
     */
    const DESCRIPTIONS = array(
        'physical'     => 'A tangible item that ships to the buyer - has weight, dimensions, and stock.',
        'digital'      => 'A downloadable file or licensed digital good - no shipping.',
        'subscription' => 'A recurring charge on a billing interval (e.g. monthly, yearly).',
        'course'       => 'Structured lessons a buyer enrolls in.',
        'service'      => 'Work done for the buyer, from their brief to the delivery.',
        'membership'   => 'Ongoing access to gated content or benefits.',
        'booking'      => 'A reservable time slot (e.g. an appointment or table).',
        'rental'       => 'A physical item rented for a period, then returned.',
        'bundle'       => 'Multiple products sold together as one purchasable item.',
        'donation'     => 'A buyer-chosen or fixed contribution amount.',
        'gift_card'    => 'A stored-value card redeemable for a future purchase.',
        'license'      => 'A software/content license key.',
    );

    /**
     * The types the free plugin sells; every other type needs VuloCart Pro. Digital is free because Free delivers the
     * file itself (the Downloads module); license keys stay in Pro (see SUBTYPE_MODULES).
     *
     * @var string[]
     */
    const FREE_TYPES = array( 'physical', 'digital' );

    /**
     * Option holding the types a merchant has switched off (everything else is on).
     */
    const DISABLED_OPTION = 'vulocart_disabled_product_types';

    /**
     * Types that cannot be sold without a vulocart-pro module: type => the module and the page that manages it.
     *
     * A product of one of these types cannot be added to a cart while its module is off (see `type_block_reason()`),
     * so a store never sells something nothing will deliver. Some modules are not built yet (Courses):
     * their types stay blocked until a module with that id exists, and have no page to link to (`page` null).
     *
     * @var array<string, array{module: string, label: string, page: string|null, view: string|null}>
     */
    const PRO_REQUIRED = array(
        'subscription' => array(
            'module' => 'recurring-billing',
            'label'  => 'Subscriptions',
            'page'   => 'orders',
            'view'   => 'subscriptions',
        ),
        'booking'      => array(
            'module' => 'bookings',
            'label'  => 'Bookings',
            'page'   => 'orders',
            'view'   => 'bookings',
        ),
        'gift_card'    => array(
            'module' => 'gift-cards',
            'label'  => 'Gift Cards',
            'page'   => 'products',
            'view'   => 'gift-cards',
        ),
        'course'       => array(
            'module' => 'courses',
            'label'  => 'Courses',
            'page'   => 'customers',
            'view'   => 'students',
        ),
        'service'      => array(
            'module' => 'services',
            'label'  => 'Services',
            'page'   => 'orders',
            'view'   => 'services',
        ),
        'membership'   => array(
            'module' => 'memberships',
            'label'  => 'Memberships',
            'page'   => 'customers',
            'view'   => 'memberships',
        ),
        'rental'       => array(
            'module' => 'rentals',
            'label'  => 'Rentals',
            'page'   => 'orders',
            'view'   => 'rentals',
        ),
        'bundle'       => array(
            'module' => 'bundles',
            'label'  => 'Bundles',
            'page'   => null,
            'view'   => null,
        ),
        'donation'     => array(
            'module' => 'donations',
            'label'  => 'Donations',
            'page'   => 'orders',
            'view'   => 'donations',
        ),
        'license'      => array(
            'module' => 'licensing',
            'label'  => 'Software Licensing',
            'page'   => 'orders',
            'view'   => 'licenses',
        ),
    );

    /**
     * Shopper- and merchant-facing names of the modules a subtype needs (SUBTYPE_MODULES).
     *
     * @var array<string, string>
     */
    const MODULE_LABELS = array(
        'product-variants' => 'Product Variants',
        'licensing'        => 'Software Licensing',
        'pre-orders'       => 'Pre-orders',
    );

    /**
     * Subtypes that only work while a module is active: type => subtype => module id. Product Variants ships in this
     * plugin, Pre-orders and Software Licensing in vulocart-pro. While the module is off no product can become that
     * subtype, and products that already are stay as they are but cannot be bought (see `purchase_block_reason()`), so
     * nothing is deleted and nothing is sold without the module.
     *
     * @var array<string, array<string, string>>
     */
    const SUBTYPE_MODULES = array(
        // Pre-order and Made to order: nothing in Free keeps pre-orders until their release date or shows the
        // production time, so they need vulocart-pro's Pre-orders module.
        'physical' => array(
            'variable'      => 'product-variants',
            'preorder'      => 'pre-orders',
            'made_to_order' => 'pre-orders',
        ),
        'digital'  => array( 'software' => 'licensing' ),
    );

    /**
     * The module a subtype needs, or null.
     *
     * @param string $type    Product type.
     * @param string $subtype Product subtype.
     * @return string|null
     */
    public static function subtype_module( $type, $subtype ) {
        return self::SUBTYPE_MODULES[ (string) $type ][ (string) $subtype ] ?? null;
    }

    /**
     * Whether a subtype is unavailable right now because the module it needs is off.
     *
     * @param string $type    Product type.
     * @param string $subtype Product subtype.
     * @return bool
     */
    public static function is_subtype_locked( $type, $subtype ): bool {
        $module = self::subtype_module( $type, $subtype );

        return null !== $module && ! VuloCart()->modules->is_active( $module );
    }

    /**
     * The module a subtype needs, by name, for messages.
     *
     * @param string $module Module id.
     * @return string
     */
    public static function module_label( string $module ): string {
        return self::MODULE_LABELS[ $module ] ?? ucwords( str_replace( '-', ' ', $module ) );
    }

    /**
     * The module a type needs (PRO_REQUIRED), or null when the type needs none.
     *
     * @param string $type Product type.
     * @return string|null
     */
    public static function required_module( string $type ) {
        return self::PRO_REQUIRED[ $type ]['module'] ?? null;
    }

    /**
     * Whether no installed plugin offers the module a type needs yet, so the type cannot be turned on at all. Only
     * answered while Pro is active and licensed: without Pro every Pro module is missing, and "needs VuloCart Pro" is
     * the right message then.
     *
     * @param string $type Product type.
     * @return bool
     */
    public static function is_coming_soon( string $type ): bool {
        $module = self::required_module( $type );

        if ( null === $module || ! VuloCart()->util->vulocart_is_data_populated() ) {
            return false;
        }

        foreach ( VuloCart()->modules->get_all_modules() as $entry ) {
            if ( isset( $entry['id'] ) && $entry['id'] === $module ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether products of a type can be sold right now: the type is free, or Pro is licensed and the module the type
     * needs (if any) is active.
     *
     * @param string $type Product type.
     * @return bool
     */
    public static function is_type_sellable( string $type ): bool {
        if ( in_array( $type, self::locked_types(), true ) ) {
            return false;
        }

        $module = self::required_module( $type );

        return null === $module || VuloCart()->modules->is_active( $module );
    }

    /**
     * Why a product cannot be bought right now, or null when it can: its type needs VuloCart Pro or a module that is
     * off (nothing would deliver it: no subscription renews, no booking is held), or its subtype needs a module that
     * is off (a product with options while Product Variants is off would sell without its options).
     *
     * @param \VuloCart\Domain\Product\Product $product The product.
     * @return string|null Shopper-facing reason.
     */
    public static function purchase_block_reason( $product ) {
        $subtype = is_array( $product->meta ) && isset( $product->meta['subtype'] ) ? (string) $product->meta['subtype'] : '';

        if ( ! self::is_type_sellable( (string) $product->type ) || self::is_subtype_locked( (string) $product->type, $subtype ) ) {
            /* translators: %s: product name. */
            return sprintf( __( '%s is not available to buy right now.', 'vulocart' ), $product->title );
        }

        return null;
    }

    /**
     * Pro pages that add to a type without being required for it: type => list of pages. Pricing Rules can target
     * any type, so it is listed for all of them (see `pro_extras()`).
     *
     * @var array<string, array<int, array{label: string, page: string, view: string}>>
     */
    const PRO_EXTRAS = array(
        'physical'   => array(
            array( 'label' => 'Warehouses', 'page' => 'inventory', 'view' => 'warehouses' ),
            array( 'label' => 'Shipping zones', 'page' => 'shipping', 'view' => 'zones' ),
        ),
        'rental'     => array(
            array( 'label' => 'Warehouses', 'page' => 'inventory', 'view' => 'warehouses' ),
            array( 'label' => 'Shipping zones', 'page' => 'shipping', 'view' => 'zones' ),
        ),
        'bundle'     => array(
            array( 'label' => 'Warehouses', 'page' => 'inventory', 'view' => 'warehouses' ),
            array( 'label' => 'Shipping zones', 'page' => 'shipping', 'view' => 'zones' ),
        ),
        'membership' => array(
            array( 'label' => 'Customer groups', 'page' => 'customers', 'view' => 'groups' ),
        ),
    );

    /**
     * The Settings screen that configures a type, where one applies: type => Settings subtab and its label.
     *
     * @var array<string, array{label: string, subtab: string}>
     */
    const SETTINGS = array(
        'physical'     => array( 'label' => 'Shipping settings', 'subtab' => 'shipping' ),
        'rental'       => array( 'label' => 'Shipping settings', 'subtab' => 'shipping' ),
        'bundle'       => array( 'label' => 'Shipping settings', 'subtab' => 'shipping' ),
        'subscription' => array( 'label' => 'Payment settings', 'subtab' => 'payments' ),
    );

    /**
     * Every Pro page related to a type: its own extras plus Pricing Rules, which applies to all types.
     *
     * @param string $type Product type.
     * @return array<int, array{label: string, page: string, view: string}>
     */
    private static function pro_extras( string $type ): array {
        return array_merge(
            self::PRO_EXTRAS[ $type ] ?? array(),
            array( array( 'label' => 'Pricing rules', 'page' => 'products', 'view' => 'pricing-rules' ) )
        );
    }

    /**
     * The types switched off, as a clean list of known type values.
     *
     * @return string[]
     */
    public static function disabled_types(): array {
        $stored = get_option( self::DISABLED_OPTION, array() );

        return is_array( $stored ) ? array_values( array_intersect( ProductType::all(), $stored ) ) : array();
    }

    /**
     * Whether a type needs VuloCart Pro.
     *
     * @param string $type Product type.
     * @return bool
     */
    public static function is_pro_type( string $type ): bool {
        return ! in_array( $type, self::FREE_TYPES, true );
    }

    /**
     * The types that cannot be offered right now: the Pro-only ones while Pro is not active and licensed.
     *
     * @return string[]
     */
    public static function locked_types(): array {
        if ( VuloCart()->util->vulocart_is_data_populated() ) {
            return array();
        }

        return array_values( array_filter( ProductType::all(), array( __CLASS__, 'is_pro_type' ) ) );
    }

    /**
     * Registers this controller's REST routes.
     *
     * @return void
     */
    public function register_routes() {
        register_rest_route(
            VuloCart()->rest_namespace,
            '/' . $this->rest_base,
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_items' ),
                'permission_callback' => array( $this, 'admin_permissions_check' ),
            )
        );

        register_rest_route(
            VuloCart()->rest_namespace,
            '/' . $this->rest_base . '/(?P<type>[a-z_]+)',
            array(
                'methods'             => \WP_REST_Server::EDITABLE,
                'callback'            => array( $this, 'update_item' ),
                'permission_callback' => array( $this, 'admin_permissions_check' ),
            )
        );
    }

    /**
     * Switches one product type on or off. Existing products of a type that is switched off keep working;
     * the type just stops being offered when creating one. At least one type always stays on.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function update_item( $request ) {
        $type = sanitize_key( (string) $request->get_param( 'type' ) );

        if ( ! in_array( $type, ProductType::all(), true ) ) {
            return new \WP_Error( 'vulocart_unknown_product_type', esc_html__( 'Unknown product type.', 'vulocart' ), array( 'status' => 404 ) );
        }

        $disabled = self::disabled_types();

        if ( rest_sanitize_boolean( $request->get_param( 'enabled' ) ) ) {
            $disabled = array_values( array_diff( $disabled, array( $type ) ) );
        } else {
            $disabled = array_values( array_unique( array_merge( $disabled, array( $type ) ) ) );

            if ( count( $disabled ) >= count( ProductType::all() ) ) {
                return new \WP_Error( 'vulocart_last_product_type', esc_html__( 'At least one product type must stay enabled.', 'vulocart' ), array( 'status' => 400 ) );
            }
        }

        update_option( self::DISABLED_OPTION, $disabled );

        return $this->get_items( $request );
    }

    /**
     * Checks whether the current user can view the Product Types page.
     *
     * @return bool
     */
    public function admin_permissions_check() {
        return current_user_can( 'manage_options' );
    }

    /**
     * Lists every ProductType with its description and a real, live count
     * of products currently using it.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_items( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $counts = VuloCart()->product_service->count_products_by_type();

        $disabled = self::disabled_types();
        $types    = array_map(
            function ( $type ) use ( $counts, $disabled ) {
                return array(
                    'type'           => $type,
                    'description'    => self::DESCRIPTIONS[ $type ] ?? '',
                    'product_count' => isset( $counts[ $type ] ) ? $counts[ $type ] : 0,
                    'enabled'        => ! in_array( $type, $disabled, true ),
                    'pro_only'       => self::is_pro_type( $type ),
                    'pro'            => self::PRO_REQUIRED[ $type ] ?? null,
                    'coming_soon'    => self::is_coming_soon( $type ),
                    'pro_extras'     => self::pro_extras( $type ),
                    'settings'       => self::SETTINGS[ $type ] ?? null,
                );
            },
            ProductType::all()
        );

        return rest_ensure_response( $types );
    }
}
