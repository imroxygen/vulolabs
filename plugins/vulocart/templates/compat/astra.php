<?php
/**
 * Astra.
 *
 * Loaded only while Astra (or a child of it) is the active theme.
 *
 * @package VuloCart
 */

defined( 'ABSPATH' ) || exit;

/*
 * Product pages drop Astra's page title entirely: the product prints its own h1, and Astra would otherwise still print
 * an empty `.entry-title` heading around the title VuloCart blanks for classic themes.
 */
add_filter(
	'astra_the_title_enabled',
	static function ( $enabled ) {
		$storefront = isset( \VuloCart()->storefront ) ? \VuloCart()->storefront : null;

		return $storefront && $storefront->is_product_view() ? false : $enabled;
	}
);

/*
 * Astra's buttons are `button`, `.ast-button` and `.wp-block-button__link` - Customizer colours, radius and padding
 * included. Core's global styles give `.wp-element-button` its default dark button at a specificity that beats
 * Astra's `button` rule, so the storefront's buttons wear Astra's own class instead.
 */
add_filter(
	'render_block',
	static function ( $html, $block ) {
		if ( empty( $block['blockName'] ) || 0 !== strpos( $block['blockName'], 'vulocart/' ) || false === strpos( $html, 'wp-element-button' ) ) {
			return $html;
		}

		return (string) preg_replace_callback(
			'/\bclass="([^"]*)"/',
			static function ( $found ) {
				$classes = preg_split( '/\s+/', trim( $found[1] ) );
				$index   = array_search( 'wp-element-button', $classes, true );

				if ( false === $index ) {
					return $found[0];
				}

				$classes[ $index ] = 'ast-button';

				return 'class="' . implode( ' ', array_unique( $classes ) ) . '"';
			},
			$html
		);
	},
	10,
	2
);
