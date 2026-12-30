<?php
/**
 * Related products: a heading and a card grid of other products sharing a category with this one.
 *
 * Override by copying this file to `{theme}/vulocart/product/related.php`.
 *
 * @package VuloCart
 *
 * @var string $wrapper Block wrapper attributes, already escaped by core.
 * @var string $heading The section heading, escaped.
 * @var string $cards   The rendered card grid markup.
 */

defined( 'ABSPATH' ) || exit;
?>
<section <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>><h2><?php echo $heading; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></h2><?php echo $cards; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks. ?></section>
