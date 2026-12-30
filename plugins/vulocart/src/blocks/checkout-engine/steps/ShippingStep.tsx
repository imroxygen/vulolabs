import { __ } from '@wordpress/i18n';
import { registerCheckoutStep } from '../registry';
import { formatMoney } from '../../shared/money';
import { ContinueButton, StepActions } from './StepActions';

interface ShippingMethod {
	id: string;
	label: string;
	cost: number;
	/** Local pickup: where and when to collect. */
	details?: string;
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
	summarize( { data, cart } ) {
		const method = ( ( data.shippingMethods as ShippingMethod[] | undefined ) || [] ).find( ( candidate ) => candidate.id === data.selectedShippingMethod );

		if ( ! method ) {
			return [];
		}

		const cost = Number( method.cost ) > 0 ? formatMoney( Number( method.cost ), cart?.totals.currency ?? null ) : __( 'Free', 'vulocart' );

		return [ { label: __( 'Shipping', 'vulocart' ), value: `${ method.label } · ${ cost }` } ];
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

			{ methods.find( ( method ) => method.id === selected )?.details && (
				<p className="vulocart-checkout-pickup-details">{ methods.find( ( method ) => method.id === selected )?.details }</p>
			) }

			{ 'multi_step' === mode && (
				<StepActions mode={ mode } isFirstStep={ isFirstStep } goBack={ goBack }>
					<ContinueButton disabled={ isLoading || ! selected } onClick={ goNext } />
				</StepActions>
			) }
		</div>
	);
}
