<?php
/**
 * CustomerManager class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Customer;

defined( 'ABSPATH' ) || exit;

/**
 * Customer, part of the store core (not a module): customer records, addresses and notes.
 *
 * Every order dispatches `vulocart_order_created`; this class then finds or creates the customer and updates their
 * order count and lifetime spend, and saves a signed-in shopper's checkout addresses to their address book. It also
 * adds the Customer step to the checkout, refreshes the totals when an order's payment or fulfillment status changes or
 * the order is deleted, and fills in the totals of customers that were created before they were tracked.
 *
 * @class       CustomerManager class
 * @version     1.0.0
 * @author      VuloLabs
 */
class CustomerManager {

    /**
     * The customer service - promoted to an instance
     * property because `maybe_record_order()` (the
     * `vulocart_order_created` listener) reaches it outside the
     * constructor.
     *
     * @var CustomerService
     */
    private $service;

    /**
     * Creates the customer service (`VuloCart()->customer_service`) and routes, adds the Customer checkout step, and
     * keeps customer order totals up to date as orders change.
     */
    public function __construct() {
        new Install();

        $customers = new WPDBCustomerRepository();
        $addresses = new WPDBAddressRepository();
        $notes     = new WPDBNoteRepository();

        $this->service = new CustomerService( $customers, $addresses, $notes );

        VuloCart()->customer_service = $this->service;

        new Rest();
        // The customer account page's routes (the `vulocart/account` block).
        new AccountRest();
        new Registration();

        add_filter( 'vulocart_checkout_steps', array( $this, 'register_checkout_step' ) );
        add_action( 'vulocart_order_created', array( $this, 'maybe_record_order' ) );
        add_action( 'vulocart_order_payment_status_changed', array( $this, 'maybe_refresh_totals' ) );
        add_action( 'vulocart_order_fulfillment_status_changed', array( $this, 'maybe_refresh_totals' ) );
        add_action( 'vulocart_order_deleted', array( $this, 'maybe_refresh_totals' ) );
    }

    /**
     * Keeps a customer's totals in step with a status change on one of their orders.
     *
     * @param array{order: object} $payload Order\Order under the 'order' key.
     * @return void
     */
    public function maybe_refresh_totals( $payload ) {
        $this->service->refresh_for_order( $payload['order'] );
    }

    /**
     * `vulocart_order_created`'s own listener.
     *
     * @param array{order: object} $payload Order\Order under the 'order' key.
     * @return void
     */
    public function maybe_record_order( $payload ) {
        $this->service->record_order( $payload['order'] );

        // Only an order the shopper placed at the checkout: an order made in the admin or a renewal has no cart.
        if ( ! empty( $payload['order']->cart_token ) ) {
            try {
                $this->service->remember_addresses( $payload['order'] );
            } catch ( \Throwable $e ) {
                // The order is placed (and maybe paid) by now; an address that could not be saved must not fail it.
                unset( $e );
            }
        }
    }

    /**
     * Registers its own step into the Checkout Engine's step
     * registry.
     *
     * @param array<int, array<string, mixed>> $steps Already-registered step descriptors.
     * @return array<int, array<string, mixed>>
     */
    public function register_checkout_step( $steps ) {
        $steps[] = array(
            'id'        => 'customer',
            'label'     => __( 'Customer', 'vulocart' ),
            'order'     => 10,
            'rest_base' => 'customer',
        );

        return $steps;
    }
}
