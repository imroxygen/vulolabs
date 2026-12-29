<?php
/**
 * Product stock: the savings pill and the availability line.
 *
 * Override by copying this file to `{theme}/vulocart/product/stock.php`.
 *
 * @package VuloCart
 *
 * @var string $wrapper Block wrapper attributes, already escaped by core.
 * @var string $savings The "You save 25%" line, or ''.
 * @var string $state   Stock state class: `is-in`, `is-low` or `is-out`; '' to show no stock line.
 * @var string $label   The stock line's text.
 */

defined( 'ABSPATH' ) || exit;
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php if ( '' !== $savings ) : ?>
		<p class="vulocart-savings"><?php echo esc_html( $savings ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $state ) : ?>
		<p class="vulocart-stock <?php echo esc_attr( $state ); ?>"><?php echo esc_html( $label ); ?></p>
	<?php endif; ?>
</div>
