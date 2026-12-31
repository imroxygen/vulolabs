import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { allowedCountries, countryName, getStates, isValidPostcode, postcodeLabel, regionLabel, requiredAddressFields } from '../shared/geo';
import { client, errorMessage } from './client';
import { AddressLines } from './Orders';
import { Empty, ErrorText, PanelHead, Skeleton } from './parts';

interface Address {
	id: number;
	label?: string | null;
	full_name?: string | null;
	phone?: string | null;
	address_1?: string | null;
	address_2?: string | null;
	city?: string | null;
	state?: string | null;
	postcode?: string | null;
	country?: string | null;
	is_default_billing?: boolean | number;
	is_default_shipping?: boolean | number;
}

type AddressForm = Record< 'label' | 'full_name' | 'phone' | 'address_1' | 'address_2' | 'city' | 'state' | 'postcode' | 'country', string > & {
	is_default_billing: boolean;
	is_default_shipping: boolean;
};

const EMPTY_FORM: AddressForm = {
	label: '',
	full_name: '',
	phone: '',
	address_1: '',
	address_2: '',
	city: '',
	state: '',
	postcode: '',
	country: '',
	is_default_billing: false,
	is_default_shipping: false,
};

const toForm = ( address: Address ): AddressForm => ( {
	label: address.label || '',
	full_name: address.full_name || '',
	phone: address.phone || '',
	address_1: address.address_1 || '',
	address_2: address.address_2 || '',
	city: address.city || '',
	state: address.state || '',
	postcode: address.postcode || '',
	country: address.country || '',
	is_default_billing: !! Number( address.is_default_billing ),
	is_default_shipping: !! Number( address.is_default_shipping ),
} );

/** Adding or editing one saved address. */
function AddressEditor( { title, initial, onSave, onCancel }: { title: string; initial: AddressForm; onSave: ( form: AddressForm ) => Promise< void >; onCancel: () => void } ) {
	const [ form, setForm ] = useState< AddressForm >( initial );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const states = getStates( form.country );
	const set = ( patch: Partial< AddressForm > ) => setForm( ( prev ) => ( { ...prev, ...patch } ) );
	const text = ( key: keyof AddressForm, label: string, autoComplete?: string, isWide = false ) => (
		<label className={ isWide ? 'is-wide' : undefined }>
			<span>{ label }</span>
			<input type="text" autoComplete={ autoComplete } value={ form[ key ] as string } onChange={ ( event ) => set( { [ key ]: event.target.value } ) } />
		</label>
	);

	const submit = ( event: { preventDefault: () => void } ) => {
		event.preventDefault();

		if ( requiredAddressFields( form.country ).some( ( key ) => ! String( form[ key ] ).trim() ) ) {
			setError( __( 'Fill in the name, address, city and country, and the region and postcode where your country uses them.', 'vulocart' ) );
			return;
		}

		if ( ! isValidPostcode( form.country, form.postcode ) ) {
			/* translators: %s: country name. */
			setError( sprintf( __( 'Enter a valid postcode for %s.', 'vulocart' ), countryName( form.country ) ) );
			return;
		}

		setBusy( true );
		setError( null );
		onSave( form )
			.catch( ( caught ) => setError( errorMessage( caught, __( 'The address could not be saved.', 'vulocart' ) ) ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<form className="vulocart-account-address-form" onSubmit={ submit }>
			<PanelHead title={ title } />
			{ text( 'label', __( 'Label (optional, e.g. Home)', 'vulocart' ), undefined, true ) }
			{ text( 'full_name', __( 'Full name', 'vulocart' ), 'name' ) }
			{ text( 'phone', __( 'Phone (optional)', 'vulocart' ), 'tel' ) }
			<label className="is-wide">
				<span>{ __( 'Country / region', 'vulocart' ) }</span>
				<select autoComplete="country" value={ form.country } onChange={ ( event ) => set( { country: event.target.value, state: '' } ) }>
					<option value="">{ __( 'Select a country…', 'vulocart' ) }</option>
					{ allowedCountries( 'billing', form.country ).map( ( country ) => (
						<option key={ country.value } value={ country.value }>
							{ country.label }
						</option>
					) ) }
				</select>
			</label>
			{ text( 'address_1', __( 'Address', 'vulocart' ), 'address-line1', true ) }
			{ text( 'address_2', __( 'Apartment, suite, etc. (optional)', 'vulocart' ), 'address-line2', true ) }
			{ text( 'city', __( 'City', 'vulocart' ), 'address-level2', true ) }
			{ states ? (
				<label>
					<span>{ regionLabel( form.country ) }</span>
					<select autoComplete="address-level1" value={ form.state } onChange={ ( event ) => set( { state: event.target.value } ) }>
						<option value="" />
						{ states.map( ( state ) => (
							<option key={ state.value } value={ state.value }>
								{ state.label }
							</option>
						) ) }
					</select>
				</label>
			) : (
				text( 'state', regionLabel( form.country ), 'address-level1' )
			) }
			{ text( 'postcode', postcodeLabel( form.country ), 'postal-code' ) }
			<label className="is-check">
				<input type="checkbox" checked={ form.is_default_billing } onChange={ ( event ) => set( { is_default_billing: event.target.checked } ) } />
				<span>{ __( 'Default billing address', 'vulocart' ) }</span>
			</label>
			<label className="is-check">
				<input type="checkbox" checked={ form.is_default_shipping } onChange={ ( event ) => set( { is_default_shipping: event.target.checked } ) } />
				<span>{ __( 'Default shipping address', 'vulocart' ) }</span>
			</label>
			{ error && <ErrorText>{ error }</ErrorText> }
			<div className="vulocart-account-form-actions">
				<button type="submit" className="vulocart-account-primary wp-element-button" disabled={ busy }>
					{ busy ? __( 'Saving…', 'vulocart' ) : __( 'Save address', 'vulocart' ) }
				</button>
				<button type="button" className="vulocart-account-action" onClick={ onCancel } disabled={ busy }>
					{ __( 'Cancel', 'vulocart' ) }
				</button>
			</div>
		</form>
	);
}

/** The customer's saved addresses: add, edit, delete and choose the defaults. */
export function AddressesTab( { title }: { title: string } ) {
	const [ addresses, setAddresses ] = useState< Address[] | null >( null );
	// `new`, an address id being edited, or null when only the list shows.
	const [ editing, setEditing ] = useState< 'new' | number | null >( null );
	// The address whose Delete was pressed, until the customer says yes or no.
	const [ deleting, setDeleting ] = useState< number | null >( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );

	const load = () =>
		client
			.get< Address[] >( '/customer/me/addresses' )
			.then( ( response ) => setAddresses( response.data ) )
			.catch( () => {
				setAddresses( ( current ) => current ?? [] );
				setError( __( 'Your addresses could not be loaded.', 'vulocart' ) );
			} );

	useEffect( () => {
		load();
	}, [] );

	const save = ( form: AddressForm ) => {
		const request = 'new' === editing ? client.post( '/customer/me/addresses', form ) : client.patch( `/customer/me/addresses/${ editing }`, form );

		return request.then( () => {
			setEditing( null );
			setError( null );
			return load();
		} );
	};

	const remove = ( id: number ) => {
		setBusy( true );
		setError( null );
		client
			.delete( `/customer/me/addresses/${ id }` )
			.then( load )
			.catch( ( caught ) => setError( errorMessage( caught, __( 'The address could not be deleted.', 'vulocart' ) ) ) )
			.finally( () => {
				setBusy( false );
				setDeleting( null );
			} );
	};

	if ( null !== editing ) {
		const current = 'new' === editing ? undefined : addresses?.find( ( address ) => address.id === editing );

		return (
			<AddressEditor
				title={ current ? __( 'Edit address', 'vulocart' ) : __( 'Add address', 'vulocart' ) }
				initial={ current ? toForm( current ) : EMPTY_FORM }
				onSave={ save }
				onCancel={ () => setEditing( null ) }
			/>
		);
	}

	const add = ( className: string ) => (
		<button type="button" className={ className } onClick={ () => setEditing( 'new' ) }>
			{ __( 'Add address', 'vulocart' ) }
		</button>
	);

	return (
		<>
			<PanelHead title={ title }>{ !! addresses?.length && add( 'vulocart-account-action' ) }</PanelHead>
			{ error && <ErrorText>{ error }</ErrorText> }
			{ ! addresses && <Skeleton label={ __( 'Loading your addresses…', 'vulocart' ) } rows={ 2 } /> }
			{ addresses && ! addresses.length && ! error && (
				<Empty icon="map-pin" title={ __( 'You have no saved addresses yet', 'vulocart' ) } text={ __( 'Save one and the checkout fills it in for you.', 'vulocart' ) }>
					{ add( 'vulocart-account-primary wp-element-button' ) }
				</Empty>
			) }
			{ !! addresses?.length && (
				<ul className="vulocart-account-addresses">
					{ addresses.map( ( address ) => {
						const name = address.label || address.full_name || '';
						const defaults = [
							Number( address.is_default_shipping ) ? __( 'Default shipping', 'vulocart' ) : '',
							Number( address.is_default_billing ) ? __( 'Default billing', 'vulocart' ) : '',
						].filter( Boolean );

						return (
							<li key={ address.id } className="vulocart-account-card">
								<strong>{ name }</strong>
								{ defaults.length > 0 && <small>{ defaults.join( ' · ' ) }</small> }
								<AddressLines address={ { ...address, full_name: address.label ? address.full_name : '' } } />
								{ address.phone && <span className="vulocart-account-phone">{ address.phone }</span> }
								{ deleting === address.id ? (
									<div className="vulocart-account-address-actions" role="group" aria-label={ __( 'Delete this address?', 'vulocart' ) }>
										<span>{ __( 'Delete this address?', 'vulocart' ) }</span>
										{ /* eslint-disable-next-line jsx-a11y/no-autofocus -- the button that was pressed is gone; focus goes to the question. */ }
										<button type="button" autoFocus className="vulocart-account-link" disabled={ busy } onClick={ () => setDeleting( null ) }>
											{ __( 'Keep', 'vulocart' ) }
										</button>
										<button type="button" className="vulocart-account-link is-danger" disabled={ busy } onClick={ () => remove( address.id ) }>
											{ __( 'Delete', 'vulocart' ) }
										</button>
									</div>
								) : (
									<div className="vulocart-account-address-actions">
										<button type="button" className="vulocart-account-link" onClick={ () => setEditing( address.id ) }>
											{ __( 'Edit', 'vulocart' ) }
											<span className="vulocart-account-hidden"> { name }</span>
										</button>
										<button type="button" className="vulocart-account-link" onClick={ () => setDeleting( address.id ) }>
											{ __( 'Delete', 'vulocart' ) }
											<span className="vulocart-account-hidden"> { name }</span>
										</button>
									</div>
								) }
							</li>
						);
					} ) }
				</ul>
			) }
		</>
	);
}
