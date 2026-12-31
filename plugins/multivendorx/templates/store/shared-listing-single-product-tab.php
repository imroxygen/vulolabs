<?php
/**
 * Template to display the more offers tab in single product page.
 *
 * Override this template by copying it to yourtheme/dc-woocommerce-multi-vendor/store/shared-listing-single-product-tab.php
 *
 * @package     MultiVendorX/Templates
 * @version     5.0.0
 * @author      MultiVendorX
 */

use MultiVendorX\Store\Store;
use MultiVendorX\StoreReview\Util;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$multivendorx_product_ids = $args['product_ids'];
?>

<table class="woocommerce-table shop_table more-offers-table">
    <thead>
        <tr>
            <th><?php esc_html_e( 'Store', 'dc-woocommerce-multi-vendor' ); ?></th>
            <th><?php esc_html_e( 'Price', 'dc-woocommerce-multi-vendor' ); ?></th>
            <th></th>
        </tr>
    </thead>
    <tbody>
        <?php
        foreach ( $multivendorx_product_ids as $multivendorx_product_id ) :
            $multivendorx_product = wc_get_product( $multivendorx_product_id );
            if ( ! $multivendorx_product ) {
                continue;
            }

            $multivendorx_store_id = get_post_meta( $multivendorx_product_id, 'multivendorx_store_id', true );
            $multivendorx_store    = new Store( $multivendorx_store_id );
            if ( ! $multivendorx_store->exists() ) {
                continue;
            }
            $multivendorx_overall_reviews = Util::get_overall_rating( $multivendorx_store_id );
            $multivendorx_reviews         = count( Util::get_reviews_by_store( $multivendorx_store_id ) );
            ?>
            <tr>
                <td>
                    <?php echo esc_html( $multivendorx_store->get( 'name' ) ?? __( 'Admin', 'dc-woocommerce-multi-vendor' ) ); ?>

                    <div class="reviews-wrapper">
                        <?php for ( $multivendorx_i = 0; $multivendorx_i < 5; $multivendorx_i++ ) : ?>
                            <i
                                class="review adminfont-star
                                <?php
                                    echo esc_attr(
                                        ( $multivendorx_reviews > 0 && $multivendorx_i < round( $multivendorx_overall_reviews ) ) ? '' : '-o'
                                    );
                                ?>
                                "
                            ></i>
                        <?php endfor; ?>
                    </div>

                </td>

                <td><?php echo wp_kses_post( wc_price( $multivendorx_product->get_price() ) ); ?></td>

                <td>
                    <?php woocommerce_template_loop_add_to_cart( array( 'product' => $multivendorx_product ) ); ?>
                    <a href="<?php echo esc_url( get_permalink( $multivendorx_product_id ) ); ?>" class="button">
                        <?php esc_html_e( 'Details', 'dc-woocommerce-multi-vendor' ); ?>
                    </a>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
