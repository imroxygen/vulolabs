<?php
/**
 * Product reviews: rating breakdown, the latest approved reviews and the form to write one.
 *
 * The form posts to the reviews route through view.js, and only for a signed-in shopper: keep `data-vulocart-review`,
 * `data-product-id`, the field names (`media[]` for photos and videos), `.vulocart-review-form__previews` and the
 * `.vulocart-review-form__status` element with its `data-sent` / `data-error` messages. The `website` field is a spam
 * trap and must stay hidden.
 * Override by copying this file to `{theme}/vulocart/product/reviews.php`.
 *
 * @package VuloCart
 *
 * @var string               $wrapper   Block wrapper attributes, already escaped by core.
 * @var int                  $id        The product ID.
 * @var string               $heading   The section heading, plain text.
 * @var array<string, mixed> $summary   Rating summary: `count`, `average` and `counts` (stars => reviews).
 * @var object[]             $reviews   The approved reviews to list.
 * @var bool                 $show_form Whether to offer the review form.
 * @var string               $reviewer  The signed-in shopper's name; '' for a visitor, who gets a link to log in.
 * @var string               $login_url Where to log in, coming back to the reviews.
 */

defined( 'ABSPATH' ) || exit;
?>
<section <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?>>
	<h2><?php echo esc_html( $heading ); ?></h2>

	<?php if ( $summary['count'] ) : ?>
		<div class="vulocart-reviews__summary">
			<div class="vulocart-reviews__average">
				<strong><?php echo esc_html( number_format_i18n( $summary['average'], 1 ) ); ?></strong>
				<?php echo \VuloCart\Storefront\Storefront::stars( $summary['average'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in stars(). ?>
				<span class="vulocart-muted">
					<?php
					/* translators: %s: number of reviews. */
					echo esc_html( sprintf( _n( 'Based on %s review', 'Based on %s reviews', $summary['count'], 'vulocart' ), number_format_i18n( $summary['count'] ) ) );
					?>
				</span>
			</div>
			<ul class="vulocart-reviews__bars">
				<?php foreach ( $summary['counts'] as $stars => $total ) : ?>
					<li>
						<span><?php echo esc_html( sprintf( /* translators: %d: number of stars. */ __( '%d star', 'vulocart' ), $stars ) ); ?></span>
						<span class="vulocart-reviews__bar"><span style="width:<?php echo esc_attr( (string) round( $total / $summary['count'] * 100 ) ); ?>%"></span></span>
						<span class="vulocart-muted"><?php echo esc_html( number_format_i18n( $total ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>

		<ul class="vulocart-reviews__list">
			<?php foreach ( $reviews as $review ) : ?>
				<li class="vulocart-review">
					<?php echo \VuloCart\Storefront\Storefront::stars( $review->rating ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in stars(). ?>
					<?php if ( $review->title ) : ?>
						<h3><?php echo esc_html( $review->title ); ?></h3>
					<?php endif; ?>
					<?php if ( $review->content ) : ?>
						<p><?php echo esc_html( $review->content ); ?></p>
					<?php endif; ?>
					<?php $review_media = \VuloCart\Catalog\ReviewMedia::of_review( $review ); ?>
					<?php if ( $review_media ) : ?>
						<ul class="vulocart-review__media">
							<?php foreach ( $review_media as $item ) : ?>
								<li>
									<a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener">
										<?php if ( 'video' === $item['type'] ) : ?>
											<video src="<?php echo esc_url( $item['url'] ); ?>#t=0.1" preload="metadata" muted playsinline></video>
										<?php else : ?>
											<img src="<?php echo esc_url( $item['thumb'] ); ?>" alt="<?php esc_attr_e( 'Photo from the review', 'vulocart' ); ?>" loading="lazy" />
										<?php endif; ?>
									</a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<p class="vulocart-muted">
						<?php
						$when = $review->created_at ? mysql2date( get_option( 'date_format' ), $review->created_at ) : '';
						echo esc_html( trim( ( $review->customer_name ? $review->customer_name : __( 'Customer', 'vulocart' ) ) . ( $when ? ' · ' . $when : '' ) ) );
						?>
					</p>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php else : ?>
		<p class="vulocart-muted"><?php esc_html_e( 'There are no reviews yet. Be the first to share what you think.', 'vulocart' ); ?></p>
	<?php endif; ?>

	<?php if ( $show_form && ! $reviewer ) : ?>
		<p class="vulocart-review-form__login">
			<a class="wp-element-button" href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Log in to write a review', 'vulocart' ); ?></a>
		</p>
	<?php elseif ( $show_form ) : ?>
		<details class="vulocart-review-form">
			<summary class="wp-element-button"><?php esc_html_e( 'Write a review', 'vulocart' ); ?></summary>
			<form data-vulocart-review data-product-id="<?php echo esc_attr( (string) $id ); ?>">
				<fieldset class="vulocart-review-form__rating">
					<legend><?php esc_html_e( 'Your rating', 'vulocart' ); ?></legend>
					<?php for ( $n = 5; $n >= 1; $n-- ) : ?>
						<input type="radio" name="rating" id="vc-rate-<?php echo esc_attr( (string) $n ); ?>" value="<?php echo esc_attr( (string) $n ); ?>" required />
						<label for="vc-rate-<?php echo esc_attr( (string) $n ); ?>" title="<?php echo esc_attr( sprintf( /* translators: %d: number of stars. */ _n( '%d star', '%d stars', $n, 'vulocart' ), $n ) ); ?>"><span class="screen-reader-text"><?php echo esc_html( sprintf( /* translators: %d: number of stars. */ _n( '%d star', '%d stars', $n, 'vulocart' ), $n ) ); ?></span></label>
					<?php endfor; ?>
				</fieldset>
				<p class="vulocart-muted">
					<?php
					/* translators: %s: the shopper's name. */
					echo esc_html( sprintf( __( 'Reviewing as %s', 'vulocart' ), $reviewer ) );
					?>
				</p>
				<p><label><?php esc_html_e( 'Headline', 'vulocart' ); ?><input type="text" name="title" maxlength="160" /></label></p>
				<p><label><?php esc_html_e( 'Your review', 'vulocart' ); ?><textarea name="content" rows="5" maxlength="3000"></textarea></label></p>
				<p>
					<label><?php esc_html_e( 'Photos or videos (optional)', 'vulocart' ); ?><input type="file" name="media[]" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/quicktime" multiple data-max-files="<?php echo esc_attr( (string) \VuloCart\Catalog\ReviewMedia::MAX_FILES ); ?>" data-max-bytes="<?php echo esc_attr( (string) \VuloCart\Catalog\ReviewMedia::MAX_BYTES ); ?>" /></label>
					<span class="vulocart-muted">
						<?php
						/* translators: 1: most files, 2: largest file size, e.g. 10 MB. */
						echo esc_html( sprintf( __( 'Up to %1$d photos or videos, %2$s each.', 'vulocart' ), \VuloCart\Catalog\ReviewMedia::MAX_FILES, size_format( \VuloCart\Catalog\ReviewMedia::MAX_BYTES ) ) );
						?>
					</span>
				</p>
				<ul class="vulocart-review-form__previews" hidden></ul>
				<p class="vulocart-review-form__trap" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off" /></label></p>
				<button type="submit" class="wp-element-button"><?php esc_html_e( 'Submit review', 'vulocart' ); ?></button>
				<p class="vulocart-review-form__status" role="status" data-sent="<?php esc_attr_e( 'Thank you! Your review will appear once it has been approved.', 'vulocart' ); ?>" data-error="<?php esc_attr_e( 'Your review could not be sent. Please try again.', 'vulocart' ); ?>" data-too-many="<?php echo esc_attr( sprintf( /* translators: %d: most files allowed. */ __( 'Add at most %d photos or videos.', 'vulocart' ), \VuloCart\Catalog\ReviewMedia::MAX_FILES ) ); ?>" data-too-big="<?php echo esc_attr( sprintf( /* translators: %s: largest file size, e.g. 10 MB. */ __( 'Each file can be at most %s.', 'vulocart' ), size_format( \VuloCart\Catalog\ReviewMedia::MAX_BYTES ) ) ); ?>"></p>
			</form>
		</details>
	<?php endif; ?>
</section>
