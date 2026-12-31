<?php
/**
 * The template for displaying single product page vendor tab
 *
 * Override this template by copying it to yourtheme/dc-woocommerce-multi-vendor/store/store-single-product-policy-tab.php
 *
 * @package     MultiVendorX/Templates
 * @version     5.0.0
 * @author      MultiVendorX
 */

use MultiVendorX\StorePolicy\Util;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $product;
$multivendorx_policies = Util::get_store_policies( 0, $product->get_id() );
?>
<div class="multivendorx-product-policies">
    <?php if ( ! empty( $multivendorx_policies['store_policy'] ) ) { ?>
    <div class="multivendorx-shipping-policies policy">
        <h2 class="multivendorx-policies-heading heading"><?php esc_html_e( 'Store Policy', 'dc-woocommerce-multi-vendor' ); ?></h2>
        <p class="multivendorx-policies-description description" ><?php echo wp_kses_post( $multivendorx_policies['store_policy'] ); ?></p>
    </div>
    <?php } if ( ! empty( $multivendorx_policies['shipping_policy'] ) ) { ?>
    <div class="multivendorx-shipping-policies policy">
        <h2 class="multivendorx-policies-heading heading"><?php esc_html_e( 'Shipping Policy', 'dc-woocommerce-multi-vendor' ); ?></h2>
        <p class="multivendorx-policies-description description" ><?php echo wp_kses_post( $multivendorx_policies['shipping_policy'] ); ?></p>
    </div>
    <?php } if ( ! empty( $multivendorx_policies['refund_policy'] ) ) { ?>
    <div class="multivendorx-refund-policies policy">
        <h2 class="multivendorx-policies-heading heading heading"><?php esc_html_e( 'Refund Policy', 'dc-woocommerce-multi-vendor' ); ?></h2>
        <p class="multivendorx-policies-description description" ><?php echo wp_kses_post( $multivendorx_policies['refund_policy'] ); ?></p>
    </div>
    <?php } if ( ! empty( $multivendorx_policies['cancellation_policy'] ) ) { ?>
    <div class="multivendorx-cancellation-policies policy">
        <h2 class="multivendorx-policies-heading heading"><?php esc_html_e( 'Cancellation / Return / Exchange Policy', 'dc-woocommerce-multi-vendor' ); ?></h2>
        <p class="multivendorx-policies-description description" ><?php echo wp_kses_post( $multivendorx_policies['cancellation_policy'] ); ?></p>
    </div>
    <?php } ?>
</div>
