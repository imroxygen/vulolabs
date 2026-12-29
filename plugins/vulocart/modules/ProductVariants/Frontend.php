<?php
/**
 * Frontend class file.
 *
 * @package VuloCart
 */

namespace VuloCart\ProductVariants;

use VuloCart\Storefront\ProductView;

defined( 'ABSPATH' ) || exit;

/**
 * Variable products on the storefront: product cards read "From $17" and open the product page (no one-tap add,
 * since an option must be chosen), and the product page gets one dropdown per option inside the purchase block.
 * The picker fills the hidden `variant_id` field the add-to-cart script sends as `item_data`; `Checkout` checks it.
 *
 * @class       Frontend class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Frontend {

    /**
     * Owns the variant tables.
     *
     * @var Util
     */
    private $util;

    /**
     * Frontend constructor.
     *
     * @param Util $util Owns the variant tables.
     */
    public function __construct( Util $util ) {
        $this->util = $util;

        add_action( 'init', array( $this, 'register_assets' ) );
        add_filter( 'vulocart_product_view', array( $this, 'price_from' ), 10, 2 );
        add_filter( 'render_block_vulocart/product-purchase', array( $this, 'add_picker' ), 9, 3 );
    }

    /**
     * Registers the picker's script and style.
     *
     * @return void
     */
    public function register_assets(): void {
        $dir = plugin_dir_path( __FILE__ ) . 'storefront/';

        wp_register_script( 'vulocart-variant-picker', plugins_url( 'storefront/variant-picker.js', __FILE__ ), array(), (string) filemtime( $dir . 'variant-picker.js' ), true );
        wp_register_style( 'vulocart-variant-picker', plugins_url( 'storefront/variant-picker.css', __FILE__ ), array(), (string) filemtime( $dir . 'variant-picker.css' ) );
    }

    /**
     * "$17 – $30" when variants differ in price, and no one-tap add on cards.
     *
     * @param array<string, mixed>      $view    Card data.
     * @param \VuloCart\Product\Product $product The product.
     * @return array<string, mixed>
     */
    public function price_from( $view, $product ) {
        if ( ! Checkout::is_variable( $product ) ) {
            return $view;
        }

        $range = $this->util->price_range( (int) $product->id, $product );

        $view['quick_add'] = false;

        if ( $range ) {
            $currency        = $product->currency ? $product->currency : ProductView::default_currency();
            $view['current'] = ProductView::money( ProductView::shown_price( (float) $range['min'], $product ), $currency );
            $view['amount']  = ProductView::shown_price( (float) $range['min'], $product );
            $view['from']    = $range['min'] < $range['max'];
            $view['on_sale'] = false;

            // Shown as a range, lowest – highest.
            if ( $view['from'] ) {
                $view['to_amount'] = ProductView::shown_price( (float) $range['max'], $product );
                $view['to']        = ProductView::money( $view['to_amount'], $currency );
            }
        }

        if ( ! $this->sellable_variants( (int) $product->id ) ) {
            $view['sold_out'] = true;
        }

        return $view;
    }

    /**
     * Variants a shopper can pick: priced, and not out of stock.
     *
     * @param int $product_id Product id.
     * @return int
     */
    private function sellable_variants( int $product_id ): int {
        return count(
            array_filter(
                $this->util->list_for_product( $product_id ),
                array( Util::class, 'is_sellable' )
            )
        );
    }

    /**
     * Puts the option dropdowns inside the purchase block of a Variable product.
     *
     * @param string    $content Rendered block.
     * @param array     $parsed  Parsed block.
     * @param \WP_Block $block   Block instance.
     * @return string
     */
    public function add_picker( $content, $parsed, $block ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassAfterLastUsed
        $view = isset( $block->context['vulocart/product'] ) ? $block->context['vulocart/product'] : null;

        if ( ! $view || false === strpos( $content, 'data-vulocart-add' ) ) {
            return $content;
        }

        $product = VuloCart()->product_service->get_product( (int) $view['id'] );

        if ( ! Checkout::is_variable( $product ) ) {
            return $content;
        }

        $options  = $this->util->get_options( (int) $product->id );
        $currency = $product->currency ? $product->currency : ProductView::default_currency();
        $variants = array();

        foreach ( $this->util->list_for_product( (int) $product->id ) as $row ) {
            // A variant that is off is hidden from the store; one without a price cannot be sold.
            if ( null === $row['price'] || empty( $row['enabled'] ) ) {
                continue;
            }

            $left = Util::for_sale( $row )['stock_quantity'];

            /**
             * `vulocart_variant_choice` - what the picker knows of a variant. Add `note`, a sentence shown when it is chosen,
             * or `cta`, the text of the add button while it is.
             *
             * @param array<string, mixed>             $choice  `id`, `values`, `price`, `available`, `left`.
             * @param array<string, mixed>             $row     Variant row.
             * @param \VuloCart\Product\Product $product Its product.
             */
            $variants[] = apply_filters(
                'vulocart_variant_choice',
                array(
                    'id'        => (int) $row['id'],
                    'values'    => (array) json_decode( (string) $row['attribute_values'], true ),
                    'price'     => ProductView::money( ProductView::shown_price( (float) Util::price_for( $row, $product ), $product ), $currency ),
                    'available' => Util::is_sellable( $row ),
                    'left'      => null === $left ? null : (int) $left,
                ),
                $row,
                $product
            );
        }

        if ( ! $options || ! $variants ) {
            return $content;
        }

        wp_enqueue_script( 'vulocart-variant-picker' );
        wp_enqueue_style( 'vulocart-variant-picker' );

        $labels = array(
            'choose'  => __( 'Choose an option', 'vulocart' ),
            'soldOut' => __( 'Sold out', 'vulocart' ),
            /* translators: %d: units left. */
            'left'    => __( 'Only %d left', 'vulocart' ),
            'none'    => __( 'This combination is not available.', 'vulocart' ),
        );

        ob_start();
        ?>
		<div class="vulocart-variant-picker" data-vulocart-variants="<?php echo esc_attr( (string) wp_json_encode( $variants ) ); ?>" data-labels="<?php echo esc_attr( (string) wp_json_encode( $labels ) ); ?>">
			<?php foreach ( $options as $index => $option ) : ?>
				<label class="vulocart-variant-picker__field">
					<span><?php echo esc_html( $option['name'] ); ?></span>
					<select data-variant-option="<?php echo esc_attr( $option['name'] ); ?>">
						<?php if ( count( $option['values'] ) > 1 ) : ?>
							<option value=""><?php echo esc_html( $labels['choose'] ); ?></option>
						<?php endif; ?>
						<?php foreach ( $option['values'] as $value ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $value ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endforeach; ?>
			<p class="vulocart-variant-picker__status" aria-live="polite"></p>
			<p class="vulocart-notice vulocart-variant-picker__note" aria-live="polite" hidden></p>
			<input type="hidden" name="variant_id" data-vulocart-item-field data-vulocart-item-required="<?php esc_attr_e( 'Choose an option first.', 'vulocart' ); ?>" />
		</div>
        <?php
        $picker = (string) ob_get_clean();

        return (string) preg_replace( '/^(\s*<div\b[^>]*>)/', '$1' . str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $picker ), $content, 1 );
    }
}
