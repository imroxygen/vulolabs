<?php
/**
 * CollectionBlocks class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Storefront;

use VuloCart\Catalog\Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * Render callbacks for the shop listing: the Product Collection itself, its filter bar, the per-product template,
 * pagination and the empty state. Registered by Storefront::register(); the query and URL helpers stay on
 * Storefront and are called statically from here.
 *
 * @class CollectionBlocks
 */
class CollectionBlocks {

	/**
	 * Collection: runs the query, hands the result to its inner blocks as context, and prints the wrapper.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused; inner blocks are rendered with the query in context.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public static function render_collection( $attributes, $content, $block ) {
		// A product page (`?product=`) is the detail block's; the shop steps aside.
		if ( '' !== Storefront::param( 'product' ) ) {
			return '';
		}

		$settings = \VuloCart\Utill::settings();
		$per_page = max( 1, min( 48, (int) ( isset( $attributes['perPage'] ) ? $attributes['perPage'] : 12 ) ) );
		$columns  = (int) ( ! empty( $attributes['columns'] ) ? $attributes['columns'] : $settings['listing_columns'] );
		$columns  = max( 1, min( 6, $columns ? $columns : 4 ) );
		$layout   = ! empty( $attributes['layout'] ) ? $attributes['layout'] : ( 'list' === $settings['listing_template'] ? 'list' : 'grid' );
		$sorts    = Storefront::sort_options();
		$sort     = Storefront::param( 'vc_sort' );
		$sort     = isset( $sorts[ $sort ] ) ? $sort : ( isset( $attributes['orderBy'], $sorts[ $attributes['orderBy'] ] ) ? $attributes['orderBy'] : 'newest' );
		$category = sanitize_key( Storefront::param( 'vc_cat' ) );
		$category = $category ? $category : ( ! empty( $attributes['category'] ) ? sanitize_key( $attributes['category'] ) : '' );
		$search   = Storefront::param( 'vc_q' );
		$page     = max( 1, (int) Storefront::param( 'vc_page' ) );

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

		$base     = Storefront::base_url();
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

		$classic = Storefront::classic_class();
		$wrapper = get_block_wrapper_attributes(
			array(
				'class' => 'vulocart-collection is-layout-' . $layout . ( $total ? '' : ' is-empty' ) . ( $classic ? ' ' . $classic : '' ),
				'style' => '--vc-columns:' . $columns . ';',
			)
		);

		return sprintf( '<div %s>%s</div>', $wrapper, $inner );
	}

	/**
	 * Filters: result count, search, category and sort - a plain GET form, enhanced by view.js.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public static function render_filters( $attributes, $content, $block ) {
		$query = Storefront::query_of( $block );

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
				'sorts'       => Storefront::sort_options(),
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
	public static function render_template( $attributes, $content, $block ) {
		$query = Storefront::query_of( $block );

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
	 * Pagination: previous, numbers, next - ordinary links, so pages are crawlable and shareable.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public static function render_pagination( $attributes, $content, $block ) {
		$query = Storefront::query_of( $block );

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
	public static function render_no_results( $attributes, $content, $block ) {
		$query = Storefront::query_of( $block );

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
}
