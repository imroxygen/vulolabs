<?php
/**
 * Store tabs template.
 *
 * Override this template by copying it to yourtheme/dc-woocommerce-multi-vendor/store/store-tabs.php
 *
 * @package     MultiVendorX/Templates
 * @version     5.0.0
 * @author      MultiVendorX
 */

use MultiVendorX\Utill;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$multivendorx_store_id = $args['store_id'];

// Get store tabs.
$multivendorx_store_tabs = MultiVendorX()->store->storeutil->get_store_tabs( $multivendorx_store_id );

if ( empty( $multivendorx_store_tabs ) ) {
	return;
}

$multivendorx_current_tab      = 'products'; // Default.
$multivendorx_sidebar_position = MultiVendorX()->setting->get_setting( 'store_sidebar', array() );

$multivendorx_current_tab = 'products';
$tab                      = sanitize_key( (string) filter_input( INPUT_GET, 'tab', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
// Plain permalink.
if ( $tab ) {
    $multivendorx_current_tab = $tab;
} else {
    // Pretty permalink.
    $multivendorx_request_uri = filter_input( INPUT_SERVER, 'REQUEST_URI', FILTER_SANITIZE_URL ) ?? '';
    $path                     = trim( (string) wp_parse_url( $multivendorx_request_uri, PHP_URL_PATH ), '/' );
    $multivendorx_segments    = explode( '/', $path );
    $multivendorx_last        = sanitize_key( end( $multivendorx_segments ) );

    if ( $multivendorx_last && isset( $multivendorx_store_tabs[ $multivendorx_last ] ) ) {
        $multivendorx_current_tab = $multivendorx_last;
    }
}

do_action( 'multivendorx_before_store_tabs', $multivendorx_store_id );
?>
<div class="multivendorx-store-wrapper">
    <!-- left sidebar -->
    <?php
    if ( in_array( $multivendorx_sidebar_position, array( 'left' ), true ) ) {
        ?>
        <aside class="multivendorx-store-sidebar <?php echo esc_attr( $multivendorx_sidebar_position ); ?>">
            <?php
            if ( is_active_sidebar( 'multivendorx-store-sidebar' ) ) {
                dynamic_sidebar( 'multivendorx-store-sidebar' );
            }
            ?>
        </aside>
        <?php
    }
    ?>
    
    <div class="woocommerce">
        <div class="product">
            <div class="woocommerce-tabs wc-tabs-wrapper site-main">
                <ul class="tabs wc-tabs">
                    <?php foreach ( $multivendorx_store_tabs as $multivendorx_tab_key => $multivendorx_tab_item ) : ?>
                        <?php if ( ! empty( $multivendorx_tab_item['url'] ) ) : ?>
                            <li class="<?php echo esc_attr( $multivendorx_tab_key ); ?> <?php echo ( $multivendorx_current_tab === $multivendorx_tab_key ) ? 'active' : ''; ?>">
                                <a href="<?php echo esc_url( $multivendorx_tab_item['url'] ); ?>">
                                    <?php echo esc_html( $multivendorx_tab_item['title'] ); ?>
                                </a>
                            </li>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </ul>

                <?php
                switch ( $multivendorx_current_tab ) {
                    case 'reviews':
                        MultiVendorX()->util->get_template( 'store/store-review.php', array( 'store_id' => $multivendorx_store_id ) );
                        break;

                    case 'policy':
                        MultiVendorX()->util->get_template( 'store/store-policy.php', array( 'store_id' => $multivendorx_store_id ) );
                        break;

                    case 'products':
                    default:
                        $multivendorx_search_keyword = filter_input(
                            INPUT_GET,
                            'store_search',
                            FILTER_SANITIZE_SPECIAL_CHARS
                        );

                        $multivendorx_search_keyword = $multivendorx_search_keyword ? trim( $multivendorx_search_keyword ) : '';
                        $multivendorx_paged_number   = get_query_var( 'paged' ) ? get_query_var( 'paged' ) : 1;

                        $multivendorx_query_args = array(
                            'post_type'      => 'product',
                            'posts_per_page' => get_option( 'posts_per_page' ),
                            'paged'          => $multivendorx_paged_number,
                            'post_status'    => 'publish',
                            'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                                array(
                                    'key'     => Utill::POST_META_SETTINGS['store_id'],
                                    'value'   => $multivendorx_store_id,
                                    'compare' => '=',
                                ),
                            ),
                        );

                        if ( ! empty( $multivendorx_search_keyword ) ) {
                            $multivendorx_query_args['s'] = $multivendorx_search_keyword;
                        }

                        $multivendorx_query_args = apply_filters(
                            'multivendorx_store_product_query_args',
                            $multivendorx_query_args,
                            $multivendorx_store_id,
                            $multivendorx_search_keyword,
                            $multivendorx_paged_number
                        );

                        $multivendorx_products = new \WP_Query( $multivendorx_query_args );
                        ?>
                        <div class="panel entry-content wc-tab">
                            <form method="get" class="store-product-search">
                                <input
                                    type="search"
                                    name="store_search"
                                    placeholder="<?php esc_attr_e( 'Search products...', 'dc-woocommerce-multi-vendor' ); ?>"
                                    value="<?php echo esc_attr( $multivendorx_search_keyword ); ?>"
                                    autocomplete="off" />

                                <?php
                                // Preserve pagination if needed.
                                if ( $multivendorx_paged_number > 1 ) :
                                    ?>
                                    <input type="hidden" name="paged" value="<?php echo esc_attr( $multivendorx_paged_number ); ?>">
                                <?php endif; ?>
                            </form>
                            
                            <?php if ( $multivendorx_products->have_posts() ) : ?>
                                <?php woocommerce_product_loop_start(); ?>
                                <?php
                                while ( $multivendorx_products->have_posts() ) :
									$multivendorx_products->the_post();
									?>
                                    <?php
                                    do_action( 'woocommerce_shop_loop' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
                                    wc_get_template_part( 'content', 'product' );
                                    ?>
                                <?php endwhile; ?>
                                <?php woocommerce_product_loop_end(); ?>
                                
                                <?php
                                echo wp_kses_post(
                                    paginate_links(
                                        array(
                                            'total' => (int) $multivendorx_products->max_num_pages,
                                        )
                                    )
                                );
                                ?>
                            <?php else : ?>
                                <?php do_action( 'woocommerce_no_products_found' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook. ?>
                            <?php endif; ?>
                            <?php wp_reset_postdata(); ?>
                        </div>
                        <?php
                        break;
                }
                ?>
            </div>
        </div>
    </div>
    
    <!-- right sidebar -->
    <?php
    if ( in_array( $multivendorx_sidebar_position, array( 'right' ), true ) ) {
        ?>
        <aside class="multivendorx-store-sidebar <?php echo esc_attr( $multivendorx_sidebar_position ); ?>">
            <?php
            if ( is_active_sidebar( 'multivendorx-store-sidebar' ) ) {
                dynamic_sidebar( 'multivendorx-store-sidebar' );
            }
            ?>
        </aside>
        <?php
    }
    ?>
</div>
