/* global vulocartFrontendData */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { countryName } from '../shared/geo';
import { formatMoney } from '../shared/money';
import { OrderSections, type OrderSection } from '../shared/OrderSections';
import { client } from './client';
import { Icon } from './Icon';
import { Empty, ErrorText, formatDate, onPlainClick, OrderRow, orderStatus, PanelHead, Skeleton, Status, Thumb, type OrderSummary } from './parts';
import { PayOrder, type OrderPayment } from './PayOrder';

export type AddressParts = Partial< Record< 'full_name' | 'address_1' | 'address_2' | 'city' | 'state' | 'postcode' | 'country', string | null > >;

export interface AccountOrder extends OrderSummary {
	subtotal: number;
	/** What coupons and gift cards took off. */
	discount_total?: number;
	shipping_cost: number;
	/** The delivery method's name; empty for an order nothing is sent for. */
	shipping_label?: string | null;
	tax_amount: number;
	/** Charged besides products, shipping and tax, e.g. a refundable deposit. */
	charges?: { id: string; label: string; amount: number }[];
	shipping_address?: AddressParts | null;
	billing_address?: AddressParts | null;
	sections?: OrderSection[];
	/** How to pay it, while it is unpaid. */
	payment?: OrderPayment | null;
}

/** An address over several lines, the way it is written on a parcel. */
export function AddressLines( { address }: { address: AddressParts } ) {
	const lines = [
		address.full_name,
		address.address_1,
		address.address_2,
		[ address.city, address.state, address.postcode ].filter( Boolean ).join( ', ' ),
		address.country ? countryName( address.country ) : '',
	].filter( Boolean );

	return (
		<address className="vulocart-account-address">
			{ lines.map( ( line, index ) => (
				<span key={ index }>{ line }</span>
			) ) }
		</address>
	);
}

/** How far an order that is sent to the customer is. */
function Progress( { order }: { order: AccountOrder } ) {
	const sent = [ 'shipped', 'completed' ].includes( order.fulfillment_status );
	const steps = [
		{ label: __( 'Ordered', 'vulocart' ), done: true },
		{ label: __( 'Paid', 'vulocart' ), done: 'paid' === order.payment_status },
		{ label: __( 'Shipped', 'vulocart' ), done: sent },
		{ label: __( 'Completed', 'vulocart' ), done: 'completed' === order.fulfillment_status },
	];

	return (
		<ol className="vulocart-account-progress">
			{ steps.map( ( step ) => (
				<li key={ step.label } className={ step.done ? 'is-done' : undefined }>
					<i aria-hidden="true">{ step.done && <Icon name="check" size={ 12 } /> }</i>
					{ step.label }
					{ step.done && <span className="vulocart-account-hidden">{ __( '(done)', 'vulocart' ) }</span> }
				</li>
			) ) }
		</ol>
	);
}

interface OrderDetailProps {
	order: AccountOrder;
	back?: { href: string; label: string; onClick?: () => void };
	/** Asks for the order again after a payment. */
	onPaid: () => void;
}

/**
 * One order in full: how to pay it while it is unpaid, how far it is, its lines and totals, what came with it
 * (downloads, codes, bookings) and where it goes.
 */
export function OrderDetail( { order, back, onPaid }: OrderDetailProps ) {
	const [ paid, setPaid ] = useState( false );
	const status = orderStatus( order );
	const isSent = !! order.shipping_label && 'off' !== status.tone;
	const addresses = [
		{ title: __( 'Ship to', 'vulocart' ), address: order.shipping_address },
		{ title: __( 'Bill to', 'vulocart' ), address: order.billing_address },
	].filter( ( { address } ) => address?.address_1 || address?.city );
	const discount = Number( order.discount_total ) || 0;
	const totals = [
		{ id: 'subtotal', label: __( 'Subtotal', 'vulocart' ), amount: Number( order.subtotal ) },
		{ id: 'discount', label: __( 'Discount', 'vulocart' ), amount: -discount },
		{ id: 'shipping', label: order.shipping_label || __( 'Shipping', 'vulocart' ), amount: Number( order.shipping_cost ) },
		{ id: 'tax', label: __( 'Tax', 'vulocart' ), amount: Number( order.tax_amount ) },
		...( order.charges ?? [] ),
	].filter( ( { amount } ) => amount );

	return (
		<div className="vulocart-account-order">
			{ back && (
				<a className="vulocart-account-back" href={ back.href } onClick={ onPlainClick( back.onClick ) }>
					<Icon name="back" size={ 16 } />
					{ back.label }
				</a>
			) }
			<header className="vulocart-account-order-head">
				<div>
					<h2>
						{ sprintf(
							/* translators: %s: order number. */
							__( 'Order %s', 'vulocart' ),
							order.order_number
						) }
					</h2>
					<small>
						{ sprintf(
							/* translators: %s: date. */
							__( 'Placed on %s', 'vulocart' ),
							formatDate( order.created_at )
						) }
					</small>
				</div>
				<Status { ...status } />
			</header>
			{ paid && (
				<p className="vulocart-account-paid" role="status">
					<Icon name="check" />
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
			{ isSent && <Progress order={ order } /> }
			<section className="vulocart-account-card">
				<ul className="vulocart-account-lines">
					{ order.items.map( ( item ) => (
						<li key={ item.id }>
							<Thumb image={ item.image } />
							<span className="vulocart-account-list-main">
								<strong>{ item.title }</strong>
								{ ( item.details ?? [] ).map( ( detail, index ) => (
									<small key={ index }>
										{ detail.label }: { detail.value }
									</small>
								) ) }
								{ item.quantity > 1 && (
									<small>
										{ sprintf(
											/* translators: %d: number of pieces. */
											__( 'Quantity: %d', 'vulocart' ),
											item.quantity
										) }
									</small>
								) }
							</span>
							<span className="vulocart-account-list-total">{ formatMoney( item.subtotal, item.currency ) }</span>
						</li>
					) ) }
				</ul>
				<dl className="vulocart-account-totals">
					{ /* A subtotal says nothing when it is all there is. */ }
					{ totals.length > 1 &&
						totals.map( ( row ) => (
							<div key={ row.id }>
								<dt>{ row.label }</dt>
								<dd>{ formatMoney( row.amount, order.currency ) }</dd>
							</div>
						) ) }
					<div className="is-total">
						<dt>{ __( 'Total', 'vulocart' ) }</dt>
						<dd>{ formatMoney( order.total, order.currency ) }</dd>
					</div>
				</dl>
			</section>
			<OrderSections sections={ order.sections } />
			{ addresses.length > 0 && (
				<div className="vulocart-account-order-addresses">
					{ addresses.map( ( { title, address } ) => (
						<section key={ title } className="vulocart-account-card">
							<h3>{ title }</h3>
							<AddressLines address={ address! } />
						</section>
					) ) }
				</div>
			) }
		</div>
	);
}

interface OrdersTabProps {
	title: string;
	/** The number of the order to show, or null for the list. */
	open: string | null;
	hrefOf: ( number: string | null ) => string;
	onOpen: ( number: string | null ) => void;
}

/** The signed-in customer's orders, newest first; picking one opens it. */
export function OrdersTab( { title, open, hrefOf, onOpen }: OrdersTabProps ) {
	const [ list, setList ] = useState< { orders: OrderSummary[]; pages: number } | null >( null );
	const [ page, setPage ] = useState( 1 );
	const [ isTurning, setIsTurning ] = useState( false );
	const [ listFailed, setListFailed ] = useState( false );
	const [ order, setOrder ] = useState< AccountOrder | null >( null );
	const [ orderFailed, setOrderFailed ] = useState( false );

	const loadList = ( isCurrent: () => boolean = () => true ) => {
		setIsTurning( true );
		setListFailed( false );
		client
			.get< OrderSummary[] >( '/customer/me/orders', { params: { page, per_page: 10 } } )
			.then( ( response ) => isCurrent() && setList( { orders: response.data, pages: Number( response.headers[ 'x-wp-totalpages' ] ) || 1 } ) )
			.catch( () => isCurrent() && setListFailed( true ) )
			.finally( () => isCurrent() && setIsTurning( false ) );
	};

	const loadOrder = ( number: string, isCurrent: () => boolean = () => true ) => {
		setOrderFailed( false );
		client
			.get< AccountOrder >( `/customer/me/orders/${ encodeURIComponent( number ) }` )
			.then( ( response ) => isCurrent() && setOrder( response.data ) )
			.catch( () => isCurrent() && setOrderFailed( true ) );
	};

	// An answer that comes after the customer has moved on is dropped.
	useEffect( () => {
		let current = true;
		loadList( () => current );

		return () => {
			current = false;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- `loadList` only depends on the page.
	}, [ page ] );

	useEffect( () => {
		let current = true;
		setOrder( null );

		if ( open ) {
			loadOrder( open, () => current );
		}

		return () => {
			current = false;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps -- `loadOrder` only depends on the number.
	}, [ open ] );

	if ( open ) {
		const back = { href: hrefOf( null ), label: __( 'All orders', 'vulocart' ), onClick: () => onOpen( null ) };

		if ( order ) {
			return (
				<OrderDetail
					key={ order.order_number }
					order={ order }
					back={ back }
					onPaid={ () => {
						loadOrder( order.order_number );
						loadList();
					} }
				/>
			);
		}

		return (
			<div className="vulocart-account-order">
				<a className="vulocart-account-back" href={ back.href } onClick={ onPlainClick( back.onClick ) }>
					<Icon name="back" size={ 16 } />
					{ back.label }
				</a>
				{ orderFailed ? <ErrorText>{ __( 'This order could not be loaded.', 'vulocart' ) }</ErrorText> : <Skeleton /> }
			</div>
		);
	}

	return (
		<>
			<PanelHead title={ title } />
			{ listFailed && (
				<div className="vulocart-account-failed">
					<ErrorText>{ __( 'Your orders could not be loaded.', 'vulocart' ) }</ErrorText>
					<button type="button" className="vulocart-account-action" onClick={ () => loadList() }>
						{ __( 'Try again', 'vulocart' ) }
					</button>
				</div>
			) }
			{ ! list && ! listFailed && <Skeleton label={ __( 'Loading your orders…', 'vulocart' ) } rows={ 4 } /> }
			{ list && ! list.orders.length && (
				<Empty icon="package" title={ __( 'You have no orders yet', 'vulocart' ) } text={ __( 'What you buy appears here, with its status and receipt.', 'vulocart' ) }>
					{ vulocartFrontendData.shopPageUrl && (
						<a className="vulocart-account-primary wp-element-button" href={ vulocartFrontendData.shopPageUrl }>
							{ __( 'Start shopping', 'vulocart' ) }
						</a>
					) }
				</Empty>
			) }
			{ list && list.orders.length > 0 && (
				<ul className="vulocart-account-list" aria-busy={ isTurning }>
					{ list.orders.map( ( row ) => (
						<OrderRow key={ row.order_number } order={ row } href={ hrefOf( row.order_number ) } onOpen={ () => onOpen( row.order_number ) } />
					) ) }
				</ul>
			) }
			{ list && list.pages > 1 && (
				<nav className="vulocart-account-pages" aria-label={ __( 'Pages of orders', 'vulocart' ) }>
					<button type="button" className="vulocart-account-action" disabled={ page <= 1 || isTurning } onClick={ () => setPage( page - 1 ) }>
						{ __( 'Newer', 'vulocart' ) }
					</button>
					<span>
						{ sprintf(
							/* translators: 1: current page, 2: number of pages. */
							__( 'Page %1$d of %2$d', 'vulocart' ),
							page,
							list.pages
						) }
					</span>
					<button type="button" className="vulocart-account-action" disabled={ page >= list.pages || isTurning } onClick={ () => setPage( page + 1 ) }>
						{ __( 'Older', 'vulocart' ) }
					</button>
				</nav>
			) }
		</>
	);
}
