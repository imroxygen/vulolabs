<?php
/**
 * One product in the shop grid or list: the card around whatever blocks the Product Template holds.
 *
 * Override by copying this file to `{theme}/vulocart/shop/product-card.php`.
 *
 * @package VuloCart
 *
 * @var array<string, mixed> $product The product, as ProductView::make() prepared it.
 * @var string               $classes Card state classes, e.g. `is-sold-out is-on-sale`.
 * @var string               $inner   The rendered inner blocks (image, title, price, add to cart, …).
 */

defined( 'ABSPATH' ) || exit;
?>
<li class="<?php echo esc_attr( trim( 'vulocart-product ' . $classes ) ); ?>" data-product-id="<?php echo (int) $product['id']; ?>">
	<?php echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks. ?>
</li>
