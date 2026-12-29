import { onReady } from '../../services/onReady';
import { render } from '../../services/render';
import { OrderTracking } from './OrderTracking';

onReady( () => {
	document.querySelectorAll( '.vulocart-order-tracking-block' ).forEach( ( placeholder ) => {
		const container = document.createElement( 'div' );
		placeholder.appendChild( container );

		render( <OrderTracking />, container );
	} );
} );
