<?php
/**
 * The template for displaying single product page vendor tab
 *
 * Override this template by copying it to yourtheme/dc-woocommerce-multi-vendor/store/store-policy.php
 *
 * @package MultiVendorX/Templates
 * @version     5.0.0
 * @author      MultiVendorX
 */

use MultiVendorX\StorePolicy\Util;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$store_id = $args['store_id'];
$policies = Util::get_store_policies( $store_id );
if ( empty( $policies ) ) {
    echo esc_html__( 'No policy found.', 'dc-woocommerce-multi-vendor' );
    return;
}
    $policies_list = array(
        'store_policy'        => __( 'Store Policy', 'dc-woocommerce-multi-vendor' ),
        'shipping_policy'     => __( 'Shipping Policy', 'dc-woocommerce-multi-vendor' ),
        'refund_policy'       => __( 'Refund Policy', 'dc-woocommerce-multi-vendor' ),
        'cancellation_policy' => __( 'Cancellation / Return / Exchange Policy', 'dc-woocommerce-multi-vendor' ),
    );
    ?>
    <div class="woocommerce-Tabs-panel panel entry-content wc-tab">
    <?php
    foreach ( $policies_list as $key => $label ) :
        if ( ! empty( $policies[ $key ] ) ) :
			?>
            <div class="multivendorx-policies-accordion">
                <div class="accordion-item">
                    <div class="accordion-header"><?php echo esc_html( $label ); ?></div>
                    <div class="accordion-body"><?php echo wp_kses_post( $policies[ $key ] ); ?></div>
                </div>
            </div>
			<?php
        endif;
    endforeach;
    ?>
    </div>
