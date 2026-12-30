<?php
/**
 * A two-column table of product facts: Details, Specifications and Shipping & returns.
 *
 * Override by copying this file to `{theme}/vulocart/product/spec-table.php`.
 *
 * @package VuloCart
 *
 * @var array<int, array{key: string, value: string}> $rows Rows, plain text.
 */

defined( 'ABSPATH' ) || exit;
?>
<table class="vulocart-spec-table">
	<tbody>
		<?php foreach ( $rows as $row ) : ?>
			<tr><th scope="row"><?php echo esc_html( $row['key'] ); ?></th><td><?php echo esc_html( $row['value'] ); ?></td></tr>
		<?php endforeach; ?>
	</tbody>
</table>
