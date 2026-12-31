<?php
/**
 * Shown in place of the grid when the shop query found nothing.
 *
 * Override by copying this file to `{theme}/vulocart/shop/no-results.php`.
 *
 * @package VuloCart
 *
 * @var string $wrapper Block wrapper attributes, already escaped by core.
 * @var string $content The rendered inner blocks the shop owner put in the No results block.
 */

defined( 'ABSPATH' ) || exit;
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks. ?>
</div>
