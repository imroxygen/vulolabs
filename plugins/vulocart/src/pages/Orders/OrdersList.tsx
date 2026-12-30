/* global vulocartLocalizer */
import { useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import { AvatarComponent, ContainerComponent, ColumnComponent, EntityCellComponent, NavigatorHeaderComponent, PopupComponent } from '@zyra/components';
import { ButtonInput } from '@zyra/inputs';
import { TableRow, QueryProps, CategoryCount } from '@zyra/table';
import { TableCard } from '../../components/TableCard/TableCard';
import { downloadCSV } from '../../services/utils';
import './orders-page.scss';
import '../Products/products-page.scss';
import { formatWpDate } from '../../services/formatWpDate';
import ConfirmPopup from '../../components/ConfirmPopup/ConfirmPopup';
import { formatMoney as formatAmount } from '../../blocks/shared/money';
import { errorMessageOf, showToast } from '../../services/rest-errors';

/**
 * The 6 statuses Order\FulfillmentStatus::all() declares
 * (classes/Order/FulfillmentStatus.php) - duplicated here the same
 * way ProductEdit.tsx duplicates VuloCart\Product\ProductType's list
 * rather than fetching it: small, stable, hand-maintained.
 */
const FULFILLMENT_STATUS_OPTIONS = [
	{ label: __( 'Draft', 'vulocart' ), value: 'draft' },
	{ label: __( 'Pending', 'vulocart' ), value: 'pending' },
	{ label: __( 'Processing', 'vulocart' ), value: 'processing' },
	{ label: __( 'Shipped', 'vulocart' ), value: 'shipped' },
	{ label: __( 'Completed', 'vulocart' ), value: 'completed' },
	{ label: __( 'Cancelled', 'vulocart' ), value: 'cancelled' },
];

/**
 * Order\PaymentStatus::all() (classes/Order/PaymentStatus.php).
 */
const PAYMENT_STATUS_OPTIONS = [
	{ label: __( 'Pending', 'vulocart' ), value: 'pending' },
	{ label: __( 'Paid', 'vulocart' ), value: 'paid' },
	{ label: __( 'Failed', 'vulocart' ), value: 'failed' },
	{ label: __( 'Refunded', 'vulocart' ), value: 'refunded' },
];


const FULFILLMENT_BADGE: Record< string, string > = {
	draft: 'badge-pending',
	pending: 'badge-pending',
	processing: 'badge-info',
	shipped: 'badge-info',
	completed: 'badge-active',
	cancelled: 'badge-inactive',
};

const PAYMENT_BADGE: Record< string, string > = { pending: 'badge-pending', paid: 'badge-active', failed: 'badge-inactive', refunded: 'badge-info' };

/** Returns the label of the option with the given value. */
const optionLabel = ( options: { label: string; value: string }[], value: string ) => options.find( ( option ) => option.value === value )?.label ?? value;

/** An order row's total in its currency ($44.00), with the storefront's own formatter. */
const formatMoney = ( row: TableRow ) =>
	null !== row.total && undefined !== row.total ? formatAmount( Number( row.total ), row.currency as string | null ) : '—';

interface OrderRow {
	id: number;
	order_number: string;
	payment_status: string;
	fulfillment_status: string;
}

/**
 * "Update status" - fulfillment and payment status for one order in a popup over the list, the same shape as the
 * Products list's quick edit. Uses the bulk status endpoints with a single id; only what changed is sent.
 */
function OrderStatusPopup( { order, onClose, onSaved }: { order: OrderRow; onClose: () => void; onSaved: () => void } ) {
	const [ fulfillment, setFulfillment ] = useState( order.fulfillment_status );
	const [ payment, setPayment ] = useState( order.payment_status );
	const [ isSaving, setIsSaving ] = useState( false );
	const [ error, setError ] = useState( '' );

	const changed = fulfillment !== order.fulfillment_status || payment !== order.payment_status;

	const save = () => {
		const headers = { 'X-WP-Nonce': vulocartLocalizer.nonce };
		const calls: Promise< unknown >[] = [];

		if ( fulfillment !== order.fulfillment_status ) {
			calls.push( axios.patch( getApiLink( vulocartLocalizer, 'orders/bulk-fulfillment-status' ), { ids: [ order.id ], status: fulfillment }, { headers } ) );
		}

		if ( payment !== order.payment_status ) {
			calls.push( axios.patch( getApiLink( vulocartLocalizer, 'orders/bulk-payment-status' ), { ids: [ order.id ], status: payment }, { headers } ) );
		}

		setIsSaving( true );
		setError( '' );

		Promise.all( calls )
			.then( () => {
				onSaved();
				onClose();
			} )
			.catch( ( reason ) => setError( reason?.response?.data?.message || __( 'Could not update this order.', 'vulocart' ) ) )
			.finally( () => setIsSaving( false ) );
	};

	return (
		<PopupComponent
			open
			onClose={ onClose }
			width={ 30 }
			height="auto"
			position="lightbox"
			header={ { icon: 'cart', title: `${ __( 'Update order', 'vulocart' ) } #${ order.order_number }` } }
			footer={
				<div className="vulocart-qe-footer">
					<a href={ `admin.php?page=orders&action=edit&id=${ order.id }` }>
						{ __( 'Open full order', 'vulocart' ) } <i className="adminfont-pagination-next-arrow" aria-hidden="true" />
					</a>
					<ButtonInput
						buttons={ [
							{ text: __( 'Cancel', 'vulocart' ), color: 'purple', onClick: onClose },
							{ text: isSaving ? __( 'Saving…', 'vulocart' ) : __( 'Save changes', 'vulocart' ), icon: 'check', onClick: save, disabled: isSaving || ! changed },
						] }
					/>
				</div>
			}
		>
			<div className="vulocart-qe">
				<label className="vulocart-qe-field">
					<span>{ __( 'Fulfillment', 'vulocart' ) }</span>
					<select value={ fulfillment } onChange={ ( event ) => setFulfillment( event.target.value ) }>
						{ FULFILLMENT_STATUS_OPTIONS.map( ( option ) => (
							<option key={ option.value } value={ option.value }>{ option.label }</option>
						) ) }
					</select>
				</label>

				<label className="vulocart-qe-field">
					<span>{ __( 'Payment', 'vulocart' ) }</span>
					<select value={ payment } onChange={ ( event ) => setPayment( event.target.value ) }>
						{ PAYMENT_STATUS_OPTIONS.map( ( option ) => (
							<option key={ option.value } value={ option.value }>{ option.label }</option>
						) ) }
					</select>
				</label>

				{ error && <p className="vulocart-qe-error" role="alert">{ error }</p> }
			</div>
		</PopupComponent>
	);
}

/** A bulk action a module adds with `vulocart_order_bulk_actions`. */
interface ExtraBulkAction {
	label: string;
	value: string;
	onApply: ( ids: number[], reload: () => void ) => void;
}

interface OrdersListProps {
	/**
	 * `draft`/`refunds`, from the "Draft Orders"/"Refunds" submenus
	 * (classes/Admin.php's `add_orders_menu()`) - seeds the initial
	 * "saved view" tab rather than the user having to click it after the
	 * page loads.
	 */
	filter: string | null;
}

/**
 * The calendar day the merchant picked, as `Y-m-d`. The picker gives local midnight, so `toISOString()` (UTC) would
 * send the day before for anyone east of UTC: "Dec 1 – Dec 31" went out as 2026-11-30 to 2026-12-30.
 */
const pickedDay = ( value: Date | string ): string => {
	const date = new Date( value );

	return `${ date.getFullYear() }-${ String( date.getMonth() + 1 ).padStart( 2, '0' ) }-${ String( date.getDate() ).padStart( 2, '0' ) }`;
};

/**
 * Admin order list: `GET /orders` (admin only) shown in a `NavigatorHeaderComponent` and `TableCard`. "View" is a
 * plain link to `admin.php?page=orders&action=edit&id={id}` (a full page load). Orders.tsx routes between this
 * component and OrderEdit.tsx / OrderAdd.tsx from the URL's `action`, `id` and `filter`.
 *
 * Payment Status and Fulfillment Status are independent columns and filters. The status tabs use the real per-status
 * counts from the `X-WP-Count-{status}` headers of `GET /orders`.
 */
export function OrdersList( { filter }: OrdersListProps ) {
	const [ isLoading, setIsLoading ] = useState( false );
	const [ rowIds, setRowIds ] = useState< number[] >( [] );
	const [ rows, setRows ] = useState< TableRow[] >( [] );
	const [ totalRows, setTotalRows ] = useState( 0 );
	const [ categoryCounts, setCategoryCounts ] = useState< CategoryCount[] >( [] );
	const [ statusOrder, setStatusOrder ] = useState< OrderRow | null >( null );
	const [ deleteIds, setDeleteIds ] = useState< number[] >( [] );
	const lastQuery = useRef< QueryProps >( {} );
	// The tab the list opens on: the Draft/Refunds submenus, or a fulfillment status the Dashboard links to (`pending`).
	const initialCategory =
		'refunds' === filter ? 'refunded' : FULFILLMENT_STATUS_OPTIONS.some( ( option ) => option.value === filter ) ? ( filter as string ) : 'all';

	const buildQueryParams = ( query: QueryProps, includePagination: boolean = true ) => {
		const category = query.categoryFilter ?? initialCategory;

		const params: Record< string, unknown > = {
			fulfillment_status:
				'all' === category || 'refunded' === category
					? query.filter?.fulfillment_status || ''
					: category,
			payment_status:
				'refunded' === category ? 'refunded' : query.filter?.payment_status || '',
			search: query.searchValue || '',
			date_from: query.filter?.created_at?.startDate ? pickedDay( query.filter.created_at.startDate ) : '',
			date_to: query.filter?.created_at?.endDate ? pickedDay( query.filter.created_at.endDate ) : '',
		};

		if ( includePagination ) {
			params.page = query.paged || 1;
			params.per_page = query.per_page || 20;
		}

		return params;
	};

	const doRefreshTableData = ( query: QueryProps ) => {
		lastQuery.current = query;
		setIsLoading( true );
		axios
			.get( getApiLink( vulocartLocalizer, 'orders' ), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
				params: buildQueryParams( query ),
			} )
			.then( ( response ) => {
				const items: TableRow[] = response.data || [];

				setRowIds( items.map( ( item ) => Number( item.id ) ) );
				setRows( items );
				setTotalRows( Number( response.headers[ 'x-wp-total' ] ) || 0 );

				const total = Number( response.headers[ 'x-wp-total' ] ) || 0;
				const refunded = Number( response.headers[ 'x-wp-count-refunded' ] ) || 0;

				setCategoryCounts( [
					{ value: 'all', label: __( 'All', 'vulocart' ), count: total },
					...FULFILLMENT_STATUS_OPTIONS.map( ( option ) => ( {
						value: option.value,
						label: option.label,
						count: Number( response.headers[ `x-wp-count-${ option.value }` ] ) || 0,
					} ) ),
					{ value: 'refunded', label: __( 'Refunded', 'vulocart' ), count: refunded },
				] );

				setIsLoading( false );
			} )
			.catch( () => {
				setRows( [] );
				setTotalRows( 0 );
				setIsLoading( false );
			} );
	};

	const extraActions = applyFilters( 'vulocart_order_bulk_actions', [] ) as ExtraBulkAction[];

	const handleBulkAction = ( action: string, selectedIds: number[] ) => {
		if ( ! action || ! selectedIds.length ) {
			return;
		}

		const extra = extraActions.find( ( candidate ) => candidate.value === action );

		if ( extra ) {
			extra.onApply( selectedIds, () => doRefreshTableData( lastQuery.current ) );
			return;
		}

		const [ field, status ] = action.split( ':' );

		if ( 'delete' === field ) {
			setDeleteIds( selectedIds );
			return;
		}

		const endpoint = 'payment' === field ? 'orders/bulk-payment-status' : 'orders/bulk-fulfillment-status';

		axios
			.patch(
				getApiLink( vulocartLocalizer, endpoint ),
				{ ids: selectedIds, status },
				{ headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } }
			)
			.then( ( response ) => {
				const updated = Number( response.data?.updated ) || 0;
				const label = ( 'payment' === field ? PAYMENT_STATUS_OPTIONS : FULFILLMENT_STATUS_OPTIONS ).find( ( option ) => option.value === status )?.label ?? status;

				showToast(
					updated ? 'success' : 'error',
					updated
						? sprintf(
								/* translators: 1: number of orders, 2: "Payment" or "Fulfillment", 3: status. */
								_n( '%1$d order updated: %2$s is now %3$s.', '%1$d orders updated: %2$s is now %3$s.', updated, 'vulocart' ),
								updated,
								'payment' === field ? __( 'Payment', 'vulocart' ) : __( 'Fulfillment', 'vulocart' ),
								label
						  )
						: __( 'No orders were changed.', 'vulocart' )
				);
				doRefreshTableData( lastQuery.current );
			} )
			.catch( ( error ) => showToast( 'error', errorMessageOf( error ) ) );
	};

	const confirmDelete = () => {
		const ids = deleteIds;
		setDeleteIds( [] );

		const headers = { 'X-WP-Nonce': vulocartLocalizer.nonce };
		const request =
			1 === ids.length
				? axios.delete( getApiLink( vulocartLocalizer, `orders/${ ids[ 0 ] }` ), { headers } )
				: axios.delete( getApiLink( vulocartLocalizer, 'orders/bulk-delete' ), { headers, data: { ids } } );

		request
			.then( () => {
				/* translators: %d: number of orders. */
				showToast( 'success', sprintf( _n( '%d order deleted.', '%d orders deleted.', ids.length, 'vulocart' ), ids.length ) );
				doRefreshTableData( lastQuery.current );
			} )
			.catch( ( error ) => showToast( 'error', errorMessageOf( error ) ) );
	};

	/** What a CSV export holds, in plain columns - the table below merges several of these into one cell. */
	const csvHeaders = {
		order_number: { label: __( 'Order', 'vulocart' ) },
		customer_name: { label: __( 'Customer', 'vulocart' ) },
		customer_email: { label: __( 'Email', 'vulocart' ) },
		item_count: { label: __( 'Items', 'vulocart' ) },
		payment_status: { label: __( 'Payment status', 'vulocart' ) },
		fulfillment_status: { label: __( 'Fulfillment status', 'vulocart' ) },
		total: { label: __( 'Total', 'vulocart' ) },
		currency: { label: __( 'Currency', 'vulocart' ) },
		created_at: { label: __( 'Created', 'vulocart' ) },
	};

	const headers = {
		order_number: {
			label: __( 'Order', 'vulocart' ),
			required: true,
			render: ( row?: TableRow ) => {
				if ( ! row ) {
					return null;
				}

				const name = ( row.customer_name as string ) || '';
				const email = ( row.customer_email as string ) || '';
				const who = name || email;

				// Left: who the order is for, as an avatar. Right: order number and the badges - each says what it is,
				// so "Pending" can't be mistaken - then the customer's name, email and the order date.
				return (
					<div className="vulocart-order-cell">
						<AvatarComponent name={ who } />
						<EntityCellComponent
							title={ `#${ row.order_number as string }` }
							href={ `admin.php?page=orders&action=edit&id=${ row.id }` }
							badges={
								<>
									<span className={ `admin-badge ${ FULFILLMENT_BADGE[ String( row.fulfillment_status ) ] ?? 'badge-info' }` }>
										{ optionLabel( FULFILLMENT_STATUS_OPTIONS, String( row.fulfillment_status ) ) }
									</span>
									<span className={ `admin-badge ${ PAYMENT_BADGE[ String( row.payment_status ) ] ?? 'badge-info' }` }>
										{ __( 'Payment:', 'vulocart' ) } { optionLabel( PAYMENT_STATUS_OPTIONS, String( row.payment_status ) ).toLowerCase() }
									</span>
								</>
							}
							details={ [
								...( who ? [ { icon: 'person', text: who } ] : [] ),
								...( name && email ? [ { icon: 'mail', text: email } ] : [] ),
								...( row.created_at ? [ { icon: 'calendar', text: formatWpDate( row.created_at as string ) } ] : [] ),
							] }
						/>
					</div>
				);
			},
		},
		total: {
			label: __( 'Total', 'vulocart' ),
			isNumeric: true,
			render: ( row?: TableRow ) =>
				row && (
					<div className="vulocart-product-cell">
						<span className="vulocart-product-cell-title">{ formatMoney( row ) }</span>
						<span className="desc">
							{ sprintf( /* translators: %d: number of items. */ _n( '%d item', '%d items', Number( row.item_count ) || 0, 'vulocart' ), Number( row.item_count ) || 0 ) }
						</span>
					</div>
				),
		},
		actions: {
			label: __( 'Actions', 'vulocart' ),
			type: 'action' as const,
			actions: [
				{
					label: __( 'View', 'vulocart' ),
					icon: 'eye',
					onClick: ( row: Record< string, unknown > ) => {
						window.location.href = `admin.php?page=orders&action=edit&id=${ row.id }`;
					},
				},
				{
					label: __( 'Update status', 'vulocart' ),
					icon: 'setting',
					onClick: ( row: Record< string, unknown > ) => setStatusOrder( row as unknown as OrderRow ),
				},
				{
					label: __( 'Delete', 'vulocart' ),
					icon: 'delete',
					onClick: ( row: Record< string, unknown > ) => setDeleteIds( [ Number( row.id ) ] ),
				},
			],
		},
	};

	const downloadSelectedCSV = ( selectedIds: number[] ) => {
		const selectedRows = rows.filter( ( row ) => selectedIds.includes( Number( row.id ) ) );
		downloadCSV( csvHeaders, selectedRows, `vulocart-orders-selected-${ new Date().toISOString().slice( 0, 10 ) }.csv` );
	};

	const downloadAllCSV = ( query: QueryProps ) => {
		axios
			.get( getApiLink( vulocartLocalizer, 'orders' ), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
				params: { ...buildQueryParams( query, false ), per_page: 1000 },
			} )
			.then( ( response ) => {
				downloadCSV(
					csvHeaders,
					response.data || [],
					`vulocart-orders-${ new Date().toISOString().slice( 0, 10 ) }.csv`
				);
			} );
	};

	return (
		<ContainerComponent general>
			<ColumnComponent>
				<NavigatorHeaderComponent
					headerIcon="cart"
					headerTitle={ __( 'Orders', 'vulocart' ) }
					headerDescription={ __( 'Fulfil, cancel or refund each order.', 'vulocart' ) }
					buttons={ [
						{
							label: __( 'Export', 'vulocart' ),
							icon: 'download',
							color: 'purple',
							onClick: () => downloadAllCSV( lastQuery.current ),
						},
						{
							label: __( 'Add order', 'vulocart' ),
							icon: 'plus',
							color: '',
							onClick: () => {
								window.location.href = 'admin.php?page=orders&action=add';
							},
						},
					] }
				/>

				<TableCard
					headers={ headers }
					rows={ rows }
					totalRows={ totalRows }
					isLoading={ isLoading }
					onQueryUpdate={ doRefreshTableData }
					ids={ rowIds }
					categoryCounts={ categoryCounts }
					activeCategory={ initialCategory }
					search={ {
						placeholder: __( 'Search order #, email, or name…', 'vulocart' ),
					} }
					filters={ [
						{
							key: 'fulfillment_status',
							label: __( 'Fulfillment status', 'vulocart' ),
							type: 'select',
							size: 4,
							options: FULFILLMENT_STATUS_OPTIONS,
						},
						{
							key: 'payment_status',
							label: __( 'Payment status', 'vulocart' ),
							type: 'select',
							size: 4,
							options: PAYMENT_STATUS_OPTIONS,
						},
						{
							key: 'created_at',
							label: __( 'Created date', 'vulocart' ),
							type: 'date',
							size: 4,
						},
					] }
					bulkActions={ [
						// One "Fulfillment" and one "Payment" menu on the bulk bar.
						...FULFILLMENT_STATUS_OPTIONS.map( ( option ) => ( {
							label: option.label,
							value: `fulfillment:${ option.value }`,
							group: __( 'Fulfillment', 'vulocart' ),
						} ) ),
						...PAYMENT_STATUS_OPTIONS.map( ( option ) => ( {
							label: option.label,
							value: `payment:${ option.value }`,
							group: __( 'Payment', 'vulocart' ),
						} ) ),
						...extraActions.map( ( { label, value } ) => ( { label, value } ) ),
						{ label: __( 'Delete', 'vulocart' ), value: 'delete:confirm' },
					] }
					onBulkActionApply={ ( action: string, selectedIds: number[] ) =>
						handleBulkAction( action, selectedIds )
					}
					onSelectCsvDownloadApply={ downloadSelectedCSV }
					noun={ __( 'orders', 'vulocart' ) }
					emptyState={
						0 === categoryCounts.find( ( count ) => 'all' === count.value )?.count
							? {
									icon: 'order',
									title: __( 'No orders yet', 'vulocart' ),
									description: __( 'Orders show up here the moment a buyer checks out. You can also add one by hand, e.g. for a phone order.', 'vulocart' ),
									actions: [ { label: __( 'Add order', 'vulocart' ), icon: 'plus', href: 'admin.php?page=orders&action=add', primary: true } ],
							  }
							: undefined
					}
				/>
			</ColumnComponent>

			{ statusOrder && (
				<OrderStatusPopup order={ statusOrder } onClose={ () => setStatusOrder( null ) } onSaved={ () => doRefreshTableData( lastQuery.current ) } />
			) }

			<ConfirmPopup
				open={ deleteIds.length > 0 }
				title={ 1 === deleteIds.length ? __( 'Delete order', 'vulocart' ) : __( 'Delete orders', 'vulocart' ) }
				message={ sprintf(
					/* translators: %d: number of orders. */
					_n(
						'Permanently delete this order and its items? This cannot be undone.',
						'Permanently delete %d orders and their items? This cannot be undone.',
						deleteIds.length,
						'vulocart'
					),
					deleteIds.length
				) }
				onConfirm={ confirmDelete }
				onCancel={ () => setDeleteIds( [] ) }
			/>
		</ContainerComponent>
	);
}

export default OrdersList;
