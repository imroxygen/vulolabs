import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { client } from '../../shared/cart';
import type { CheckoutStepContext } from '../registry';
import { acceptedIntentId, failureMessage, intentBody } from './intent';
import type { IntentResponse } from './intent';

interface PaypalButtons {
	render: ( element: HTMLElement ) => Promise< void >;
}

declare global {
	interface Window {
		paypal?: { Buttons: ( config: Record< string, unknown > ) => PaypalButtons };
	}
}

interface PaypalConfig {
	client_id: string;
	currency: string;
	intent: 'capture' | 'authorize';
	/** Only when the buyer's account may be kept for later payments (VuloCart Pro). */
	user_id_token?: string;
}

const sdkLoads = new Map< string, Promise< void > >();

/**
 * Loads PayPal's button script once per configuration. PayPal requires it to be loaded from paypal.com, with the
 * client id, the currency and the intent in its URL; an order in another currency or intent is refused, so all three
 * come from the store's settings (GET /payments/paypal/config).
 */
function loadPaypalSdk( config: PaypalConfig ): Promise< void > {
	const src = `https://www.paypal.com/sdk/js?client-id=${ encodeURIComponent( config.client_id ) }&currency=${ encodeURIComponent( config.currency ) }&intent=${ config.intent }&components=buttons`;
	const cached = sdkLoads.get( src );

	if ( cached ) {
		return cached;
	}

	const load = new Promise< void >( ( resolve, reject ) => {
		const script = document.createElement( 'script' );
		script.src = src;
		script.async = true;

		if ( config.user_id_token ) {
			script.setAttribute( 'data-user-id-token', config.user_id_token );
		}

		script.onload = () => resolve();
		script.onerror = () => {
			sdkLoads.delete( src );
			reject( new Error( __( 'PayPal could not be loaded. Check your connection and try again.', 'vulocart' ) ) );
		};
		document.head.appendChild( script );
	} );

	sdkLoads.set( src, load );

	return load;
}

/**
 * The `paypal` payment method's form: PayPal's own button, which runs the approval in PayPal's window.
 * `createOrder` is the first `POST /payment/intent` (PaypalGateway::authorize() creates the PayPal order);
 * `onApprove` is the second, with `payment_data.order_id`, which captures or authorizes it. Then `paymentIntentId` is
 * set and the checkout places the order.
 */
export function PaypalWidget( context: CheckoutStepContext ) {
	const { data, update, cartToken } = context;
	const container = useRef< HTMLDivElement >( null );
	const rendered = useRef( false );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ error, setError ] = useState< string | null >( null );

	// The button keeps the first render's callbacks, so it reads the latest checkout data through a ref.
	const latest = useRef( context );
	latest.current = context;

	useEffect( () => {
		let cancelled = false;
		const headers = { headers: { 'X-Cart-Token': cartToken } };

		client
			.get< PaypalConfig >( '/payments/paypal/config' )
			.then( ( response ) => {
				if ( ! response.data.client_id ) {
					throw new Error( __( 'PayPal is not set up yet.', 'vulocart' ) );
				}

				// PayPal refuses an order in another currency than its script was loaded for.
				const { cart, summary } = latest.current;

				return loadPaypalSdk( { ...response.data, currency: summary?.currency || cart?.currency || response.data.currency } );
			} )
			.then( () => {
				if ( cancelled ) {
					return;
				}

				// PayPal's button shows its own spinner, and its render() promise can stay pending after it is drawn.
				setIsLoading( false );

				if ( rendered.current || ! window.paypal || ! container.current ) {
					return;
				}

				rendered.current = true;

				return window.paypal
					.Buttons( {
						createOrder: () =>
							client
								.post< IntentResponse >( '/payment/intent', intentBody( 'paypal', latest.current ), headers )
								.then( ( response ) => acceptedIntentId( response.data ) )
								.catch( ( failure ) => {
									setError( failureMessage( failure ) );
									throw failure;
								} ),
						onApprove: ( approval: { orderID: string } ) =>
							client
								.post< IntentResponse >( '/payment/intent', { gateway: 'paypal', payment_data: { order_id: approval.orderID } }, headers )
								.then( ( response ) => {
									const paymentIntentId = acceptedIntentId( response.data );
									setError( null );
									update( { paymentIntentId } );
								} )
								.catch( ( failure ) => setError( failureMessage( failure ) ) ),
						onCancel: () => setError( __( 'The PayPal payment was cancelled. You can try again.', 'vulocart' ) ),
						onError: () => setError( __( 'The PayPal payment could not be completed.', 'vulocart' ) ),
					} )
					.render( container.current );
			} )
			.catch( ( failure ) => ! cancelled && setError( failureMessage( failure ) ) );

		return () => {
			cancelled = true;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- renders PayPal's button once.
	}, [] );

	const confirmed = Boolean( data.paymentIntentId );

	return (
		<div className="vulocart-paypal-widget">
			{ isLoading && ! error && <p className="vulocart-payment-widget-note">{ __( 'Loading PayPal…', 'vulocart' ) }</p> }

			{ error && (
				<p className="vulocart-payment-widget-error" role="alert">
					{ error }
				</p>
			) }

			{ confirmed && <p className="vulocart-payment-widget-confirmed">{ __( 'PayPal payment approved.', 'vulocart' ) }</p> }

			{ /* Hidden, not removed: PayPal draws its button once, and a returned payment has to be made again. */ }
			<div ref={ container } hidden={ confirmed } />
		</div>
	);
}
