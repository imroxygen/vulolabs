import { __ } from '@wordpress/i18n';
import { registerCheckoutStep } from '../registry';
import { formatMoney } from '../../shared/money';

interface ShippingMethod {
	id: string;
	label: string;
	cost: number;
}

registerCheckoutStep( {
	id: 'shipping',
	render( { data, update, cart, mode, goNext, goBack, isFirstStep } ) {
		return (
			<ShippingStepView
				data={ data }
				update={ update }
				currency={ cart?.totals.currency ?? null }
				mode={ mode }
				goNext={ goNext }
				goBack={ goBack }
				isFirstStep={ isFirstStep }
			/>
		);
	},
} );

interface Props {
	data: Record< string, unknown >;
	update: ( patch: Record< string, unknown > ) => void;
	currency: string | null;
	mode: 'single_page' | 'multi_step';
	goNext: () => void;
	goBack: () => void;
	isFirstStep: boolean;
}

/** Shipping step: lists the available shipping methods for the cart and records the shopper's choice. */
function ShippingStepView( { data, update, currency, mode, goNext, goBack, isFirstStep }: Props ) {
	// CheckoutEngine fetches these for the address and keeps the selection valid; undefined while it does.
	const isLoading = undefined === data.shippingMethods;
	const methods = ( data.shippingMethods as ShippingMethod[] | undefined ) || [];
	const selected = ( data.selectedShippingMethod as string ) || '';

	return (
		<div className="vulocart-checkout-step vulocart-checkout-step-shipping">
			{ isLoading && <p>{ __( 'Loading shipping methods…', 'vulocart' ) }</p> }

			{ ! isLoading && 0 === methods.length && <p>{ __( 'No shipping methods are currently available.', 'vulocart' ) }</p> }

			{ methods.map( ( method ) => (
				<label key={ method.id } className="vulocart-checkout-option-row">
					<span>
						<input
							type="radio"
							name="shipping_method"
							checked={ selected === method.id }
							onChange={ () => update( { selectedShippingMethod: method.id } ) }
						/>
						{ method.label }
					</span>
					<span>
						{ 0 === Number( method.cost ) ? __( 'Free', 'vulocart' ) : formatMoney( method.cost, currency ) }
					</span>
				</label>
			) ) }

			{ 'multi_step' === mode && (
				<div className="vulocart-checkout-step-actions">
					{ ! isFirstStep && (
						<button type="button" className="is-secondary" onClick={ goBack }>
							{ __( 'Back', 'vulocart' ) }
						</button>
					) }
					<button type="button" className="is-primary wp-element-button" disabled={ isLoading || ! selected } onClick={ goNext }>
						{ __( 'Continue', 'vulocart' ) }
					</button>
				</div>
			) }
		</div>
	);
}
