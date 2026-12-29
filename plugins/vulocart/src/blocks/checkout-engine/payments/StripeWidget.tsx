import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { client } from '../../shared/cart';
import { formatMoney } from '../../shared/money';
import type { CheckoutStepContext } from '../registry';
import { acceptedIntentId, failureMessage, intentBody } from './intent';
import type { IntentResponse } from './intent';

interface StripeCardElement {
	mount: ( element: HTMLElement ) => void;
	unmount: () => void;
}

interface StripeInstance {
	elements: () => { create: ( type: 'card' ) => StripeCardElement };
	createPaymentMethod: ( args: { type: 'card'; card: StripeCardElement; billing_details?: Record< string, unknown > } ) => Promise< { paymentMethod?: { id: string }; error?: { message: string } } >;
	confirmCardPayment: ( clientSecret: string ) => Promise< { paymentIntent?: { id: string; status: string }; error?: { message: string } } >;
}

declare global {
	interface Window {
		Stripe?: ( publishableKey: string ) => StripeInstance;
	}
}

let stripeJs: Promise< void > | null = null;

/** The buyer's name, email and billing address as Stripe keeps them on the card, leaving out what was not given. */
function billingDetails( { data }: CheckoutStepContext ): Record< string, unknown > {
	const billing = ( data.billingAddress as Record< string, string | undefined > ) || {};
	const filled = ( fields: Record< string, unknown > ) => Object.fromEntries( Object.entries( fields ).filter( ( [ , value ] ) => value ) );
	const address = filled( {
		line1: billing.address_1,
		line2: billing.address_2,
		city: billing.city,
		state: billing.state,
		postal_code: billing.postcode,
		country: billing.country,
	} );

	return filled( {
		name: ( data.customerName as string ) || billing.full_name,
		email: data.customerEmail,
		phone: ( data.customerPhone as string ) || billing.phone,
		address: Object.keys( address ).length ? address : undefined,
	} );
}

/**
 * Loads Stripe.js once per page. Stripe requires it to be loaded from js.stripe.com (it is what keeps card details
 * off this site), so it is not bundled; it is only fetched when a shopper picks card payment.
 */
function loadStripeJs(): Promise< void > {
	if ( window.Stripe ) {
		return Promise.resolve();
	}

	if ( ! stripeJs ) {
		stripeJs = new Promise( ( resolve, reject ) => {
			const script = document.createElement( 'script' );
			script.src = 'https://js.stripe.com/v3/';
			script.async = true;
			script.onload = () => resolve();
			script.onerror = () => {
				stripeJs = null;
				reject( new Error( __( 'The card form could not be loaded. Check your connection and try again.', 'vulocart' ) ) );
			};
			document.head.appendChild( script );
		} );
	}

	return stripeJs;
}

/**
 * The `stripe` payment method's form: a Stripe Elements card field. The card is turned into a PaymentMethod in the
 * browser, then `POST /payment/intent` creates and confirms the payment (StripeGateway::authorize()). A 3-D Secure
 * challenge is finished with `confirmCardPayment()` and read back with a second call. Once confirmed,
 * `paymentIntentId` is set and the checkout places the order.
 */
export function StripeWidget( context: CheckoutStepContext ) {
	const { data, update, cartToken, summary, isLastStep } = context;
	const [ isReady, setIsReady ] = useState( false );
	const [ isSubmitting, setIsSubmitting ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const container = useRef< HTMLDivElement >( null );
	const stripe = useRef< StripeInstance | null >( null );
	const card = useRef< StripeCardElement | null >( null );

	useEffect( () => {
		let cancelled = false;

		Promise.all( [ loadStripeJs(), client.get< { publishable_key: string } >( '/payments/stripe/config' ) ] )
			.then( ( [ , config ] ) => {
				if ( cancelled || ! window.Stripe || ! container.current ) {
					return;
				}

				if ( ! config.data.publishable_key ) {
					setError( __( 'Card payments are not set up yet.', 'vulocart' ) );
					return;
				}

				stripe.current = window.Stripe( config.data.publishable_key );
				card.current = stripe.current.elements().create( 'card' );
				card.current.mount( container.current );
				setIsReady( true );
			} )
			.catch( ( failure ) => ! cancelled && setError( failureMessage( failure ) ) );

		return () => {
			cancelled = true;
			card.current?.unmount();
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- mounts the card field once.
	}, [] );

	const headers = { headers: { 'X-Cart-Token': cartToken } };

	const pay = () => {
		if ( ! stripe.current || ! card.current ) {
			return;
		}

		setIsSubmitting( true );
		setError( null );

		stripe.current
			.createPaymentMethod( { type: 'card', card: card.current, billing_details: billingDetails( context ) } )
			.then( ( { paymentMethod, error: cardError } ) => {
				if ( cardError || ! paymentMethod ) {
					throw new Error( cardError?.message || __( 'Check the card details and try again.', 'vulocart' ) );
				}

				return client.post< IntentResponse >( '/payment/intent', intentBody( 'stripe', context, { payment_data: { payment_method_id: paymentMethod.id } } ), headers );
			} )
			.then( ( response ) => {
				const { status, client_secret: clientSecret } = response.data;
				const intentId = acceptedIntentId( response.data );

				if ( 'requires_action' !== status || ! clientSecret || ! stripe.current ) {
					return intentId;
				}

				// 3-D Secure: the bank asks the shopper to confirm, then the server reads the intent back.
				return stripe.current.confirmCardPayment( clientSecret ).then( ( result ) => {
					if ( result.error ) {
						throw new Error( result.error.message );
					}

					return client
						.post< IntentResponse >( '/payment/intent', { gateway: 'stripe', payment_data: { payment_intent_id: intentId } }, headers )
						.then( ( final ) => acceptedIntentId( final.data ) );
				} );
			} )
			.then( ( intentId ) => update( { paymentIntentId: intentId } ) )
			.catch( ( failure ) => setError( failureMessage( failure ) ) )
			.finally( () => setIsSubmitting( false ) );
	};

	const confirmed = Boolean( data.paymentIntentId );

	return (
		<div className="vulocart-stripe-widget">
			{ ! isReady && ! error && <p className="vulocart-payment-widget-note">{ __( 'Loading the card form…', 'vulocart' ) }</p> }

			<div ref={ container } className="vulocart-stripe-card" hidden={ confirmed } />

			{ error && (
				<p className="vulocart-payment-widget-error" role="alert">
					{ error }
				</p>
			) }

			{ confirmed ? (
				<p className="vulocart-payment-widget-confirmed">{ __( 'Card payment received.', 'vulocart' ) }</p>
			) : (
				<button type="button" className="is-primary wp-element-button" disabled={ ! isReady || isSubmitting || ( isLastStep && ! summary ) } onClick={ pay }>
					{ isSubmitting && __( 'Paying…', 'vulocart' ) }
					{ ! isSubmitting && ( summary ? `${ __( 'Pay', 'vulocart' ) } ${ formatMoney( summary.total, summary.currency ) }` : __( 'Pay', 'vulocart' ) ) }
				</button>
			) }
		</div>
	);
}
