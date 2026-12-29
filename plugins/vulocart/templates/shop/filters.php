<?php
/**
 * Shop filters: result count, search, category and sort - a plain GET form, enhanced by view.js.
 *
 * Override by copying this file to `{theme}/vulocart/shop/filters.php`.
 *
 * @package VuloCart
 *
 * @var string               $wrapper     Block wrapper attributes, already escaped by core.
 * @var array<string, mixed> $query       The shop query: `base`, `search`, `category`, `sort`, …
 * @var bool                 $show_search Whether to render the search box.
 * @var bool                 $show_sort   Whether to render the sort control.
 * @var array<string, string> $categories Category slug => name; empty to render no category control.
 * @var array<string, string> $sorts      Sort key => label.
 * @var string               $summary     The "Showing 1–12 of 40 products" line.
 * @var bool                 $active      Whether a search or category filter is applied.
 */

defined( 'ABSPATH' ) || exit;
?>
<form <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by core. ?> method="get" action="<?php echo esc_url( $query['base'] ); ?>" role="search" aria-label="<?php esc_attr_e( 'Filter products', 'vulocart' ); ?>">
	<?php if ( $show_search ) : ?>
		<label class="vulocart-filters__search">
			<span class="screen-reader-text"><?php esc_html_e( 'Search products', 'vulocart' ); ?></span>
			<svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
			<input type="search" name="vc_q" value="<?php echo esc_attr( $query['search'] ); ?>" placeholder="<?php esc_attr_e( 'Search products…', 'vulocart' ); ?>" />
		</label>
	<?php endif; ?>

	<?php if ( $categories ) : ?>
		<label class="vulocart-filters__field">
			<span class="screen-reader-text"><?php esc_html_e( 'Category', 'vulocart' ); ?></span>
			<select name="vc_cat" data-vulocart-autosubmit>
				<option value=""><?php esc_html_e( 'All categories', 'vulocart' ); ?></option>
				<?php foreach ( $categories as $slug => $name ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $query['category'], $slug ); ?>><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
	<?php endif; ?>

	<?php if ( $show_sort ) : ?>
		<label class="vulocart-filters__field">
			<span class="screen-reader-text"><?php esc_html_e( 'Sort by', 'vulocart' ); ?></span>
			<select name="vc_sort" data-vulocart-autosubmit>
				<?php foreach ( $sorts as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $query['sort'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
	<?php endif; ?>

	<button type="submit" class="vulocart-filters__submit wp-element-button"><?php esc_html_e( 'Apply', 'vulocart' ); ?></button>

	<p class="vulocart-filters__count" role="status">
		<?php echo esc_html( $summary ); ?>
		<?php if ( $active ) : ?>
			<a href="<?php echo esc_url( $query['base'] ); ?>"><?php esc_html_e( 'Clear filters', 'vulocart' ); ?></a>
		<?php endif; ?>
	</p>
</form>
