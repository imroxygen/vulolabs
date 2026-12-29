/* global vulocartLocalizer */
import { useEffect, useState } from '@wordpress/element';
import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import { getApiLink, getApiResponse, sendApiResponse } from '@zyra/core';
import { FormGroupComponent, FormGroupWrapperComponent, NoticeManager, SetupOverviewComponent, SetupWizardComponent } from '@zyra/components';
import { ButtonInput, MultiCheckboxInput, SelectInput, TextInput } from '@zyra/inputs';
import PaymentsPanel from '../../components/Settings/PaymentsPanel';
import { getCountries, getStates } from '../../blocks/shared/geo';
import { CURRENCIES, currencyLabel } from '../../services/currencies';
import './setup-wizard.scss';

type StepId = 'store' | 'payments' | 'shipping' | 'pages' | 'done';

interface StorePage {
	id: string;
	title: string;
	description: string;
	/** Empty while the page does not exist. */
	url: string;
}

interface SetupState {
	done: boolean;
	pages: StorePage[];
}

type Values = Record< string, unknown >;

const STEPS: { key: StepId; label: string; hint?: string }[] = [
	{ key: 'store', label: __( 'Your store', 'vulocart' ) },
	{ key: 'payments', label: __( 'Payments', 'vulocart' ) },
	{ key: 'shipping', label: __( 'Shipping & tax', 'vulocart' ), hint: __( 'Optional', 'vulocart' ) },
	{ key: 'pages', label: __( 'Store pages', 'vulocart' ) },
	{ key: 'done', label: __( 'Ready', 'vulocart' ) },
];

/** The currency a country uses, for those in the currency list. Everywhere else the merchant picks one. */
const CURRENCY_OF: Record< string, string > = {
	US: 'USD', GB: 'GBP', IN: 'INR', AU: 'AUD', CA: 'CAD', JP: 'JPY', CN: 'CNY', CH: 'CHF', LI: 'CHF', SG: 'SGD', HK: 'HKD', NZ: 'NZD', AE: 'AED', SA: 'SAR',
	BR: 'BRL', MX: 'MXN', ZA: 'ZAR', SE: 'SEK', NO: 'NOK', DK: 'DKK', PL: 'PLN', TR: 'TRY', KR: 'KRW', ID: 'IDR', MY: 'MYR', PH: 'PHP', TH: 'THB', NG: 'NGN',
	AT: 'EUR', BE: 'EUR', CY: 'EUR', DE: 'EUR', EE: 'EUR', ES: 'EUR', FI: 'EUR', FR: 'EUR', GR: 'EUR', HR: 'EUR', IE: 'EUR', IT: 'EUR', LT: 'EUR', LU: 'EUR', LV: 'EUR', MT: 'EUR', NL: 'EUR', PT: 'EUR', SI: 'EUR', SK: 'EUR',
};

const link = ( path: string ) => getApiLink( vulocartLocalizer, path );
const isModuleOn = ( id: string ) => vulocartLocalizer.active_modules.includes( id );
const goToDashboard = () => {
	window.location.hash = '#&tab=dashboard';
};

const fail = ( message: string ) => NoticeManager.add( { uniqueKey: 'vulocart-setup', type: 'error', position: 'float', message } );

/**
 * The setup wizard (`vulocart#&tab=setup`). A new install opens it once (classes/Setup.php); until it is finished the
 * Dashboard's To do list links back to it. Each step saves when the merchant continues, to the same settings the
 * Settings screens use, so it can be left at any step and run again without losing or repeating anything.
 */
const SetupWizard = () => {
	const [ step, setStep ] = useState< StepId >( 'store' );
	const [ values, setValues ] = useState< Values | null >( null );
	const [ pages, setPages ] = useState< StorePage[] >( [] );
	const [ chosen, setChosen ] = useState< string[] >( [] );
	const [ isBusy, setIsBusy ] = useState( false );
	const [ hasFailed, setHasFailed ] = useState( false );

	useEffect( () => {
		const headers = { headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } };

		Promise.all( [ getApiResponse< Values >( link( 'settings' ), headers ), getApiResponse< SetupState >( link( 'setup' ), headers ) ] )
			.then( ( [ settings, state ] ) => {
				if ( ! settings || ! state ) {
					setHasFailed( true );
					return;
				}

				setValues( settings );
				setPages( state.pages );
				setChosen( state.pages.filter( ( page ) => ! page.url ).map( ( page ) => page.id ) );
			} )
			.catch( () => setHasFailed( true ) );
	}, [] );

	const text = ( key: string ) => String( values?.[ key ] ?? '' );
	const change = ( patch: Values ) => setValues( ( current ) => ( { ...( current ?? {} ), ...patch } ) );

	const position = STEPS.findIndex( ( item ) => item.key === step );
	const move = ( by: number ) => {
		setStep( STEPS[ position + by ].key );
		window.scrollTo( { top: 0 } );
	};

	/** Sends a step's data and opens the next one; stays on the step when it could not be saved. */
	const saveAndContinue = ( request: () => Promise< unknown > ) => {
		setIsBusy( true );
		request()
			.then( ( response ) => ( response ? move( 1 ) : fail( __( 'Could not save this step. Please try again.', 'vulocart' ) ) ) )
			.catch( () => fail( __( 'Could not save this step. Please try again.', 'vulocart' ) ) )
			.finally( () => setIsBusy( false ) );
	};

	const saveSettings = ( keys: string[] ) => {
		const patch: Values = {};

		keys.forEach( ( key ) => {
			patch[ key ] = values?.[ key ] ?? '';
		} );

		return sendApiResponse( vulocartLocalizer, link( 'settings' ), patch );
	};

	const createPages = async () => {
		const state = chosen.length ? await sendApiResponse< SetupState >( vulocartLocalizer, link( 'setup/pages' ), { pages: chosen } ) : { pages };

		if ( ! state ) {
			return null;
		}

		setPages( state.pages );
		setChosen( [] );

		return sendApiResponse( vulocartLocalizer, link( 'setup/done' ), {} );
	};

	const setCountry = ( country: string ) => {
		const patch: Values = { store_country: country, store_state: '' };

		// The currency follows the country; it can still be changed below.
		if ( CURRENCY_OF[ country ] ) {
			patch.default_currency = CURRENCY_OF[ country ];
		}

		change( patch );
	};

	const amount = ( key: string ) => (
		<TextInput name={ key } type="number" value={ text( key ) } onChange={ ( next: unknown ) => change( { [ key ]: Math.max( 0, Number( next ) || 0 ) } ) } />
	);

	const field = ( key: string, label: string, control: ReactNode, note = '' ) => (
		<FormGroupComponent key={ key } label={ label } htmlFor={ key }>
			{ control }
			{ note && <div className="settings-metabox-description">{ note }</div> }
		</FormGroupComponent>
	);

	const states = getStates( text( 'store_country' ) );
	const shopUrl = pages.find( ( page ) => 'shop' === page.id )?.url;

	const screens: Record< StepId, { title: string; description: string; body: ReactNode; next: () => void; nextLabel?: string } > = {
		store: {
			title: __( 'Welcome to VuloCart', 'vulocart' ),
			description: __( 'A few questions and your store is ready to take orders. You can change every answer later in Settings.', 'vulocart' ),
			next: () => saveAndContinue( () => saveSettings( [ 'store_country', 'store_state', 'default_currency' ] ) ),
			body: (
				<FormGroupWrapperComponent>
					{ field(
						'store_country',
						__( 'Where is your store based?', 'vulocart' ),
						<SelectInput
							type="single-select"
							name="store_country"
							placeholder={ __( 'Select a country…', 'vulocart' ) }
							options={ getCountries() }
							value={ text( 'store_country' ) }
							onChange={ ( next: unknown ) => setCountry( String( next ?? '' ) ) }
						/>
					) }
					{ states &&
						field(
							'store_state',
							__( 'State / region', 'vulocart' ),
							<SelectInput
								type="single-select"
								name="store_state"
								placeholder={ __( 'Select a region…', 'vulocart' ) }
								options={ states }
								value={ text( 'store_state' ) }
								onChange={ ( next: unknown ) => change( { store_state: String( next ?? '' ) } ) }
							/>
						) }
					{ field(
						'default_currency',
						__( 'Store currency', 'vulocart' ),
						<SelectInput
							type="single-select"
							name="default_currency"
							isClearable={ false }
							options={ CURRENCIES.map( ( { code, name } ) => ( { label: currencyLabel( code, name ), value: code } ) ) }
							value={ text( 'default_currency' ) }
							onChange={ ( next: unknown ) => change( { default_currency: String( next ) } ) }
						/>,
						__( 'New products are priced in it.', 'vulocart' )
					) }
				</FormGroupWrapperComponent>
			),
		},
		payments: {
			title: __( 'How will customers pay you?', 'vulocart' ),
			description: __( 'Turn on at least one method. For Stripe and PayPal, press Configure and paste the keys from your account.', 'vulocart' ),
			// The panel saves every change itself.
			next: () => move( 1 ),
			body: <PaymentsPanel methodsOnly />,
		},
		shipping: {
			title: __( 'Shipping and tax', 'vulocart' ),
			description: __( 'A simple start. Rates by country, region or weight are in Settings → Shipping & Tax. Selling only downloads or services? Just continue.', 'vulocart' ),
			next: () => saveAndContinue( () => saveSettings( [ ...( isModuleOn( 'shipping' ) ? [ 'flat_rate_shipping_cost' ] : [] ), ...( isModuleOn( 'taxes' ) ? [ 'default_tax_rate_percent', 'prices_include_tax' ] : [] ) ] ) ),
			body: (
				<FormGroupWrapperComponent>
					{ isModuleOn( 'shipping' ) &&
						field(
							'flat_rate_shipping_cost',
							/* translators: %s: currency code. */
							__( 'Shipping cost per order (%s)', 'vulocart' ).replace( '%s', text( 'default_currency' ) ),
							amount( 'flat_rate_shipping_cost' ),
							__( '0 means free shipping.', 'vulocart' )
						) }
					{ isModuleOn( 'taxes' ) && (
						<>
							{ field( 'default_tax_rate_percent', __( 'Tax rate (%)', 'vulocart' ), amount( 'default_tax_rate_percent' ), __( 'Charged on every order. 0 means no tax.', 'vulocart' ) ) }
							{ field(
								'prices_include_tax',
								__( 'My prices already include tax', 'vulocart' ),
								<MultiCheckboxInput
									look="toggle"
									type="checkbox"
									value={ Array.isArray( values?.prices_include_tax ) ? ( values.prices_include_tax as string[] ) : [] }
									onChange={ ( next: unknown ) => change( { prices_include_tax: Array.isArray( next ) ? next : [] } ) }
									options={ [ { key: 'prices_include_tax', value: 'prices_include_tax' } ] }
								/>
							) }
						</>
					) }
					{ ! isModuleOn( 'shipping' ) && ! isModuleOn( 'taxes' ) && <p>{ __( 'Shipping and tax are switched off. You can turn them on in Settings → Modules.', 'vulocart' ) }</p> }
				</FormGroupWrapperComponent>
			),
		},
		pages: {
			title: __( 'Create your store pages', 'vulocart' ),
			description: __( 'Shoppers need these to browse, pay and see their orders. They are normal WordPress pages, so you can edit them any time.', 'vulocart' ),
			next: () => saveAndContinue( createPages ),
			nextLabel: chosen.length ? __( 'Create pages', 'vulocart' ) : undefined,
			body: (
				<ul className="vulocart-setup-pages">
					{ pages.map( ( page ) => (
						<li key={ page.id }>
							<label>
								<input
									type="checkbox"
									checked={ !! page.url || chosen.includes( page.id ) }
									disabled={ !! page.url || isBusy }
									onChange={ ( event ) => setChosen( event.target.checked ? [ ...chosen, page.id ] : chosen.filter( ( id ) => id !== page.id ) ) }
								/>
								<span>
									<strong>{ page.title }</strong>
									<span>{ page.description }</span>
								</span>
							</label>
							{ page.url && (
								<a href={ page.url } target="_blank" rel="noopener noreferrer">
									{ __( 'Already there: view', 'vulocart' ) }
								</a>
							) }
						</li>
					) ) }
				</ul>
			),
		},
		done: {
			title: __( 'Your store is ready', 'vulocart' ),
			description: __( 'Add a product and you can take your first order.', 'vulocart' ),
			next: () => {
				window.location.href = 'admin.php?page=products&action=add';
			},
			nextLabel: __( 'Add your first product', 'vulocart' ),
			body: (
				<SetupOverviewComponent
					items={ [
						{ icon: 'add-product', title: __( 'Add products', 'vulocart' ), desc: __( 'A name, a price and a photo are enough to start.', 'vulocart' ) },
						{ icon: 'storefront', title: __( 'Place a test order', 'vulocart' ), desc: __( 'Go through the checkout as a customer and check the email you get.', 'vulocart' ) },
						{ icon: 'migration', title: __( 'Moving from another plugin?', 'vulocart' ), desc: __( 'The Dashboard offers to copy your products, customers and orders from WooCommerce, Easy Digital Downloads or SureCart.', 'vulocart' ) },
					] }
				/>
			),
		},
	};

	if ( hasFailed ) {
		return (
			<SetupWizardComponent
				brandName="VuloCart"
				railTitle={ __( 'Setup', 'vulocart' ) }
				steps={ [] }
				currentStep=""
				title={ __( 'Setup could not be loaded', 'vulocart' ) }
				description={ __( 'Reload the page to try again.', 'vulocart' ) }
				actions={ <ButtonInput buttons={ { text: __( 'Go to Dashboard', 'vulocart' ), color: 'purple-bg', onClick: goToDashboard } } /> }
			/>
		);
	}

	const screen = screens[ step ];
	const isDone = 'done' === step;
	const buttons = [
		...( position > 0 && ! isDone ? [ { text: __( 'Back', 'vulocart' ), color: 'purple', disabled: isBusy, onClick: () => move( -1 ) } ] : [] ),
		...( isDone && shopUrl ? [ { text: __( 'View shop', 'vulocart' ), color: 'purple', onClick: () => window.open( shopUrl, '_blank', 'noopener' ) } ] : [] ),
		{ text: isDone ? __( 'Go to Dashboard', 'vulocart' ) : __( 'Finish later', 'vulocart' ), color: 'text-purple', disabled: isBusy, onClick: goToDashboard },
		{ text: isBusy ? __( 'Saving…', 'vulocart' ) : screen.nextLabel ?? __( 'Continue', 'vulocart' ), color: 'purple-bg', disabled: isBusy, onClick: screen.next },
	];

	return (
		<SetupWizardComponent
			className="vulocart-setup"
			brandName="VuloCart"
			railTitle={ __( 'Setup', 'vulocart' ) }
			steps={ STEPS }
			currentStep={ step }
			isLoading={ ! values }
			title={ screen.title }
			description={ screen.description }
			successIcon={ isDone ? 'check' : undefined }
			actions={ <ButtonInput buttons={ buttons } /> }
		>
			{ screen.body }
		</SetupWizardComponent>
	);
};

export default SetupWizard;
