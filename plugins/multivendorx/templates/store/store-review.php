<?php
/**
 * Store Review Form Template
 *
 * Override this template by copying it to yourtheme/dc-woocommerce-multi-vendor/store/store-review.php
 *
 * @package     MultiVendorX/Templates
 * @version     5.0.0
 * @author      MultiVendorX
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$multivendorx_store_id               = $args['store_id'] ?? 0;
$multivendorx_is_logged_in           = is_user_logged_in();
$multivendorx_user                   = MultiVendorX()->current_user;
$multivendorx_parameters             = MultiVendorX()->setting->get_setting( 'ratings_parameters', array() );
$multivendorx_review_status          = '';
$multivendorx_is_verified_buyer      = 0;
$multivendorx_storereview            = MultiVendorX()->setting->get_setting( 'is_store_review_verified', array() );
$multivendorx_is_verified_buyer_only = reset( $multivendorx_storereview ) ?? false;

if ( $multivendorx_is_logged_in && $multivendorx_store_id ) {
    $multivendorx_review_status = \MultiVendorX\StoreReview\Util::get_user_review_status( $multivendorx_store_id, $multivendorx_user->ID );

    // If setting is enabled, check if user is verified buyer.
    if ( $multivendorx_is_verified_buyer_only ) {
        $multivendorx_is_verified_buyer = \MultiVendorX\StoreReview\Util::is_verified_buyer( $multivendorx_store_id, $multivendorx_user->ID );
    }
}
?>

<div id="multivendorx-store-reviews" class="woocommerce-Tabs-panel panel entry-content wc-tab">
    <div id="avg-rating"></div>

    <div id="review-form-wrapper">
        <?php if ( ! $multivendorx_is_logged_in ) : ?>
            <div class="woocommerce-info">
                <?php esc_html_e( 'Please login to submit a review.', 'dc-woocommerce-multi-vendor' ); ?>
            </div>

            <?php elseif ( 'pending' === $multivendorx_review_status || 'rejected' === $multivendorx_review_status ) : ?>
            <div class="woocommerce-info">
                <?php esc_html_e( 'You have already submitted a review for this store.', 'dc-woocommerce-multi-vendor' ); ?>
            </div>

        <?php elseif ( empty( $multivendorx_review_status ) ) : ?>
            <?php if ( $multivendorx_is_verified_buyer_only && ! $multivendorx_is_verified_buyer ) : ?>
                <div class="woocommerce-info">
                    <?php esc_html_e( 'Only verified buyers can leave a review for this store.', 'dc-woocommerce-multi-vendor' ); ?>
                </div>
            <?php else : ?>
                <button id="write-review-btn" type="button">
                    <?php esc_html_e( 'Write a review', 'dc-woocommerce-multi-vendor' ); ?>
                </button>
                <!--Show form only if no review submitted and verified -->
                <form id="commentform" class="comment-form" class="comment-form" style="display:none;">
                    <div class="form-wrapper">
                        <label><?php esc_html_e( 'Review Title', 'dc-woocommerce-multi-vendor' ); ?></label>
                        <input type="text" id="review_title" name="review_title" />
                    </div>

                    <div class="form-wrapper">

                        <label><?php esc_html_e( 'Your Review', 'dc-woocommerce-multi-vendor' ); ?></label>
                        <textarea id="review_content" name="review_content"></textarea>
                    </div>

                    <?php if ( ! empty( $multivendorx_parameters ) && is_array( $multivendorx_parameters ) ) : ?>
                        <?php
                        foreach ( $multivendorx_parameters as $multivendorx_param ) :
                            $multivendorx_param_value = is_array( $multivendorx_param ) ? ( $multivendorx_param['title'] ?? '' ) : $multivendorx_param;
                            if ( empty( $multivendorx_param_value ) ) {
                                continue;
                            }
                            $multivendorx_param_key = sanitize_title( $multivendorx_param_value );
                            ?>

                            <div class="rating stars" data-selected="0">
                                <i class="dashicons-star-empty dashicons" data-value="1"></i>
                                <i class="dashicons-star-empty dashicons" data-value="2"></i>
                                <i class="dashicons-star-empty dashicons" data-value="3"></i>
                                <i class="dashicons-star-empty dashicons" data-value="4"></i>
                                <i class="dashicons-star-empty dashicons" data-value="5"></i>
                                <span class="title"><?php echo esc_html( $multivendorx_param_value ); ?></span>
                                <input type="hidden" name="rating[<?php echo esc_attr( $multivendorx_param_value ); ?>]" value="0" class="multivendorx-rating-select" />
                            </div>

                        <?php endforeach; ?>
                    <?php endif; ?>
                    <div class="form-wrapper">
                        <label><?php esc_html_e( 'Upload Images', 'dc-woocommerce-multi-vendor' ); ?></label>
                        <input type="file" id="review_images" name="review_images[]" multiple accept="image/*" />
                    </div>

                    <p>
                        <button id="review_submit" class="elementor-button" type="button">
                            <?php esc_html_e( 'Submit Review', 'dc-woocommerce-multi-vendor' ); ?>
                        </button>
                    </p>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div id="multivendorx-store-reviews-list"></div>
</div>
