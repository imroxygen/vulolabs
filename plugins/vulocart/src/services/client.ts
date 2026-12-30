/* global vulocartLocalizer */
import axios from 'axios';

/** The REST client of the admin screens: VuloCart's own routes, as the signed-in user. */
export const client = axios.create( {
	baseURL: `${ vulocartLocalizer.apiUrl }/${ vulocartLocalizer.restUrl }`,
	headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
} );
