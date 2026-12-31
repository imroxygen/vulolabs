<?php
/**
 * Patterns class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Storefront;

defined( 'ABSPATH' ) || exit;

/**
 * The block markup VuloCart's four pages are made of: the Shop, Cart, Checkout and My account patterns a classic
 * theme inserts into a page, and the block template a block theme renders the shop through. Split out of
 * Storefront so that class stays the block registrar rather than also being a markup library.
 *
 * @class Patterns
 */
class Patterns {

	/**
	 * The shop layout, as block markup: used by the pattern, the page template and the Shop page.
	 *
	 * @param bool $with_title Start with the page title (for the Shop template).
	 * @return string
	 */
	public static function shop_markup( $with_title = false ) {
		$empty = esc_html__( 'No products match your filters. Try a different search or clear the filters.', 'vulocart' );

		// A page that uses the Shop template shows its own title as the heading (a Post Title block); on any other
		// page the theme already prints the page title, so the layout starts at the filters.
		$title = $with_title ? '<!-- wp:post-title {"level":1,"align":"wide","style":{"typography":{"fontWeight":"700","letterSpacing":"-0.02em"},"spacing":{"padding":{"top":"2.5rem"},"margin":{"bottom":"1.5rem"}}},"fontSize":"xx-large"} /-->

' : '';

		return $title . '<!-- wp:vulocart/product-collection {"align":"wide","perPage":12} -->
<!-- wp:vulocart/product-filters /-->

<!-- wp:vulocart/product-template -->
<!-- wp:vulocart/product-image /-->

<!-- wp:vulocart/product-title /-->

<!-- wp:vulocart/product-rating /-->

<!-- wp:vulocart/product-price /-->

<!-- wp:vulocart/product-add-to-cart /-->
<!-- /wp:vulocart/product-template -->

<!-- wp:vulocart/product-pagination /-->

<!-- wp:vulocart/product-no-results -->
<!-- wp:paragraph {"align":"center"} -->
<p class="has-text-align-center">' . $empty . '</p>
<!-- /wp:paragraph -->
<!-- /wp:vulocart/product-no-results -->
<!-- /wp:vulocart/product-collection -->

<!-- wp:vulocart/product-details {"align":"wide"} -->
<!-- wp:vulocart/product-breadcrumbs /-->

<!-- wp:columns {"className":"vulocart-details-columns"} -->
<div class="wp-block-columns vulocart-details-columns"><!-- wp:column {"width":"56%"} -->
<div class="wp-block-column" style="flex-basis:56%"><!-- wp:vulocart/product-gallery /--></div>
<!-- /wp:column -->

<!-- wp:column {"width":"44%","className":"vulocart-details-info"} -->
<div class="wp-block-column vulocart-details-info" style="flex-basis:44%"><!-- wp:vulocart/product-title {"level":1,"isLink":false} /-->

<!-- wp:vulocart/product-rating /-->

<!-- wp:vulocart/product-price /-->

<!-- wp:vulocart/product-summary {"words":45} /-->

<!-- wp:group {"className":"vulocart-buybox","layout":{"type":"flow"}} -->
<div class="wp-block-group vulocart-buybox"><!-- wp:vulocart/product-stock /-->

<!-- wp:vulocart/product-purchase /-->

<!-- wp:vulocart/product-trust /-->

<!-- wp:vulocart/product-facts /--></div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:columns {"className":"vulocart-details-more"} -->
<div class="wp-block-columns vulocart-details-more"><!-- wp:column {"width":"62%"} -->
<div class="wp-block-column" style="flex-basis:62%"><!-- wp:vulocart/product-content /-->

<!-- wp:vulocart/product-faqs /--></div>
<!-- /wp:column -->

<!-- wp:column {"width":"38%"} -->
<div class="wp-block-column" style="flex-basis:38%"><!-- wp:vulocart/product-specs {"source":"details"} /-->

<!-- wp:vulocart/product-specs {"source":"specifications"} /-->

<!-- wp:vulocart/product-specs {"source":"policies"} /-->

<!-- wp:vulocart/product-extras /--></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:vulocart/product-reviews /-->

<!-- wp:vulocart/product-related /-->
<!-- /wp:vulocart/product-details -->';
	}

	/**
	 * Registers the "Shop" pattern.
	 *
	 * @return void
	 */
	public static function register_patterns() {
		if ( function_exists( 'register_block_pattern_category' ) ) {
			register_block_pattern_category( 'vulocart', array( 'label' => __( 'VuloCart', 'vulocart' ) ) );
		}

		register_block_pattern(
			'vulocart/shop',
			array(
				'title'       => __( 'Shop page', 'vulocart' ),
				'description' => __( 'A shop heading, filters and a product grid with pagination.', 'vulocart' ),
				'categories'  => array( 'vulocart' ),
				'keywords'    => array( 'shop', 'store', 'products', 'catalog' ),
				'content'     => self::shop_markup(),
			)
		);

		register_block_pattern(
			'vulocart/cart',
			array(
				'title'       => __( 'Cart page', 'vulocart' ),
				'description' => __( 'The shopper\'s cart with an order summary and a checkout button.', 'vulocart' ),
				'categories'  => array( 'vulocart' ),
				'keywords'    => array( 'cart', 'basket', 'bag' ),
				'content'     => self::cart_markup(),
			)
		);

		register_block_pattern(
			'vulocart/checkout',
			array(
				'title'       => __( 'Checkout page', 'vulocart' ),
				'description' => __( 'Contact, address, shipping and payment, with a live order summary.', 'vulocart' ),
				'categories'  => array( 'vulocart' ),
				'keywords'    => array( 'checkout', 'payment', 'order' ),
				'content'     => self::checkout_markup(),
			)
		);
	}

	/**
	 * The cart page layout, as block markup.
	 *
	 * @param bool $with_title Start with the page title (for the Cart template).
	 * @return string
	 */
	public static function cart_markup( $with_title = false ) {
		return self::title_markup( $with_title ) . '<!-- wp:vulocart/cart {"align":"wide"} /-->';
	}

	/**
	 * The checkout page layout, as block markup.
	 *
	 * @param bool $with_title Start with the page title (for the Checkout template).
	 * @return string
	 */
	public static function checkout_markup( $with_title = false ) {
		return self::title_markup( $with_title ) . '<!-- wp:group {"align":"wide","className":"vulocart-checkout-wrap"} --><div class="wp-block-group alignwide vulocart-checkout-wrap"><!-- wp:vulocart/checkout --><div class="wp-block-vulocart-checkout"><div class="vulocart-checkout-block"></div></div><!-- /wp:vulocart/checkout --></div><!-- /wp:group -->';
	}

	/**
	 * The customer account page, as block markup.
	 *
	 * @return string
	 */
	public static function account_markup() {
		return '<!-- wp:vulocart/account {"align":"wide"} --><div class="wp-block-vulocart-account alignwide"><div class="vulocart-account-block"></div></div><!-- /wp:vulocart/account -->';
	}

	/**
	 * A wide, bold page title for the page templates.
	 *
	 * @param bool $with_title Whether to include it.
	 * @return string
	 */
	private static function title_markup( $with_title ) {
		return $with_title ? '<!-- wp:post-title {"level":1,"align":"wide","style":{"typography":{"fontWeight":"700","letterSpacing":"-0.02em"},"spacing":{"padding":{"top":"2.5rem"},"margin":{"bottom":"1.5rem"}}},"fontSize":"xx-large"} /-->

' : '';
	}

	/**
	 * Registers the Shop, Cart, Checkout and My account page templates (block themes): the theme's header and footer
	 * around the page's layout. WordPress picks each for the page with that slug.
	 *
	 * Block themes only. A hybrid classic theme (Kadence, Botiga, Hello Elementor) declares `block-templates`
	 * support without shipping `parts/header.html` or `parts/footer.html`, and WordPress would then pick these
	 * templates and print "Template part has been deleted or is unavailable" in place of the theme's own header
	 * and footer. Those themes take the classic path instead, where the blocks render inside the theme's own page
	 * template - see `classic_class()`.
	 *
	 * @return void
	 */
	public static function register_template() {
		if ( ! function_exists( 'register_block_template' ) || ! wp_is_block_theme() ) {
			return;
		}

		$templates = array(
			'page-shop'     => array(
				'title'       => __( 'Shop', 'vulocart' ),
				'description' => __( 'The theme header and footer around a VuloCart shop: filters, product grid and pagination.', 'vulocart' ),
				'markup'      => self::shop_markup( true ),
			),
			'page-cart'     => array(
				'title'       => __( 'Cart', 'vulocart' ),
				'description' => __( 'The theme header and footer around the shopper\'s cart.', 'vulocart' ),
				'markup'      => self::cart_markup( true ),
			),
			'page-checkout' => array(
				'title'       => __( 'Checkout', 'vulocart' ),
				'description' => __( 'The theme header and footer around the checkout.', 'vulocart' ),
				'markup'      => self::checkout_markup( true ),
			),
			// The page's own content, so what the owner added around the account stays; only given the wide measure.
			'page-my-account' => array(
				'title'       => __( 'My account', 'vulocart' ),
				'description' => __( 'The theme header and footer around the customer account, at the theme\'s wide width.', 'vulocart' ),
				'markup'      => self::title_markup( true ) . '<!-- wp:post-content {"align":"wide","layout":{"type":"constrained","contentSize":"var(--wp--style--global--wide-size, 72rem)"}} /-->',
			),
		);

		foreach ( $templates as $slug => $template ) {
			register_block_template(
				'vulocart//' . $slug,
				array(
					'title'       => $template['title'],
					'description' => $template['description'],
					'post_types'  => array( 'page' ),
					'content'     => '<!-- wp:template-part {"slug":"header","area":"header","tagName":"header"} /-->'
						. '<!-- wp:group {"tagName":"main","layout":{"type":"constrained"}} --><main class="wp-block-group">'
						. $template['markup']
						. '</main><!-- /wp:group -->'
						. '<!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->',
				)
			);
		}
	}
}
