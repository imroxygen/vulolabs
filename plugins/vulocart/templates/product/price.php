<?php
/**
 * Product price: the current price, with its regular price struck through on sale, or a "price not set" notice.
 *
 * Override by copying this file to `{theme}/vulocart/product/price.php`.
 *
 * @package VuloCart
 *
 * @var string $wrapper Block wrapper attributes, already escaped by core.
 * @var string $inner   The price line's content, already escaped.
 */

defined( 'ABSPATH' ) || exit;
?>
<p <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>><?php echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></p>
