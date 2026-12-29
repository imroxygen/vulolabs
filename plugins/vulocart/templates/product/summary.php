<?php
/**
 * Product summary: a trimmed excerpt under the title.
 *
 * Override by copying this file to `{theme}/vulocart/product/summary.php`.
 *
 * @package VuloCart
 *
 * @var string $wrapper Block wrapper attributes, already escaped by core.
 * @var string $text    The trimmed summary, escaped.
 */

defined( 'ABSPATH' ) || exit;
?>
<p <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>><?php echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></p>
