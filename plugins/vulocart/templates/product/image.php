<?php
/**
 * Product image: the photo (or placeholder) linking to the product, with its sale/featured/stock badge.
 *
 * Override by copying this file to `{theme}/vulocart/product/image.php`.
 *
 * @package VuloCart
 *
 * @var string $wrapper Block wrapper attributes, already escaped by core.
 * @var string $url     The product's URL, escaped.
 * @var string $alt     The product's title, escaped, used as the link's aria-label.
 * @var string $image   The `<img>`, attachment markup or placeholder SVG, already escaped.
 * @var string $badges  The sold-out/sale/featured badge markup, already escaped; '' for none.
 */

defined( 'ABSPATH' ) || exit;
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>><a href="<?php echo $url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>" aria-label="<?php echo $alt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>" tabindex="-1"><?php echo $image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></a><?php echo $badges; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></div>
