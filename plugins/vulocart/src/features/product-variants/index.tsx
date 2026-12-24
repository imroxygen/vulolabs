import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { ProductVariantsEditor, pricedCheck, type EditorContext } from './ProductVariantsEditor';
import { PreviewBadge, PreviewBody, PreviewMedia } from './VariantPreview';

const isVariable = ( context: { type: string; subtype: string } ) => 'physical' === context.type && 'variable' === context.subtype;

/**
 * The product editor's slots for a Variable product (the Product Variants module). Called by src/features/index.tsx
 * only while the module is on; with it off, ProductEdit shows its "turn the module on" notice in the Variants card.
 */
export function registerProductVariants() {
	/** The Variants card body (the single-winner `vulocart_product_variants_section`). */
	addFilter( 'vulocart_product_variants_section', 'vulocart/product-variants-editor', ( _previous: ReactNode, context: EditorContext ) => <ProductVariantsEditor context={ context } /> );

	/** The live preview of a Variable product: its image, sale badge and variant picker. */
	addFilter( 'vulocart_product_preview', 'vulocart/product-variants-preview', ( previous: unknown, context: { type: string; subtype: string; images: EditorContext[ 'images' ]; currency: string } ) => {
		if ( ! isVariable( context ) ) {
			return previous;
		}

		const props = { images: context.images, currency: context.currency || 'USD' };

		return { media: <PreviewMedia { ...props } />, badge: <PreviewBadge { ...props } />, body: <PreviewBody { ...props } /> };
	} );

	/** Setup progress: a Variable product is priced when every variant that is on has a price. */
	addFilter( 'vulocart_product_checklist', 'vulocart/product-variants-checklist', ( items: Array< { key: string; label: string; desc: string; done: boolean } >, context: { type: string; subtype: string } ) =>
		isVariable( context )
			? items.map( ( item ) =>
					'price' === item.key
						? { ...item, label: __( 'Price every active variant', 'vulocart' ), desc: __( 'Every variant that is on needs a price.', 'vulocart' ), done: pricedCheck() }
						: item
			  )
			: items
	);
}
