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

$multivendorx_store_id = $args['store_id'];
$multivendorx_policies = Util::get_store_policies( $multivendorx_store_id );
if ( empty( $multivendorx_policies ) ) {
    echo esc_html__( 'No policy found.', 'dc-woocommerce-multi-vendor' );
    return;
}
    $multivendorx_policies_list = array(
        'store_policy'        => __( 'Store Policy', 'dc-woocommerce-multi-vendor' ),
        'shipping_policy'     => __( 'Shipping Policy', 'dc-woocommerce-multi-vendor' ),
        'refund_policy'       => __( 'Refund Policy', 'dc-woocommerce-multi-vendor' ),
        'cancellation_policy' => __( 'Cancellation / Return / Exchange Policy', 'dc-woocommerce-multi-vendor' ),
    );
    ?>
    <div class="woocommerce-Tabs-panel panel entry-content wc-tab">
    <?php
    foreach ( $multivendorx_policies_list as $multivendorx_key => $multivendorx_label ) :
        if ( ! empty( $multivendorx_policies[ $multivendorx_key ] ) ) :
			?>
            <div class="multivendorx-policies-accordion">
                <div class="accordion-item">
                    <div class="accordion-header"><?php echo esc_html( $multivendorx_label ); ?></div>
                    <div class="accordion-body"><?php echo wp_kses_post( $multivendorx_policies[ $multivendorx_key ] ); ?></div>
                </div>
            </div>
			<?php
        endif;
    endforeach;
    ?>
    </div>
