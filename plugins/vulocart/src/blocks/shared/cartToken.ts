/** Where the browser keeps the shopper's cart token. */
export const CART_TOKEN_STORAGE_KEY = 'vulocart_cart_token';

/**
 * The shopper's cart token, created and kept on first use. It identifies the guest cart on the server. VuloCart Pro
 * uses this file too, so every storefront script means the same cart.
 */
export function getOrCreateCartToken(): string {
	const existing = window.localStorage.getItem( CART_TOKEN_STORAGE_KEY );

	if ( existing ) {
		return existing;
	}

	const token =
		typeof window.crypto?.randomUUID === 'function'
			? window.crypto.randomUUID()
			: `vulocart-${ Date.now() }-${ Math.random().toString( 16 ).slice( 2 ) }`;

	window.localStorage.setItem( CART_TOKEN_STORAGE_KEY, token );

	return token;
}
