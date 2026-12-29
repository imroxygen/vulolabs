<?php
/**
 * The product's questions and answers, as disclosure widgets.
 *
 * Override by copying this file to `{theme}/vulocart/product/faqs.php`.
 *
 * @package VuloCart
 *
 * @var array<int, array{q: string, a: string}> $faqs Questions and answers, plain text.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="vulocart-faqs">
	<?php foreach ( $faqs as $faq ) : ?>
		<details><summary><?php echo esc_html( $faq['q'] ); ?></summary><p><?php echo esc_html( $faq['a'] ); ?></p></details>
	<?php endforeach; ?>
</div>
