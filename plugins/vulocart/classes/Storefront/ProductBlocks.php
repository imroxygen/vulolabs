<?php
/**
 * ProductBlocks class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Storefront;

use VuloCart\Catalog\Taxonomy;

defined( 'ABSPATH' ) || exit;

/**
 * Render callbacks for the single-product blocks - image, title, price, summary, add to cart, gallery, stock,
 * trust, facts, specs, FAQs, reviews, rating, breadcrumbs, related and the product's own sections. Registered by
 * Storefront::register(); shared helpers (the queried product, the current query, the classic-theme class) stay
 * on Storefront and are called statically from here.
 *
 * @class ProductBlocks
 */
class ProductBlocks {

	/**
	 * Image: the featured image (or a neutral placeholder) linking to the product, with sale / sold-out badges.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public static function render_image( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );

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
	public static function render_title( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );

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
	public static function render_price( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );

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
	public static function render_summary( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );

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
	public static function render_add_to_cart( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );
		$query   = Storefront::query_of( $block );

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
	 * Product page: loads the product named by `?product=` and renders its inner blocks with it as context. Renders
	 * nothing on the shop (no `product` parameter), where the collection takes over.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public static function render_details( $attributes, $content, $block ) {
		$id = absint( Storefront::param( 'product' ) );

		if ( ! $id ) {
			return '';
		}

		$base    = Storefront::base_url();
		$product = \VuloCart()->product_service->get_product( $id );
		$classic = Storefront::classic_class();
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
	public static function render_related( $attributes, $content, $block ) {
		$current = Storefront::product_of( $block );
		$query   = Storefront::query_of( $block );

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
	 * Rating: average stars and review count of the product; nothing when it has no approved review.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public static function render_rating( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );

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
		$stars      = Storefront::stars( $summary['average'] );
		$inner      = $stars . '<span class="vulocart-rating__value">' . esc_html( number_format_i18n( $summary['average'], 1 ) ) . '</span>' . ( $show_count ? '<span class="vulocart-rating__count">(' . esc_html( $label ) . ')</span>' : '' );

		// On a product page the rating jumps to the reviews; on a card it is just a label.
		$on_page = ! isset( Storefront::query_of( $block )['products'] );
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
	public static function render_reviews( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );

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
	public static function render_breadcrumbs( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );
		$query   = Storefront::query_of( $block );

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
	public static function render_gallery( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );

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
	public static function render_purchase( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );
		$query   = Storefront::query_of( $block );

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
	public static function render_stock( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );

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
	public static function render_trust( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );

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
	public static function render_facts( $attributes, $content, $block ) {
		$product = Storefront::product_of( $block );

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
	private static function product_sections( $product ) {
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
	private static function render_section( $key, $class, $block ) {
		$product = Storefront::product_of( $block );

		if ( ! $product ) {
			return '';
		}

		$sections = self::product_sections( $product );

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
	public static function render_content( $attributes, $content, $block ) {
		return self::render_section( 'content', 'vulocart-description-part', $block );
	}

	/**
	 * Specs: details, specifications or shipping & returns as a card, chosen by the `source` attribute.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public static function render_specs( $attributes, $content, $block ) {
		$map    = array(
			'details'        => 'details',
			'specifications' => 'specifications',
			'policies'       => 'policies',
		);
		$source = isset( $attributes['source'], $map[ $attributes['source'] ] ) ? $map[ $attributes['source'] ] : 'specifications';

		return self::render_section( $source, 'vulocart-description-part is-card', $block );
	}

	/**
	 * FAQs: the product's questions and answers.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public static function render_faqs( $attributes, $content, $block ) {
		return self::render_section( 'faqs', 'vulocart-description-part', $block );
	}

	/**
	 * Extras: sections other plugins add to the product page (the Digital Product Passport).
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block instance.
	 * @return string
	 */
	public static function render_extras( $attributes, $content, $block ) {
		return self::render_section( 'extras', 'vulocart-description-part is-cards', $block );
	}
}
