import { __, sprintf } from '@wordpress/i18n';

/** The sales report as `GET /reports/sales` returns it (RestAPI\Controllers\Reports), and how its figures are written. */
export type Interval = 'day' | 'week' | 'month';

export interface Totals {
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

export type Point = Totals & {
	date: string;
	/** Net sales of the same days in the period before. */
	previous_net: number;
};

export interface ProductRow {
	product_id: number;
	title: string;
	quantity: number;
	orders: number;
	sales: number;
	previous_quantity: number;
	previous_sales: number;
	/** Units left now; null when nothing limits it. */
	stock: number | null;
}

export interface Report {
	today: string;
	from: string;
	to: string;
	interval: Interval;
	currency: string;
	totals: Totals;
	previous: { from: string; to: string; totals: Totals };
	series: Point[];
	products: ProductRow[];
	/** The products that lost the most sales against the period before. */
	slipping: ProductRow[];
	/** `returning_share`: the percentage of product sales that returning customers brought. */
	customers: { buyers: number; returning: number; returning_share: number };
	payment_methods: { method: string; orders: number; total: number }[];
	coupons: { code: string; orders: number; sales: number; discount: number }[];
	/** The day of the latest sale, when these dates have none. */
	last_sale: string | null;
}

/** A `Y-m-d` day as a Date at local midnight, and back. */
export const parse = ( date: string ) => {
	const [ year, month, day ] = date.split( '-' ).map( Number );
	return new Date( year, month - 1, day );
};
export const ymd = ( date: Date ) => `${ date.getFullYear() }-${ String( date.getMonth() + 1 ).padStart( 2, '0' ) }-${ String( date.getDate() ).padStart( 2, '0' ) }`;
export const addDays = ( date: Date, days: number ) => new Date( date.getFullYear(), date.getMonth(), date.getDate() + days );

/** How many days the report covers. */
export const daysIn = ( report: Report ) => Math.round( ( parse( report.to ).getTime() - parse( report.from ).getTime() ) / 86400000 ) + 1;

/** An amount; `whole` leaves the cents off from 1,000 on, `compact` is for a chart's axis. */
export const money = ( amount: number, currency: string, style: 'full' | 'whole' | 'compact' = 'full' ): string => {
	const digits = 'compact' === style ? 1 : 'whole' === style && Math.abs( amount ) >= 1000 ? 0 : undefined;

	try {
		return new Intl.NumberFormat( undefined, {
			style: 'currency',
			currency: currency || 'USD',
			notation: 'compact' === style ? 'compact' : 'standard',
			...( undefined === digits ? {} : { minimumFractionDigits: 0, maximumFractionDigits: digits } ),
		} ).format( amount );
	} catch {
		return `${ amount.toFixed( 2 ) } ${ currency }`;
	}
};

/** `Dec 24`, with the year when it is not this one. */
export const shortDate = ( date: string ) =>
	parse( date ).toLocaleDateString( undefined, { month: 'short', day: 'numeric', ...( parse( date ).getFullYear() === new Date().getFullYear() ? {} : { year: 'numeric' } ) } );

/** The label of a series point: the day, the week it starts, or the month. */
export const periodLabel = ( date: string, interval: Interval ) => {
	if ( 'month' === interval ) {
		return parse( date ).toLocaleDateString( undefined, { month: 'short', year: 'numeric' } );
	}

	return 'week' === interval
		? sprintf( /* translators: %s: first day of the week. */ __( 'Week of %s', 'vulocart' ), shortDate( date ) )
		: parse( date ).toLocaleDateString( undefined, { weekday: 'short', month: 'short', day: 'numeric' } );
};

/** Change against the period before, as a rounded percentage; null when there was nothing before. */
export const change = ( now: number, before: number ): number | null => {
	if ( ! before ) {
		return now ? null : 0;
	}

	return Math.round( ( ( now - before ) / before ) * 100 );
};

/** `+18%`, `−4%`, `0%`. */
export const percent = ( value: number ) => `${ value > 0 ? '+' : value < 0 ? '−' : '' }${ Math.abs( value ) }%`;

/** What part one amount is of another, as a whole percentage. */
export const share = ( part: number, whole: number ) => ( whole > 0 ? Math.round( ( part / whole ) * 100 ) : 0 );
