<?php
/**
 * Product rating: average stars and review count, linking to the reviews on a product page.
 *
 * Override by copying this file to `{theme}/vulocart/product/rating.php`.
 *
 * @package VuloCart
 *
 * @var string $wrapper Block wrapper attributes, already escaped by core.
 * @var string $inner   The stars, average and review count, already escaped and already linked when on a product page.
 */

defined( 'ABSPATH' ) || exit;
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>><?php echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></div>
