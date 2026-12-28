import { __, _n, sprintf } from '@wordpress/i18n';
import { change, daysIn, money, share, type ProductRow, type Report } from './report';

/** Below this many orders a change says little: one order more or less moves every figure. */
const ENOUGH_ORDERS = 5;
/** Days of stock left at which a product is worth reordering. */
const RUNS_OUT_WITHIN = 14;
/** Most things to act on at once. */
const MOST = 4;

export interface Verdict {
	title: string;
	reason: string;
	tone: 'up' | 'down' | '';
}

/** What each part of the change did to net sales. The three add up to the whole change. */
export interface Effects {
	orders: number;
	average: number;
	refunds: number;
}

/** Null when there were no sales before to compare with. */
export function effectsOf( { totals: now, previous }: Report ): Effects | null {
	const before = previous.totals;

	if ( ! before.orders || ! now.orders ) {
		return null;
	}

	const orders = ( now.orders - before.orders ) * ( before.total / before.orders );

	return { orders, average: now.total - before.total - orders, refunds: before.refunds - now.refunds };
}

/** The report in one line, with the main reason behind it. */
export function verdictOf( report: Report ): Verdict {
	const { totals: now, currency } = report;
	const before = report.previous.totals;
	const effects = effectsOf( report );
	const moved = change( now.net, before.net );

	if ( ! effects || null === moved ) {
		return {
			title: sprintf( /* translators: 1: amount, 2: number of orders. */ _n( '%1$s in net sales from %2$d order', '%1$s in net sales from %2$d orders', now.orders, 'vulocart' ), money( now.net, currency, 'whole' ), now.orders ),
			reason: __( 'There were no sales in the period before to compare with.', 'vulocart' ),
			tone: '',
		};
	}

	if ( Math.abs( moved ) < 3 ) {
		return {
			title: __( 'Net sales held steady', 'vulocart' ),
			reason: sprintf( /* translators: 1: amount now, 2: amount before. */ __( '%1$s, against %2$s in the period before.', 'vulocart' ), money( now.net, currency, 'whole' ), money( before.net, currency, 'whole' ) ),
			tone: '',
		};
	}

	const up = moved > 0;
	const [ main ] = ( Object.entries( effects ) as [ keyof Effects, number ][] ).sort( ( a, b ) => ( up ? b[ 1 ] - a[ 1 ] : a[ 1 ] - b[ 1 ] ) )[ 0 ];
	const reasons = {
		orders: sprintf(
			up
				? /* translators: 1: orders now, 2: orders before. */ __( 'Mostly because you had more orders: %1$d, up from %2$d.', 'vulocart' )
				: /* translators: 1: orders now, 2: orders before. */ __( 'Mostly because you had fewer orders: %1$d, down from %2$d.', 'vulocart' ),
			now.orders,
			before.orders
		),
		average: sprintf(
			up
				? /* translators: 1: amount now, 2: amount before. */ __( 'Mostly because customers spent more per order: %1$s, up from %2$s.', 'vulocart' )
				: /* translators: 1: amount now, 2: amount before. */ __( 'Mostly because customers spent less per order: %1$s, down from %2$s.', 'vulocart' ),
			money( now.average_order, currency ),
			money( before.average_order, currency )
		),
		refunds: sprintf(
			up
				? /* translators: 1: amount now, 2: amount before. */ __( 'Mostly because you refunded less: %1$s, down from %2$s.', 'vulocart' )
				: /* translators: 1: amount now, 2: amount before. */ __( 'Mostly because you refunded more: %1$s, up from %2$s.', 'vulocart' ),
			money( now.refunds, currency ),
			money( before.refunds, currency )
		),
	};

	return {
		title: sprintf( up ? /* translators: %d: percentage. */ __( 'Net sales are up %d%%', 'vulocart' ) : /* translators: %d: percentage. */ __( 'Net sales are down %d%%', 'vulocart' ), Math.abs( moved ) ),
		reason: reasons[ main ],
		tone: up ? 'up' : 'down',
	};
}

/**
 * In how many days a product sells out at the pace of these dates. Null when stock is not counted, too little sold to
 * know the pace, or the dates ended before today (the pace may be another one by now).
 */
export function daysLeft( product: ProductRow, report: Report ): number | null {
	if ( null === product.stock || product.quantity < 3 || report.to !== report.today ) {
		return null;
	}

	return Math.floor( product.stock / ( product.quantity / daysIn( report ) ) );
}

export interface Action {
	key: string;
	tone: 'is-good' | 'is-wait' | 'is-bad';
	title: string;
	detail: string;
	link: string;
	href: string;
}

const editProduct = ( { product_id: id }: ProductRow ) => `admin.php?page=products&action=edit&id=${ id }`;

/** What in this report asks for a decision, the most pressing first. */
export function actionsFor( report: Report ): Action[] {
	const { totals: now, currency, products } = report;
	const before = report.previous.totals;
	const actions: Action[] = [];

	// Stock: what sells and is, or soon will be, gone.
	products
		.map( ( product ) => ( { product, days: daysLeft( product, report ) } ) )
		.filter( ( entry ): entry is { product: ProductRow; days: number } => null !== entry.days && entry.days <= RUNS_OUT_WITHIN )
		.sort( ( a, b ) => a.days - b.days || b.product.sales - a.product.sales )
		.slice( 0, 2 )
		.forEach( ( { product, days } ) => {
			const soldOut = 0 === product.stock;

			actions.push( {
				key: `stock-${ product.product_id }`,
				tone: soldOut ? 'is-bad' : 'is-wait',
				title: soldOut
					? sprintf( /* translators: %s: product. */ __( '%s is sold out', 'vulocart' ), product.title )
					: days < 1
					? sprintf( /* translators: %s: product. */ __( '%s runs out within a day', 'vulocart' ), product.title )
					: sprintf( /* translators: 1: product, 2: days. */ _n( '%1$s runs out in about %2$d day', '%1$s runs out in about %2$d days', days, 'vulocart' ), product.title, days ),
				detail: soldOut
					? sprintf( /* translators: %s: amount. */ __( 'It brought in %s in these dates.', 'vulocart' ), money( product.sales, currency ) )
					: sprintf( /* translators: 1: units left, 2: units sold. */ __( '%1$d left, %2$d sold in these dates.', 'vulocart' ), product.stock, product.quantity ),
				link: __( 'Restock', 'vulocart' ),
				href: editProduct( product ),
			} );
		} );

	if ( now.orders < ENOUGH_ORDERS || before.orders < ENOUGH_ORDERS ) {
		return actions;
	}

	// The product that lost most, unless being sold out already explains it.
	const lost = report.slipping.find(
		( product ) => product.previous_quantity >= 3 && product.sales <= product.previous_sales * 0.7 && ! actions.some( ( { key } ) => key === `stock-${ product.product_id }` )
	);

	if ( lost ) {
		actions.push( {
			key: `lost-${ lost.product_id }`,
			tone: 'is-bad',
			title: sprintf( /* translators: 1: product, 2: amount. */ __( '%1$s sold %2$s less', 'vulocart' ), lost.title, money( lost.previous_sales - lost.sales, currency, 'whole' ) ),
			detail: 0 === lost.stock
				? __( 'It is sold out.', 'vulocart' )
				: sprintf( /* translators: 1: units sold now, 2: units sold before. */ __( '%1$d sold, %2$d before. Check its price, photos and place in the shop.', 'vulocart' ), lost.quantity, lost.previous_quantity ),
			link: 0 === lost.stock ? __( 'Restock', 'vulocart' ) : __( 'Open product', 'vulocart' ),
			href: editProduct( lost ),
		} );
	}

	const refunded = share( now.refunds, now.total );
	const refundedBefore = share( before.refunds, before.total );

	if ( refunded >= 5 && refunded > refundedBefore ) {
		actions.push( {
			key: 'refunds',
			tone: 'is-bad',
			title: sprintf( /* translators: %d: percentage. */ __( 'Refunds took %d%% of sales', 'vulocart' ), refunded ),
			detail: sprintf( /* translators: 1: amount, 2: percentage before. */ __( '%1$s went back to customers. Before, it was %2$d%%.', 'vulocart' ), money( now.refunds, currency ), refundedBefore ),
			link: __( 'See orders', 'vulocart' ),
			href: 'admin.php?page=orders',
		} );
	}

	const discounted = share( now.discounts, now.gross );
	const discountedBefore = share( before.discounts, before.gross );

	if ( discounted >= 15 && discounted > discountedBefore ) {
		actions.push( {
			key: 'discounts',
			tone: 'is-wait',
			title: sprintf( /* translators: %d: percentage. */ __( 'Discounts took %d%% of product sales', 'vulocart' ), discounted ),
			detail: sprintf( /* translators: 1: amount, 2: percentage before. */ __( '%1$s given away. Before, it was %2$d%%.', 'vulocart' ), money( now.discounts, currency ), discountedBefore ),
			link: __( 'See coupons', 'vulocart' ),
			href: 'admin.php?page=marketing&view=coupons',
		} );
	}

	const rising = products
		.filter( ( product ) => product.quantity >= 5 && product.sales >= product.previous_sales * 1.5 && ! actions.some( ( { key } ) => key === `stock-${ product.product_id }` ) )
		.sort( ( a, b ) => b.sales - b.previous_sales - ( a.sales - a.previous_sales ) )[ 0 ];

	if ( rising ) {
		actions.push( {
			key: `rising-${ rising.product_id }`,
			tone: 'is-good',
			title: sprintf( /* translators: 1: product, 2: amount. */ __( '%1$s sold %2$s more', 'vulocart' ), rising.title, money( rising.sales - rising.previous_sales, currency, 'whole' ) ),
			detail: sprintf( /* translators: 1: units sold now, 2: units sold before. */ __( '%1$d sold, %2$d before. Show it where more people see it.', 'vulocart' ), rising.quantity, rising.previous_quantity ),
			link: __( 'Open product', 'vulocart' ),
			href: editProduct( rising ),
		} );
	}

	return actions.slice( 0, MOST );
}

/** Why there is nothing to act on. */
export const quietText = ( report: Report ): string =>
	report.totals.orders < ENOUGH_ORDERS || report.previous.totals.orders < ENOUGH_ORDERS
		? __( 'Too few orders to spot a pattern yet. Pick longer dates, or look again when there are more.', 'vulocart' )
		: __( 'Nothing stands out: no product about to run out, and no unusual drop, refunds or discounts.', 'vulocart' );
