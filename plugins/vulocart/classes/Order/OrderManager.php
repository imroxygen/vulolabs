<?php
/**
 * OrderManager class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Order;

defined( 'ABSPATH' ) || exit;

/**
 * Order, part of the store core (not a module): orders and their line items.
 *
 * It registers the order service (`VuloCart()->order_service`), the order REST routes and the order tables.
 *
 * The service is created on `vulocart_loaded`, after the modules have been loaded, as other order code expects.
 *
 * @class       OrderManager class
 * @version     1.0.0
 * @author      VuloLabs
 */
class OrderManager {

    /**
     * Creates the order tables now; the order service itself is created later on `vulocart_loaded` (see
     * wire_services()).
     */
    public function __construct() {
        new Install();

        add_action( 'vulocart_loaded', array( $this, 'wire_services' ) );
        add_filter( 'vulocart_order_sections', array( Tracking::class, 'order_section' ), 10, 2 );
    }


    /**
     * Builds the order Application/Rest layer. Deferred to
     * `vulocart_loaded` - see class docblock for why.
     *
     * @return void
     */
    public function wire_services() {
        VuloCart()->service_container->singleton(
            OrderRepositoryInterface::class,
            function () {
                return new WPDBOrderRepository();
            }
        );

        $service = new OrderService(
            VuloCart()->service_container->make( OrderRepositoryInterface::class ),
            VuloCart()->cart_service,
            VuloCart()->product_service,
            VuloCart()->event_dispatcher
        );

        VuloCart()->order_service = $service;

        new Rest();
    }
}
