<?php
/**
 * Module class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Coupons;

defined( 'ABSPATH' ) || exit;

/**
 * Coupons module (the "Marketing" card): percentage and fixed-amount discount codes, with an optional minimum order,
 * usage limit and expiry date. Managed under Marketing → Coupons; the shopper applies a code in the checkout's order
 * summary. One code per order, taken off the subtotal (not shipping or tax).
 *
 * With vulocart-pro, its gift cards, pricing rules, abandoned checkouts, checkout links and upsells switch on with the
 * same card (the companions map in `Modules`).
 *
 * @class       Module class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Module {

    /**
     * Creates the coupons table, the discount and its routes.
     */
    public function __construct() {
        new Install();

        $coupons   = new CouponRepository();
        $discounts = new Discounts( $coupons );

        new Rest( $coupons, $discounts );
    }
}
