<?php
/**
 * Product title: a heading linking to the product.
 *
 * Override by copying this file to `{theme}/vulocart/product/title.php`.
 *
 * @package VuloCart
 *
 * @var int    $level   Heading level, 1-6.
 * @var string $wrapper Block wrapper attributes, already escaped by core.
 * @var string $inner   The heading's content: the title, plain or already linked, already escaped.
 */

defined( 'ABSPATH' ) || exit;
?>
<h<?php echo (int) $level; ?> <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>><?php echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></h<?php echo (int) $level; ?>>
