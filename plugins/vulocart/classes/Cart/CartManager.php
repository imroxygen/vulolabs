<?php
/**
 * CartManager class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Cart;

defined( 'ABSPATH' ) || exit;

/**
 * Cart, part of the store core (not a module): shopping carts for guests and signed-in customers.
 *
 * Registers the cart service (`VuloCart()->cart_service`), the cart REST routes, the cart tables, and the daily cleanup
 * of abandoned carts. It cannot be switched off.
 *
 * @class       CartManager class
 * @version     1.0.0
 * @author      VuloLabs
 */
class CartManager {

    /**
     * Creates the cart tables, the cart service (`VuloCart()->cart_service`), the cart routes and the daily expired-cart
     * cleanup.
     */
    public function __construct() {
        new Install();

        VuloCart()->service_container->singleton(
            CartRepositoryInterface::class,
            function () {
                return new WPDBCartRepository();
            }
        );

        $service = new CartService(
            VuloCart()->service_container->make( CartRepositoryInterface::class ),
            VuloCart()->product_service,
            VuloCart()->event_dispatcher
        );

        VuloCart()->cart_service = $service;

        new Rest();
        new ShopperCurrency();
        new CartCleanupScheduler( $service );
    }
}
