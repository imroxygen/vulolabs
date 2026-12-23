<?php
/**
 * Module class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Shipping;

defined( 'ABSPATH' ) || exit;

/**
 * Shipping module: shipping methods and shipping cost at checkout.
 *
 * Offers the rates of the shopper's shipping zone (Settings → Shipping & Tax → Zones, priced by weight band with an
 * optional free-shipping threshold) and, outside every zone, the flat rate set in Settings → Shipping (a rate of 0
 * shows as free shipping). Adds the Shipping step to the checkout. The cost is always calculated on the server when
 * the order is created. vulocart-pro's Fulfillment module adds live carrier quotes to the same list.
 *
 * @class       Module class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Module {

    /**
     * Creates the zone tables, the shipping service (`VuloCart()->shipping_service`), its routes and the checkout's
     * Shipping step.
     */
    public function __construct() {
        new Install();

        $zones   = new Application\ZoneRepository();
        $service = new Application\ShippingService( $zones );

        VuloCart()->shipping_service = $service;

        new Rest();
        new ZonesRest( $zones );

        add_filter( 'vulocart_checkout_steps', array( $this, 'register_checkout_step' ) );
    }

    /**
     * Registers this module's own step - see Customer/Module.php's own
     * docblock on register_checkout_step() for what this mechanism is.
     *
     * @param array<int, array<string, mixed>> $steps Already-registered step descriptors.
     * @return array<int, array<string, mixed>>
     */
    public function register_checkout_step( $steps ) {
        $steps[] = array(
            'id'        => 'shipping',
            'label'     => __( 'Shipping', 'vulocart' ),
            'order'     => 30,
            'rest_base' => 'shipping',
        );

        return $steps;
    }
}
