<?php
/**
 * Shop pagination: previous, numbers, next - ordinary links, so pages are crawlable and shareable.
 *
 * Override by copying this file to `{theme}/vulocart/shop/pagination.php`.
 *
 * @package VuloCart
 *
 * @var string   $wrapper Block wrapper attributes, already escaped by core.
 * @var string   $label   The nav's accessible name.
 * @var string[] $links   The page links, as paginate_links() built them.
 */

defined( 'ABSPATH' ) || exit;
?>
<nav <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> aria-label="<?php echo esc_attr( $label ); ?>">
	<?php echo implode( '', $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-generated, escaped markup. ?>
</nav>
