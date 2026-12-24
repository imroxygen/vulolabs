import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { client } from '../../shared/cart';
import { registerCheckoutStep, getPaymentMethodRenderer, getCheckoutStepExtensions, isPaymentMethodReady } from '../registry';
import { formatMoney } from '../../shared/money';
import type { CheckoutStepContext } from '../registry';

interface PaymentMethod {
	id: string;
	label: string;
	supports_recurring: boolean;
}

registerCheckoutStep( {
	id: 'payment',
	render( context ) {
		return <PaymentStepView { ...context } />;
	},
} );

type Props = CheckoutStepContext;

/**
 * Payment step: lists the enabled payment methods and, for online gateways, renders the gateway's own payment widget.
 */
function PaymentStepView( props: Props ) {
	const { cartToken, data, update, mode, goNext, goBack, isFirstStep, isLastStep, summary, onPlaceOrder, isPlacingOrder } = props;
	const [ methods, setMethods ] = useState< PaymentMethod[] >( [] );
	const [ isLoading, setIsLoading ] = useState( true );

	const selected = ( data.selectedPaymentMethod as string ) || '';

	useEffect( () => {
		client
			.get< PaymentMethod[] >( '/payment/methods', { headers: { 'X-Cart-Token': cartToken } } )
			.then( ( response ) => {
				setMethods( response.data );

				if ( response.data.length > 0 && ! selected ) {
					update( { selectedPaymentMethod: response.data[ 0 ].id } );
				}
			} )
			.finally( () => setIsLoading( false ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- runs once on mount only.
	}, [] );

	// A gateway with its own storefront widget (vulocart-pro's Stripe/
	// PayPal/Razorpay) registers a renderer keyed by its method id - once
	// picked, that widget takes over confirming payment, in place of this
	// step's own generic "Continue" button. Switching away from that
	// method clears any half-confirmed intent from a previous selection.
	// Nothing to pay (a 100% coupon): no payment method is asked for and the order is placed as paid.
	const isFree = !! summary && Number( summary.total ) <= 0;
	const selectedRenderer = selected && ! isFree ? getPaymentMethodRenderer( selected ) : undefined;
	const ready = selected ? isPaymentMethodReady( selected, data ) : false;

	const onSelect = ( methodId: string ) => {
		if ( methodId !== selected ) {
			update( { selectedPaymentMethod: methodId, paymentIntentId: undefined } );
		}
	};

	return (
		<div className="vulocart-checkout-step vulocart-checkout-step-payment">
			{ isFree && <p>{ __( 'There is nothing to pay for this order.', 'vulocart' ) }</p> }

			{ ! isFree && isLoading && <p>{ __( 'Loading payment methods…', 'vulocart' ) }</p> }

			{ ! isFree && ! isLoading && 0 === methods.length && <p>{ __( 'No payment methods are currently available.', 'vulocart' ) }</p> }

			{ ! isFree && methods.map( ( method ) => (
				<label key={ method.id } className="vulocart-checkout-option-row vulocart-checkout-option-row-block">
					<input
						type="radio"
						name="payment_method"
						checked={ selected === method.id }
						onChange={ () => onSelect( method.id ) }
					/>
					{ method.label }
				</label>
			) ) }

			{ /* Payment is the last step, where the order is placed. The extras of the 'review' step extension point (order
			     notes, coupon and gift card from vulocart-pro) are shown here, above the online
			     payment form: paying there also places the order. */ }
			{ isLastStep &&
				getCheckoutStepExtensions( 'review' ).map( ( extension, index ) => (
					<div key={ index } className="vulocart-checkout-step-extension">
						{ extension( props ) }
					</div>
				) ) }

			{ selectedRenderer && (
				<div className="vulocart-checkout-payment-widget">
					{ selectedRenderer( props ) }
				</div>
			) }

			{ ( 'multi_step' === mode || isLastStep ) && (
				<div className="vulocart-checkout-step-actions">
					{ 'multi_step' === mode && ! isFirstStep && (
						<button type="button" className="is-secondary" onClick={ goBack }>
							{ __( 'Back', 'vulocart' ) }
						</button>
					) }
					{ ( ! selectedRenderer || ready ) && (
						<button
							type="button"
							className="is-primary wp-element-button"
							disabled={ isLastStep ? isPlacingOrder || ! summary || ( ! isFree && ! selected ) : ! isFree && methods.length > 0 && ! selected }
							onClick={ isLastStep ? onPlaceOrder : goNext }
						>
							{ isLastStep
								? summary
									? `${ __( 'Place order', 'vulocart' ) } · ${ formatMoney( summary.total, summary.currency ) }`
									: __( 'Place order', 'vulocart' )
								: __( 'Continue', 'vulocart' ) }
						</button>
					) }
				</div>
			) }
		</div>
	);
}
