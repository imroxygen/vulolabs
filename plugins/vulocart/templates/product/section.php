<?php
/**
 * One reading section of the product page: Description, Details, Specifications, Questions & answers or Shipping &
 * returns.
 *
 * Override by copying this file to `{theme}/vulocart/product/section.php`.
 *
 * @package VuloCart
 *
 * @var string $key     Which section this is: `content`, `details`, `specifications`, `faqs` or `policies`.
 * @var string $classes Extra section classes, e.g. `is-side`.
 * @var string $heading The section heading, plain text.
 * @var string $body    The section body, already escaped HTML (a spec table, the FAQ list or the description).
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="<?php echo esc_attr( trim( 'vulocart-section ' . $classes ) ); ?>">
	<h2><?php echo esc_html( $heading ); ?></h2>
	<?php echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the template that built it. ?>
</section>
