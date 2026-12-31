<?php
/**
 * Product not found: shown in place of the product details when the URL's product id does not resolve to a
 * published product (or, for an editor, any product at all).
 *
 * Override by copying this file to `{theme}/vulocart/product/not-found.php`.
 *
 * @package VuloCart
 *
 * @var string $wrapper  Block wrapper attributes, already escaped by core.
 * @var string $message  The "This product could not be found." text, escaped.
 * @var string $shop_url The shop's URL, escaped.
 * @var string $cta      The "Browse all products" link text, escaped.
 */

defined( 'ABSPATH' ) || exit;
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>><div class="vulocart-no-results"><p><strong><?php echo $message; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></strong></p><p><a class="wp-element-button" href="<?php echo $shop_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>"><?php echo $cta; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></a></p></div></div>
