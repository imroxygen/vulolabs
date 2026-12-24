<?php
/**
 * AccountRest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Customer;

use VuloCart\Notifications\OrderSections;

defined( 'ABSPATH' ) || exit;

/**
 * The customer account page's REST routes (the `vulocart/account` block), all for the signed-in customer only:
 *
 * - `GET /customer/me/account`: the account's tabs. Free has Orders, Downloads and Addresses; filter
 *   `vulocart_account_tabs` adds more (Subscriptions, Bookings, Memberships, Licenses, Gift cards...).
 * - `GET /customer/me/account/{tab}`: a module tab's content as sections (`{ id, title, items: [ { label, value?,
 *   url? } ] }`, the same shape as an order's sections), from filter `vulocart_account_tab_{tab}`. A module that
 *   needs a richer screen registers a renderer for its tab id in the browser instead
 *   (`window.vulocartAccountTabs`, see src/blocks/account/Account.tsx).
 * - `GET /customer/me/orders`: the customer's orders, newest first: placed while signed in, or as a guest with the
 *   account's email.
 * - `GET /customer/me/orders/{order_number}`: one of those orders, with its sections (downloads, codes, bookings) and,
 *   while it is unpaid, `payment`: how to pay it (Payment\Application\OrderPayments::offer()).
 *
 * A guest has no account; the account block shows them one order from the link in their order email (order number
 * and access token, through `GET /orders/track`).
 *
 * @class       AccountRest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class AccountRest extends \WP_REST_Controller {

    /**
     * AccountRest constructor.
     */
    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Registers the account routes.
     *
     * @return void
     */
    public function register_routes(): void {
        $namespace = VuloCart()->rest_namespace;

        register_rest_route(
            $namespace,
            '/customer/me/account',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_account' ),
                'permission_callback' => 'is_user_logged_in',
            )
        );

        register_rest_route(
            $namespace,
            '/customer/me/account/(?P<tab>[a-z0-9_-]+)',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_tab' ),
                'permission_callback' => 'is_user_logged_in',
            )
        );

        register_rest_route(
            $namespace,
            '/customer/me/orders',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_orders' ),
                'permission_callback' => 'is_user_logged_in',
            )
        );

        register_rest_route(
            $namespace,
            '/customer/me/orders/(?P<order_number>[A-Za-z0-9\-]+)',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_order' ),
                'permission_callback' => 'is_user_logged_in',
            )
        );
    }

    /**
     * The account's tabs, in order.
     *
     * @return array<int, array{id: string, label: string, icon: string}>
     */
    public static function tabs(): array {
        $tabs = array(
            array(
                'id'    => 'orders',
                'label' => __( 'Orders', 'vulocart' ),
                'icon'  => 'package',
            ),
            array(
                'id'    => 'downloads',
                'label' => __( 'Downloads', 'vulocart' ),
                'icon'  => 'download',
            ),
            array(
                'id'    => 'addresses',
                'label' => __( 'Addresses', 'vulocart' ),
                'icon'  => 'map-pin',
            ),
        );

        /**
         * `vulocart_account_tabs` - the customer account's tabs. Add `{ id, label }`; the tab's content comes from
         * `vulocart_account_tab_{id}` (or a browser renderer registered for that id). An optional `icon` names one of
         * the icons in src/blocks/account/Icon.tsx; a tab without one gets a folder.
         *
         * @param array<int, array{id: string, label: string, icon?: string}> $tabs Tabs so far.
         * @param \WP_User                                     $user    The signed-in customer.
         */
        $tabs  = apply_filters( 'vulocart_account_tabs', $tabs, wp_get_current_user() );
        $clean = array();

        foreach ( is_array( $tabs ) ? $tabs : array() as $tab ) {
            if ( is_array( $tab ) && ! empty( $tab['id'] ) && ! empty( $tab['label'] ) ) {
                $clean[] = array(
                    'id'    => sanitize_key( (string) $tab['id'] ),
                    'label' => sanitize_text_field( (string) $tab['label'] ),
                    'icon'  => sanitize_key( (string) ( $tab['icon'] ?? '' ) ),
                );
            }
        }

        return $clean;
    }

    /**
     * The signed-in customer and the account's tabs.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_account( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $user = wp_get_current_user();

        return rest_ensure_response(
            array(
                'customer' => array(
                    'name'  => (string) $user->display_name,
                    'email' => (string) $user->user_email,
                ),
                'tabs'     => self::tabs(),
            )
        );
    }

    /**
     * A module tab's content, as sections.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_tab( $request ) {
        $tab = sanitize_key( (string) $request->get_param( 'tab' ) );

        if ( ! in_array( $tab, wp_list_pluck( self::tabs(), 'id' ), true ) ) {
            return new \WP_Error( 'vulocart_account_tab_not_found', __( 'This part of your account is not available.', 'vulocart' ), array( 'status' => 404 ) );
        }

        /**
         * `vulocart_account_tab_{$tab}` - a tab's content for the signed-in customer, as sections.
         *
         * @param array    $sections Sections so far.
         * @param \WP_User $user     The signed-in customer.
         */
        $sections = apply_filters( "vulocart_account_tab_{$tab}", array(), wp_get_current_user() );

        // Cleaned the same way as an order's sections (Notifications\OrderSections::for_order()).
        $clean = array();

        foreach ( is_array( $sections ) ? $sections : array() as $section ) {
            if ( is_array( $section ) && ! empty( $section['items'] ) && is_array( $section['items'] ) ) {
                $items = array();

                foreach ( $section['items'] as $item ) {
                    if ( is_array( $item ) && isset( $item['label'] ) ) {
                        $items[] = array(
                            'label' => sanitize_text_field( (string) $item['label'] ),
                            'value' => isset( $item['value'] ) ? sanitize_text_field( (string) $item['value'] ) : '',
                            'url'   => isset( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : '',
                        );
                    }
                }

                $clean[] = array(
                    'id'    => sanitize_key( (string) ( $section['id'] ?? '' ) ),
                    'title' => sanitize_text_field( (string) ( $section['title'] ?? '' ) ),
                    'items' => $items,
                );
            }
        }

        return rest_ensure_response( $clean );
    }

    /**
     * The signed-in customer's orders.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_orders( $request ) {
        $user     = wp_get_current_user();
        $page     = max( 1, absint( $request->get_param( 'page' ) ) );
        $per_page = min( 50, max( 1, absint( $request->get_param( 'per_page' ) ? $request->get_param( 'per_page' ) : 10 ) ) );

        $result = VuloCart()->order_service->list_orders(
            array(
                'page'             => $page,
                'per_page'         => $per_page,
                'customer_user_id' => (int) $user->ID,
                'customer_email'   => (string) $user->user_email,
            )
        );

        $response = rest_ensure_response( array_map( fn( $order ) => $this->present( $order, false ), $result['data'] ) );
        $response->header( 'X-WP-Total', (string) $result['total'] );
        $response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $result['total'] / $per_page ) ) );

        return $response;
    }

    /**
     * One of the signed-in customer's orders, with its sections.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_order( $request ) {
        $user   = wp_get_current_user();
        $number = sanitize_text_field( (string) $request->get_param( 'order_number' ) );
        $result = VuloCart()->order_service->list_orders(
            array(
                // `search` is a LIKE match (VC-0001 also finds VC-00012), so take a page and pick the exact number.
                'per_page'         => 50,
                'search'           => $number,
                'customer_user_id' => (int) $user->ID,
                'customer_email'   => (string) $user->user_email,
            )
        );

        foreach ( $result['data'] as $order ) {
            if ( $order->order_number === $number ) {
                return rest_ensure_response( $this->present( $order, true ) );
            }
        }

        return new \WP_Error( 'vulocart_order_not_found', __( 'Order not found.', 'vulocart' ), array( 'status' => 404 ) );
    }

    /**
     * An order as its own customer sees it.
     *
     * @param object $order         Order\Domain\Order.
     * @param bool   $with_sections Whether to include its sections (downloads, codes, bookings).
     * @return array<string, mixed>
     */
    private function present( $order, bool $with_sections ): array {
        $items = array();

        foreach ( (array) $order->items as $item ) {
            $items[] = array(
                'id'       => (int) $item->id,
                'title'    => (string) $item->title,
                'quantity' => (int) $item->quantity,
                'subtotal' => round( (float) $item->unit_price * (int) $item->quantity, 2 ),
                'currency' => $item->currency,
                'details'  => \VuloCart\Cart\Rest::line_details( $item->meta ),
                'image'    => \VuloCart\Cart\Rest::product_image_url( VuloCart()->product_service->get_product( (int) $item->product_id ) ),
            );
        }

        $out = array(
            'order_number'       => (string) $order->order_number,
            'created_at'         => (string) $order->created_at,
            'payment_status'     => (string) $order->payment_status,
            'fulfillment_status' => (string) $order->fulfillment_status,
            'currency'           => $order->currency,
            'subtotal'           => (float) $order->subtotal,
            'shipping_cost'      => (float) $order->shipping_cost,
            'tax_amount'         => (float) $order->tax_amount,
            'charges'            => \VuloCart\Order\Domain\OrderCharges::of_order( $order ),
            'discount_total'     => \VuloCart\Order\Domain\OrderCharges::discount( $order ),
            'total'              => (float) $order->total,
            'item_count'         => array_sum( wp_list_pluck( $items, 'quantity' ) ),
            'items'              => $items,
        );

        if ( $with_sections ) {
            $out['shipping_label']   = $order->shipping_label();
            $out['billing_address']  = $order->billing_address;
            $out['shipping_address'] = $order->shipping_address;
            $out['sections']         = OrderSections::for_order( $order, 'account' );
            $out['payment']          = isset( VuloCart()->order_payments ) ? VuloCart()->order_payments->offer( $order ) : null;
        }

        return $out;
    }
}
