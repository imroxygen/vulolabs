/* global vulocartLocalizer */
import axios from 'axios';

/** REST client for the shipping zone and rate admin routes (`Shipping\ZonesRest`). */
export const client = axios.create( {
	baseURL: `${ vulocartLocalizer.apiUrl }/${ vulocartLocalizer.restUrl }`,
	headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
} );
