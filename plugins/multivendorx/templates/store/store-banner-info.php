<?php
/**
 * Template to display the vendor store banner and details.
 *
 * Override this template by copying it to yourtheme/dc-woocommerce-multi-vendor/store/store-banner-info.php
 *
 * @package     MultiVendorX/Templates
 * @version     5.0.0
 * @author      MultiVendorX
 */

use MultiVendorX\store\store;
use MultiVendorX\Store\StoreUtil;
use MultiVendorX\StoreReview\Util;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$multivendorx_store_id = $args['store_id'];

$multivendorx_store = Store::get_store( $multivendorx_store_id );

if ( ! $multivendorx_store ) {
    return;
}

$multivendorx_meta_data         = $multivendorx_store->get_all_meta();
$multivendorx_banner            = $multivendorx_meta_data['banner'] ?? '';
$multivendorx_profile           = $multivendorx_meta_data['image'] ?? '';
$multivendorx_description       = $multivendorx_store->get_translated_string( 'description', $multivendorx_store->get( 'description' ) );
$multivendorx_template          = MultiVendorX()->setting->get_setting( 'store_banner_template', array() );
$multivendorx_selected_template = isset( $multivendorx_template['templateKey'] ) ? $multivendorx_template['templateKey'] : 'dynamic-showcase';
$multivendorx_branding_settings = MultiVendorX()->setting->get_setting( 'store_branding_details', array() );
$multivendorx_contact_settings  = MultiVendorX()->setting->get_setting( 'store_contact_details', array() );
$multivendorx_overall_reviews   = Util::get_overall_rating( $multivendorx_store->get_id() );
$multivendorx_reviews           = Util::get_reviews_by_store( $multivendorx_store->get_id() );
$multivendorx_rating_value      = $multivendorx_overall_reviews ? number_format( (float) $multivendorx_overall_reviews, 1 ) : 0;
$multivendorx_review_count      = is_array( $multivendorx_reviews ) ? count( $multivendorx_reviews ) : 0;
?>

<div class="multivendorx-banner <?php echo esc_attr( str_replace( '_', '-', $multivendorx_selected_template ) ); ?>">
    <div class="banner">
        <div class="banner-img">
            <img src="<?php echo esc_url( $multivendorx_banner ); ?>" alt="">
        </div>
    </div>


    <div class='banner-right'>
        <div class="social-profile">
            <?php if ( ! empty( $multivendorx_meta_data['facebook'] ) ) : ?>
                <a target="_blank" href="<?php echo esc_url( $multivendorx_meta_data['facebook'] ); ?>">
                    <i class="dashicons dashicons-facebook"></i>
                </a>
            <?php endif; ?>

            <?php if ( ! empty( $multivendorx_meta_data['twitter'] ) ) : ?>
                <a target="_blank" href="<?php echo esc_url( $multivendorx_meta_data['twitter'] ); ?>">
                    <i class="dashicons dashicons-twitter"></i>
                </a>
            <?php endif; ?>

            <?php if ( ! empty( $multivendorx_meta_data['linkedin'] ) ) : ?>
                <a target="_blank" href="<?php echo esc_url( $multivendorx_meta_data['linkedin'] ); ?>">
                    <i class="dashicons dashicons-linkedin"></i>
                </a>
            <?php endif; ?>

            <?php if ( ! empty( $multivendorx_meta_data['youtube'] ) ) : ?>
                <a target="_blank" href="<?php echo esc_url( $multivendorx_meta_data['youtube'] ); ?>">
                    <i class="dashicons dashicons-youtube"></i>
                </a>
            <?php endif; ?>

            <?php if ( ! empty( $multivendorx_meta_data['instagram'] ) ) : ?>
                <a target="_blank" href="<?php echo esc_url( $multivendorx_meta_data['instagram'] ); ?>">
                    <i class="dashicons dashicons-instagram"></i>
                </a>
            <?php endif; ?>
            <?php if ( ! empty( $multivendorx_meta_data['pinterest'] ) ) : ?>
                <a target="_blank" href="<?php echo esc_url( $multivendorx_meta_data['pinterest'] ); ?>">
                    <i class="dashicons dashicons-pinterest"></i>
                </a>
            <?php endif; ?>
        </div>
    </div>
    <?php
    $multivendorx_store_name   = $multivendorx_store->get_translated_string( 'name', $multivendorx_store->get( 'name' ) );
    $multivendorx_store_avater = mb_substr( trim( $multivendorx_store_name ), 0, 2 );
    ?>
    <div class='store-details'>
        <?php if ( in_array( 'show_store_logo_next_to_products', $multivendorx_branding_settings, true ) ) : ?>
            <div class='profile'>
                <?php if ( ! empty( $multivendorx_profile ) ) : ?>
                    <div class="multivendorx-profile-img">
                        <img src="<?php echo esc_url( $multivendorx_profile ); ?>" alt="">
                    </div>
                <?php else : ?>
                    <div class="placeholder"><?php echo esc_html( strtoupper( $multivendorx_store_avater ) ); ?></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="details">
            <div class="container">
                <div class="contact-details">
                    <?php if ( in_array( 'show_store_name', $multivendorx_branding_settings, true ) ) : ?>
                        <h2><?php echo esc_html( $multivendorx_store_name ); ?></h2>
                    <?php endif; ?>
                    <div class="row">
                        <?php
                        // Show email if not hidden.
                        if ( in_array( 'show_store_email', $multivendorx_contact_settings, true ) && ! empty( $multivendorx_meta_data['store_email']['primary'] ) && ( $multivendorx_meta_data['hideEmail'] ?? 'no' ) === 'no' ) {
                            echo '<div class="store-email"><i class="dashicons dashicons-email"></i> ' . esc_html( $multivendorx_meta_data['store_email']['primary'] ) . '</div>';
                        }

                        // Show phone if not hidden.
                        if ( in_array( 'show_store_phone', $multivendorx_contact_settings, true ) && ! empty( $multivendorx_meta_data['phone'] ) && ( $multivendorx_meta_data['hidePhone'] ?? 'no' ) === 'no' ) {
                            echo '<div class="store-phone"> <i class="dashicons dashicons-phone"></i>' . esc_html( StoreUtil::get_phone( $multivendorx_meta_data['phone'] ) ) . '</div>';
                        }
                        ?>
                    </div>
                    <?php
                    // Show full address.
                    $multivendorx_address = trim( ( $multivendorx_meta_data['address'] ?? '' ) . ' ' . ( $multivendorx_meta_data['address_2'] ?? '' ) );
                    if ( in_array( 'show_store_owner_info', $multivendorx_contact_settings, true ) && ! empty( $multivendorx_address ) ) {
                        echo '<div class="store-address"> <i class="dashicons dashicons-location"></i>' . esc_html( $multivendorx_address ) . '</div>';
                    }
                    ?>
                    <?php if ( in_array( 'show_store_description', $multivendorx_branding_settings, true ) && ! empty( $multivendorx_description ) ) { ?>
                        <div class="description">
                            <?php echo wp_kses_post( $multivendorx_description ); ?>
                        </div>
                    <?php } ?>
                </div>
                <div class="right-section">
                    <?php
                    if (
                        in_array( 'show_store_ratings', $multivendorx_branding_settings, true ) &&
                        $multivendorx_rating_value > 0
                    ) :
                        // translators: %s is the rating value out of 5.
                        $multivendorx_aria_label = sprintf( esc_html__( 'Rated %s out of 5', 'dc-woocommerce-multi-vendor' ), esc_html( $multivendorx_rating_value ) );
                        $multivendorx_width      = ( floatval( $multivendorx_rating_value ) / 5 ) * 100;
						?>
                        <div class="star-rating" role="img" aria-label="<?php echo esc_attr( $multivendorx_aria_label ); ?>">
                            <span style="width: <?php echo esc_attr( $multivendorx_width ); ?>%;">
                                <strong class="rating"><?php echo esc_html( $multivendorx_rating_value ); ?></strong> <?php esc_html_e( 'out of 5', 'dc-woocommerce-multi-vendor' ); ?>
                            </span>
                        </div>
                        <span class="rating-count">
                            (<?php echo esc_html( $multivendorx_review_count ); ?> 
                            <?php
                            // Translators: label for single/multiple review counts.
                            echo esc_html( _n( 'Review', 'Reviews', intval( $multivendorx_review_count ), 'dc-woocommerce-multi-vendor' ) );
                            ?>
                            )
                        </span>
                    <?php endif; ?>

                    <?php do_action( 'multivendorx_after_vendor_information', $multivendorx_store_id ); ?>
                </div>
            </div>
        </div>
    </div>
</div>
