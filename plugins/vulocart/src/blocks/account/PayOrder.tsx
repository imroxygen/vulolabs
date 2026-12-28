import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { client } from '../shared/cart';
import { formatMoney } from '../shared/money';
import type { CheckoutRunData, CheckoutStepContext } from '../checkout-engine/registry';
import { acceptedIntentId, failureMessage, type IntentResponse } from '../checkout-engine/payments/intent';

/** How an unpaid order can be paid: Payment\Application\OrderPayments::offer(). */
export interface OrderPayment {
	token: string;
	amount: number;
	currency: string | null;
	methods: { id: string; label: string }[];
	bank_transfer?: string;
	note?: string;
}

const noop = () => undefined;

/**
 * Pays an existing order with the checkout's own payment forms. Each form gets the order's pay token where the checkout
 * gives it a cart token, so `POST /payment/intent` pays the order and records it: once a form reports a payment there is
 * nothing left to do but show the order again.
 */
export function PayOrder( { payment, onPaid }: { payment: OrderPayment; onPaid: () => void } ) {
	const [ method, setMethod ] = useState( payment.methods[ 0 ]?.id ?? '' );
	const [ data, setData ] = useState< CheckoutRunData >( {} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const section = useRef< HTMLElement >( null );

	// Opened from the "Pay online" link in an email.
	useEffect( () => {
		if ( new URLSearchParams( window.location.search ).has( 'pay' ) ) {
			section.current?.scrollIntoView( { block: 'center' } );
		}
	}, [] );

	const update = ( patch: CheckoutRunData ) => {
		setData( ( current ) => ( { ...current, ...patch } ) );

		if ( patch.paymentIntentId ) {
			onPaid();
		}
	};

	// Read here, not when this file loads: Pro's gateways register theirs from a script of their own.
	const renderer = window.vulocartCheckoutEngine?.stores.paymentMethodRenderers.get( method );
	const context: CheckoutStepContext = {
		cartToken: payment.token,
		cart: null,
		data,
		summary: {
			currency: payment.currency,
			items: [],
			shipping_method: null,
			shipping_cost: 0,
			payment_method: method,
			subtotal: payment.amount,
			tax_amount: 0,
			total: payment.amount,
		},
		update,
		mode: 'single_page',
		goNext: noop,
		goBack: noop,
		onPlaceOrder: noop,
		isFirstStep: true,
		isLastStep: true,
	};

	// A method without a form of its own, such as store credit, is paid with one request.
	const pay = () => {
		setBusy( true );
		setError( null );
		client
			.post< IntentResponse >( '/payment/intent', { gateway: method }, { headers: { 'X-Cart-Token': payment.token } } )
			.then( ( response ) => update( { paymentIntentId: acceptedIntentId( response.data ) } ) )
			.catch( ( failure ) => setError( failureMessage( failure ) ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<section ref={ section } className="vulocart-account-pay">
			<header>
				<h3>{ __( 'Pay for this order', 'vulocart' ) }</h3>
				<strong>{ formatMoney( payment.amount, payment.currency ) }</strong>
			</header>
			{ payment.note && <p>{ payment.note }</p> }
			{ payment.methods.length > 1 && (
				<div className="vulocart-account-pay-methods" role="radiogroup" aria-label={ __( 'Payment method', 'vulocart' ) }>
					{ payment.methods.map( ( option ) => (
						<label key={ option.id } className={ option.id === method ? 'is-chosen' : undefined }>
							<input type="radio" name="vulocart_pay_method" checked={ option.id === method } onChange={ () => setMethod( option.id ) } />
							{ option.label }
						</label>
					) ) }
				</div>
			) }
			{ renderer && <div key={ method }>{ renderer( context ) }</div> }
			{ method && ! renderer && (
				<button type="button" className="vulocart-account-primary wp-element-button" disabled={ busy } onClick={ pay }>
					{ busy ? __( 'Paying…', 'vulocart' ) : `${ __( 'Pay', 'vulocart' ) } ${ formatMoney( payment.amount, payment.currency ) }` }
				</button>
			) }
			{ error && (
				<p className="vulocart-account-error" role="alert">
					{ error }
				</p>
			) }
			{ payment.bank_transfer && (
				<div className="vulocart-account-pay-bank">
					<strong>{ payment.methods.length ? __( 'Or pay by bank transfer', 'vulocart' ) : __( 'Pay by bank transfer', 'vulocart' ) }</strong>
					<p>{ payment.bank_transfer }</p>
				</div>
			) }
		</section>
	);
}
