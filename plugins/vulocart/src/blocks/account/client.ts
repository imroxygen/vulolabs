/* global vulocartFrontendData */
import axios from 'axios';

/** Requests of the signed-in customer. The nonce is what lets WordPress see who is asking. */
export const client = axios.create( {
	baseURL: `${ vulocartFrontendData.apiUrl }/${ vulocartFrontendData.restUrl }`,
	headers: vulocartFrontendData.restNonce ? { 'X-WP-Nonce': vulocartFrontendData.restNonce } : {},
} );

/** What the server said was wrong, else our own words. */
export const errorMessage = ( error: unknown, fallback: string ) =>
	( axios.isAxiosError( error ) && ( error.response?.data as { message?: string } | undefined )?.message ) || fallback;
