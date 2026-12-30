<?php
/**
 * Store Shop Template
 *
 * Override this template by copying it to yourtheme/dc-woocommerce-multi-vendor/store/store.php
 *
 * @package     MultiVendorX/Templates
 * @version     5.0.0
 * @author      MultiVendorX
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

$multivendorx_store_slug = get_query_var( MultiVendorX()->setting->get_setting( 'store_url', 'store' ) );
if ( empty( $multivendorx_store_slug ) ) {
    wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
    exit();
}

$multivendorx_store = MultiVendorX\Store\Store::get_store( $multivendorx_store_slug, 'slug' );
if ( ! $multivendorx_store || ! is_object( $multivendorx_store ) ) {
    wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
    exit;
}

$multivendorx_store_id = $multivendorx_store->get_id();
if ( ! $multivendorx_store_id ) {
    wp_safe_redirect( wc_get_page_permalink( 'shop' ) );
    exit();
}

get_header( 'shop' );

?>

    <header class="woocommerce-products-header">
        <?php if ( apply_filters( 'multivendorx_show_page_title', false ) ) : ?>
            <h1 class="woocommerce-products-header__title page-title">
                <?php woocommerce_page_title(); ?>
            </h1>
        <?php endif; ?>

        <?php
        // Store banner & vendor info.
        do_action( 'multivendorx_archive_description' );
        MultiVendorX()->util->get_template( 'store/store-banner-info.php', array( 'store_id' => $multivendorx_store_id ) );
        do_action( 'multivendorx_after_store_banner', $multivendorx_store_id );
        ?>
    </header>
    
    <?php
    // Tabs and content with sidebar - now handled in store-tabs.php.
    MultiVendorX()->util->get_template( 'store/store-tabs.php', array( 'store_id' => $multivendorx_store_id ) );
    ?>

<?php

get_footer( 'shop' );
?>
