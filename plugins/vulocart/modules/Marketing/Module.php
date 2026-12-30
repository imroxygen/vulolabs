<?php
/**
 * Module class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Marketing;

defined( 'ABSPATH' ) || exit;

/**
 * Marketing module: percentage and fixed-amount discount codes, with an optional minimum order,
 * usage limit and expiry date. Managed under Marketing → Coupons; the shopper applies a code in the checkout's order
 * summary. Up to five codes per order, each optionally limited to some products or categories, taken off the products
 * (not shipping or tax).
 *
 * With vulocart-pro, Pro's own `modules/Marketing` (pricing rules, abandoned checkouts, checkout links, upsells, gift
 * cards) starts with it.
 *
 * @class       Module class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Module {

    /**
     * Creates the discount and its routes.
     */
    public function __construct() {
        $coupons   = new CouponRepository();
        $discounts = new Discounts( $coupons );

        // `VuloCart()->discounts`: the codes applied to a cart and what they take off.
        VuloCart()->discounts = $discounts;

        new Rest( $coupons, $discounts );
    }
}
