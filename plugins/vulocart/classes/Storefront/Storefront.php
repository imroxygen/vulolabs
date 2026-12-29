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

		$callbacks = array(
			'product-collection'  => 'render_collection',
			'product-filters'     => 'render_filters',
			'product-template'    => 'render_template',
			'product-image'       => 'render_image',
			'product-title'       => 'render_title',
			'product-price'       => 'render_price',
			'product-summary'     => 'render_summary',
			'product-add-to-cart' => 'render_add_to_cart',
			'product-pagination'  => 'render_pagination',
			'product-no-results'  => 'render_no_results',
			'product-details'     => 'render_details',
			'product-breadcrumbs' => 'render_breadcrumbs',
			'product-gallery'     => 'render_gallery',
			'product-purchase'    => 'render_purchase',
			'product-stock'       => 'render_stock',
			'product-trust'       => 'render_trust',
			'product-facts'       => 'render_facts',
			'product-content'     => 'render_content',
			'product-specs'       => 'render_specs',
			'product-faqs'        => 'render_faqs',
			'product-extras'      => 'render_extras',
			'product-related'     => 'render_related',
			'product-rating'      => 'render_rating',
			'product-reviews'     => 'render_reviews',
			'cart'                => 'render_cart',
			'cart-link'           => 'render_cart_link',
		);

		foreach ( self::BLOCKS as $name ) {
			register_block_type( $dir . $name, array( 'render_callback' => array( $this, $callbacks[ $name ] ) ) );
		}

		add_filter( 'render_block_core/post-title', array( $this, 'hide_title_on_product' ), 10, 1 );
		add_filter( 'the_title', array( $this, 'hide_classic_title_on_product' ), 10, 2 );
		add_filter( 'body_class', array( $this, 'product_view_body_class' ) );
		$this->register_patterns();
		$this->register_template();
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
		return is_singular() && '' !== $this->param( 'product' ) && $this->page_has_details();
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
	private function base_url() {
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
	private function param( $key ) {
		if ( 'product' === $key && null !== Permalinks::resolved_product_id() ) {
			return (string) Permalinks::resolved_product_id();
		}

		$value = filter_input( INPUT_GET, $key, FILTER_UNSAFE_RAW );

		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}

	/**
	 * Collection: runs the query, hands the result to its inner blocks as context, and prints the wrapper.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused; inner blocks are rendered with the query in context.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_collection( $attributes, $content, $block ) {
		// A product page (`?product=`) is the detail block's; the shop steps aside.
		if ( '' !== $this->param( 'product' ) ) {
			return '';
		}

		$settings = \VuloCart\Utill::settings();
		$per_page = max( 1, min( 48, (int) ( isset( $attributes['perPage'] ) ? $attributes['perPage'] : 12 ) ) );
		$columns  = (int) ( ! empty( $attributes['columns'] ) ? $attributes['columns'] : $settings['listing_columns'] );
		$columns  = max( 1, min( 6, $columns ? $columns : 4 ) );
		$layout   = ! empty( $attributes['layout'] ) ? $attributes['layout'] : ( 'list' === $settings['listing_template'] ? 'list' : 'grid' );
		$sorts    = self::sort_options();
		$sort     = $this->param( 'vc_sort' );
		$sort     = isset( $sorts[ $sort ] ) ? $sort : ( isset( $attributes['orderBy'], $sorts[ $attributes['orderBy'] ] ) ? $attributes['orderBy'] : 'newest' );
		$category = sanitize_key( $this->param( 'vc_cat' ) );
		$category = $category ? $category : ( ! empty( $attributes['category'] ) ? sanitize_key( $attributes['category'] ) : '' );
		$search   = $this->param( 'vc_q' );
		$page     = max( 1, (int) $this->param( 'vc_page' ) );

		$result = \VuloCart()->product_service->list_products(
			array(
				'page'     => $page,
				'per_page' => $per_page,
				'status'   => 'published',
				'listing'  => true,
				'search'   => $search,
				'category' => $category,
				'orderby'  => $sort,
			)
		);

		$base     = $this->base_url();
		$products = array_map(
			static function ( $product ) use ( $base ) {
				return ProductView::make( $product, $base );
			},
			$result['data']
		);
		$total    = (int) $result['total'];

		$query = array(
			'products' => $products,
			'total'    => $total,
			'page'     => $page,
			'pages'    => (int) max( 1, ceil( $total / $per_page ) ),
			'per_page' => $per_page,
			'columns'  => $columns,
			'layout'   => $layout,
			'sort'     => $sort,
			'search'   => $search,
			'category' => $category,
			'base'     => $base,
			'cart'     => true,
		);

		$context = array_merge( $block->context, array( 'vulocart/query' => $query ) );
		$inner   = '';

		foreach ( $block->parsed_block['innerBlocks'] as $inner_block ) {
			$inner .= ( new \WP_Block( $inner_block, $context ) )->render();
		}

		$classic = self::classic_class();
		$wrapper = get_block_wrapper_attributes(
			array(
				'class' => 'vulocart-collection is-layout-' . $layout . ( $total ? '' : ' is-empty' ) . ( $classic ? ' ' . $classic : '' ),
				'style' => '--vc-columns:' . $columns . ';',
			)
		);

		return sprintf( '<div %s>%s</div>', $wrapper, $inner );
	}

	/**
	 * The query a block sits in.
	 *
	 * @param \WP_Block $block Block instance.
	 * @return array<string, mixed>|null
	 */
	private function query_of( $block ) {
		return isset( $block->context['vulocart/query'] ) ? $block->context['vulocart/query'] : null;
	}

	/**
	 * Filters: result count, search, category and sort - a plain GET form, enhanced by view.js.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_filters( $attributes, $content, $block ) {
		$query = $this->query_of( $block );

		if ( ! $query ) {
			return '';
		}

		$show_search = ! isset( $attributes['showSearch'] ) || $attributes['showSearch'];
		$show_sort   = ! isset( $attributes['showSort'] ) || $attributes['showSort'];
		$show_cats   = ! isset( $attributes['showCategories'] ) || $attributes['showCategories'];

		$categories = array();
		if ( $show_cats ) {
			foreach ( \VuloCart()->term_service->list_terms( Taxonomy::CATEGORY ) as $term ) {
				$categories[ $term->slug ] = $term->name;
			}
		}

		$active = '' !== $query['search'] || '' !== $query['category'];
		$first  = ( $query['page'] - 1 ) * $query['per_page'] + 1;
		$last   = min( $query['total'], $query['page'] * $query['per_page'] );
		if ( 0 === $query['total'] ) {
			$summary = __( 'No products found', 'vulocart' );
		} elseif ( 1 === $query['total'] ) {
			$summary = __( 'Showing 1 product', 'vulocart' );
		} else {
			$summary = sprintf(
				/* translators: 1: first product number, 2: last, 3: total. */
				__( 'Showing %1$d–%2$d of %3$d products', 'vulocart' ),
				$first,
				$last,
				$query['total']
			);
		}

		return Template::render(
			'shop/filters.php',
			array(
				'wrapper'     => get_block_wrapper_attributes( array( 'class' => 'vulocart-filters' ) ),
				'query'       => $query,
				'show_search' => $show_search,
				'show_sort'   => $show_sort,
				'categories'  => $categories,
				'sorts'       => self::sort_options(),
				'summary'     => $summary,
				'active'      => $active,
			)
		);
	}

	/**
	 * Template: repeats its inner blocks once per product, in a grid or a list.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_template( $attributes, $content, $block ) {
		$query = $this->query_of( $block );

		if ( ! $query || ! $query['products'] ) {
			return '';
		}

		$items = '';

		foreach ( $query['products'] as $product ) {
			$context = array_merge( $block->context, array( 'vulocart/product' => $product ) );
			$inner   = '';

			foreach ( $block->parsed_block['innerBlocks'] as $inner_block ) {
				$inner .= ( new \WP_Block( $inner_block, $context ) )->render();
			}

			$items .= Template::render(
				'shop/product-card.php',
				array(
					'product' => $product,
					'classes' => trim( ( $product['sold_out'] ? 'is-sold-out ' : '' ) . ( $product['on_sale'] ? 'is-on-sale' : '' ) ),
					'inner'   => $inner,
				)
			);
		}

		return sprintf( '<ul %s>%s</ul>', get_block_wrapper_attributes( array( 'class' => 'vulocart-product-template' ) ), $items );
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
	 * Image: the featured image (or a neutral placeholder) linking to the product, with sale / sold-out badges.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_image( $attributes, $content, $block ) {
		$product = self::product_of( $block );

		if ( ! $product ) {
			return '';
		}

		$ratio = ! empty( $attributes['aspectRatio'] ) ? preg_replace( '/[^0-9\/. ]/', '', (string) $attributes['aspectRatio'] ) : '1 / 1';
		$fit   = ! empty( $attributes['scale'] ) && 'contain' === $attributes['scale'] ? 'contain' : 'cover';
		$badge = ! isset( $attributes['showBadge'] ) || $attributes['showBadge'];

		// A photo whose file is gone (deleted from the media library or the disk) shows the placeholder, not a broken icon.
		$image_file = $product['image_id'] ? get_attached_file( $product['image_id'] ) : '';

		if ( $product['image_id'] && $image_file && file_exists( $image_file ) ) {
			$image = wp_get_attachment_image(
				$product['image_id'],
				'large',
				false,
				array(
					'alt'      => $product['title'],
					'loading'  => 'lazy',
					'decoding' => 'async',
				)
			);
		} else {
			$image = '';
		}

		if ( ! $image && $product['image_url'] && ! $product['image_id'] ) {
			$image = sprintf( '<img src="%s" alt="%s" loading="lazy" decoding="async" />', esc_url( $product['image_url'] ), esc_attr( $product['title'] ) );
		}

		if ( ! $image ) {
			$image = '<span class="vulocart-product-image__placeholder" aria-hidden="true"><svg viewBox="0 0 24 24" width="40" height="40" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="1.6"/><path d="m21 15-4.5-4.5L8 19"/></svg></span>';
		}

		$badges = '';
		if ( $badge ) {
			if ( $product['sold_out'] ) {
				$badges .= '<span class="vulocart-badge is-sold-out">' . esc_html__( 'Sold out', 'vulocart' ) . '</span>';
			} elseif ( $product['on_sale'] && $product['discount'] > 0 ) {
				/* translators: %d: discount percentage. */
				$badges .= '<span class="vulocart-badge is-sale">' . esc_html( sprintf( __( '-%d%%', 'vulocart' ), $product['discount'] ) ) . '</span>';
			} elseif ( ! empty( $product['availability'] ) ) {
				$badges .= '<span class="vulocart-badge is-featured">' . esc_html( $product['availability'] ) . '</span>';
			} elseif ( $product['featured'] ) {
				$badges .= '<span class="vulocart-badge is-featured">' . esc_html__( 'Featured', 'vulocart' ) . '</span>';
			}
		}

		return Template::render(
			'product/image.php',
			array(
				'wrapper' => get_block_wrapper_attributes(
					array(
						'class' => 'vulocart-product-image',
						'style' => '--vc-ratio:' . $ratio . ';--vc-fit:' . $fit . ';',
					)
				),
				'url'     => esc_url( $product['url'] ),
				'alt'     => esc_attr( $product['title'] ),
				'image'   => $image,
				'badges'  => $badges,
			)
		);
	}

	/**
	 * Title: a heading linking to the product.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_title( $attributes, $content, $block ) {
		$product = self::product_of( $block );

		if ( ! $product ) {
			return '';
		}

		$level = isset( $attributes['level'] ) ? max( 1, min( 6, (int) $attributes['level'] ) ) : 3;
		$text  = esc_html( $product['title'] );
		$link  = ! isset( $attributes['isLink'] ) || $attributes['isLink'];

		return Template::render(
			'product/title.php',
			array(
				'level'   => $level,
				'wrapper' => get_block_wrapper_attributes(),
				'inner'   => $link ? '<a href="' . esc_url( $product['url'] ) . '">' . $text . '</a>' : $text,
			)
		);
	}

	/**
	 * Price: current price, struck-through regular price when on sale, "From" for several prices (lowest – highest when the
	 * view gives a `to`), "/ month" for recurring.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_price( $attributes, $content, $block ) {
		$product = self::product_of( $block );

		if ( ! $product ) {
			return '';
		}

		if ( ! $product['has_price'] ) {
			return Template::render(
				'product/price.php',
				array(
					'wrapper' => get_block_wrapper_attributes( array( 'class' => 'vulocart-price is-unset' ) ),
					'inner'   => esc_html__( 'Price not set', 'vulocart' ),
				)
			);
		}

		$html = '';

		$to = $product['from'] && ! empty( $product['to'] ) ? (string) $product['to'] : '';

		if ( $product['from'] && '' === $to ) {
			$html .= '<span class="vulocart-price__from">' . esc_html__( 'From', 'vulocart' ) . '</span> ';
		}

		if ( $product['on_sale'] ) {
			$html .= '<del class="vulocart-price__regular"><span class="screen-reader-text">' . esc_html__( 'Original price:', 'vulocart' ) . '</span>' . esc_html( $product['regular'] ) . '</del> ';
		}

		$html .= '<ins class="vulocart-price__current">' . esc_html( $product['current'] ) . '</ins>';

		if ( '' !== $to ) {
			$html .= '<span class="vulocart-price__sep" aria-hidden="true"> – </span><span class="screen-reader-text">' . esc_html__( 'to', 'vulocart' ) . '</span><ins class="vulocart-price__current">' . esc_html( $to ) . '</ins>';
		}

		if ( $product['per'] ) {
			/* translators: %s: billing interval, e.g. month. */
			$html .= ' <span class="vulocart-price__per">' . esc_html( sprintf( __( '/ %s', 'vulocart' ), $product['per'] ) ) . '</span>';
		}

		if ( ! empty( $product['suffix'] ) ) {
			$html .= ' <small class="vulocart-price__suffix">' . esc_html( $product['suffix'] ) . '</small>';
		}

		return Template::render(
			'product/price.php',
			array(
				'wrapper' => get_block_wrapper_attributes( array( 'class' => 'vulocart-price' ) ),
				'inner'   => $html,
			)
		);
	}

	/**
	 * Summary: the short description, trimmed.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_summary( $attributes, $content, $block ) {
		$product = self::product_of( $block );

		if ( ! $product || '' === $product['summary'] ) {
			return '';
		}

		$words = isset( $attributes['words'] ) ? max( 5, min( 80, (int) $attributes['words'] ) ) : 18;

		return Template::render(
			'product/summary.php',
			array(
				'wrapper' => get_block_wrapper_attributes( array( 'class' => 'vulocart-summary' ) ),
				'text'    => esc_html( wp_trim_words( $product['summary'], $words ) ),
			)
		);
	}

	/**
	 * Add to cart: adds in place when the product can be bought without a choice, otherwise links to its page.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_add_to_cart( $attributes, $content, $block ) {
		$product = self::product_of( $block );
		$query   = $this->query_of( $block );

		if ( ! $product ) {
			return '';
		}

		$wrapper = get_block_wrapper_attributes( array( 'class' => 'vulocart-add' . ( ! empty( $attributes['fullWidth'] ) || ! isset( $attributes['fullWidth'] ) ? ' is-full' : '' ) ) );

		if ( $product['sold_out'] ) {
			return Template::render(
				'product/add-to-cart.php',
				array(
					'wrapper' => $wrapper,
					'state'   => 'disabled',
					'label'   => esc_html__( 'Sold out', 'vulocart' ),
				)
			);
		}

		if ( ! empty( $product['unavailable'] ) ) {
			return Template::render(
				'product/add-to-cart.php',
				array(
					'wrapper' => $wrapper,
					'state'   => 'disabled',
					'label'   => esc_html__( 'Unavailable', 'vulocart' ),
				)
			);
		}

		if ( $product['quick_add'] && ( ! $query || $query['cart'] ) ) {
			return Template::render(
				'product/add-to-cart.php',
				array(
					'wrapper'     => $wrapper,
					'state'       => 'quick_add',
					'label'       => esc_html( $product['cta'] ),
					'product_id'  => (int) $product['id'],
					'price_id'    => esc_attr( $product['price_id'] ),
					'added_label' => esc_attr__( 'Added', 'vulocart' ),
				)
			);
		}

		$label = in_array( $product['type'], array( 'physical', 'digital' ), true ) ? __( 'Select options', 'vulocart' ) : $product['cta'];
		$label = 'bundle' === $product['type'] ? __( 'View bundle', 'vulocart' ) : $label;
		$label = empty( $product['link_label'] ) ? $label : $product['link_label'];

		return Template::render(
			'product/add-to-cart.php',
			array(
				'wrapper' => $wrapper,
				'state'   => 'link',
				'label'   => esc_html( $label ),
				'url'     => esc_url( $product['url'] ),
			)
		);
	}

	/**
	 * Pagination: previous, numbers, next - ordinary links, so pages are crawlable and shareable.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_pagination( $attributes, $content, $block ) {
		$query = $this->query_of( $block );

		if ( ! $query || $query['pages'] < 2 ) {
			return '';
		}

		$args = array();
		foreach ( array(
			'vc_q'   => 'search',
			'vc_cat' => 'category',
		) as $key => $field ) {
			if ( '' !== $query[ $field ] ) {
				$args[ $key ] = $query[ $field ];
			}
		}
		if ( 'newest' !== $query['sort'] ) {
			$args['vc_sort'] = $query['sort'];
		}

		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'vc_page', '%#%', $query['base'] ),
				'format'    => '',
				'current'   => $query['page'],
				'total'     => $query['pages'],
				'add_args'  => $args,
				'type'      => 'array',
				'mid_size'  => 1,
				'end_size'  => 1,
				'prev_text' => '<span aria-hidden="true">←</span><span class="screen-reader-text">' . esc_html__( 'Previous page', 'vulocart' ) . '</span>',
				'next_text' => '<span class="screen-reader-text">' . esc_html__( 'Next page', 'vulocart' ) . '</span><span aria-hidden="true">→</span>',
			)
		);

		if ( ! $links ) {
			return '';
		}

		return Template::render(
			'shop/pagination.php',
			array(
				'wrapper' => get_block_wrapper_attributes( array( 'class' => 'vulocart-pagination' ) ),
				'label'   => __( 'Product pages', 'vulocart' ),
				'links'   => $links,
			)
		);
	}

	/**
	 * No results: its inner blocks, shown only when the query found nothing.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Rendered inner blocks.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_no_results( $attributes, $content, $block ) {
		$query = $this->query_of( $block );

		if ( ! $query || $query['total'] > 0 ) {
			return '';
		}

		return Template::render(
			'shop/no-results.php',
			array(
				'wrapper' => get_block_wrapper_attributes( array( 'class' => 'vulocart-no-results' ) ),
				'content' => $content,
			)
		);
	}

	/**
	 * Product page: loads the product named by `?product=` and renders its inner blocks with it as context. Renders
	 * nothing on the shop (no `product` parameter), where the collection takes over.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_details( $attributes, $content, $block ) {
		$id = absint( $this->param( 'product' ) );

		if ( ! $id ) {
			return '';
		}

		$base    = $this->base_url();
		$product = \VuloCart()->product_service->get_product( $id );
		$classic = self::classic_class();
		$wrapper = get_block_wrapper_attributes( array( 'class' => 'vulocart-product-details' . ( $classic ? ' ' . $classic : '' ) ) ) . ' data-product-id="' . (int) $id . '"';

		if ( ! $product || ( 'published' !== $product->status && ! current_user_can( 'manage_options' ) ) ) {
			return Template::render(
				'product/not-found.php',
				array(
					'wrapper'  => $wrapper,
					'message'  => esc_html__( 'This product could not be found.', 'vulocart' ),
					'shop_url' => esc_url( $base ),
					'cta'      => esc_html__( 'Browse all products', 'vulocart' ),
				)
			);
		}

		$context = array_merge(
			$block->context,
			array(
				'vulocart/product' => ProductView::make_detail( $product, $base ),
				'vulocart/query'   => array(
					'base' => $base,
					'cart' => true,
				),
			)
		);
		$inner   = '';

		foreach ( $block->parsed_block['innerBlocks'] as $inner_block ) {
			$inner .= ( new \WP_Block( $inner_block, $context ) )->render();
		}

		// A product page saved before the Related Products block existed still gets it, unless the page already
		// places the block itself or the `vulocart_auto_related_products` filter turns this off.
		$tree = $block->parsed_block['innerBlocks'];

		if ( ! self::contains_block( $tree, 'vulocart/product-reviews' ) && apply_filters( 'vulocart_auto_product_reviews', true, $product ) ) {
			$reviews = new \WP_Block( array( 'blockName' => 'vulocart/product-reviews', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ), $context );
			$inner  .= $reviews->render();
		}

		if ( ! self::contains_block( $block->parsed_block['innerBlocks'], 'vulocart/product-related' ) && apply_filters( 'vulocart_auto_related_products', true, $product ) ) {
			$related = new \WP_Block( array( 'blockName' => 'vulocart/product-related', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ), $context );
			$inner  .= $related->render();
		}

		// Sections other plugins add under the details (vulocart-pro's upsells); `$tree` lets them skip a block the page already places.
		$inner .= (string) apply_filters( 'vulocart_product_page_sections', '', $product, $context, $tree );

		if ( ! self::contains_block( $tree, 'vulocart/product-recently-viewed' ) && apply_filters( 'vulocart_auto_recently_viewed', true, $product ) ) {
			$recent = new \WP_Block( array( 'blockName' => 'vulocart/product-recently-viewed', 'attrs' => array(), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ), $context );
			$inner .= $recent->render();
		}

		return sprintf( '<div %s>%s</div>', $wrapper, $inner ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Whether a list of parsed blocks holds a block anywhere in its tree.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @param string                           $name   Block name to look for.
	 * @return bool
	 */
	private static function contains_block( $blocks, $name ) {
		foreach ( $blocks as $parsed ) {
			if ( ( isset( $parsed['blockName'] ) && $name === $parsed['blockName'] ) || self::contains_block( $parsed['innerBlocks'], $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Related products: other published products that share a category with the one being viewed, as a card grid
	 * under the product details. With `fallback` on (the default) the newest products fill the row when the category
	 * has too few; the block renders nothing when there is nothing to show.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_related( $attributes, $content, $block ) {
		$current = self::product_of( $block );
		$query   = $this->query_of( $block );

		if ( ! $current || ! $query ) {
			return '';
		}

		$settings = \VuloCart\Utill::settings();
		$count    = max( 1, min( 12, (int) ( isset( $attributes['count'] ) ? $attributes['count'] : 4 ) ) );
		$columns  = (int) ( ! empty( $attributes['columns'] ) ? $attributes['columns'] : $settings['listing_columns'] );
		$columns  = max( 1, min( 6, $columns ? $columns : 4 ) );
		$fallback = ! isset( $attributes['fallback'] ) || $attributes['fallback'];
		$id       = (int) $current['id'];
		$product  = \VuloCart()->product_service->get_product( $id );
		$slugs    = $product && is_array( $product->meta ) && ! empty( $product->meta['categories'] ) ? array_values( (array) $product->meta['categories'] ) : array();
		$found    = array();

		// Products picked by hand on the product's own screen (Policies & Related Products) come first.
		$picked = $product && is_array( $product->meta ) && ! empty( $product->meta['related_products'] ) ? array_filter( array_map( 'absint', explode( ',', (string) $product->meta['related_products'] ) ) ) : array();

		foreach ( $picked as $picked_id ) {
			$item = $picked_id !== $id ? \VuloCart()->product_service->get_product( $picked_id ) : null;

			if ( $item && 'published' === $item->status ) {
				$found[ (int) $item->id ] = $item;
			}
		}

		foreach ( $found && count( $found ) >= $count ? array() : $slugs as $slug ) {
			$result = \VuloCart()->product_service->list_products(
				array(
					'per_page' => $count,
					'status'   => 'published',
					'listing'  => true,
					'category' => sanitize_key( $slug ),
					'exclude'  => $id,
				)
			);

			foreach ( $result['data'] as $item ) {
				$found[ (int) $item->id ] = $item;
			}

			if ( count( $found ) >= $count ) {
				break;
			}
		}

		if ( $fallback && count( $found ) < $count ) {
			$result = \VuloCart()->product_service->list_products(
				array(
					'per_page' => $count + 1,
					'status'   => 'published',
					'listing'  => true,
					'exclude'  => $id,
				)
			);

			foreach ( $result['data'] as $item ) {
				$found[ (int) $item->id ] = isset( $found[ (int) $item->id ] ) ? $found[ (int) $item->id ] : $item;
			}
		}

		$found = array_slice( array_values( $found ), 0, $count );

		if ( ! $found ) {
			return '';
		}

		$base  = $query['base'];
		$views = array_map(
			static function ( $item ) use ( $base ) {
				return ProductView::make( $item, $base );
			},
			$found
		);
		$cards = \VuloCart()->discovery->cards_html( $views, $columns, $block );

		$heading = ! empty( $attributes['heading'] ) ? $attributes['heading'] : __( 'You may also like', 'vulocart' );

		return Template::render(
			'product/related.php',
			array(
				'wrapper' => get_block_wrapper_attributes( array( 'class' => 'vulocart-related vulocart-section' ) ),
				'heading' => esc_html( $heading ),
				'cards'   => $cards,
			)
		);
	}

	/**
	 * The review service, or null while the Product Reviews module is off.
	 *
	 * @return \VuloCart\Catalog\ReviewService|null
	 */
	private static function review_service() {
		return \VuloCart()->review_service ?? null;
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
	 * Rating: average stars and review count of the product; nothing when it has no approved review.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_rating( $attributes, $content, $block ) {
		$product = self::product_of( $block );

		if ( ! $product ) {
			return '';
		}

		if ( ! self::review_service() ) {
			return '';
		}

		$summary = self::review_service()->rating_summary( (int) $product['id'] );

		if ( ! $summary['count'] ) {
			return '';
		}

		$show_count = ! isset( $attributes['showCount'] ) || $attributes['showCount'];
		$label      = sprintf(
			/* translators: %s: number of reviews. */
			_n( '%s review', '%s reviews', $summary['count'], 'vulocart' ),
			number_format_i18n( $summary['count'] )
		);
		$stars      = self::stars( $summary['average'] );
		$inner      = $stars . '<span class="vulocart-rating__value">' . esc_html( number_format_i18n( $summary['average'], 1 ) ) . '</span>' . ( $show_count ? '<span class="vulocart-rating__count">(' . esc_html( $label ) . ')</span>' : '' );

		// On a product page the rating jumps to the reviews; on a card it is just a label.
		$on_page = ! isset( $this->query_of( $block )['products'] );
		$inner   = $on_page ? '<a href="#vulocart-reviews">' . $inner . '</a>' : $inner;

		return Template::render(
			'product/rating.php',
			array(
				'wrapper' => get_block_wrapper_attributes( array( 'class' => 'vulocart-rating' ) ),
				'inner'   => $inner,
			)
		);
	}

	/**
	 * Reviews: rating breakdown, the latest approved reviews and a form to write one, for a signed-in shopper (a link
	 * to log in otherwise). The form posts to the reviews route (public/js/view.js); a new review waits for approval
	 * in VuloCart → Reviews.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_reviews( $attributes, $content, $block ) {
		$product = self::product_of( $block );

		if ( ! $product || ! self::review_service() ) {
			return '';
		}

		$id        = (int) $product['id'];
		$per_page  = max( 1, min( 50, (int) ( isset( $attributes['perPage'] ) ? $attributes['perPage'] : 10 ) ) );
		$show_form = ! isset( $attributes['showForm'] ) || $attributes['showForm'];
		$heading   = ! empty( $attributes['heading'] ) ? $attributes['heading'] : __( 'Customer reviews', 'vulocart' );
		$summary   = self::review_service()->rating_summary( $id );
		$result    = self::review_service()->list_reviews(
			array(
				'product_id' => $id,
				'status'     => 'approved',
				'per_page'   => $per_page,
			)
		);

		return Template::render(
			'product/reviews.php',
			array(
				'wrapper'   => get_block_wrapper_attributes( array( 'class' => 'vulocart-reviews vulocart-section', 'id' => 'vulocart-reviews' ) ),
				'id'        => $id,
				'heading'   => $heading,
				'summary'   => $summary,
				'reviews'   => $result['data'],
				'show_form' => $show_form,
				'reviewer'  => is_user_logged_in() ? wp_get_current_user()->display_name : '',
				'login_url' => wp_login_url( (string) get_permalink() . '#vulocart-reviews' ),
			)
		);
	}

	/**
	 * Breadcrumbs: Home > shop page > product (replaces any "back to shop" link).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_breadcrumbs( $attributes, $content, $block ) {
		$product = self::product_of( $block );
		$query   = $this->query_of( $block );

		if ( ! $product || ! $query ) {
			return '';
		}

		$shop_id    = get_queried_object_id();
		$shop_title = $shop_id ? get_the_title( $shop_id ) : '';
		$shop_title = '' !== $shop_title ? $shop_title : __( 'Shop', 'vulocart' );

		return Template::render(
			'product/breadcrumbs.php',
			array(
				'wrapper'    => get_block_wrapper_attributes( array( 'class' => 'vulocart-breadcrumbs' ) ),
				'product'    => $product,
				'home_url'   => home_url( '/' ),
				'shop_url'   => $query['base'],
				'shop_title' => $shop_title,
			)
		);
	}

	/**
	 * Gallery: the main photo with thumbnails that swap it (view.js; without JavaScript the thumbnails are links).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_gallery( $attributes, $content, $block ) {
		$product = self::product_of( $block );

		if ( ! $product ) {
			return '';
		}

		return Template::render(
			'product/gallery.php',
			array(
				'wrapper' => get_block_wrapper_attributes( array( 'class' => 'vulocart-gallery' ) ),
				'product' => $product,
				'gallery' => $product['gallery'],
			)
		);
	}

	/**
	 * Purchase: price options, quantity, the call-to-action button and stock - everything needed to buy.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_purchase( $attributes, $content, $block ) {
		$product = self::product_of( $block );
		$query   = $this->query_of( $block );

		if ( ! $product ) {
			return '';
		}

		$notice = '';
		if ( $query && ! $query['cart'] ) {
			$notice = __( 'Ordering is currently unavailable.', 'vulocart' );
		} elseif ( ! empty( $product['unavailable'] ) ) {
			$notice = __( 'This product is not available to buy right now.', 'vulocart' );
		}

		$can_buy = '' === $notice && ! $product['sold_out'];
		// "Buy now" appears when the store checks out somewhere other than the Checkout page (popup, drawer,
		// hosted page, one-click): add to cart and go straight there.
		$buy_now = $can_buy && 'page' !== \VuloCart()->block->resolve_checkout_delivery();

		return Template::render(
			'product/purchase.php',
			array(
				'wrapper'     => get_block_wrapper_attributes( array( 'class' => 'vulocart-purchase' . ( $buy_now ? ' has-buy-now' : '' ) ) ),
				'product'     => $product,
				'show_prices' => count( $product['prices'] ) > 1 && ! $product['sold_out'] && empty( $product['unavailable'] ),
				'notice'      => $notice,
				'can_buy'     => $can_buy,
				'buy_now'     => $buy_now,
			)
		);
	}

	/**
	 * Stock: the savings pill and the availability line.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_stock( $attributes, $content, $block ) {
		$product = self::product_of( $block );

		if ( ! $product ) {
			return '';
		}

		$savings = '';
		if ( $product['on_sale'] && $product['discount'] > 0 ) {
			/* translators: %d: discount percentage. */
			$savings = sprintf( __( 'You save %d%% on the regular price', 'vulocart' ), $product['discount'] );
		}

		$state = '';
		$label = '';
		if ( $product['sold_out'] ) {
			$state = 'is-out';
			$label = __( 'Sold out', 'vulocart' );
		} elseif ( null !== $product['stock_qty'] && $product['stock_qty'] > 0 && $product['stock_qty'] <= 5 ) {
			$state = 'is-low';
			/* translators: %d: units left. */
			$label = sprintf( __( 'Only %d left', 'vulocart' ), $product['stock_qty'] );
		} elseif ( ! empty( $product['availability'] ) ) {
			$state = 'is-in';
			$label = $product['availability'];
		} elseif ( null !== $product['stock_qty'] ) {
			$state = 'is-in';
			$label = __( 'In stock', 'vulocart' );
		}

		if ( '' === $savings && '' === $state ) {
			return '';
		}

		return Template::render(
			'product/stock.php',
			array(
				'wrapper' => get_block_wrapper_attributes( array( 'class' => 'vulocart-stock-block' ) ),
				'savings' => $savings,
				'state'   => $state,
				'label'   => $label,
			)
		);
	}

	/**
	 * Reassurance list: the first line of each policy the merchant wrote, plus a secure-checkout note.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_trust( $attributes, $content, $block ) {
		$product = self::product_of( $block );

		if ( ! $product ) {
			return '';
		}

		// Reassurance under the button, from what the merchant wrote: the first line of each policy.
		$first = static function ( $text ) {
			$text = trim( wp_strip_all_tags( (string) $text ) );
			$cut  = preg_split( '/(?<=[.!?])\s/', $text );

			return $cut ? (string) $cut[0] : $text;
		};
		$lines = array();
		foreach ( array( 'shipping', 'refund', 'cancellation' ) as $policy ) {
			if ( '' !== $product['policies'][ $policy ] ) {
				$lines[] = $first( $product['policies'][ $policy ] );
			}
		}
		$lines[] = __( 'Secure checkout', 'vulocart' );

		return Template::render(
			'product/trust.php',
			array(
				'wrapper' => get_block_wrapper_attributes( array( 'class' => 'vulocart-trust' ) ),
				'lines'   => $lines,
			)
		);
	}

	/**
	 * Facts: SKU, brand, collection and type as a tidy list.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_facts( $attributes, $content, $block ) {
		$product = self::product_of( $block );

		if ( ! $product ) {
			return '';
		}

		$facts = array();
		if ( $product['sku'] ) {
			$facts[ __( 'SKU', 'vulocart' ) ] = $product['sku'];
		}
		if ( $product['brand'] ) {
			$facts[ __( 'Brand', 'vulocart' ) ] = $product['brand'];
		}
		if ( $product['collections'] ) {
			$facts[ __( 'Collection', 'vulocart' ) ] = implode( ', ', $product['collections'] );
		}
		$facts[ __( 'Type', 'vulocart' ) ] = ucfirst( str_replace( '_', ' ', $product['type'] ) );

		return Template::render(
			'product/facts.php',
			array(
				'wrapper' => get_block_wrapper_attributes( array( 'class' => 'vulocart-facts' ) ),
				'facts'   => $facts,
			)
		);
	}

	/**
	 * The product page's reading sections, ready-made and escaped, keyed by what they are.
	 *
	 * @param array<string, mixed> $product The product as the storefront sees it.
	 * @return array<string, string> Section key => `<section>` HTML.
	 */
	private function product_sections( $product ) {
		$table   = static function ( $rows ) {
			return Template::render( 'product/spec-table.php', array( 'rows' => $rows ) );
		};
		$section = static function ( $key, $heading, $body, $classes = '' ) {
			return Template::render(
				'product/section.php',
				array(
					'key'     => $key,
					'classes' => $classes,
					'heading' => $heading,
					'body'    => $body,
				)
			);
		};

		$sections = array();

		if ( '' !== trim( $product['description'] ) ) {
			$sections['content'] = $section( 'content', __( 'Description', 'vulocart' ), '<div class="vulocart-prose">' . wp_kses_post( wpautop( $product['description'] ) ) . '</div>' );
		}

		if ( $product['details'] ) {
			$sections['details'] = $section( 'details', __( 'Details', 'vulocart' ), $table( $product['details'] ), 'is-side' );
		}

		$specs = $product['specs'];
		if ( '' !== $product['weight'] ) {
			$specs[] = array(
				'key'   => __( 'Weight', 'vulocart' ),
				'value' => $product['weight'],
			);
		}
		if ( $product['dimensions'] ) {
			$specs[] = array(
				'key'   => __( 'Dimensions (L × W × H)', 'vulocart' ),
				'value' => implode( ' × ', $product['dimensions'] ),
			);
		}

		if ( $specs ) {
			$sections['specifications'] = $section( 'specifications', __( 'Specifications', 'vulocart' ), $table( $specs ), 'is-side' );
		}

		if ( $product['faqs'] ) {
			$sections['faqs'] = $section( 'faqs', __( 'Questions & answers', 'vulocart' ), Template::render( 'product/faqs.php', array( 'faqs' => $product['faqs'] ) ) );
		}

		$policy_rows = array();
		$policy_name = array(
			'shipping'     => __( 'Shipping', 'vulocart' ),
			'refund'       => __( 'Returns & refunds', 'vulocart' ),
			'cancellation' => __( 'Cancellation', 'vulocart' ),
		);
		foreach ( $policy_name as $key => $label ) {
			if ( '' !== $product['policies'][ $key ] ) {
				$policy_rows[] = array(
					'key'   => $label,
					'value' => $product['policies'][ $key ],
				);
			}
		}
		if ( $policy_rows ) {
			$sections['policies'] = $section( 'policies', __( 'Shipping & returns', 'vulocart' ), $table( $policy_rows ), 'is-side' );
		}

		/**
		 * Extra sections on the product page (vulocart-pro adds the Digital Product Passport). Each entry is ready-made,
		 * escaped HTML for one `<section class="vulocart-section is-side">`.
		 *
		 * @param string[] $extra   Sections.
		 * @param array    $product The product as the storefront sees it.
		 */
		$sections['extras'] = implode( '', (array) apply_filters( 'vulocart_storefront_product_sections', array(), $product ) );

		return $sections;
	}

	/**
	 * Prints one section of the product page as its own block.
	 *
	 * @param string    $key   Section key from product_sections().
	 * @param string    $class Wrapper class.
	 * @param \WP_Block $block Block instance.
	 * @return string
	 */
	private function render_section( $key, $class, $block ) {
		$product = self::product_of( $block );

		if ( ! $product ) {
			return '';
		}

		$sections = $this->product_sections( $product );

		if ( empty( $sections[ $key ] ) ) {
			return '';
		}

		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes( array( 'class' => $class ) ), $sections[ $key ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}

	/**
	 * Content: the long description.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_content( $attributes, $content, $block ) {
		return $this->render_section( 'content', 'vulocart-description-part', $block );
	}

	/**
	 * Specs: details, specifications or shipping & returns as a card, chosen by the `source` attribute.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_specs( $attributes, $content, $block ) {
		$map    = array(
			'details'        => 'details',
			'specifications' => 'specifications',
			'policies'       => 'policies',
		);
		$source = isset( $attributes['source'], $map[ $attributes['source'] ] ) ? $map[ $attributes['source'] ] : 'specifications';

		return $this->render_section( $source, 'vulocart-description-part is-card', $block );
	}

	/**
	 * FAQs: the product's questions and answers.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_faqs( $attributes, $content, $block ) {
		return $this->render_section( 'faqs', 'vulocart-description-part', $block );
	}

	/**
	 * Extras: sections other plugins add to the product page (the Digital Product Passport).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public function render_extras( $attributes, $content, $block ) {
		return $this->render_section( 'extras', 'vulocart-description-part is-cards', $block );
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
		$shop     = $this->page_url_with( array( 'vulocart/product-collection' ) );
		$checkout = $this->page_url_with( array( 'vulocart/checkout' ) );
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
		$cart = $this->page_url_with( array( 'vulocart/cart', 'vulocart/checkout' ) );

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
		return $this->page_url_with( array( $block_name ) );
	}

	/**
	 * The page the shop lives on, for product links.
	 *
	 * @return string Empty when there is none.
	 */
	public function shop_url() {
		return $this->page_url_with( array( 'vulocart/product-collection' ) );
	}

	/**
	 * The permalink of the first published page holding any of the given blocks.
	 *
	 * @param string[] $block_names Registered block names, in order of preference.
	 * @return string Empty when none.
	 */
	private function page_url_with( array $block_names ) {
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
	private function register_patterns() {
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
	private function register_template() {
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
