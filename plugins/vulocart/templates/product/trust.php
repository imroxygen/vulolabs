<?php
/**
 * Reassurance under the buy button: the first line of each store policy, plus a secure-checkout note.
 *
 * Override by copying this file to `{theme}/vulocart/product/trust.php`.
 *
 * @package VuloCart
 *
 * @var string   $wrapper Block wrapper attributes, already escaped by core.
 * @var string[] $lines   The lines to show, plain text.
 */

defined( 'ABSPATH' ) || exit;
?>
<ul <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<?php foreach ( $lines as $line ) : ?>
		<li><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg><span><?php echo esc_html( $line ); ?></span></li>
	<?php endforeach; ?>
</ul>
