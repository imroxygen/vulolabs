<?php
/**
 * Store Single Product Tab Template.
 *
 * Override this template by copying it to yourtheme/dc-woocommerce-multi-vendor/store/store-single-product-tab.php
 *
 * @package     MultiVendorX/Templates
 * @version     5.0.0
 * @author      MultiVendorX
 */

use MultiVendorX\Store\Store;
use MultiVendorX\Privacy\Util;
use MultiVendorX\Store\StoreUtil;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $product;
$multivendorx_html  = '';
$multivendorx_store = Store::get_store( $product->get_id(), 'product' );
if ( $multivendorx_store ) {
    $multivendorx_html .= apply_filters( 'multivendorx_before_seller_info_tab', '' );

    $multivendorx_details                = Util::show_store_info( $product->get_id() );
    $multivendorx_store_branding_details = MultiVendorX()->setting->get_setting( 'store_branding_details', array() );

    if ( $multivendorx_details ) {
        // Filter to control whether to show "Meet our ..." format.
        $multivendorx_show_meet_text = apply_filters( 'multivendorx_show_meet_seller_text', true, $multivendorx_details );

        if ( $multivendorx_show_meet_text ) {
            $multivendorx_store_url       = esc_url( MultiVendorX()->store->storeutil->get_store_url( $multivendorx_store->get_id() ) );
            $multivendorx_store_name_link = sprintf(
                '<a href="%1$s">%2$s</a>',
                $multivendorx_store_url,
                esc_html( $multivendorx_details['name'] )
            );

            $multivendorx_heading_text = sprintf(
                // translators: %1$s is the vendor/owner name, %2$s is the clickable store name link.
                __( 'Meet our shop %1$s', 'dc-woocommerce-multi-vendor' ),
                $multivendorx_store_name_link
            );
        } else {
            $multivendorx_heading_text = esc_html( $multivendorx_details['name'] );
        }

        // Start vendor info block.
        $multivendorx_html .= '<div class="product-store-info">';
        $multivendorx_html .= '<div class="header">';

        if ( in_array( 'show_store_logo_next_to_products', $multivendorx_store_branding_details, true ) ) {
            $multivendorx_html .= $multivendorx_details['logo_html'];
        }

        $multivendorx_html .= '<div class="heading-wrapper">';

        if ( in_array( 'show_store_name', $multivendorx_store_branding_details, true ) ) {
            $multivendorx_html .= '<h4 class="heading">' . $multivendorx_heading_text . '</h4>';
        }

        if ( in_array( 'show_store_ratings', $multivendorx_store_branding_details, true ) ) {
            $multivendorx_rating_value = number_format( (float) $multivendorx_details['overall_reviews'], 1 );
            $multivendorx_review_count = (int) ( $multivendorx_details['total_reviews'] ?? 0 );

            $multivendorx_html .= '
            <div class="comment-form-rating">
                <p class="stars">
                    <span>
                        <span class="star-rating" style="float: left;" role="img" aria-label="Rated ' . esc_attr( $multivendorx_rating_value ) . ' out of 5">
                            <span style="width:' . esc_attr( ( $multivendorx_rating_value / 5 ) * 100 ) . '%">
                                Rated <strong class="rating">' . esc_html( $multivendorx_rating_value ) . '</strong> out of 5
                            </span>
                        </span>
                        <span class="review-count">(' . esc_html( $multivendorx_review_count ) . ')</span>
                    </span>
                </p>
            </div>';
        }

        $multivendorx_html .= '</div></div>';

        $multivendorx_store_contact_details = MultiVendorX()->setting->get_setting( 'store_contact_details', array() );

        if ( in_array( 'show_store_owner_info', $multivendorx_store_contact_details, true ) && ! empty( $multivendorx_details['address'] ) ) {
            $multivendorx_html .= '<div class="store-info"> <i class="adminlib-location"></i>' . esc_html( $multivendorx_details['address'] ) . '</div>';
        }

        if ( in_array( 'show_store_description', $multivendorx_store_branding_details, true ) && ! empty( $multivendorx_details['description'] ) ) {
            $multivendorx_html .= '<div class="store-description">' . wp_kses_post( apply_filters( 'the_content', $multivendorx_details['description'] ) ) . '</div>'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook.
        }

        if ( in_array( 'show_store_phone', $multivendorx_store_contact_details, true ) && ! empty( $multivendorx_details['phone'] ) ) {
            $multivendorx_html .= '<div class="store-info"><i class="dashicons dashicons-phone"></i>'
                . esc_html( StoreUtil::get_phone( $multivendorx_details['phone'] ) ) .
            '</div>';
        }


        if ( in_array( 'show_store_email', $multivendorx_store_contact_details, true ) && ! empty( $multivendorx_details['email'] ) ) {
            $multivendorx_html .= '<div class="store-info"><i class="dashicons dashicons-email"></i> '
                . esc_html( $multivendorx_details['email'] ) .
            '</div>';
        }

        $multivendorx_html .= '<a class="button wp-element-button" href="' . esc_url( MultiVendorX()->store->storeutil->get_store_url( $multivendorx_store->get_id() ) ) . '">'
            . sprintf(
                /* translators: %1$s is the store/vendor name. */
                __( 'More Products from %1$s', 'dc-woocommerce-multi-vendor' ),
                $multivendorx_store->get( 'name' )
            ) . '</a>';

        $multivendorx_html .= '</div>';
    }

    $multivendorx_html .= apply_filters( 'multivendorx_store_info_tab', '' );

    echo wp_kses_post( $multivendorx_html );
}