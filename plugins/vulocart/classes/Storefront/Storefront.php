<?php
/**
 * Storefront block layer.
 *
 * @package VuloCart
 */

namespace VuloCart\Storefront;

use VuloCart\Catalog\Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * The block-based shop: a Product Collection that queries the catalog and a set of small blocks (filters, template,
 * image, title, price, summary, add to cart, pagination, no results) that a site editor can rearrange, restyle or
 * replace - the same composition model WooCommerce's Product Collection uses, over VuloCart's own product tables.
 *
 * Everything is server-rendered and themed from the active theme's design tokens (see public/styles/storefront.scss),
 * so it works in any block theme and, through the "Shop" pattern/page content, in classic themes too. The URL carries
 * the shopper's choices (`vc_q`, `vc_cat`, `vc_sort`, `vc_page`), so every state is linkable and needs no JavaScript;
 * public/js/view.js only adds auto-submitting filters and the add-to-cart button.
 *
 * @class Storefront
 */
class Storefront {

	/**
	 * Block folders under `src/blocks/`, each with only a block.json.
	 */
	const BLOCKS = array(
		'product-collection',
		'product-filters',
		'product-template',
		'product-image',
		'product-title',
		'product-price',
		'product-summary',
		'product-add-to-cart',
		'product-pagination',
		'product-no-results',
		'product-details',
		'product-breadcrumbs',
		'product-gallery',
		'product-purchase',
		'product-stock',
		'product-trust',
		'product-facts',
		'product-content',
		'product-specs',
		'product-faqs',
		'product-extras',
		'product-related',
		'product-rating',
		'product-reviews',
		'cart',
		'cart-link',
	);

	/**
	 * Sort choices shown to shoppers: key => label.
	 *
	 * @return array<string, string>
	 */
	public static function sort_options() {
		return array(
			'newest'     => __( 'Newest', 'vulocart' ),
			'price_asc'  => __( 'Price: low to high', 'vulocart' ),
			'price_desc' => __( 'Price: high to low', 'vulocart' ),
			'title'      => __( 'Name: A to Z', 'vulocart' ),
		);
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Where the build copies the block.json of every `src/blocks/` folder.
	 *
	 * @return string
	 */
	public static function blocks_dir() {
		return \VuloCart\FrontendScripts::get_asset_path( 'file' ) . 'js/block/';
	}

	/**
	 * The blocks registered with a PHP render callback here and in Discovery, which Block.php leaves out.
	 *
	 * @return string[]
	 */
	public static function server_rendered_blocks() {
		return array_merge( self::BLOCKS, array_keys( Discovery::BLOCKS ) );
	}

	/**
	 * Registers assets, blocks, the pattern and the page template.
	 *
	 * @return void
	 */
	public function register() {
		$dir = self::blocks_dir();

		\VuloCart\FrontendScripts::register_storefront_scripts();

		// Which class renders each block. The listing blocks, the single-product blocks and the page patterns each
		// live in their own class; Storefront keeps the registration, the shared query/URL helpers and the cart blocks.
		$callbacks = array(
			'product-collection'  => array( CollectionBlocks::class, 'render_collection' ),
			'product-filters'     => array( CollectionBlocks::class, 'render_filters' ),
			'product-template'    => array( CollectionBlocks::class, 'render_template' ),
			'product-pagination'  => array( CollectionBlocks::class, 'render_pagination' ),
			'product-no-results'  => array( CollectionBlocks::class, 'render_no_results' ),
			'product-image'       => array( ProductBlocks::class, 'render_image' ),
			'product-title'       => array( ProductBlocks::class, 'render_title' ),
			'product-price'       => array( ProductBlocks::class, 'render_price' ),
			'product-summary'     => array( ProductBlocks::class, 'render_summary' ),
			'product-add-to-cart' => array( ProductBlocks::class, 'render_add_to_cart' ),
			'product-details'     => array( ProductBlocks::class, 'render_details' ),
			'product-breadcrumbs' => array( ProductBlocks::class, 'render_breadcrumbs' ),
			'product-gallery'     => array( ProductBlocks::class, 'render_gallery' ),
			'product-purchase'    => array( ProductBlocks::class, 'render_purchase' ),
			'product-stock'       => array( ProductBlocks::class, 'render_stock' ),
			'product-trust'       => array( ProductBlocks::class, 'render_trust' ),
			'product-facts'       => array( ProductBlocks::class, 'render_facts' ),
			'product-content'     => array( ProductBlocks::class, 'render_content' ),
			'product-specs'       => array( ProductBlocks::class, 'render_specs' ),
			'product-faqs'        => array( ProductBlocks::class, 'render_faqs' ),
			'product-extras'      => array( ProductBlocks::class, 'render_extras' ),
			'product-related'     => array( ProductBlocks::class, 'render_related' ),
			'product-rating'      => array( ProductBlocks::class, 'render_rating' ),
			'product-reviews'     => array( ProductBlocks::class, 'render_reviews' ),
			'cart'                => array( $this, 'render_cart' ),
			'cart-link'           => array( $this, 'render_cart_link' ),
		);

		foreach ( self::BLOCKS as $name ) {
			register_block_type( $dir . $name, array( 'render_callback' => $callbacks[ $name ] ) );
		}

		add_filter( 'render_block_core/post-title', array( $this, 'hide_title_on_product' ), 10, 1 );
		add_filter( 'the_title', array( $this, 'hide_classic_title_on_product' ), 10, 2 );
		add_filter( 'body_class', array( $this, 'product_view_body_class' ) );
		Patterns::register_patterns();
		Patterns::register_template();
	}

	/**
	 * A product page prints the product's own title, so the shop page's heading steps aside (otherwise the page has
	 * two h1 elements).
	 *
	 * @param string $html The rendered Post Title block.
	 * @return string
	 */
	public function hide_title_on_product( $html ) {
		return $this->is_product_view() ? '' : $html;
	}

	/**
	 * The same for a classic theme, which prints the page title itself rather than through the Post Title block:
	 * only the main loop's title of the page being viewed, so menus, widgets and the document title keep theirs.
	 *
	 * @param string $title   The post title.
	 * @param int    $post_id The post ID.
	 * @return string
	 */
	public function hide_classic_title_on_product( $title, $post_id = 0 ) {
		if ( wp_is_block_theme() || ! in_the_loop() || ! is_main_query() || get_queried_object_id() !== (int) $post_id ) {
			return $title;
		}

		return $this->is_product_view() ? '' : $title;
	}

	/**
	 * Body classes: a product page (so a theme or a compat file can tell it from the shop it lives on), and whether the
	 * theme's own buttons replace the storefront's defaults.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public function product_view_body_class( $classes ) {
		if ( $this->is_product_view() ) {
			$classes[] = 'vulocart-product-view';
		}

		if ( self::theme_styles_buttons() ) {
			$classes[] = 'vulocart-theme-buttons';
		}

		return $classes;
	}

	/**
	 * Whether the active theme gives `.wp-element-button` a whole design of its own: true for any theme with a
	 * theme.json, whose button element WordPress prints in its global styles. The storefront's own button defaults
	 * then step aside entirely (see public/styles/storefront.scss).
	 *
	 * @return bool
	 */
	public static function theme_styles_buttons() {
		// Not wp_theme_has_theme_json(): that is true for a classic/hybrid theme such as Astra, which ships a
		// theme.json for editor support but declares no button style of its own - checking only that the file exists
		// would read core's own merged-in default button (dark grey) as "the theme's design" and suppress ours for
		// nothing. get_theme_data( [], [ 'with_supports' => false ] ) returns the theme's own JSON, unmerged with
		// core's, so only a theme that actually declares `styles.elements.button` counts.
		$styled = class_exists( 'WP_Theme_JSON_Resolver' )
			&& isset( \WP_Theme_JSON_Resolver::get_theme_data( array(), array( 'with_supports' => false ) )->get_raw_data()['styles']['elements']['button'] );

		/**
		 * Filters whether the theme's own button design replaces the storefront's default buttons.
		 *
		 * @param bool $styled Whether the active theme declares its own `styles.elements.button`.
		 */
		return (bool) apply_filters( 'vulocart_theme_styles_buttons', $styled );
	}

	/**
	 * Whether this request shows a single product: a page holding the product details block, with a product chosen.
	 *
	 * @return bool
	 */
	public function is_product_view() {
		return is_singular() && '' !== self::param( 'product' ) && $this->page_has_details();
	}

	/**
	 * Whether the current page holds the product details block.
	 *
	 * @return bool
	 */
	private function page_has_details() {
		$post = get_post();

		return $post && has_block( 'vulocart/product-details', $post );
	}

	/**
	 * The page URL the shop lives on (product links and filter forms point at it): the current page, without the
	 * shopper's own query choices.
	 *
	 * @return string
	 */
	public static function base_url() {
		$id  = get_queried_object_id();
		$url = $id ? get_permalink( $id ) : '';

		return $url ? $url : home_url( '/' );
	}

	/**
	 * Reads one shopper query value. A product addressed by its pretty URL is read from Permalinks, which resolved the slug.
	 *
	 * @param string $key Query var.
	 * @return string
	 */
	public static function param( $key ) {
		if ( 'product' === $key && null !== Permalinks::resolved_product_id() ) {
			return (string) Permalinks::resolved_product_id();
		}

		$value = filter_input( INPUT_GET, $key, FILTER_UNSAFE_RAW );

		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}

	/**
	 * The query a block sits in.
	 *
	 * @param \WP_Block $block Block instance.
	 * @return array<string, mixed>|null
	 */
	public static function query_of( $block ) {
		return isset( $block->context['vulocart/query'] ) ? $block->context['vulocart/query'] : null;
	}

	/**
	 * The extra class the shop, product page and cart get under a classic theme. A block theme constrains them through
	 * its template's layout; a classic theme has no layout to inherit, so they take the theme's own wide measure from
	 * CSS.
	 *
	 * @return string Class name, or '' for none.
	 */
	public static function classic_class() {
		$class = ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ? '' : 'vulocart-classic';

		/**
		 * Filters the wrapper class the shop gets under a classic theme.
		 *
		 * @param string $class Class name, or '' for none.
		 */
		return (string) apply_filters( 'vulocart_classic_shop_wrapper', $class );
	}

	/**
	 * The product a block is rendering.
	 *
	 * @param \WP_Block $block Block instance.
	 * @return array<string, mixed>|null
	 */
	public static function product_of( $block ) {
		return isset( $block->context['vulocart/product'] ) ? $block->context['vulocart/product'] : null;
	}

	/**
	 * Stars for a rating from 0 to 5, drawn by CSS from the `--vc-rating` number so halves and tenths show.
	 *
	 * @param float  $rating Rating, 0 to 5.
	 * @param string $class  Extra class names.
	 * @return string
	 */
	public static function stars( $rating, $class = '' ) {
		$rating = max( 0, min( 5, (float) $rating ) );

		return sprintf(
			'<span class="vulocart-stars %1$s" style="--vc-rating:%2$s" role="img" aria-label="%3$s"></span>',
			esc_attr( $class ),
			esc_attr( (string) $rating ),
			/* translators: %s: rating out of five, e.g. 4.5. */
			esc_attr( sprintf( __( 'Rated %s out of 5', 'vulocart' ), number_format_i18n( $rating, 1 ) ) )
		);
	}

	/**
	 * Cart: the shell the cart script fills in (the cart lives under a token in the shopper's browser, so the
	 * server cannot print it).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_cart( $attributes, $content, $block ) {
		$shop     = self::page_url_with( array( 'vulocart/product-collection' ) );
		$checkout = self::page_url_with( array( 'vulocart/checkout' ) );
		$classic  = self::classic_class();

		return sprintf(
			'<div %1$s data-shop-url="%2$s" data-checkout-url="%3$s"><div class="vulocart-cart__loading" aria-hidden="true"><span></span><span></span><span></span></div><noscript><p class="vulocart-notice">%4$s</p></noscript></div>',
			get_block_wrapper_attributes( array( 'class' => 'vulocart-cart' . ( $classic ? ' ' . $classic : '' ) ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_url( $shop ),
			esc_url( $checkout ),
			esc_html__( 'Please enable JavaScript to see your cart.', 'vulocart' )
		);
	}

	/**
	 * Cart link: a bag icon with the item count, for a header or navigation.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_cart_link( $attributes, $content, $block ) {
		$cart = self::page_url_with( array( 'vulocart/cart', 'vulocart/checkout' ) );

		return sprintf(
			'<a %1$s href="%2$s" aria-label="%3$s"><svg aria-hidden="true" viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1 13H7L6 7Z"/><path d="M9 10V6a3 3 0 0 1 6 0v4"/></svg><span class="vulocart-cart-link__count" data-vulocart-cart-count hidden>0</span></a>',
			get_block_wrapper_attributes( array( 'class' => 'vulocart-cart-link' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_url( $cart ? $cart : home_url( '/' ) ),
			esc_attr__( 'View cart', 'vulocart' )
		);
	}

	/**
	 * The permalink of the first published page that holds a block (a Compare page, for example).
	 *
	 * @param string $block_name Registered block name.
	 * @return string Empty when no page holds it.
	 */
	public function url_for_block( $block_name ) {
		return self::page_url_with( array( $block_name ) );
	}

	/**
	 * The page the shop lives on, for product links.
	 *
	 * @return string Empty when there is none.
	 */
	public function shop_url() {
		return self::page_url_with( array( 'vulocart/product-collection' ) );
	}

	/**
	 * The permalink of the first published page holding any of the given blocks.
	 *
	 * @param string[] $block_names Registered block names, in order of preference.
	 * @return string Empty when none.
	 */
	public static function page_url_with( array $block_names ) {
		global $wpdb;

		foreach ( $block_names as $name ) {
			$key = \VuloCart\Block::page_url_cache_key( $name );
			$url = get_transient( $key );

			if ( false === $url ) {
				$id  = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one lookup, cached in a transient right below.
					$wpdb->prepare(
						"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page', 'post') AND post_content LIKE %s ORDER BY ID ASC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core table name.
						'%<!-- wp:' . $wpdb->esc_like( $name ) . ' %'
					)
				);
				$url = $id ? (string) get_permalink( (int) $id ) : '';
				set_transient( $key, $url, HOUR_IN_SECONDS );
			}

			if ( $url ) {
				return (string) $url;
			}
		}

		return '';
	}
}
