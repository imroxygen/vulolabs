<?php
/**
 * Product facts: SKU, brand, collection and type as a list.
 *
 * Override by copying this file to `{theme}/vulocart/product/facts.php`.
 *
 * @package VuloCart
 *
 * @var string                $wrapper Block wrapper attributes, already escaped by core.
 * @var array<string, string> $facts   Label => value, plain text.
 */

defined( 'ABSPATH' ) || exit;
?>
<dl <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php foreach ( $facts as $label => $value ) : ?>
		<div><dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd></div>
	<?php endforeach; ?>
</dl>
