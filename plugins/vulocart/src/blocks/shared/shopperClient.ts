import axios, { type AxiosInstance } from 'axios';

/**
 * A REST client that acts as the signed-in shopper. VuloCart Pro uses it too.
 *
 * @param baseURL Address of VuloCart's routes.
 * @param nonce   Without it WordPress treats a signed-in shopper as a guest: no member prices, no wallet, and no order
 *                when guest checkout is off.
 */
export function shopperClient( baseURL: string, nonce?: string ): AxiosInstance {
	const client = axios.create( { baseURL, headers: nonce ? { 'X-WP-Nonce': nonce } : {} } );

	// A nonce expires while a page stays open (or sits in a cache). WordPress then refuses the whole request, so go on as a
	// guest rather than losing the cart or the checkout.
	client.interceptors.response.use( undefined, ( failure ) => {
		const { config, response } = failure;

		if ( 'rest_cookie_invalid_nonce' !== response?.data?.code || ! config?.headers?.[ 'X-WP-Nonce' ] ) {
			return Promise.reject( failure );
		}

		delete client.defaults.headers[ 'X-WP-Nonce' ];
		delete config.headers[ 'X-WP-Nonce' ];

		return client.request( config );
	} );

	return client;
}
