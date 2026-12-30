import { onReady } from '../../services/onReady';
import { render } from '../../services/render';
import { Account } from './Account';

onReady( () => {
	document.querySelectorAll( '.vulocart-account-block' ).forEach( ( placeholder ) => {
		const container = document.createElement( 'div' );
		placeholder.appendChild( container );

		render( <Account />, container );
	} );
} );
