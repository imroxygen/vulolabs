/* global vulocartFrontendData */
import { shopperClient } from './shopperClient';

/**
 * Shared across every public storefront block (`src/blocks/checkout/`) - so every block uses the
 * exact same client-held cart identity, not two independently-generated
 * tokens that would each see an empty cart. Not under `src/blocks/{name}/`
 * itself, so `tools/webpack/create-config.js`'s block-entry scanner
 * (which only looks for `index.js`/`view.js`) skips this folder - it's a
 * plain shared module, not a block.
 */
export { CART_TOKEN_STORAGE_KEY, getOrCreateCartToken } from './cartToken';

export const client = shopperClient( `${ vulocartFrontendData.apiUrl }/${ vulocartFrontendData.restUrl }`, vulocartFrontendData.restNonce );

export interface CartItem {
	id: number;
	product_id: number;
	title: string;
	type: string;
	/** Small product photo, null when it has none. */
	image?: string | null;
	quantity: number;
	unit_price: number;
	currency: string | null;
	subtotal: number;
	/** The unit price and line amount as the cart shows them: with or without tax (Settings → Tax → Display). */
	shown_unit_price?: number;
	shown_subtotal?: number;
	/** Which price the line was bought at (null for a line from before products had several prices). */
	price?: {
		id: string;
		label: string;
		type: string;
		interval: string;
		interval_count: number;
		payments: number | null;
		trial_days: number;
	} | null;
	/** Shopper-facing facts a module added to the line (a booking's date and time, a plan's renewal terms). */
	details?: Array< { label: string; value: string } >;
	/** Whether this line is shipped to the buyer. */
	needs_shipping?: boolean;
}

export interface CartResponse {
	token: string;
	currency: string | null;
	item_count: number;
	items: CartItem[];
	totals: {
		currency: string | null;
		item_count: number;
		subtotal: number;
		total: number;
		/** As the cart shows them: with or without tax (Settings → Tax → Display). */
		shown_subtotal?: number;
		shown_total?: number;
		/** `incl` or `excl` when the cart shows prices other than entered, '' otherwise. */
		tax_display?: '' | 'incl' | 'excl';
	};
	/** False when nothing in the cart is shipped (downloads, donations, e-gift cards): no shipping address or method. */
	needs_shipping?: boolean;
}

/** Whether a cart has anything to ship. A cart from an older server without the flag is treated as shippable. */
export const cartNeedsShipping = ( cart: CartResponse | null | undefined ): boolean => false !== cart?.needs_shipping;
