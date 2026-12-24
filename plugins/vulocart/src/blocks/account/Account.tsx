/* global vulocartFrontendData */
import type { ReactNode } from 'react';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import axios from 'axios';
import { formatMoney } from '../shared/money';
import { countryName, getCountries, getStates } from '../shared/geo';
import { OrderSections, type OrderSection } from '../shared/OrderSections';
import { PayOrder, type OrderPayment } from './PayOrder';
import './account.scss';

/**
 * The customer account page (`vulocart/account` block).
 *
 * - A signed-in customer gets tabs: Orders, Downloads, Addresses, and whatever modules add through the
 *   `vulocart_account_tabs` filter (modules/Customer/AccountRest.php). A module tab shows the sections its
 *   `vulocart_account_tab_{id}` filter returns, unless a renderer was registered for it in the browser:
 *   `( window.vulocartAccountTabs = window.vulocartAccountTabs || {} )[ id ] = ( context ) => ReactNode`. The object
 *   is read when a tab opens, so a script that loads before or after this one can register.
 * - A guest following the link in their order email (`?vc_order=…&vc_token=…`) sees that one order. Otherwise a guest
 *   is offered to sign in, or to look an order up by its number and access token.
 *
 * Plain axios and useState, like the other storefront blocks: there is no wp-admin context here.
 */

const client = axios.create( {
	baseURL: `${ vulocartFrontendData.apiUrl }/${ vulocartFrontendData.restUrl }`,
	headers: vulocartFrontendData.restNonce ? { 'X-WP-Nonce': vulocartFrontendData.restNonce } : {},
} );

interface AccountTab {
	id: string;
	label: string;
}

interface OrderLine {
	id: number;
	title: string;
	quantity: number;
	subtotal: number;
	currency: string | null;
	details?: Array< { label: string; value: string } >;
}

interface AccountOrder {
	order_number: string;
	created_at: string;
	payment_status: string;
	fulfillment_status: string;
	currency: string | null;
	subtotal: number;
	shipping_cost: number;
	tax_amount: number;
	/** Charged besides products, shipping and tax, e.g. a refundable deposit. */
	charges?: { id: string; label: string; amount: number }[];
	total: number;
	item_count: number;
	items: OrderLine[];
	shipping_address?: Record< string, string > | null;
	sections?: OrderSection[];
	/** How to pay it, while it is unpaid. */
	payment?: OrderPayment | null;
}

interface Download {
	id: number;
	title: string;
	kind: string;
	file_name: string;
	status_text: string;
	available: boolean;
	url?: string;
}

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

/** What a browser-registered tab renderer receives. */
export interface AccountTabContext {
	tab: AccountTab;
	client: typeof client;
	customer: { name: string; email: string };
}

declare global {
	interface Window {
		vulocartAccountTabs?: Record< string, ( context: AccountTabContext ) => ReactNode >;
	}
}

const PAYMENT_LABELS: Record< string, string > = {
	pending: __( 'Awaiting payment', 'vulocart' ),
	paid: __( 'Paid', 'vulocart' ),
	failed: __( 'Payment failed', 'vulocart' ),
	refunded: __( 'Refunded', 'vulocart' ),
};

const FULFILLMENT_LABELS: Record< string, string > = {
	draft: __( 'Draft', 'vulocart' ),
	pending: __( 'Not sent yet', 'vulocart' ),
	processing: __( 'Processing', 'vulocart' ),
	shipped: __( 'Shipped', 'vulocart' ),
	completed: __( 'Completed', 'vulocart' ),
	cancelled: __( 'Cancelled', 'vulocart' ),
};

const humanizeStatus = ( status: string ) => status.replace( /_/g, ' ' );
const paymentLabel = ( status: string ) => PAYMENT_LABELS[ status ] ?? humanizeStatus( status );
const fulfillmentLabel = ( status: string ) => FULFILLMENT_LABELS[ status ] ?? humanizeStatus( status );

const formatDate = ( value: string ) => {
	const date = new Date( value.replace( ' ', 'T' ) + ( value.includes( 'Z' ) ? '' : 'Z' ) );

	return Number.isNaN( date.getTime() ) ? value : date.toLocaleDateString( undefined, { year: 'numeric', month: 'short', day: 'numeric' } );
};

const addressText = ( address?: Record< string, string | null | undefined > | null ) =>
	address
		? [ address.full_name, address.address_1, address.address_2, address.city, address.state, address.postcode, address.country ? countryName( address.country ) : '' ]
				.filter( Boolean )
				.join( ', ' )
		: '';

/**
 * One order in full: lines, totals, how to pay it while it is unpaid, what came with it (downloads, codes, bookings) and
 * where it ships.
 */
function OrderDetail( { order, onBack, onPaid }: { order: AccountOrder; onBack?: () => void; onPaid: () => void } ) {
	const shipTo = addressText( order.shipping_address );
	const [ paid, setPaid ] = useState( false );

	return (
		<div className="vulocart-account-order">
			{ onBack && (
				<button type="button" className="vulocart-account-back" onClick={ onBack }>
					{ __( '← All orders', 'vulocart' ) }
				</button>
			) }
			<header className="vulocart-account-order-head">
				<h3>
					{ sprintf(
						/* translators: %s: order number. */
						__( 'Order %s', 'vulocart' ),
						order.order_number
					) }
				</h3>
				<span>{ formatDate( order.created_at ) }</span>
			</header>
			<p className="vulocart-account-statuses">
				<span className={ `vulocart-account-status is-${ order.payment_status }` }>{ paymentLabel( order.payment_status ) }</span>
				<span className={ `vulocart-account-status is-${ order.fulfillment_status }` }>{ fulfillmentLabel( order.fulfillment_status ) }</span>
			</p>
			<ul className="vulocart-account-lines">
				{ order.items.map( ( item ) => (
					<li key={ item.id }>
						<span>
							{ item.title } × { item.quantity }
							{ ( item.details ?? [] ).map( ( detail, index ) => (
								<small key={ index }>
									{ detail.label }: { detail.value }
								</small>
							) ) }
						</span>
						<span>{ formatMoney( item.subtotal, item.currency ) }</span>
					</li>
				) ) }
			</ul>
			<dl className="vulocart-account-totals">
				{ order.shipping_cost > 0 && (
					<div>
						<dt>{ __( 'Shipping', 'vulocart' ) }</dt>
						<dd>{ formatMoney( order.shipping_cost, order.currency ) }</dd>
					</div>
				) }
				{ order.tax_amount > 0 && (
					<div>
						<dt>{ __( 'Tax', 'vulocart' ) }</dt>
						<dd>{ formatMoney( order.tax_amount, order.currency ) }</dd>
					</div>
				) }
				{ ( order.charges ?? [] ).map( ( charge ) => (
					<div key={ charge.id }>
						<dt>{ charge.label }</dt>
						<dd>{ formatMoney( charge.amount, order.currency ) }</dd>
					</div>
				) ) }
				<div className="is-total">
					<dt>{ __( 'Total', 'vulocart' ) }</dt>
					<dd>{ formatMoney( order.total, order.currency ) }</dd>
				</div>
			</dl>
			{ paid && (
				<p className="vulocart-account-paid" role="status">
					{ __( 'Thank you. We have received your payment.', 'vulocart' ) }
				</p>
			) }
			{ ! paid && order.payment && (
				<PayOrder
					payment={ order.payment }
					onPaid={ () => {
						setPaid( true );
						onPaid();
					} }
				/>
			) }
			<OrderSections sections={ order.sections } />
			{ shipTo && (
				<p className="vulocart-account-ship-to">
					<strong>{ __( 'Ship to', 'vulocart' ) }</strong> { shipTo }
				</p>
			) }
		</div>
	);
}

/** The signed-in customer's orders, newest first; picking one opens it. */
function OrdersTab() {
	const [ orders, setOrders ] = useState< AccountOrder[] | null >( null );
	const [ page, setPage ] = useState( 1 );
	const [ pages, setPages ] = useState( 1 );
	const [ open, setOpen ] = useState< AccountOrder | null >( null );
	const [ error, setError ] = useState< string | null >( null );

	const load = () => {
		setOrders( null );
		client
			.get< AccountOrder[] >( '/customer/me/orders', { params: { page, per_page: 10 } } )
			.then( ( response ) => {
				setOrders( response.data );
				setPages( Number( response.headers[ 'x-wp-totalpages' ] ) || 1 );
			} )
			.catch( () => setError( __( 'Your orders could not be loaded.', 'vulocart' ) ) );
	};

	useEffect( () => {
		load();
		// eslint-disable-next-line react-hooks/exhaustive-deps -- `load` only depends on the page.
	}, [ page ] );

	const openOrder = ( number: string ) => {
		client
			.get< AccountOrder >( `/customer/me/orders/${ encodeURIComponent( number ) }` )
			.then( ( response ) => setOpen( response.data ) )
			.catch( () => setError( __( 'This order could not be loaded.', 'vulocart' ) ) );
	};

	if ( open ) {
		return (
			<OrderDetail
				order={ open }
				onBack={ () => {
					setOpen( null );
					load();
				} }
				onPaid={ () => openOrder( open.order_number ) }
			/>
		);
	}

	if ( error ) {
		return <p className="vulocart-account-error">{ error }</p>;
	}

	if ( ! orders ) {
		return <p>{ __( 'Loading your orders…', 'vulocart' ) }</p>;
	}

	if ( 0 === orders.length ) {
		return (
			<p className="vulocart-account-empty">
				{ __( 'You have no orders yet.', 'vulocart' ) }{ ' ' }
				{ vulocartFrontendData.shopPageUrl && <a href={ vulocartFrontendData.shopPageUrl }>{ __( 'Start shopping', 'vulocart' ) }</a> }
			</p>
		);
	}

	return (
		<>
			<ul className="vulocart-account-list">
				{ orders.map( ( order ) => (
					<li key={ order.order_number }>
						<button type="button" onClick={ () => openOrder( order.order_number ) }>
							<span className="vulocart-account-list-main">
								<strong>{ order.order_number }</strong>
								<small>
									{ formatDate( order.created_at ) } ·{ ' ' }
									{ sprintf(
										/* translators: %d: number of items. */
										_n( '%d item', '%d items', order.item_count, 'vulocart' ),
										order.item_count
									) }
								</small>
							</span>
							<span className={ `vulocart-account-status is-${ order.payment_status }` }>{ paymentLabel( order.payment_status ) }</span>
							<span className="vulocart-account-list-total">{ formatMoney( order.total, order.currency ) }</span>
						</button>
					</li>
				) ) }
			</ul>
			{ pages > 1 && (
				<nav className="vulocart-account-pages">
					<button type="button" disabled={ page <= 1 } onClick={ () => setPage( page - 1 ) }>
						{ __( 'Newer', 'vulocart' ) }
					</button>
					<span>
						{ sprintf(
							/* translators: 1: current page, 2: number of pages. */
							__( 'Page %1$d of %2$d', 'vulocart' ),
							page,
							pages
						) }
					</span>
					<button type="button" disabled={ page >= pages } onClick={ () => setPage( page + 1 ) }>
						{ __( 'Older', 'vulocart' ) }
					</button>
				</nav>
			) }
		</>
	);
}

/** Every download the customer bought, with what is left on each link. */
function DownloadsTab() {
	const [ downloads, setDownloads ] = useState< Download[] | null >( null );

	useEffect( () => {
		client
			.get< Download[] >( '/customer/me/downloads' )
			.then( ( response ) => setDownloads( response.data ) )
			.catch( () => setDownloads( [] ) );
	}, [] );

	if ( ! downloads ) {
		return <p>{ __( 'Loading your downloads…', 'vulocart' ) }</p>;
	}

	if ( 0 === downloads.length ) {
		return <p className="vulocart-account-empty">{ __( 'Files and online access you buy will appear here.', 'vulocart' ) }</p>;
	}

	return (
		<ul className="vulocart-account-list is-downloads">
			{ downloads.map( ( download ) => (
				<li key={ download.id }>
					<span className="vulocart-account-list-main">
						<strong>{ download.title }</strong>
						<small>{ [ download.file_name, download.status_text ].filter( Boolean ).join( ' · ' ) }</small>
					</span>
					{ download.available && download.url ? (
						<a className="vulocart-account-action" href={ download.url } rel="nofollow">
							{ 'access' === download.kind ? __( 'Open', 'vulocart' ) : __( 'Download', 'vulocart' ) }
						</a>
					) : (
						<span className="vulocart-account-status is-off">{ __( 'Unavailable', 'vulocart' ) }</span>
					) }
				</li>
			) ) }
		</ul>
	);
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

// The same fields the checkout and AddressService::REQUIRED_FIELDS require.
const REQUIRED_FIELDS: ( keyof AddressForm )[] = [ 'full_name', 'address_1', 'city', 'state', 'postcode', 'country' ];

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

const errorMessage = ( error: unknown, fallback: string ) =>
	( axios.isAxiosError( error ) && ( error.response?.data as { message?: string } | undefined )?.message ) || fallback;

/** Adding or editing one saved address. */
function AddressEditor( { initial, onSave, onCancel }: { initial: AddressForm; onSave: ( form: AddressForm ) => Promise< void >; onCancel: () => void } ) {
	const [ form, setForm ] = useState< AddressForm >( initial );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState< string | null >( null );
	const states = getStates( form.country );
	const set = ( patch: Partial< AddressForm > ) => setForm( ( prev ) => ( { ...prev, ...patch } ) );
	const text = ( key: keyof AddressForm, label: string, autoComplete?: string ) => (
		<label>
			<span>{ label }</span>
			<input type="text" autoComplete={ autoComplete } value={ form[ key ] as string } onChange={ ( event ) => set( { [ key ]: event.target.value } ) } />
		</label>
	);

	const submit = ( event: { preventDefault: () => void } ) => {
		event.preventDefault();

		if ( REQUIRED_FIELDS.some( ( key ) => ! String( form[ key ] ).trim() ) ) {
			setError( __( 'Fill in the name, address, city, region, postcode and country.', 'vulocart' ) );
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
			{ text( 'label', __( 'Label (optional, e.g. Home)', 'vulocart' ) ) }
			{ text( 'full_name', __( 'Full name', 'vulocart' ), 'name' ) }
			{ text( 'phone', __( 'Phone (optional)', 'vulocart' ), 'tel' ) }
			{ text( 'address_1', __( 'Address', 'vulocart' ), 'address-line1' ) }
			{ text( 'address_2', __( 'Apartment, suite, etc. (optional)', 'vulocart' ), 'address-line2' ) }
			{ text( 'city', __( 'City', 'vulocart' ), 'address-level2' ) }
			<label>
				<span>{ __( 'Country / region', 'vulocart' ) }</span>
				<select autoComplete="country" value={ form.country } onChange={ ( event ) => set( { country: event.target.value, state: '' } ) }>
					<option value="">{ __( 'Select a country…', 'vulocart' ) }</option>
					{ getCountries().map( ( country ) => (
						<option key={ country.value } value={ country.value }>
							{ country.label }
						</option>
					) ) }
				</select>
			</label>
			{ states ? (
				<label>
					<span>{ __( 'State / region', 'vulocart' ) }</span>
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
				text( 'state', __( 'State / region', 'vulocart' ), 'address-level1' )
			) }
			{ text( 'postcode', __( 'Postcode', 'vulocart' ), 'postal-code' ) }
			<label className="is-check">
				<input type="checkbox" checked={ form.is_default_billing } onChange={ ( event ) => set( { is_default_billing: event.target.checked } ) } />
				<span>{ __( 'Default billing address', 'vulocart' ) }</span>
			</label>
			<label className="is-check">
				<input type="checkbox" checked={ form.is_default_shipping } onChange={ ( event ) => set( { is_default_shipping: event.target.checked } ) } />
				<span>{ __( 'Default shipping address', 'vulocart' ) }</span>
			</label>
			{ error && <p className="vulocart-account-error">{ error }</p> }
			<div className="vulocart-account-form-actions">
				<button type="submit" className="vulocart-account-action" disabled={ busy }>
					{ busy ? __( 'Saving…', 'vulocart' ) : __( 'Save address', 'vulocart' ) }
				</button>
				<button type="button" className="vulocart-account-link" onClick={ onCancel } disabled={ busy }>
					{ __( 'Cancel', 'vulocart' ) }
				</button>
			</div>
		</form>
	);
}

/** The customer's saved addresses: add, edit, delete and choose the defaults. */
function AddressesTab() {
	const [ addresses, setAddresses ] = useState< Address[] | null >( null );
	// `new`, an address id being edited, or null when only the list shows.
	const [ editing, setEditing ] = useState< 'new' | number | null >( null );
	const [ error, setError ] = useState< string | null >( null );

	const load = () =>
		client
			.get< Address[] >( '/customer/me/addresses' )
			.then( ( response ) => setAddresses( response.data ) )
			.catch( () => setAddresses( [] ) );

	useEffect( () => {
		load();
	}, [] );

	const save = ( form: AddressForm ) => {
		const request = 'new' === editing ? client.post( '/customer/me/addresses', form ) : client.patch( `/customer/me/addresses/${ editing }`, form );

		return request.then( () => {
			setEditing( null );
			return load();
		} );
	};

	const remove = ( address: Address ) => {
		if ( ! window.confirm( __( 'Delete this address?', 'vulocart' ) ) ) {
			return;
		}

		setError( null );
		client
			.delete( `/customer/me/addresses/${ address.id }` )
			.then( load )
			.catch( ( caught ) => setError( errorMessage( caught, __( 'The address could not be deleted.', 'vulocart' ) ) ) );
	};

	if ( ! addresses ) {
		return <p>{ __( 'Loading your addresses…', 'vulocart' ) }</p>;
	}

	if ( null !== editing ) {
		const current = 'new' === editing ? undefined : addresses.find( ( address ) => address.id === editing );

		return <AddressEditor initial={ current ? toForm( current ) : EMPTY_FORM } onSave={ save } onCancel={ () => setEditing( null ) } />;
	}

	return (
		<div className="vulocart-account-address-book">
			{ 0 === addresses.length ? (
				<p className="vulocart-account-empty">{ __( 'You have no saved addresses yet.', 'vulocart' ) }</p>
			) : (
				<ul className="vulocart-account-addresses">
					{ addresses.map( ( address ) => (
						<li key={ address.id }>
							{ address.label && <strong>{ address.label }</strong> }
							<span>{ addressText( address as unknown as Record< string, string | null | undefined > ) }</span>
							{ ( !! Number( address.is_default_billing ) || !! Number( address.is_default_shipping ) ) && (
								<small>
									{ [ Number( address.is_default_billing ) ? __( 'Default billing', 'vulocart' ) : '', Number( address.is_default_shipping ) ? __( 'Default shipping', 'vulocart' ) : '' ]
										.filter( Boolean )
										.join( ' · ' ) }
								</small>
							) }
							<span className="vulocart-account-address-actions">
								<button type="button" className="vulocart-account-link" onClick={ () => setEditing( address.id ) }>
									{ __( 'Edit', 'vulocart' ) }
								</button>
								<button type="button" className="vulocart-account-link" onClick={ () => remove( address ) }>
									{ __( 'Delete', 'vulocart' ) }
								</button>
							</span>
						</li>
					) ) }
				</ul>
			) }
			{ error && <p className="vulocart-account-error">{ error }</p> }
			<p>
				<button type="button" className="vulocart-account-action" onClick={ () => setEditing( 'new' ) }>
					{ __( 'Add address', 'vulocart' ) }
				</button>
			</p>
		</div>
	);
}

/** A tab a module added: its browser renderer when it registered one, else the sections its PHP filter returns. */
function ModuleTab( { tab, customer }: { tab: AccountTab; customer: { name: string; email: string } } ) {
	const renderer = window.vulocartAccountTabs?.[ tab.id ];
	const [ sections, setSections ] = useState< OrderSection[] | null >( null );

	useEffect( () => {
		if ( renderer ) {
			return;
		}

		client
			.get< OrderSection[] >( `/customer/me/account/${ tab.id }` )
			.then( ( response ) => setSections( response.data ) )
			.catch( () => setSections( [] ) );
	}, [ tab.id, renderer ] );

	if ( renderer ) {
		return <>{ renderer( { tab, client, customer } ) }</>;
	}

	if ( ! sections ) {
		return <p>{ __( 'Loading…', 'vulocart' ) }</p>;
	}

	return sections.length ? <OrderSections sections={ sections } /> : <p className="vulocart-account-empty">{ __( 'Nothing here yet.', 'vulocart' ) }</p>;
}

/** Looks a guest's order up by its number and access token, the same check as order tracking. */
function useTrackedOrder( initial: { number: string; token: string } | null ) {
	const [ order, setOrder ] = useState< AccountOrder | null >( null );
	const [ error, setError ] = useState< string | null >( null );
	const [ busy, setBusy ] = useState( false );

	const lookUp = ( number: string, token: string ) => {
		setBusy( true );
		setError( null );
		client
			.get< AccountOrder >( '/orders/track', { params: { order_number: number, access_token: token } } )
			.then( ( response ) => setOrder( response.data ) )
			.catch( () => setError( __( 'No order found with that order number and access token.', 'vulocart' ) ) )
			.finally( () => setBusy( false ) );
	};

	useEffect( () => {
		if ( initial ) {
			lookUp( initial.number, initial.token );
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- the link's order is looked up once.
	}, [] );

	return { order, error, busy, lookUp };
}

/** The order number and token from an order email's account link, when this page was opened from one. */
const linkedOrder = (): { number: string; token: string } | null => {
	const params = new URLSearchParams( window.location.search );
	const number = params.get( 'vc_order' );
	const token = params.get( 'vc_token' );

	return number && token ? { number, token } : null;
};

/** A guest: the order from their email link, or a way to sign in or look an order up. */
function GuestAccount( { linked }: { linked: { number: string; token: string } | null } ) {
	const { order, error, busy, lookUp } = useTrackedOrder( linked );
	const [ number, setNumber ] = useState( '' );
	const [ token, setToken ] = useState( '' );
	const loginUrl = vulocartFrontendData.currentUser?.loginUrl;
	const credentials = linked ?? { number: number.trim(), token: token.trim() };

	if ( order ) {
		return <OrderDetail order={ order } onPaid={ () => lookUp( credentials.number, credentials.token ) } />;
	}

	return (
		<div className="vulocart-account-guest">
			{ ! vulocartFrontendData.isLoggedIn && loginUrl && (
				<section>
					<h3>{ __( 'Sign in to your account', 'vulocart' ) }</h3>
					<p>{ __( 'See all your orders, downloads and saved addresses.', 'vulocart' ) }</p>
					<a className="vulocart-account-action" href={ loginUrl }>
						{ __( 'Sign in', 'vulocart' ) }
					</a>
				</section>
			) }
			<section>
				<h3>{ __( 'Find an order', 'vulocart' ) }</h3>
				<p>{ __( 'Checked out as a guest? Use the order number and access token from your order email.', 'vulocart' ) }</p>
				<form
					className="vulocart-account-find"
					onSubmit={ ( event ) => {
						event.preventDefault();

						if ( number && token ) {
							lookUp( number.trim(), token.trim() );
						}
					} }
				>
					<input type="text" placeholder={ __( 'Order number', 'vulocart' ) } value={ number } onChange={ ( event ) => setNumber( event.target.value ) } />
					<input type="text" placeholder={ __( 'Access token', 'vulocart' ) } value={ token } onChange={ ( event ) => setToken( event.target.value ) } />
					<button type="submit" className="vulocart-account-action" disabled={ busy || ! number || ! token }>
						{ busy ? __( 'Looking…', 'vulocart' ) : __( 'Find order', 'vulocart' ) }
					</button>
				</form>
				{ error && <p className="vulocart-account-error">{ error }</p> }
			</section>
		</div>
	);
}

/** The account page: a guest view, or the signed-in customer's tabs. */
export function Account() {
	const linked = linkedOrder();
	const [ tabs, setTabs ] = useState< AccountTab[] | null >( null );
	const [ customer, setCustomer ] = useState( { name: '', email: '' } );
	const [ active, setActive ] = useState( 'orders' );
	const [ failed, setFailed ] = useState( false );

	useEffect( () => {
		if ( ! vulocartFrontendData.isLoggedIn || linked ) {
			return;
		}

		client
			.get< { customer: { name: string; email: string }; tabs: AccountTab[] } >( '/customer/me/account' )
			.then( ( response ) => {
				setTabs( response.data.tabs );
				setCustomer( response.data.customer );

				const wanted = new URLSearchParams( window.location.search ).get( 'tab' );

				if ( wanted && response.data.tabs.some( ( tab ) => tab.id === wanted ) ) {
					setActive( wanted );
				}
			} )
			// A page served from a cache can carry an expired nonce: offer the guest view rather than nothing.
			.catch( () => setFailed( true ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- loaded once.
	}, [] );

	if ( linked || ! vulocartFrontendData.isLoggedIn || failed ) {
		return (
			<div className="vulocart-account">
				<GuestAccount linked={ linked } />
			</div>
		);
	}

	if ( ! tabs ) {
		return <p>{ __( 'Loading your account…', 'vulocart' ) }</p>;
	}

	const choose = ( id: string ) => {
		setActive( id );

		const url = new URL( window.location.href );
		url.searchParams.set( 'tab', id );
		window.history.replaceState( null, '', url.toString() );
	};

	const current = tabs.find( ( tab ) => tab.id === active ) ?? tabs[ 0 ];
	let content: ReactNode;

	switch ( current?.id ) {
		case 'orders':
			content = <OrdersTab />;
			break;
		case 'downloads':
			content = <DownloadsTab />;
			break;
		case 'addresses':
			content = <AddressesTab />;
			break;
		default:
			content = current ? <ModuleTab key={ current.id } tab={ current } customer={ customer } /> : null;
	}

	return (
		<div className="vulocart-account">
			<header className="vulocart-account-head">
				{ /* No heading here: the page's own title already says "My account". */ }
				<span>{ [ customer.name, customer.email ].filter( Boolean ).join( ' · ' ) }</span>
				{ vulocartFrontendData.currentUser?.logoutUrl && (
					<a href={ vulocartFrontendData.currentUser.logoutUrl }>{ __( 'Sign out', 'vulocart' ) }</a>
				) }
			</header>
			<nav className="vulocart-account-tabs" role="tablist">
				{ tabs.map( ( tab ) => (
					<button
						key={ tab.id }
						type="button"
						role="tab"
						aria-selected={ tab.id === current?.id }
						className={ tab.id === current?.id ? 'is-active' : '' }
						onClick={ () => choose( tab.id ) }
					>
						{ tab.label }
					</button>
				) ) }
			</nav>
			<div className="vulocart-account-panel" role="tabpanel">
				{ content }
			</div>
		</div>
	);
}
