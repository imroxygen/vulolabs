/* global vulocartLocalizer */
import { useEffect, useMemo, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import { ContainerComponent, ColumnComponent, NavigatorHeaderComponent } from '@zyra/components';
import { ButtonInput } from '@zyra/inputs';
import { downloadCsv } from '../../components/ResourceList/ListKit';
import type { ReactNode } from 'react';
import './reports.scss';

/** A report another plugin adds beside Sales, through the `vulocart_reports_views` filter. */
export interface ReportView {
	id: string;
	label: string;
	description: string;
	render: () => ReactNode;
}

type Interval = 'day' | 'week' | 'month';

interface Totals {
	orders: number;
	items: number;
	gross: number;
	discounts: number;
	shipping: number;
	tax: number;
	total: number;
	refunds: number;
	net: number;
	average_order: number;
}

type Point = Totals & { date: string };

interface Report {
	from: string;
	to: string;
	interval: Interval;
	currency: string;
	totals: Totals;
	previous: { from: string; to: string; totals: Totals };
	series: Point[];
	products: { product_id: number; title: string; quantity: number; orders: number; sales: number }[];
	payment_methods: { method: string; orders: number; total: number }[];
	coupons: { code: string; orders: number; discount: number }[];
}

type Preset = '7' | '30' | '90' | 'month' | 'last-month' | 'year' | 'custom';

const PRESETS: { value: Preset; label: string }[] = [
	{ value: '7', label: __( 'Last 7 days', 'vulocart' ) },
	{ value: '30', label: __( 'Last 30 days', 'vulocart' ) },
	{ value: '90', label: __( 'Last 90 days', 'vulocart' ) },
	{ value: 'month', label: __( 'This month', 'vulocart' ) },
	{ value: 'last-month', label: __( 'Last month', 'vulocart' ) },
	{ value: 'year', label: __( 'This year', 'vulocart' ) },
	{ value: 'custom', label: __( 'Custom', 'vulocart' ) },
];

/** A `Y-m-d` day as a Date at local midnight, and back. */
const parse = ( date: string ) => {
	const [ year, month, day ] = date.split( '-' ).map( Number );
	return new Date( year, month - 1, day );
};
const ymd = ( date: Date ) => `${ date.getFullYear() }-${ String( date.getMonth() + 1 ).padStart( 2, '0' ) }-${ String( date.getDate() ).padStart( 2, '0' ) }`;
const addDays = ( date: Date, days: number ) => new Date( date.getFullYear(), date.getMonth(), date.getDate() + days );

/** The dates a preset covers, counted back from the store's today. */
function rangeOf( preset: Preset, today: string ): { from: string; to: string } | null {
	const end = parse( today );

	switch ( preset ) {
		case '7':
		case '30':
		case '90':
			return { from: ymd( addDays( end, 1 - Number( preset ) ) ), to: today };
		case 'month':
			return { from: ymd( new Date( end.getFullYear(), end.getMonth(), 1 ) ), to: today };
		case 'last-month':
			return { from: ymd( new Date( end.getFullYear(), end.getMonth() - 1, 1 ) ), to: ymd( new Date( end.getFullYear(), end.getMonth(), 0 ) ) };
		case 'year':
			return { from: ymd( new Date( end.getFullYear(), 0, 1 ) ), to: today };
		default:
			return null;
	}
}

const money = ( amount: number, currency: string, compact = false ): string => {
	try {
		return new Intl.NumberFormat( undefined, { style: 'currency', currency: currency || 'USD', notation: compact ? 'compact' : 'standard', maximumFractionDigits: compact ? 1 : 2 } ).format( amount );
	} catch {
		return `${ amount.toFixed( 2 ) } ${ currency }`;
	}
};

const shortDate = ( date: string ) => parse( date ).toLocaleDateString( undefined, { month: 'short', day: 'numeric' } );

/** The label of a series point: the day, the week it starts, or the month. */
const periodLabel = ( date: string, interval: Interval ) => {
	if ( 'month' === interval ) {
		return parse( date ).toLocaleDateString( undefined, { month: 'short', year: 'numeric' } );
	}

	return 'week' === interval ? sprintf( /* translators: %s: first day of the week. */ __( 'Week of %s', 'vulocart' ), shortDate( date ) ) : parse( date ).toLocaleDateString( undefined, { weekday: 'short', month: 'short', day: 'numeric' } );
};

/** Change against the period before, as a rounded percentage; null when there is nothing to compare with. */
const delta = ( now: number, before: number ): number | null => {
	if ( ! before ) {
		return now ? null : 0;
	}

	return Math.round( ( ( now - before ) / before ) * 100 );
};

/** A payment method id as a name; orders placed without one (manual orders) say so. */
const methodName = ( method: string ) => {
	const names: Record< string, string > = {
		stripe: 'Stripe',
		paypal: 'PayPal',
		cod: __( 'Cash on delivery', 'vulocart' ),
		bank_transfer: __( 'Bank transfer', 'vulocart' ),
		cheque: __( 'Cheque', 'vulocart' ),
	};

	if ( ! method ) {
		return __( 'Not recorded', 'vulocart' );
	}

	return names[ method ] ?? method.replace( /[_-]+/g, ' ' ).replace( /^\w/, ( letter ) => letter.toUpperCase() );
};

function Kpi( { label, value, now, before, inverse = false }: { label: string; value: string; now: number; before: number; inverse?: boolean } ) {
	const change = delta( now, before );
	const good = null !== change && ( inverse ? change < 0 : change > 0 );
	const bad = null !== change && ( inverse ? change > 0 : change < 0 );

	return (
		<div className="vcr-kpi">
			<span className="vcr-kpi-label">{ label }</span>
			<strong className="vcr-kpi-value vcr-num">{ value }</strong>
			<span className="vcr-kpi-note">
				{ null === change ? __( 'No sales before', 'vulocart' ) : (
					<span className={ good ? 'is-up' : bad ? 'is-down' : '' }>
						{ 0 === change ? __( 'No change', 'vulocart' ) : `${ change > 0 ? '+' : '' }${ change }%` }
					</span>
				) }
			</span>
		</div>
	);
}

/** Net sales per period as bars; the tooltip names the period and its figures. */
function Bars( { series, interval, currency }: { series: Point[]; interval: Interval; currency: string } ) {
	const [ hover, setHover ] = useState< number | null >( null );
	const max = Math.max( ...series.map( ( point ) => point.net ), 0 ) || 1;
	const empty = ! series.some( ( point ) => point.orders > 0 );
	const ticks = series.length > 1 ? [ 0, Math.floor( ( series.length - 1 ) / 2 ), series.length - 1 ] : [ 0 ];

	return (
		<div className="vcr-chart">
			<div className="vcr-bars" role="img" aria-label={ __( 'Net sales per period', 'vulocart' ) } onMouseLeave={ () => setHover( null ) }>
				{ series.map( ( point, index ) => (
					<div key={ point.date } className={ `vcr-bar${ hover === index ? ' is-hover' : '' }` } onMouseEnter={ () => setHover( index ) }>
						<span style={ { height: `${ Math.max( 0, ( point.net / max ) * 100 ) }%` } } />
					</div>
				) ) }
				{ null !== hover && series[ hover ] && (
					<div className="vcr-tip" role="tooltip" style={ { left: `${ ( ( hover + 0.5 ) / series.length ) * 100 }%` } }>
						<span>{ periodLabel( series[ hover ].date, interval ) }</span>
						<strong>{ money( series[ hover ].net, currency ) }</strong>
						<span>{ sprintf( _n( '%d order', '%d orders', series[ hover ].orders, 'vulocart' ), series[ hover ].orders ) }</span>
					</div>
				) }
				{ empty && <div className="vcr-empty">{ __( 'No sales in these dates', 'vulocart' ) }</div> }
			</div>
			<div className="vcr-ticks">
				{ ticks.map( ( index ) => (
					<span key={ index } style={ { left: `${ ( ( index + 0.5 ) / series.length ) * 100 }%` } }>
						{ 'month' === interval ? periodLabel( series[ index ].date, interval ) : shortDate( series[ index ].date ) }
					</span>
				) ) }
			</div>
		</div>
	);
}

/** The buttons that switch between Sales and the reports other plugins add; nothing when there are none. */
function ViewSwitch( { views, current, onChange }: { views: ReportView[]; current: string; onChange: ( id: string ) => void } ) { // eslint-disable-line no-unused-vars -- a parameter name in a type.
	if ( ! views.length ) {
		return null;
	}

	return (
		<div className="vulocart-engine-tabs" role="tablist">
			{ [ { id: '', label: __( 'Sales', 'vulocart' ) }, ...views ].map( ( view ) => (
				<button key={ view.id } type="button" role="tab" aria-selected={ view.id === current } className={ view.id === current ? 'is-active' : '' } onClick={ () => onChange( view.id ) }>
					{ view.label }
				</button>
			) ) }
		</div>
	);
}

/** VuloCart → Reports: the sales report, or one that another plugin adds. */
export function ReportsPage() {
	const views = useMemo( () => applyFilters( 'vulocart_reports_views', [] ) as ReportView[], [] );
	const [ current, setCurrent ] = useState( '' );
	const view = views.find( ( { id } ) => id === current );
	const viewSwitch = <ViewSwitch views={ views } current={ current } onChange={ setCurrent } />;

	if ( ! view ) {
		return <SalesReport viewSwitch={ viewSwitch } />;
	}

	return (
		<ContainerComponent general>
			<ColumnComponent>
				<NavigatorHeaderComponent headerIcon="analytics" headerTitle={ view.label } headerDescription={ view.description } />
				<div className="vcr">
					{ viewSwitch }
					{ view.render() }
				</div>
			</ColumnComponent>
		</ContainerComponent>
	);
}

/**
 * Sales for any dates, by day, week or month, against the period just before, with what sold,
 * how it was paid and which coupons were used. Backed by `GET /reports/sales` (RestAPI\Controllers\Reports); the
 * period table downloads as CSV.
 */
function SalesReport( { viewSwitch }: { viewSwitch: ReactNode } ) {
	const [ preset, setPreset ] = useState< Preset >( '30' );
	const [ range, setRange ] = useState< { from: string; to: string } | null >( null );
	const [ interval, setIntervalChoice ] = useState< Interval | '' >( '' );
	const [ today, setToday ] = useState< string | null >( null );
	const [ report, setReport ] = useState< Report | null >( null );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState< string | null >( null );

	useEffect( () => {
		setLoading( true );
		setError( null );

		axios
			.get< Report >( getApiLink( vulocartLocalizer, 'reports/sales' ), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
				params: { ...( range ?? {} ), ...( interval ? { interval } : {} ) },
			} )
			.then( ( { data } ) => {
				setReport( data );
				// The first answer (no dates sent) ends on the store's today, which the presets count back from.
				setToday( ( current ) => current ?? data.to );
			} )
			.catch( ( failure ) => setError( failure?.response?.data?.message ?? __( 'The report could not be loaded.', 'vulocart' ) ) )
			.finally( () => setLoading( false ) );
	}, [ range, interval ] );

	const choosePreset = ( value: Preset ) => {
		setPreset( value );

		if ( 'custom' !== value && today ) {
			setRange( rangeOf( value, today ) );
		}
	};

	const currency = report?.currency ?? 'USD';
	const totals = report?.totals;
	const before = report?.previous.totals;

	const exportCsv = () => {
		if ( ! report ) {
			return;
		}

		const amount = ( key: keyof Totals ) => ( { label: '', value: ( row: Point ) => row[ key ].toFixed( 2 ) } );

		downloadCsv(
			{
				date: { label: __( 'Period', 'vulocart' ), value: ( row ) => row.date },
				orders: { label: __( 'Orders', 'vulocart' ), value: ( row ) => row.orders },
				items: { label: __( 'Items sold', 'vulocart' ), value: ( row ) => row.items },
				gross: { ...amount( 'gross' ), label: __( 'Gross sales', 'vulocart' ) },
				discounts: { ...amount( 'discounts' ), label: __( 'Discounts', 'vulocart' ) },
				shipping: { ...amount( 'shipping' ), label: __( 'Shipping', 'vulocart' ) },
				tax: { ...amount( 'tax' ), label: __( 'Tax', 'vulocart' ) },
				total: { ...amount( 'total' ), label: __( 'Total sales', 'vulocart' ) },
				refunds: { ...amount( 'refunds' ), label: __( 'Refunds', 'vulocart' ) },
				net: { ...amount( 'net' ), label: __( 'Net sales', 'vulocart' ) },
			},
			report.series,
			`vulocart-sales-${ report.from }-to-${ report.to }`
		);
	};

	const comparing = useMemo(
		() => ( report ? sprintf( /* translators: 1: first day, 2: last day. */ __( 'Compared with %1$s – %2$s', 'vulocart' ), shortDate( report.previous.from ), shortDate( report.previous.to ) ) : '' ),
		[ report ]
	);

	return (
		<ContainerComponent general>
			<ColumnComponent>
				<NavigatorHeaderComponent
					headerIcon="analytics"
					headerTitle={ __( 'Reports', 'vulocart' ) }
					headerDescription={ __( 'Sales for any dates, by day, week or month: what sold, how it was paid and which coupons were used.', 'vulocart' ) }
					headerCustomContent={ report && report.totals.orders > 0 ? <ButtonInput buttons={ [ { text: __( 'Export CSV', 'vulocart' ), icon: 'download', color: 'purple', onClick: exportCsv } ] } /> : undefined }
				/>

				<div className={ `vcr${ loading ? ' is-loading' : '' }` }>
					{ viewSwitch }
					<div className="vcr-controls">
						<label>
							<span>{ __( 'Dates', 'vulocart' ) }</span>
							<select value={ preset } onChange={ ( event ) => choosePreset( event.target.value as Preset ) } disabled={ ! today }>
								{ PRESETS.map( ( option ) => (
									<option key={ option.value } value={ option.value }>{ option.label }</option>
								) ) }
							</select>
						</label>
						{ 'custom' === preset && report && (
							<>
								<label>
									<span>{ __( 'From', 'vulocart' ) }</span>
									<input type="date" value={ range?.from ?? report.from } max={ today ?? undefined } onChange={ ( event ) => event.target.value && setRange( { from: event.target.value, to: range?.to ?? report.to } ) } />
								</label>
								<label>
									<span>{ __( 'To', 'vulocart' ) }</span>
									<input type="date" value={ range?.to ?? report.to } max={ today ?? undefined } onChange={ ( event ) => event.target.value && setRange( { from: range?.from ?? report.from, to: event.target.value } ) } />
								</label>
							</>
						) }
						<label>
							<span>{ __( 'Show by', 'vulocart' ) }</span>
							<select value={ interval || report?.interval || 'day' } onChange={ ( event ) => setIntervalChoice( event.target.value as Interval ) }>
								<option value="day">{ __( 'Day', 'vulocart' ) }</option>
								<option value="week">{ __( 'Week', 'vulocart' ) }</option>
								<option value="month">{ __( 'Month', 'vulocart' ) }</option>
							</select>
						</label>
						{ report && <span className="vcr-compare">{ comparing }</span> }
					</div>

					{ error && <div className="vcr-card vcr-error" role="alert">{ error }</div> }

					{ report && totals && before && (
						<>
							<div className="vcr-card">
								<div className="vcr-kpis">
									<Kpi label={ __( 'Net sales', 'vulocart' ) } value={ money( totals.net, currency ) } now={ totals.net } before={ before.net } />
									<Kpi label={ __( 'Orders', 'vulocart' ) } value={ String( totals.orders ) } now={ totals.orders } before={ before.orders } />
									<Kpi label={ __( 'Average order', 'vulocart' ) } value={ money( totals.average_order, currency ) } now={ totals.average_order } before={ before.average_order } />
									<Kpi label={ __( 'Items sold', 'vulocart' ) } value={ String( totals.items ) } now={ totals.items } before={ before.items } />
								</div>
								<Bars series={ report.series } interval={ report.interval } currency={ currency } />
							</div>

							<div className="vcr-card">
								<div className="vcr-head">
									<h2>{ __( 'Sales summary', 'vulocart' ) }</h2>
								</div>
								<dl className="vcr-summary">
									<div><dt>{ __( 'Gross sales', 'vulocart' ) }</dt><dd className="vcr-num">{ money( totals.gross, currency ) }</dd></div>
									<div><dt>{ __( 'Discounts', 'vulocart' ) }</dt><dd className="vcr-num">{ totals.discounts > 0 ? `−${ money( totals.discounts, currency ) }` : money( 0, currency ) }</dd></div>
									<div><dt>{ __( 'Shipping', 'vulocart' ) }</dt><dd className="vcr-num">{ money( totals.shipping, currency ) }</dd></div>
									<div><dt>{ __( 'Tax', 'vulocart' ) }</dt><dd className="vcr-num">{ money( totals.tax, currency ) }</dd></div>
									<div className="is-sub"><dt>{ __( 'Total sales', 'vulocart' ) }</dt><dd className="vcr-num">{ money( totals.total, currency ) }</dd></div>
									<div><dt>{ __( 'Refunds', 'vulocart' ) }</dt><dd className="vcr-num">{ totals.refunds > 0 ? `−${ money( totals.refunds, currency ) }` : money( 0, currency ) }</dd></div>
									<div className="is-total"><dt>{ __( 'Net sales', 'vulocart' ) }</dt><dd className="vcr-num">{ money( totals.net, currency ) }</dd></div>
								</dl>
							</div>

							<div className="vcr-grid">
								<div className="vcr-card">
									<div className="vcr-head">
										<h2>{ __( 'Top products', 'vulocart' ) }</h2>
									</div>
									{ report.products.length > 0 ? (
										<table className="vcr-table">
											<thead>
												<tr>
													<th>{ __( 'Product', 'vulocart' ) }</th>
													<th className="is-num">{ __( 'Sold', 'vulocart' ) }</th>
													<th className="is-num">{ __( 'Sales', 'vulocart' ) }</th>
												</tr>
											</thead>
											<tbody>
												{ report.products.slice( 0, 10 ).map( ( product ) => (
													<tr key={ product.product_id }>
														<td><a href={ `admin.php?page=products&action=edit&id=${ product.product_id }` }>{ product.title }</a></td>
														<td className="is-num">{ product.quantity }</td>
														<td className="is-num">{ money( product.sales, currency ) }</td>
													</tr>
												) ) }
											</tbody>
										</table>
									) : <p className="vcr-none">{ __( 'Nothing sold in these dates.', 'vulocart' ) }</p> }
								</div>

								<div className="vcr-card">
									<div className="vcr-head">
										<h2>{ __( 'Payment methods', 'vulocart' ) }</h2>
									</div>
									{ report.payment_methods.length > 0 ? (
										<table className="vcr-table">
											<thead>
												<tr>
													<th>{ __( 'Method', 'vulocart' ) }</th>
													<th className="is-num">{ __( 'Orders', 'vulocart' ) }</th>
													<th className="is-num">{ __( 'Total', 'vulocart' ) }</th>
												</tr>
											</thead>
											<tbody>
												{ report.payment_methods.map( ( row ) => (
													<tr key={ row.method }>
														<td>{ methodName( row.method ) }</td>
														<td className="is-num">{ row.orders }</td>
														<td className="is-num">{ money( row.total, currency ) }</td>
													</tr>
												) ) }
											</tbody>
										</table>
									) : <p className="vcr-none">{ __( 'No payments in these dates.', 'vulocart' ) }</p> }

									<div className="vcr-head">
										<h2>{ __( 'Coupons', 'vulocart' ) }</h2>
									</div>
									{ report.coupons.length > 0 ? (
										<table className="vcr-table">
											<thead>
												<tr>
													<th>{ __( 'Code', 'vulocart' ) }</th>
													<th className="is-num">{ __( 'Orders', 'vulocart' ) }</th>
													<th className="is-num">{ __( 'Discount', 'vulocart' ) }</th>
												</tr>
											</thead>
											<tbody>
												{ report.coupons.map( ( row ) => (
													<tr key={ row.code }>
														<td><code>{ row.code }</code></td>
														<td className="is-num">{ row.orders }</td>
														<td className="is-num">{ money( row.discount, currency ) }</td>
													</tr>
												) ) }
											</tbody>
										</table>
									) : <p className="vcr-none">{ __( 'No coupons used in these dates.', 'vulocart' ) }</p> }
								</div>
							</div>

							<div className="vcr-card">
								<div className="vcr-head">
									<h2>{ __( 'By period', 'vulocart' ) }</h2>
								</div>
								<div className="vcr-scroll">
									<table className="vcr-table">
										<thead>
											<tr>
												<th>{ __( 'Period', 'vulocart' ) }</th>
												<th className="is-num">{ __( 'Orders', 'vulocart' ) }</th>
												<th className="is-num">{ __( 'Items', 'vulocart' ) }</th>
												<th className="is-num">{ __( 'Gross', 'vulocart' ) }</th>
												<th className="is-num">{ __( 'Discounts', 'vulocart' ) }</th>
												<th className="is-num">{ __( 'Shipping', 'vulocart' ) }</th>
												<th className="is-num">{ __( 'Tax', 'vulocart' ) }</th>
												<th className="is-num">{ __( 'Refunds', 'vulocart' ) }</th>
												<th className="is-num">{ __( 'Net', 'vulocart' ) }</th>
											</tr>
										</thead>
										<tbody>
											{ [ ...report.series ].reverse().map( ( row ) => (
												<tr key={ row.date } className={ row.orders ? '' : 'is-quiet' }>
													<td>{ periodLabel( row.date, report.interval ) }</td>
													<td className="is-num">{ row.orders }</td>
													<td className="is-num">{ row.items }</td>
													<td className="is-num">{ money( row.gross, currency ) }</td>
													<td className="is-num">{ money( row.discounts, currency ) }</td>
													<td className="is-num">{ money( row.shipping, currency ) }</td>
													<td className="is-num">{ money( row.tax, currency ) }</td>
													<td className="is-num">{ money( row.refunds, currency ) }</td>
													<td className="is-num"><strong>{ money( row.net, currency ) }</strong></td>
												</tr>
											) ) }
										</tbody>
									</table>
								</div>
							</div>

							<p className="vcr-foot">
								{ __( 'Sales are paid orders, counted on the day they were placed (store time). Refunds count against the order they belong to. Discounts include coupons and anything else that lowered an order total.', 'vulocart' ) }
							</p>
						</>
					) }
				</div>
			</ColumnComponent>
		</ContainerComponent>
	);
}

export default ReportsPage;
