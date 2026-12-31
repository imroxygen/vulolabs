<?php
/**
 * Product gallery: the main photo with thumbnails that swap it (view.js; without JavaScript the thumbnails are links).
 *
 * Keep `data-vulocart-gallery-main`, `data-vulocart-thumb` and `data-src` in an override: view.js uses them.
 * Override by copying this file to `{theme}/vulocart/product/gallery.php`.
 *
 * @package VuloCart
 *
 * @var string                            $wrapper Block wrapper attributes, already escaped by core.
 * @var array<string, mixed>              $product The product, as ProductView prepared it.
 * @var array<int, array<string, string>> $gallery Photos, each with `full`, `large` and `thumb` URLs.
 */

defined( 'ABSPATH' ) || exit;
?>
<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<div class="vulocart-gallery__stage">
		<?php if ( $gallery ) : ?>
			<img src="<?php echo esc_url( $gallery[0]['large'] ); ?>" alt="<?php echo esc_attr( $product['title'] ); ?>" data-vulocart-gallery-main decoding="async" />
		<?php else : ?>
			<span class="vulocart-product-image__placeholder" aria-hidden="true"><svg viewBox="0 0 24 24" width="56" height="56" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="1.6"/><path d="m21 15-4.5-4.5L8 19"/></svg></span>
		<?php endif; ?>
		<?php if ( $product['sold_out'] ) : ?>
			<span class="vulocart-badge is-sold-out"><?php esc_html_e( 'Sold out', 'vulocart' ); ?></span>
		<?php elseif ( $product['on_sale'] && $product['discount'] > 0 ) : ?>
			<?php /* translators: %d: discount percentage. */ ?>
			<span class="vulocart-badge is-sale"><?php echo esc_html( sprintf( __( '-%d%%', 'vulocart' ), $product['discount'] ) ); ?></span>
		<?php endif; ?>
	</div>
	<?php if ( count( $gallery ) > 1 ) : ?>
		<ul class="vulocart-gallery__thumbs">
			<?php foreach ( $gallery as $index => $item ) : ?>
				<?php /* translators: %d: photo number. */ ?>
				<li><a class="vulocart-gallery__thumb<?php echo 0 === $index ? ' is-active' : ''; ?>" href="<?php echo esc_url( $item['full'] ); ?>" data-vulocart-thumb data-src="<?php echo esc_url( $item['large'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Show photo %d', 'vulocart' ), $index + 1 ) ); ?>"<?php echo 0 === $index ? ' aria-current="true"' : ''; ?>><img src="<?php echo esc_url( $item['thumb'] ); ?>" alt="" loading="lazy" decoding="async" /></a></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
