<?php
/**
 * Module class file.
 *
 * @package VuloCart
 */

namespace VuloCart\ProductVariants;

defined( 'ABSPATH' ) || exit;

/**
 * Variants module: a Variable product is sold in options (Size, Colour) and every combination is a variant with its own
 * price, stock and SKU.
 *
 * - Editor: fills the product editor's "Variants" card (`vulocart_product_variants_section`), new or saved product alike, and saves
 *   through `PUT /products/{id}/variant-setup` once the product is saved (`vulocart_product_after_save`).
 * - Frontend: option dropdowns on the product page and price ranges ("$10 – $30") on cards and the product page (`Frontend`).
 * - Cart and checkout: the chosen variant's price and stock (`Checkout`).
 *
 * Has no admin page of its own, because variants only exist inside a product.
 *
 * @class       Module class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Module {

    /**
     * Creates the variant store and routes.
     */
    public function __construct() {
        $util = new Util();
        new Rest( $util );
        new Checkout( $util );
        new Frontend( $util );
    }
}
