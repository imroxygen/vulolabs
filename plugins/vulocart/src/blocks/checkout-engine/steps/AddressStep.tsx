/* global vulocartFrontendData */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { registerCheckoutStep, getCheckoutStepExtensions } from '../registry';
import type { CheckoutStepContext } from '../registry';
import { getCountries, getStates, postcodeLabel, regionLabel, requiredAddressFields } from '../../shared/geo';
import { SelectField, TextField } from '../Field';
import { hasCheckoutField } from '../options';
import { cartNeedsShipping } from '../../shared/cart';

export interface AddressFields {
	full_name: string;
	phone: string;
	address_1: string;
	address_2: string;
	city: string;
	state: string;
	postcode: string;
	country: string;
}

export const EMPTY_ADDRESS: AddressFields = {
	full_name: '',
	phone: '',
	address_1: '',
	address_2: '',
	city: '',
	state: '',
	postcode: '',
	country: '',
};

// Nothing to ship (downloads, online access): only the country is needed, for tax (AddressService::BILLING_ONLY_REQUIRED_FIELDS).
const BILLING_ONLY_REQUIRED_FIELDS: ( keyof AddressFields )[] = [ 'country' ];

/** The country select both address layouts start with. */
function countryField( value: AddressFields, onChange: ( next: AddressFields ) => void ) {
	return (
		<SelectField
			label={ __( 'Country / region', 'vulocart' ) }
			autoComplete="country"
			value={ value.country }
			// Changing country invalidates the region, so clear it.
			onChange={ ( country ) => onChange( { ...value, country, state: '' } ) }
		>
			<option value="">{ __( 'Select a country…', 'vulocart' ) }</option>
			{ getCountries().map( ( country ) => (
				<option key={ country.value } value={ country.value }>
					{ country.label }
				</option>
			) ) }
		</SelectField>
	);
}

/**
 * Renders the shared address form fields (country, state, city, postal code and so on) for either the billing or the
 * shipping address. `billingOnly` (nothing in the cart is shipped) asks only for what tax needs: country, region and
 * postcode.
 */
export function renderAddressFields( value: AddressFields, onChange: ( next: AddressFields ) => void, billingOnly = false ) {
	const states = getStates( value.country );
	// Downloads and online access: only the country is required, so nothing is marked.
	const regionText = billingOnly ? __( 'State / region', 'vulocart' ) : regionLabel( value.country );
	const postcodeText = billingOnly ? __( 'Postcode', 'vulocart' ) : postcodeLabel( value.country );
	const regionField = states ? (
		<SelectField label={ regionText } autoComplete="address-level1" value={ value.state } onChange={ ( state ) => onChange( { ...value, state } ) }>
			<option value="" />
			{ states.map( ( state ) => (
				<option key={ state.value } value={ state.value }>
					{ state.label }
				</option>
			) ) }
		</SelectField>
	) : (
		<TextField label={ regionText } autoComplete="address-level1" value={ value.state } onChange={ ( state ) => onChange( { ...value, state } ) } />
	);
	const postcodeField = <TextField label={ postcodeText } autoComplete="postal-code" value={ value.postcode } onChange={ ( postcode ) => onChange( { ...value, postcode } ) } />;

	if ( billingOnly ) {
		return (
			<div className="vulocart-checkout-field-group">
				{ countryField( value, onChange ) }
				<div className="vulocart-checkout-field-row">
					{ regionField }
					{ postcodeField }
				</div>
			</div>
		);
	}

	return (
		<div className="vulocart-checkout-field-group">
			{ countryField( value, onChange ) }
			<TextField label={ __( 'Full name', 'vulocart' ) } autoComplete="name" value={ value.full_name } onChange={ ( full_name ) => onChange( { ...value, full_name } ) } />
			<TextField label={ __( 'Address', 'vulocart' ) } autoComplete="address-line1" value={ value.address_1 } onChange={ ( address_1 ) => onChange( { ...value, address_1 } ) } />
			{ hasCheckoutField( 'address_2' ) && <TextField label={ __( 'Apartment, suite, etc. (optional)', 'vulocart' ) } autoComplete="address-line2" value={ value.address_2 } onChange={ ( address_2 ) => onChange( { ...value, address_2 } ) } /> }
			<div className="vulocart-checkout-field-row is-thirds">
				<TextField label={ __( 'City', 'vulocart' ) } autoComplete="address-level2" value={ value.city } onChange={ ( city ) => onChange( { ...value, city } ) } />
				{ regionField }
				{ postcodeField }
			</div>
		</div>
	);
}

/**
 * The Address step - billing address, optional separate shipping address,
 * and terms acceptance (grouped here rather than a 7th registered step:
 * it's a single checkbox gating "may I proceed", not independently
 * pluggable content in its own right).
 */
registerCheckoutStep( {
	id: 'address',
	render( context ) {
		return <AddressStepView { ...context } />;
	},
} );

type Props = CheckoutStepContext;

/**
 * Address step: collects the billing address and, when needed, a separate shipping address, and validates them before
 * continuing.
 */
function AddressStepView( props: Props ) {
	const { data, update, mode, goNext, goBack, isFirstStep, cart } = props;
	// Nothing in the cart is shipped: only the billing address is asked for.
	const ships = cartNeedsShipping( cart );
	const [ error, setError ] = useState< string | null >( null );

	const billing = ( data.billingAddress as AddressFields ) || EMPTY_ADDRESS;
	const shippingSameAsBilling = ! ships || false !== data.shippingSameAsBilling;
	const shipping = ( data.shippingAddress as AddressFields ) || EMPTY_ADDRESS;
	const termsAccepted = Boolean( data.termsAccepted );

	const continueToNext = () => {
		for ( const field of ships ? requiredAddressFields( billing.country ) : BILLING_ONLY_REQUIRED_FIELDS ) {
			if ( ! billing[ field ] ) {
				setError( ships ? __( 'Please complete your billing address.', 'vulocart' ) : __( 'Please choose your country.', 'vulocart' ) );
				return;
			}
		}

		if ( ! shippingSameAsBilling ) {
			for ( const field of requiredAddressFields( shipping.country ) ) {
				if ( ! shipping[ field ] ) {
					setError( __( 'Please complete your shipping address.', 'vulocart' ) );
					return;
				}
			}
		}

		if ( vulocartFrontendData.requireTermsAcceptance && ! termsAccepted ) {
			setError( __( 'Please accept the terms & conditions.', 'vulocart' ) );
			return;
		}

		setError( null );
		goNext();
	};

	return (
		<div className="vulocart-checkout-step vulocart-checkout-step-address">
			<h4>{ ships ? __( 'Billing address', 'vulocart' ) : __( 'Billing details', 'vulocart' ) }</h4>
			{ /* Address Autocomplete (vulocart-pro) injects a lookup field here - registerCheckoutStepExtension()'s own docblock in registry.ts. */ }
			{ getCheckoutStepExtensions( 'address' ).map( ( extension, index ) => (
				<div key={ index } className="vulocart-checkout-step-extension">
					{ extension( props ) }
				</div>
			) ) }
			{ renderAddressFields( billing, ( next ) => update( { billingAddress: next } ), ! ships ) }

			{ ships && (
				<label className="vulocart-checkout-checkbox-row">
					<input
						type="checkbox"
						checked={ shippingSameAsBilling }
						onChange={ ( event ) => update( { shippingSameAsBilling: event.target.checked } ) }
					/>
					{ __( 'Shipping address is the same as billing', 'vulocart' ) }
				</label>
			) }

			{ ! shippingSameAsBilling && (
				<>
					<h4>{ __( 'Shipping address', 'vulocart' ) }</h4>
					{ renderAddressFields( shipping, ( next ) => update( { shippingAddress: next } ) ) }
				</>
			) }

			{ vulocartFrontendData.requireTermsAcceptance && (
				<label className="vulocart-checkout-checkbox-row">
					<input
						type="checkbox"
						checked={ termsAccepted }
						onChange={ ( event ) => update( { termsAccepted: event.target.checked } ) }
					/>
					{ vulocartFrontendData.checkoutTermsUrl ? (
						<span>
							{ __( 'I agree to the', 'vulocart' ) }{ ' ' }
							<a href={ vulocartFrontendData.checkoutTermsUrl } target="_blank" rel="noreferrer">
								{ __( 'terms & conditions', 'vulocart' ) }
							</a>
						</span>
					) : (
						<span>{ __( 'I agree to the terms & conditions', 'vulocart' ) }</span>
					) }
				</label>
			) }

			{ error && <p className="vulocart-checkout-step-error">{ error }</p> }

			{ 'multi_step' === mode && (
				<div className="vulocart-checkout-step-actions">
					{ ! isFirstStep && (
						<button type="button" className="is-secondary" onClick={ goBack }>
							{ __( 'Back', 'vulocart' ) }
						</button>
					) }
					<button type="button" className="is-primary wp-element-button" onClick={ continueToNext }>
						{ __( 'Continue', 'vulocart' ) }
					</button>
				</div>
			) }
		</div>
	);
}
