<?php
/**
 * Product purchase box: price options, quantity, the call-to-action button and "Buy now".
 *
 * The field names (`vc_price`, `vc_qty`) and every `data-vulocart-*` / `data-*-id` / `data-*-label` attribute are what
 * view.js and the cart read - keep them in an override.
 * Override by copying this file to `{theme}/vulocart/product/purchase.php`.
 *
 * @package VuloCart
 *
 * @var string               $wrapper     Block wrapper attributes, already escaped by core.
 * @var array<string, mixed> $product     The product, as ProductView prepared it.
 * @var bool                 $show_prices Whether to offer a choice between the product's prices.
 * @var string               $notice      Why the product cannot be bought right now, or '' when it can be.
 * @var bool                 $can_buy     Whether to show the quantity and add-to-cart row.
 * @var bool                 $buy_now     Whether to add a "Buy now" button (the store checks out off the Checkout page).
 */

defined( 'ABSPATH' ) || exit;
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( $show_prices ) : ?>
		<fieldset class="vulocart-price-options">
			<legend class="screen-reader-text"><?php esc_html_e( 'Choose a price', 'vulocart' ); ?></legend>
			<?php foreach ( $product['prices'] as $index => $price ) : ?>
				<label class="vulocart-price-option">
					<input type="radio" name="vc_price" value="<?php echo esc_attr( $price['id'] ); ?>"<?php echo 0 === $index ? ' checked' : ''; ?> />
					<span class="vulocart-price-option__name">
						<strong><?php echo esc_html( $price['label'] ); ?></strong>
						<?php if ( $price['billing'] ) : ?>
							<small><?php echo esc_html( $price['billing'] ); ?></small>
						<?php endif; ?>
					</span>
					<span class="vulocart-price-option__amount"><?php echo $price['regular'] ? '<del>' . esc_html( $price['regular'] ) . '</del> ' : ''; ?><?php echo esc_html( $price['amount'] ); ?></span>
				</label>
			<?php endforeach; ?>
		</fieldset>
	<?php endif; ?>

	<?php if ( '' !== $notice ) : ?>
		<p class="vulocart-notice"><?php echo esc_html( $notice ); ?></p>
	<?php elseif ( $can_buy ) : ?>
		<div class="vulocart-purchase__row">
			<div class="vulocart-qty" role="group" aria-label="<?php esc_attr_e( 'Quantity', 'vulocart' ); ?>">
				<button type="button" data-vulocart-qty="-1" aria-label="<?php esc_attr_e( 'Decrease quantity', 'vulocart' ); ?>">−</button>
				<input type="number" name="vc_qty" value="1" min="1" max="99" inputmode="numeric" aria-label="<?php esc_attr_e( 'Quantity', 'vulocart' ); ?>" />
				<button type="button" data-vulocart-qty="1" aria-label="<?php esc_attr_e( 'Increase quantity', 'vulocart' ); ?>">+</button>
			</div>
			<div class="vulocart-add">
				<button type="button" class="wp-element-button vulocart-add__button" data-vulocart-add data-product-id="<?php echo (int) $product['id']; ?>" data-price-id="<?php echo esc_attr( $product['price_id'] ); ?>" data-added-label="<?php esc_attr_e( 'Added', 'vulocart' ); ?>"><?php echo esc_html( $product['cta'] ); ?></button>
			</div>
			<?php if ( $buy_now ) : ?>
				<div class="vulocart-buy">
					<button type="button" class="wp-element-button vulocart-buy__button" data-vulocart-buy-now data-product-id="<?php echo (int) $product['id']; ?>" data-price-id="<?php echo esc_attr( $product['price_id'] ); ?>" data-added-label="<?php esc_attr_e( 'Added', 'vulocart' ); ?>" data-label="<?php esc_attr_e( 'Buy now', 'vulocart' ); ?>"><?php esc_html_e( 'Buy now', 'vulocart' ); ?></button>
				</div>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>
