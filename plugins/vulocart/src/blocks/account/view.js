import { render } from '../../lib/render';
import { Account } from './Account';

window.addEventListener( 'DOMContentLoaded', () => {
	document.querySelectorAll( '.vulocart-account-block' ).forEach( ( placeholder ) => {
		const container = document.createElement( 'div' );
		placeholder.appendChild( container );

		render( <Account />, container );
	} );
} );
