<?php
/**
 * Product page breadcrumbs: Home > shop page > product.
 *
 * Override by copying this file to `{theme}/vulocart/product/breadcrumbs.php`.
 *
 * @package VuloCart
 *
 * @var string               $wrapper    Block wrapper attributes, already escaped by core.
 * @var array<string, mixed> $product    The product, as ProductView prepared it.
 * @var string               $home_url   The site's front page.
 * @var string               $shop_url   The shop page.
 * @var string               $shop_title The shop page's title.
 */

defined( 'ABSPATH' ) || exit;
?>
<nav <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> aria-label="<?php esc_attr_e( 'Breadcrumb', 'vulocart' ); ?>">
	<ol>
		<li><a href="<?php echo esc_url( $home_url ); ?>"><?php esc_html_e( 'Home', 'vulocart' ); ?></a></li>
		<li><a href="<?php echo esc_url( $shop_url ); ?>"><?php echo esc_html( $shop_title ); ?></a></li>
		<li aria-current="page"><?php echo esc_html( $product['title'] ); ?></li>
	</ol>
</nav>
