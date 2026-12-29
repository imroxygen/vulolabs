<?php
/**
 * Add to cart: a disabled label (sold out / unavailable), a quick-add button, or a link to the product (variants,
 * bundles, and anything without quick add).
 *
 * Override by copying this file to `{theme}/vulocart/product/add-to-cart.php`.
 *
 * @package VuloCart
 *
 * @var string $wrapper     Block wrapper attributes, already escaped by core.
 * @var string $state       `disabled`, `quick_add` or `link`.
 * @var string $label       The button or disabled label's text, escaped; used by every state.
 * @var int    $product_id  The product id; used by `quick_add`.
 * @var string $price_id    The chosen price id, escaped attribute value; used by `quick_add`.
 * @var string $added_label The label the button switches to once added, escaped attribute value; used by `quick_add`.
 * @var string $url         The product's URL, escaped; used by `link`.
 */

defined( 'ABSPATH' ) || exit;
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( 'disabled' === $state ) : ?>
		<span class="wp-element-button vulocart-add__button is-disabled" aria-disabled="true"><?php echo $label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></span>
	<?php elseif ( 'quick_add' === $state ) : ?>
		<button type="button" class="wp-element-button vulocart-add__button" data-vulocart-add data-product-id="<?php echo (int) $product_id; ?>" data-price-id="<?php echo $price_id; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>" data-added-label="<?php echo $added_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>"><?php echo $label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></button>
	<?php else : ?>
		<a class="wp-element-button vulocart-add__button" href="<?php echo $url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>"><?php echo $label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></a>
	<?php endif; ?>
</div>
