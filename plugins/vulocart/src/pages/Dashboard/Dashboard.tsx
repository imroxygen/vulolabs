/* global vulocartLocalizer */
import { createInterpolateElement, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import type { MouseEvent, ReactNode } from 'react';
import { __, sprintf, _n } from '@wordpress/i18n';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import { PopupComponent } from '@zyra/components';
import { formatWpDate } from '../../services/formatWpDate';
import { ModuleRequired, type EngineView } from '../../components/EngineScreen/EngineScreen';
import { proLocked } from '../../components/Popup/ProSample';
import Popup from '../../components/Popup/Popup';
import { MigrationCard } from '../../components/Migration/MigrationCard';
import './dashboard.scss';

interface Period {
	revenue: number;
	orders: number;
	paid_orders: number;
	order_value: number;
	new_customers: number;
}

type Point = { date: string; revenue: number; orders: number };

interface Summary {
	range: number;
	currency: string;
	current: Period;
	previous: Period;
	series: Point[];
	/** The range before, day for day (older servers leave it out). */
	prev_series?: Point[];
	/** Paid revenue this month so far, last month to the same day and in full, and the days left this month. */
	month?: { revenue: number; previous_to_date: number; previous_total: number; days_left: number };
	attention: { to_fulfill: number; unpaid: number; pending_reviews: number; low_stock: number; out_of_stock: number };
	recent_orders: {
		id: number;
		order_number: string;
		customer: string;
		total: number;
		currency: string | null;
		payment_status: string;
		fulfillment_status: string;
		created_at: string;
	}[];
	/** `stock` is null when the product doesn't track stock. */
	top_products: { product_id: number; title: string; quantity: number; revenue: number; stock: number | null }[];
	low_stock: { id: number; title: string; sku: string | null; quantity: number }[];
	/** Product count, the low-stock threshold, and the catalogue gaps that cost sales. */
	catalog: { products: number; threshold: number; drafts: number; no_price: number; no_image: number };
	/** Paid orders to ship and unpaid orders, oldest first (5 each). */
	queue: { to_ship: Summary[ 'recent_orders' ]; unpaid: Summary[ 'recent_orders' ] };
	unpaid_value: number;
	last_order_at: string | null;
	/** People who bought in the range, and how many of them had bought before it. */
	customers: { buyers: number; returning: number };
	/** Ids of the payment methods checkout offers right now. */
	payments: string[];
	/** Whether the setup wizard was finished. */
	setup_done?: boolean;
}

const RANGES = [
	{ value: 7, label: __( '7d', 'vulocart' ), title: __( 'Last 7 days', 'vulocart' ) },
	{ value: 30, label: __( '30d', 'vulocart' ), title: __( 'Last 30 days', 'vulocart' ) },
	{ value: 90, label: __( '90d', 'vulocart' ), title: __( 'Last 90 days', 'vulocart' ) },
];

const RANGE_KEY = 'vulocart_dashboard_range';

/** What shows under the overview while vulocart-pro's Analytics module isn't there (ModuleRequired's card). */
const ANALYTICS_VIEW: EngineView = {
	title: __( 'Store insights', 'vulocart' ),
	description: __( 'Conversion, lifetime value, retention, checkout funnel, abandoned carts, top customers, AI insights and stock forecasts.', 'vulocart' ),
	icon: 'analytics',
	module: 'analytics',
	pro: true,
};

/** An order waiting this long is overdue: it moves to the top of To do, on a red tint. */
const LATE_HOURS = 48;

/** Offline methods the Payment module ships; anything else (Stripe, PayPal…) takes payment online. */
const OFFLINE_METHODS = [ 'manual', 'bank-transfer', 'cash-on-delivery' ];

/** Soft backgrounds for initials and product tiles: colour in surfaces, never in buttons. */
const PASTELS = [
	[ '#efe9fe', '#5007aa' ],
	[ '#e3f4ea', '#12804a' ],
	[ '#fdf0dc', '#b45309' ],
	[ '#e5eefc', '#1d6fd6' ],
	[ '#fde8ee', '#b4235a' ],
];

/** Reads the chosen reporting range (in days) from localStorage, defaulting to 30. */
const readRange = (): number => {
	try {
		const stored = Number( window.localStorage.getItem( RANGE_KEY ) );
		return RANGES.some( ( range ) => range.value === stored ) ? stored : 30;
	} catch {
		return 30;
	}
};

/** Returns "Good morning", "Good afternoon" or "Good evening" for the current hour. */
const greeting = (): string => {
	const hour = new Date().getHours();

	if ( hour < 12 ) {
		return __( 'Good morning', 'vulocart' );
	}

	return hour < 18 ? __( 'Good afternoon', 'vulocart' ) : __( 'Good evening', 'vulocart' );
};

/**
 * Formats an amount as currency (optionally compact, such as 1.2K); falls back to a plain number for an unknown
 * currency.
 */
const money = ( amount: number, currency: string, compact = false ): string => {
	try {
		return new Intl.NumberFormat( undefined, {
			style: 'currency',
			currency: currency || 'USD',
			notation: compact ? 'compact' : 'standard',
			maximumFractionDigits: compact ? 1 : 2,
		} ).format( amount );
	} catch {
		return `${ amount.toFixed( 2 ) } ${ currency }`;
	}
};

/** Change against the previous range, as a rounded percentage; null when there is nothing to compare with. */
const delta = ( now: number, before: number ): number | null => {
	if ( ! before ) {
		return now ? null : 0;
	}

	return Math.round( ( ( now - before ) / before ) * 100 );
};

/** A `Y-m-d` day (site time) as a Date at local midnight. */
const day = ( date: string ): Date => new Date( `${ date }T00:00:00` );

/** A UTC `Y-m-d H:i:s` timestamp as a Date. */
const utc = ( stamp: string ): Date => new Date( `${ stamp.replace( ' ', 'T' ) }Z` );

/** "Mar 4". */
const shortDate = ( date: Date ): string => date.toLocaleDateString( undefined, { month: 'short', day: 'numeric' } );

/** How long ago a UTC `Y-m-d H:i:s` timestamp was, in hours. */
const waitedHours = ( createdAt: string ): number => Math.max( 0, ( Date.now() - utc( createdAt ).getTime() ) / 3600000 );

/** "5 min", "3 h" or "36 days": how long something has been waiting. */
const waitedLabel = ( hours: number ): string => {
	if ( hours < 1 ) {
		return sprintf( /* translators: %d: minutes. */ __( '%d min', 'vulocart' ), Math.max( 1, Math.floor( hours * 60 ) ) );
	}

	if ( hours < 24 ) {
		return sprintf( /* translators: %d: hours. */ __( '%d h', 'vulocart' ), Math.floor( hours ) );
	}

	const days = Math.floor( hours / 24 );

	return sprintf( /* translators: %d: days. */ _n( '%d day', '%d days', days, 'vulocart' ), days );
};

/** "12 min ago" today, "Nov 18" before that. */
const when = ( stamp: string ): string => {
	const hours = waitedHours( stamp );

	return hours < 24 ? sprintf( /* translators: %s: a duration such as "5 min". */ __( '%s ago', 'vulocart' ), waitedLabel( hours ) ) : shortDate( utc( stamp ) );
};

/** Initials for an avatar: "Ada Lovelace" → "AL", "guest@example.com" → "G". */
const initials = ( name: string ): string =>
	name
		.split( /[\s@.]+/ )
		.filter( Boolean )
		.slice( 0, 2 )
		.map( ( part ) => part[ 0 ].toUpperCase() )
		.join( '' ) || '?';

/** Removes angle brackets so a customer or product name can't be read as markup by createInterpolateElement. */
const plain = ( text: string ): string => text.replace( /[<>]/g, '' );

/** A sentence with one bold part: `<b>…</b>` in the translated string. */
const bold = ( text: string ): ReactNode => createInterpolateElement( text, { b: <b /> } );

/** The payment status as a dot colour and a word. */
const paymentState = ( status: string ): [ string, string ] => {
	switch ( status ) {
		case 'paid':
			return [ 'is-good', __( 'Paid', 'vulocart' ) ];
		case 'refunded':
		case 'partially_refunded':
			return [ 'is-info', __( 'Refunded', 'vulocart' ) ];
		case 'failed':
		case 'cancelled':
			return [ 'is-bad', __( 'Failed', 'vulocart' ) ];
		default:
			return [ 'is-warn', __( 'Pending', 'vulocart' ) ];
	}
};

/** Sums a series into `buckets` equal parts, for a sparkline. */
const buckets = ( values: number[], count = 10 ): number[] => {
	if ( values.length <= count ) {
		return values;
	}

	const size = values.length / count;

	return Array.from( { length: count }, ( _, index ) => values.slice( Math.floor( index * size ), Math.floor( ( index + 1 ) * size ) ).reduce( ( sum, value ) => sum + value, 0 ) );
};

/** A small trend line under a figure; a dashed baseline when there is nothing to draw. */
function Spark( { values }: { values: number[] } ) {
	const max = Math.max( ...values, 0 );

	if ( values.length < 2 || ! max ) {
		return (
			<svg className="vcd-spark" viewBox="0 0 120 28" preserveAspectRatio="none" aria-hidden="true">
				<line x1="0" x2="120" y1="26" y2="26" className="is-flat" />
			</svg>
		);
	}

	const min = Math.min( ...values );
	const points = values.map( ( value, index ) => `${ ( ( index * 120 ) / ( values.length - 1 ) ).toFixed( 1 ) },${ ( 26 - ( ( value - min ) / ( max - min || 1 ) ) * 22 ).toFixed( 1 ) }` ).join( ' ' );

	return (
		<svg className="vcd-spark" viewBox="0 0 120 28" preserveAspectRatio="none" aria-hidden="true">
			<polyline points={ points } />
		</svg>
	);
}

/**
 * Revenue per day as a line with a faint area, the range before as a dashed line, and a tooltip for the hovered day.
 * Drawn in pixels at the card's width, so the labels never stretch.
 */
function Trend( { series, previous, currency, range, lastOrderAt }: { series: Point[]; previous: Point[]; currency: string; range: number; lastOrderAt: string | null } ) {
	const box = useRef< HTMLDivElement >( null );
	const [ width, setWidth ] = useState( 960 );
	const [ hover, setHover ] = useState< number | null >( null );

	useEffect( () => {
		const element = box.current;

		if ( ! element || 'undefined' === typeof ResizeObserver ) {
			return undefined;
		}

		const observer = new ResizeObserver( ( [ entry ] ) => setWidth( Math.max( 320, Math.round( entry.contentRect.width ) ) ) );
		observer.observe( element );

		return () => observer.disconnect();
	}, [] );

	const height = 240;
	const count = series.length;
	const now = series.map( ( point ) => point.revenue );
	const before = previous.length === count ? previous.map( ( point ) => point.revenue ) : [];
	const max = Math.max( ...now, ...before, 0 ) * 1.12 || 1;
	const x = ( index: number ) => ( count > 1 ? 16 + ( index * ( width - 32 ) ) / ( count - 1 ) : width / 2 );
	const y = ( value: number ) => 14 + ( height - 44 ) * ( 1 - value / max );
	const base = y( 0 );
	const empty = ! now.some( Boolean );

	// Bezier through the midpoints: smooth, and never overshoots below zero or above a peak.
	const path = ( values: number[] ) =>
		values
			.map( ( value, index ) => {
				if ( 0 === index ) {
					return `M${ x( 0 ) },${ y( value ) }`;
				}

				const mid = ( x( index - 1 ) + x( index ) ) / 2;

				return `C${ mid },${ y( values[ index - 1 ] ) } ${ mid },${ y( value ) } ${ x( index ) },${ y( value ) }`;
			} )
			.join( ' ' );

	const line = path( now );
	const ticks = count > 1 ? [ 0, Math.floor( ( count - 1 ) / 2 ), count - 1 ] : [ 0 ];
	const point = null !== hover ? series[ hover ] : null;

	const onMove = ( event: MouseEvent< SVGSVGElement > ) => {
		const rect = event.currentTarget.getBoundingClientRect();
		const index = Math.round( ( ( event.clientX - rect.left - 16 ) / ( width - 32 ) ) * ( count - 1 ) );
		setHover( Math.min( count - 1, Math.max( 0, index ) ) );
	};

	return (
		<div className="vcd-trend" ref={ box }>
			<svg
				width={ width }
				height={ height }
				viewBox={ `0 0 ${ width } ${ height }` }
				role="img"
				aria-label={ sprintf( /* translators: %d: number of days. */ __( 'Revenue by day, with the %d days before as a dashed line', 'vulocart' ), range ) }
				onMouseMove={ empty ? undefined : onMove }
				onMouseLeave={ () => setHover( null ) }
			>
				<defs>
					<linearGradient id="vcd-area" x1="0" x2="0" y1="0" y2="1">
						<stop offset="0" stopColor="#5007aa" stopOpacity="0.12" />
						<stop offset="1" stopColor="#5007aa" stopOpacity="0" />
					</linearGradient>
				</defs>
				{ [ 1, 2, 3 ].map( ( step ) => (
					<line key={ step } x1="16" x2={ width - 16 } y1={ y( ( max * step ) / 3.4 ) } y2={ y( ( max * step ) / 3.4 ) } className="vcd-grid" />
				) ) }
				<line x1="16" x2={ width - 16 } y1={ base } y2={ base } className="vcd-base" />
				{ before.length > 0 && <path d={ path( before ) } className="vcd-before" /> }
				{ empty ? (
					<line x1="16" x2={ width - 16 } y1={ base } y2={ base } className="vcd-line" />
				) : (
					<>
						<path d={ `${ line } L${ x( count - 1 ) },${ base } L${ x( 0 ) },${ base } Z` } fill="url(#vcd-area)" />
						<path d={ line } className="vcd-line" />
					</>
				) }
				{ point && null !== hover && (
					<>
						<line x1={ x( hover ) } x2={ x( hover ) } y1="10" y2={ base } className="vcd-cursor" />
						<circle cx={ x( hover ) } cy={ y( point.revenue ) } r="4.5" className="vcd-dot" />
					</>
				) }
				{ ticks.map( ( index, position ) => (
					<text key={ index } x={ x( index ) } y={ height - 8 } textAnchor={ [ 'start', 'middle', 'end' ][ count > 1 ? position : 1 ] } className="vcd-tick">
						{ series[ index ] ? shortDate( day( series[ index ].date ) ) : '' }
					</text>
				) ) }
			</svg>

			{ /* Beside the cursor line, never over the day it describes. */ }
			{ point && null !== hover && (
				<div className="vcd-tip" role="tooltip" style={ { left: x( hover ) + 152 < width ? x( hover ) + 12 : x( hover ) - 152, top: Math.min( height - 110, Math.max( 0, y( point.revenue ) - 38 ) ) } }>
					<span>{ day( point.date ).toLocaleDateString( undefined, { weekday: 'short', month: 'short', day: 'numeric' } ) }</span>
					<strong>{ money( point.revenue, currency ) }</strong>
					<span>
						{ sprintf( _n( '%d order', '%d orders', point.orders, 'vulocart' ), point.orders ) }
						{ before.length > 0 && ` · ${ sprintf( /* translators: %s: amount. */ __( 'was %s', 'vulocart' ), money( before[ hover ], currency ) ) }` }
					</span>
				</div>
			) }

			{ empty && (
				<div className="vcd-trend-empty">
					<strong>{ sprintf( /* translators: %d: number of days. */ __( 'No sales in the last %d days', 'vulocart' ), range ) }</strong>
					{ lastOrderAt && (
						<span>
							{ sprintf( /* translators: %s: date of the last order. */ __( 'Last order %s.', 'vulocart' ), shortDate( utc( lastOrderAt ) ) ) }
							{ before.some( Boolean ) && ` ${ sprintf( /* translators: %d: number of days. */ __( 'Dashed: the %d days before.', 'vulocart' ), range ) }` }
						</span>
					) }
				</div>
			) }
		</div>
	);
}

type TodoGroup = 'overdue' | 'today' | 'start' | 'later';

type Todo = {
	id: string;
	group: TodoGroup;
	icon: string;
	title: ReactNode;
	meta: string;
	cta: string;
	href: string;
	age?: string;
	external?: boolean;
};

/**
 * What would grow the store, from the same summary: each a finding plus the one action that addresses it. Ordered
 * by what costs the most sales when left alone (no way to pay, a best seller about to run out) down to polish.
 */
const recommend = ( summary: Summary, range: number ): Todo[] => {
	const list: Todo[] = [];
	const { catalog, customers, payments, current, previous } = summary;
	const later = ( id: string, icon: string, title: string, meta: string, cta: string, href: string ) => list.push( { id, group: 'later', icon, title, meta, cta, href } );

	if ( ! payments.length ) {
		later( 'no-payments', 'payment', __( 'Shoppers have no way to pay', 'vulocart' ), __( 'No payment method is switched on, so checkout cannot finish', 'vulocart' ), __( 'Set up', 'vulocart' ), 'admin.php?page=vulocart#&tab=settings&subtab=payments' );
	} else if ( payments.every( ( method ) => OFFLINE_METHODS.includes( method ) ) ) {
		later( 'offline-only', 'payment', __( 'Take card payments', 'vulocart' ), __( 'Orders wait for you to collect the money while only offline methods are on', 'vulocart' ), __( 'Set up', 'vulocart' ), 'admin.php?page=vulocart#&tab=settings&subtab=payments' );
	}

	// A best seller that runs out at its current pace within two weeks (one already sold out is in the stock row).
	const runningOut = summary.top_products
		.filter( ( product ) => null !== product.stock && product.stock > 0 && product.quantity > 0 )
		.map( ( product ) => ( { ...product, days: Math.floor( ( product.stock as number ) / ( product.quantity / range ) ) } ) )
		.filter( ( product ) => product.days < 14 )
		.sort( ( a, b ) => a.days - b.days )[ 0 ];

	if ( runningOut ) {
		later(
			'running-out',
			'store-inventory',
			sprintf( _n( '%1$s sells out in about %2$d day', '%1$s sells out in about %2$d days', Math.max( 1, runningOut.days ), 'vulocart' ), runningOut.title, Math.max( 1, runningOut.days ) ),
			sprintf( __( '%1$d sold in the last %2$d days, %3$d left', 'vulocart' ), runningOut.quantity, range, Math.max( 0, runningOut.stock as number ) ),
			__( 'Restock', 'vulocart' ),
			`admin.php?page=products&action=edit&id=${ runningOut.product_id }`
		);
	}

	if ( catalog.no_price > 0 ) {
		later(
			'no-price',
			'price',
			sprintf( _n( '%d live product has no price', '%d live products have no price', catalog.no_price, 'vulocart' ), catalog.no_price ),
			__( 'Shoppers can see it but cannot add it to the cart', 'vulocart' ),
			__( 'Fix prices', 'vulocart' ),
			'admin.php?page=products&filter=published'
		);
	}

	const quiet = summary.last_order_at ? waitedHours( summary.last_order_at ) / 24 : null;

	if ( null !== quiet && quiet >= 3 && customers.buyers + previous.orders > 0 ) {
		later(
			'quiet',
			'coupon',
			__( 'Win back past customers', 'vulocart' ),
			sprintf( __( 'No orders in %d days. A coupon for a week is the quickest nudge', 'vulocart' ), Math.floor( quiet ) ),
			__( 'Create coupon', 'vulocart' ),
			'admin.php?page=marketing&view=coupons'
		);
	} else if ( previous.revenue > 0 && current.revenue < previous.revenue * 0.8 ) {
		later(
			'revenue-down',
			'coupon',
			sprintf( __( 'Revenue is down %d%%', 'vulocart' ), Math.round( ( 1 - current.revenue / previous.revenue ) * 100 ) ),
			sprintf( __( 'Against the %d days before. A promotion can win some of it back', 'vulocart' ), range ),
			__( 'Create coupon', 'vulocart' ),
			'admin.php?page=marketing&view=coupons'
		);
	}

	if ( customers.buyers >= 3 && customers.returning / customers.buyers < 0.2 ) {
		later(
			'repeat',
			'membership',
			customers.returning
				? sprintf( __( 'Only %1$d of %2$d buyers came back', 'vulocart' ), customers.returning, customers.buyers )
				: sprintf( __( 'None of your %d buyers has ordered again yet', 'vulocart' ), customers.buyers ),
			__( 'A thank-you coupon for a second order is the cheapest sale you can make', 'vulocart' ),
			__( 'Create coupon', 'vulocart' ),
			'admin.php?page=marketing&view=coupons'
		);
	}

	if ( catalog.no_image > 0 ) {
		later(
			'no-image',
			'image',
			sprintf( _n( 'Add a photo to %d product', 'Add photos to %d products', catalog.no_image, 'vulocart' ), catalog.no_image ),
			__( 'Shoppers skip products they cannot see', 'vulocart' ),
			__( 'Add photos', 'vulocart' ),
			'admin.php?page=products&filter=published'
		);
	}

	if ( catalog.drafts > 0 ) {
		later(
			'drafts',
			'edit',
			sprintf( _n( '%d product is still a draft', '%d products are still drafts', catalog.drafts, 'vulocart' ), catalog.drafts ),
			__( 'Drafts are not in your store yet. Finish and publish them to start selling', 'vulocart' ),
			__( 'Finish', 'vulocart' ),
			'admin.php?page=products&filter=draft'
		);
	}

	return list;
};

/**
 * Everything waiting on the merchant as one list: overdue first (on a red tint), then today's work, then the first
 * steps for a new store, then what would grow the store. Orders and products are the actual items, oldest first.
 */
const buildTodo = ( summary: Summary, range: number, currency: string ): Todo[] => {
	const { attention, queue, low_stock: lowStock, catalog } = summary;
	const list: Todo[] = [];
	const orderHref = ( id: number ) => `admin.php?page=orders&action=edit&id=${ id }`;

	queue.to_ship.forEach( ( order ) => {
		const hours = waitedHours( order.created_at );

		list.push( {
			id: `ship-${ order.id }`,
			group: hours >= LATE_HOURS ? 'overdue' : 'today',
			icon: 'delivery',
			/* translators: 1: order number, 2: customer. */
			title: bold( sprintf( __( 'Ship <b>#%1$s</b> to %2$s', 'vulocart' ), plain( order.order_number ), plain( order.customer || __( 'a guest', 'vulocart' ) ) ) ),
			meta: sprintf( /* translators: %s: order total. */ __( 'Paid · %s', 'vulocart' ), money( order.total, order.currency || currency ) ),
			cta: __( 'Fulfil', 'vulocart' ),
			href: orderHref( order.id ),
			age: waitedLabel( hours ),
		} );
	} );

	if ( attention.to_fulfill > queue.to_ship.length ) {
		const more = attention.to_fulfill - queue.to_ship.length;

		list.push( {
			id: 'ship-more',
			group: 'today',
			icon: 'delivery',
			title: bold( sprintf( _n( '<b>%d more order</b> to ship', '<b>%d more orders</b> to ship', more, 'vulocart' ), more ) ),
			meta: __( 'All paid orders waiting for fulfilment', 'vulocart' ),
			cta: __( 'View all', 'vulocart' ),
			href: 'admin.php?page=orders&filter=pending',
		} );
	}

	queue.unpaid.forEach( ( order ) => {
		const hours = waitedHours( order.created_at );

		list.push( {
			id: `pay-${ order.id }`,
			group: hours >= LATE_HOURS ? 'overdue' : 'today',
			icon: 'payment',
			/* translators: 1: amount, 2: customer. */
			title: bold( sprintf( __( 'Collect <b>%1$s</b> from %2$s', 'vulocart' ), money( order.total, order.currency || currency ), plain( order.customer || __( 'a guest', 'vulocart' ) ) ) ),
			meta: sprintf( /* translators: %s: order number. */ __( '#%s · Payment not received', 'vulocart' ), order.order_number ),
			cta: __( 'Follow up', 'vulocart' ),
			href: orderHref( order.id ),
			age: waitedLabel( hours ),
		} );
	} );

	if ( attention.unpaid > queue.unpaid.length ) {
		const more = attention.unpaid - queue.unpaid.length;

		list.push( {
			id: 'pay-more',
			group: 'today',
			icon: 'payment',
			title: bold( sprintf( _n( '<b>%d more order</b> awaiting payment', '<b>%d more orders</b> awaiting payment', more, 'vulocart' ), more ) ),
			meta: sprintf( /* translators: %s: amount. */ __( '%s unpaid in all', 'vulocart' ), money( summary.unpaid_value, currency ) ),
			cta: __( 'View all', 'vulocart' ),
			href: 'admin.php?page=orders',
		} );
	}

	const stock = attention.low_stock + attention.out_of_stock;

	if ( stock > 0 ) {
		const first = lowStock[ 0 ];

		list.push( {
			id: 'stock',
			group: 'today',
			icon: 'store-inventory',
			title: bold(
				attention.out_of_stock && ! attention.low_stock
					? sprintf( _n( '<b>%d product</b> is out of stock', '<b>%d products</b> are out of stock', stock, 'vulocart' ), stock )
					: sprintf( _n( '<b>%d product</b> running low', '<b>%d products</b> running low', stock, 'vulocart' ), stock )
			),
			meta: first ? ( first.quantity <= 0 ? sprintf( __( '%s is out of stock', 'vulocart' ), first.title ) : sprintf( _n( '%1$s has %2$d left', '%1$s has %2$d left', first.quantity, 'vulocart' ), first.title, first.quantity ) ) : '',
			cta: __( 'Restock', 'vulocart' ),
			href: 'admin.php?page=inventory',
		} );
	}

	if ( attention.pending_reviews > 0 ) {
		list.push( {
			id: 'reviews',
			group: 'today',
			icon: 'review',
			title: bold( sprintf( _n( 'Approve <b>%d review</b>', 'Approve <b>%d reviews</b>', attention.pending_reviews, 'vulocart' ), attention.pending_reviews ) ),
			meta: __( 'Approved reviews show on the product page and help the next shopper decide', 'vulocart' ),
			cta: __( 'Review', 'vulocart' ),
			href: 'admin.php?page=vulocart#&tab=reviews',
		} );
	}

	// A store that has never had an order: the first steps, before any advice.
	if ( ! summary.recent_orders.length ) {
		if ( ! summary.setup_done ) {
			list.push( {
				id: 'setup',
				group: 'start',
				icon: 'setting',
				title: __( 'Set up your store', 'vulocart' ),
				meta: __( 'Currency, payments, shipping and your store pages, in a few minutes', 'vulocart' ),
				cta: __( 'Start setup', 'vulocart' ),
				href: 'admin.php?page=vulocart#&tab=setup',
			} );
		}

		if ( ! catalog.products ) {
			list.push( {
				id: 'first-product',
				group: 'start',
				icon: 'add-product',
				title: __( 'Add your first product', 'vulocart' ),
				meta: __( 'A name, a price and a photo are enough to start', 'vulocart' ),
				cta: __( 'Add product', 'vulocart' ),
				href: 'admin.php?page=products&action=add',
			} );
		}

		list.push( {
			id: 'test-order',
			group: 'start',
			icon: 'storefront',
			title: __( 'Place a test order', 'vulocart' ),
			meta: __( 'Check what your customers see, from cart to confirmation email', 'vulocart' ),
			cta: __( 'Open store', 'vulocart' ),
			href: vulocartLocalizer.site_url,
			external: true,
		} );
	}

	return [ ...list, ...recommend( summary, range ).slice( 0, 3 ) ];
};

const GROUPS: Array< { id: TodoGroup; label: string } > = [
	{ id: 'overdue', label: __( 'Overdue', 'vulocart' ) },
	{ id: 'today', label: __( 'Today', 'vulocart' ) },
	{ id: 'start', label: __( 'Get started', 'vulocart' ) },
	{ id: 'later', label: __( 'When you have a minute', 'vulocart' ) },
];

/**
 * To do: one list, grouped by urgency. A whole row is the link; its action shows on hover, so the list reads as
 * work rather than a wall of buttons. Only the very first row keeps a filled button: the next thing to do.
 */
function TodoCard( { items, waiting, overdue }: { items: Todo[]; waiting: number; overdue: number } ) {
	const first = items[ 0 ]?.id;

	let note = sprintf( /* translators: %d: things waiting. */ __( '%d waiting', 'vulocart' ), waiting );

	if ( overdue && overdue >= waiting ) {
		note = sprintf( /* translators: %d: things waiting. */ __( '%d waiting · all overdue', 'vulocart' ), waiting );
	} else if ( overdue ) {
		note = sprintf( /* translators: 1: things waiting, 2: of them overdue. */ __( '%1$d waiting · %2$d overdue', 'vulocart' ), waiting, overdue );
	}

	return (
		<section className="vcd-card vcd-todo" aria-labelledby="vcd-todo-title">
			<header className="vcd-head is-large">
				<h2 id="vcd-todo-title">{ __( 'To do', 'vulocart' ) }</h2>
				{ waiting > 0 && <span className="vcd-muted">{ note }</span> }
			</header>

			{ ! items.length && (
				<div className="vcd-clear">
					<i className="adminfont-check" aria-hidden="true" />
					<strong>{ __( "You're all caught up", 'vulocart' ) }</strong>
					<span>{ __( 'Every paid order has shipped and nothing is running low.', 'vulocart' ) }</span>
				</div>
			) }

			{ GROUPS.map( ( group ) => {
				const rows = items.filter( ( item ) => item.group === group.id );

				if ( ! rows.length ) {
					return null;
				}

				return (
					<div key={ group.id } className={ `vcd-group is-${ group.id }` }>
						<div className="vcd-group-label">
							<i aria-hidden="true" />
							{ group.label }
							{ 'later' !== group.id && <span>{ rows.length }</span> }
						</div>
						{ rows.map( ( item ) => (
							<a
								key={ item.id }
								className={ `vcd-item${ 'overdue' === item.group ? ' is-late' : '' }` }
								href={ item.href }
								{ ...( item.external ? { target: '_blank', rel: 'noopener noreferrer' } : {} ) }
							>
								<span className="vcd-item-icon" aria-hidden="true">
									<i className={ `adminfont-${ item.icon }` } />
								</span>
								<span className="vcd-item-text">
									<span className="vcd-item-title">{ item.title }</span>
									{ item.meta && <span className="vcd-item-meta">{ item.meta }</span> }
								</span>
								{ item.age && <span className="vcd-item-age">{ item.age }</span> }
								<span className={ `vcd-item-action${ item.id === first ? ' is-kept' : '' }` }>
									<span className={ `admin-btn is-small ${ item.id === first ? 'btn-purple-bg' : 'btn-purple' }` }>{ item.cta }</span>
								</span>
								{ item.id !== first && <i className="adminfont-pagination-right-arrow vcd-item-chevron" aria-hidden="true" /> }
							</a>
						) ) }
					</div>
				);
			} ) }

			{ items.length > 0 && <footer className="vcd-foot">{ __( 'Click a row to act on it. Done items leave the list.', 'vulocart' ) }</footer> }
		</section>
	);
}

/** "Conversion… are in VuloCart Pro.": one line, the link opens the Pro popup. */
function ProLine() {
	const [ open, setOpen ] = useState( false );

	return (
		<p className="vcd-pro">
			{ createInterpolateElement( __( 'Conversion, lifetime value and abandoned carts are in <a>VuloCart Pro</a>.', 'vulocart' ), {
				a: <button type="button" onClick={ () => setOpen( true ) } />,
			} ) }
			{ open && (
				<PopupComponent position="lightbox" open onClose={ () => setOpen( false ) } width={ 46 } height="auto">
					<Popup feature={ { title: ANALYTICS_VIEW.title, description: ANALYTICS_VIEW.description, icon: ANALYTICS_VIEW.icon } } />
				</PopupComponent>
			) }
		</p>
	);
}

/** Concentric arcs in the header band's corner. */
const Deco = () => (
	<svg className="vcd-deco" width="620" height="620" viewBox="0 0 620 620" aria-hidden="true">
		<circle cx="310" cy="310" r="110" className="is-fill" />
		{ [ 110, 170, 230, 290 ].map( ( r ) => (
			<circle key={ r } cx="310" cy="310" r={ r } />
		) ) }
	</svg>
);

/**
 * VuloCart → Dashboard. A lavender band says hello, sums up what needs doing and shows today's takings; under it:
 *  1. To do          everything waiting on the merchant, overdue first, each row a link to the place that clears it.
 *  2. Latest orders and Customers, beside it.
 *  3. Performance    four figures against the range before, with sparklines, and revenue per day (dashed: before).
 *  4. Best sellers   with how long their stock lasts at the current pace.
 * Everything comes from one `GET /dashboard` call (Controllers\Dashboard).
 */
const Dashboard = () => {
	const [ range, setRange ] = useState< number >( readRange );
	const [ summary, setSummary ] = useState< Summary | null >( null );
	const [ isLoading, setIsLoading ] = useState( true );
	const [ failed, setFailed ] = useState( false );

	useEffect( () => {
		try {
			window.localStorage.setItem( RANGE_KEY, String( range ) );
		} catch {
			// Storage blocked; the range just isn't remembered.
		}

		setIsLoading( true );
		axios
			.get< Summary >( getApiLink( vulocartLocalizer, 'dashboard' ), {
				headers: { 'X-WP-Nonce': vulocartLocalizer.nonce },
				params: { range },
			} )
			.then( ( response ) => {
				setSummary( response.data );
				setFailed( false );
			} )
			.catch( () => setFailed( true ) )
			.finally( () => setIsLoading( false ) );
	}, [ range ] );

	const currency = summary?.currency || 'USD';
	const todo = useMemo( () => ( summary ? buildTodo( summary, range, currency ) : [] ), [ summary, range, currency ] );
	const today = new Date();
	const name = vulocartLocalizer.user_display_name || __( 'there', 'vulocart' );
	const insights = applyFilters( 'vulocart_analytics_view', null, { view: 'dashboard', days: range, currency } ) as ReactNode;

	// Orders count one each; stock and reviews are one row (one job) each, as To do lists them.
	const waiting = summary
		? summary.attention.to_fulfill + summary.attention.unpaid + ( summary.attention.low_stock + summary.attention.out_of_stock > 0 ? 1 : 0 ) + ( summary.attention.pending_reviews > 0 ? 1 : 0 )
		: 0;
	const overdue = todo.filter( ( item ) => 'overdue' === item.group ).length;

	// The lede: how much is waiting, then the one fact that matters most (a late order, or how sales are going).
	const lede = useMemo( (): ReactNode => {
		if ( ! summary ) {
			return __( 'Checking what needs you…', 'vulocart' );
		}

		let first: ReactNode = __( 'Nothing is waiting on you.', 'vulocart' );

		if ( waiting && overdue >= waiting ) {
			first = bold( sprintf( _n( '<b>%d thing</b> needs you, overdue.', '<b>%d things</b> need you, all overdue.', waiting, 'vulocart' ), waiting ) );
		} else if ( waiting && overdue ) {
			first = bold( sprintf( _n( '<b>%1$d thing</b> needs you, %2$d overdue.', '<b>%1$d things</b> need you, %2$d overdue.', waiting, 'vulocart' ), waiting, overdue ) );
		} else if ( waiting ) {
			first = bold( sprintf( _n( '<b>%d thing</b> needs you.', '<b>%d things</b> need you.', waiting, 'vulocart' ), waiting ) );
		}

		const oldest = summary.queue.to_ship[ 0 ];
		const change = delta( summary.current.revenue, summary.previous.revenue );
		let second = '';

		if ( oldest && waitedHours( oldest.created_at ) >= LATE_HOURS ) {
			second = sprintf(
				_n( '%1$d paid order is waiting to ship, for %2$s.', '%1$d paid orders are waiting to ship, the oldest for %2$s.', summary.attention.to_fulfill, 'vulocart' ),
				summary.attention.to_fulfill,
				waitedLabel( waitedHours( oldest.created_at ) )
			);
		} else if ( change && summary.current.revenue ) {
			second =
				change > 0
					? sprintf( /* translators: 1: percent, 2: days. */ __( 'Revenue is up %1$d%% on the previous %2$d days.', 'vulocart' ), change, range )
					: sprintf( /* translators: 1: percent, 2: days. */ __( 'Revenue is down %1$d%% on the previous %2$d days.', 'vulocart' ), -change, range );
		}

		return (
			<>
				{ first } { second }
			</>
		);
	}, [ summary, waiting, overdue, range ] );

	const band = (
		<header className="vcd-band">
			<Deco />
			<div className="vcd-band-in">
				<div>
					<div className="vcd-date">{ today.toLocaleDateString( undefined, { weekday: 'long', month: 'long', day: 'numeric' } ) }</div>
					<h1>
						{ sprintf(
							/* translators: 1: time-of-day greeting, 2: current user's display name. */
							__( '%1$s, %2$s', 'vulocart' ),
							greeting(),
							name
						) }
					</h1>
					<p className="vcd-lede">{ lede }</p>
					<a className="admin-btn btn-purple-bg" href="admin.php?page=products&action=add">
						<i className="adminfont-plus" aria-hidden="true" />
						{ __( 'Add product', 'vulocart' ) }
					</a>
				</div>
				{ summary && <TodayCard summary={ summary } currency={ currency } /> }
			</div>
		</header>
	);

	if ( ! summary ) {
		return (
			<div className="vcd">
				{ band }
				<div className="vcd-body">
					{ failed ? (
						<div className="vcd-card vcd-clear is-error">
							<i className="adminfont-error" aria-hidden="true" />
							<strong>{ __( 'The dashboard could not be loaded', 'vulocart' ) }</strong>
							<span>{ __( 'Reload the page to try again.', 'vulocart' ) }</span>
						</div>
					) : (
						<div className="vcd-grid is-lifted">
							<div className="vcd-card vcd-todo vcd-skeleton" />
							<div className="vcd-side">
								<div className="vcd-card vcd-skeleton" />
								<div className="vcd-card vcd-skeleton is-short" />
							</div>
						</div>
					) }
				</div>
			</div>
		);
	}

	const { current: now, previous: before, series } = summary;
	const previousSeries = summary.prev_series ?? [];
	const rangeTitle = RANGES.find( ( option ) => option.value === range )?.title ?? '';
	const average = now.orders ? now.order_value / now.orders : 0;
	const averageBefore = before.orders ? before.order_value / before.orders : 0;
	const paidRate = now.orders ? Math.round( ( now.paid_orders / now.orders ) * 100 ) : null;
	const topRevenue = Math.max( 1, ...summary.top_products.map( ( product ) => product.revenue ) );
	const { buyers, returning } = summary.customers;

	const asMoney = ( amount: number ) => money( amount, currency );

	// "+39% vs $3,120", or "was $715.00" when this range has nothing yet: no red arrow for an empty month.
	const change = ( value: number, was: number, format: typeof asMoney, extra = '' ) => {
		if ( ! value && ! was ) {
			return <span>{ __( 'Nothing yet', 'vulocart' ) }</span>;
		}

		if ( ! value ) {
			return <span>{ sprintf( /* translators: %s: last range's figure. */ __( 'was %s', 'vulocart' ), format( was ) ) }</span>;
		}

		const percent = delta( value, was );

		return (
			<span>
				{ null === percent ? <b className="is-up">{ __( 'New', 'vulocart' ) }</b> : <b className={ percent >= 0 ? 'is-up' : 'is-down' }>{ `${ percent > 0 ? '+' : percent < 0 ? '−' : '' }${ Math.abs( percent ) }%` }</b> }{ ' ' }
				{ extra || ( was ? sprintf( /* translators: %s: last range's figure. */ __( 'vs %s', 'vulocart' ), format( was ) ) : '' ) }
			</span>
		);
	};

	const kpis = [
		{ label: __( 'Revenue', 'vulocart' ), value: money( now.revenue, currency ), note: change( now.revenue, before.revenue, asMoney ), spark: buckets( series.map( ( point ) => point.revenue ) ) },
		{
			label: __( 'Orders', 'vulocart' ),
			value: String( now.orders ),
			note: change( now.orders, before.orders, String, null !== paidRate ? sprintf( /* translators: %d: percent. */ __( '· %d%% paid', 'vulocart' ), paidRate ) : '' ),
			spark: buckets( series.map( ( point ) => point.orders ) ),
		},
		{ label: __( 'Average order', 'vulocart' ), value: average ? money( average, currency ) : '—', note: change( average, averageBefore, asMoney ), spark: null },
		{ label: __( 'New customers', 'vulocart' ), value: String( now.new_customers ), note: change( now.new_customers, before.new_customers, String ), spark: null },
	];

	return (
		<div className={ `vcd${ isLoading ? ' is-loading' : '' }` }>
			{ band }

			<div className="vcd-body">
				<div className="vcd-grid is-lifted">
					<TodoCard items={ todo } waiting={ waiting } overdue={ overdue } />

					<div className="vcd-side">
						<section className="vcd-card" aria-labelledby="vcd-orders-title">
							<header className="vcd-head">
								<h2 id="vcd-orders-title">{ __( 'Latest orders', 'vulocart' ) }</h2>
								<a className="vcd-head-link" href="admin.php?page=orders">
									{ __( 'View all', 'vulocart' ) }
								</a>
							</header>
							{ ! summary.recent_orders.length && <p className="vcd-none">{ __( 'Orders show here as they come in.', 'vulocart' ) }</p> }
							<ul className="vcd-rows">
								{ summary.recent_orders.slice( 0, 5 ).map( ( order, index ) => {
									const [ tone, status ] = paymentState( order.payment_status );
									const [ bg, fg ] = PASTELS[ index % PASTELS.length ];

									return (
										<li key={ order.id }>
											<a href={ `admin.php?page=orders&action=edit&id=${ order.id }` } title={ formatWpDate( order.created_at ) }>
												<span className="vcd-avatar" style={ { background: bg, color: fg } } aria-hidden="true">
													{ initials( order.customer || __( 'Guest', 'vulocart' ) ) }
												</span>
												<span className="vcd-row-text">
													<span className="vcd-row-title">{ order.customer || __( 'Guest', 'vulocart' ) }</span>
													<span className="vcd-row-meta">
														<i className={ `vcd-status ${ tone }` } aria-hidden="true" />
														{ status } · { when( order.created_at ) }
													</span>
												</span>
												<span className="vcd-num vcd-row-value">{ money( order.total, order.currency || currency ) }</span>
											</a>
										</li>
									);
								} ) }
							</ul>
						</section>

						{ buyers > 0 && (
							<section className="vcd-card vcd-customers" aria-labelledby="vcd-customers-title">
								<header className="vcd-head">
									<h2 id="vcd-customers-title">{ __( 'Customers', 'vulocart' ) }</h2>
								</header>
								<div className="vcd-pad">
									<div className="vcd-big">
										<span className="vcd-num">{ buyers }</span>
										<span className="vcd-muted">{ sprintf( /* translators: %d: days. */ _n( 'bought in the last day', 'bought in the last %d days', range, 'vulocart' ), range ) }</span>
									</div>
									<div className="vcd-split" aria-hidden="true">
										<span style={ { width: `${ ( returning / buyers ) * 100 }%` } } />
										<span />
									</div>
									<div className="vcd-split-legend">
										<span>
											<i className="is-accent" />
											{ __( 'Returning', 'vulocart' ) } <b className="vcd-num">{ returning }</b> <span className="vcd-muted">· { Math.round( ( returning / buyers ) * 100 ) }%</span>
										</span>
										<span>
											<i />
											{ __( 'First order', 'vulocart' ) } <b className="vcd-num">{ buyers - returning }</b>
										</span>
									</div>
									<div className="vcd-pair">
										<div>
											<span className="vcd-muted">{ __( 'Orders per buyer', 'vulocart' ) }</span>
											<strong className="vcd-num">{ ( now.orders / buyers ).toFixed( 1 ) }</strong>
										</div>
										<div>
											<span className="vcd-muted">{ __( 'New customers', 'vulocart' ) }</span>
											<strong className="vcd-num">{ now.new_customers }</strong>
										</div>
									</div>
								</div>
							</section>
						) }
					</div>
				</div>

				{ /* Shown while WooCommerce holds a store to migrate, then until it is deactivated. */ }
				<MigrationCard />

				<section className="vcd-card vcd-perf" aria-labelledby="vcd-perf-title">
					<header className="vcd-head">
						<h2 id="vcd-perf-title">{ rangeTitle }</h2>
						<div className="vcd-seg" role="group" aria-label={ __( 'Date range', 'vulocart' ) }>
							{ RANGES.map( ( option ) => (
								<button key={ option.value } type="button" aria-pressed={ range === option.value } className={ range === option.value ? 'is-on' : '' } onClick={ () => setRange( option.value ) }>
									{ option.label }
								</button>
							) ) }
						</div>
					</header>
					<div className="vcd-kpis">
						{ kpis.map( ( kpi ) => (
							<div key={ kpi.label } className="vcd-kpi">
								<span className="vcd-kpi-label">{ kpi.label }</span>
								<span className="vcd-kpi-value vcd-num">{ kpi.value }</span>
								<span className="vcd-kpi-note">{ kpi.note }</span>
								{ kpi.spark && <Spark values={ kpi.spark } /> }
							</div>
						) ) }
					</div>
					<p className="vcd-caption">
						{ previousSeries.length
							? sprintf( /* translators: %d: days. */ __( 'Revenue per day. Dashed line: the %d days before.', 'vulocart' ), range )
							: __( 'Revenue per day.', 'vulocart' ) }
					</p>
					{ series.length > 0 && <Trend series={ series } previous={ previousSeries } currency={ currency } range={ range } lastOrderAt={ summary.last_order_at } /> }
				</section>

				{ summary.top_products.length > 0 && (
					<section className="vcd-card" aria-labelledby="vcd-best-title">
						<header className="vcd-head">
							<h2 id="vcd-best-title">{ __( 'Best sellers', 'vulocart' ) }</h2>
							<span className="vcd-muted vcd-head-note">{ rangeTitle }</span>
						</header>
						<ol className="vcd-best">
							{ summary.top_products.slice( 0, 6 ).map( ( product, index ) => {
								const days = null !== product.stock && product.quantity > 0 ? Math.floor( product.stock / ( product.quantity / range ) ) : null;
								const [ bg, fg ] = PASTELS[ ( index + 2 ) % PASTELS.length ];

								return (
									<li key={ product.product_id }>
										<a href={ `admin.php?page=products&action=edit&id=${ product.product_id }` }>
											<span className="vcd-rank vcd-num">{ index + 1 }</span>
											<span className="vcd-thumb" style={ { background: bg, color: fg } } aria-hidden="true">
												{ initials( product.title ).slice( 0, 1 ) }
											</span>
											<span className="vcd-best-main">
												<span className="vcd-best-line">
													<span className="vcd-row-title">{ product.title }</span>
													{ null !== days && days < 14 && (
														<span className={ `vcd-warn ${ days <= 0 ? 'is-bad' : '' }` }>
															{ days <= 0 ? __( 'Sold out', 'vulocart' ) : sprintf( _n( 'Sells out in ~%d day', 'Sells out in ~%d days', days, 'vulocart' ), days ) }
														</span>
													) }
													<span className="vcd-num vcd-row-value">{ money( product.revenue, currency ) }</span>
												</span>
												<span className="vcd-best-line">
													<span className="vcd-track" aria-hidden="true">
														<i style={ { width: `${ Math.max( 3, ( product.revenue / topRevenue ) * 100 ) }%` } } />
													</span>
													<span className="vcd-muted vcd-num vcd-sold">{ sprintf( _n( '%d sold', '%d sold', product.quantity, 'vulocart' ), product.quantity ) }</span>
												</span>
											</span>
										</a>
									</li>
								);
							} ) }
						</ol>
					</section>
				) }

				{ /* vulocart-pro's Analytics module fills this through `vulocart_analytics_view` (one compact card). */ }
				{ insights || ( proLocked() ? <ProLine /> : <ModuleRequired view={ ANALYTICS_VIEW } compact /> ) }
			</div>
		</div>
	);
};

/**
 * The white card in the band: what came in today against the same weekday last week, then this month so far
 * against last month (a bar of last month's total), so there's a target without asking for one.
 */
function TodayCard( { summary, currency }: { summary: Summary; currency: string } ) {
	const { series, month } = summary;
	const point = series[ series.length - 1 ];
	const both = [ ...( summary.prev_series ?? [] ), ...series ];
	const lastWeek = both.length >= 8 ? both[ both.length - 8 ] : null;
	const now = new Date();
	const weekday = now.toLocaleDateString( undefined, { weekday: 'long' } );
	const quietDays = summary.last_order_at ? Math.floor( waitedHours( summary.last_order_at ) / 24 ) : null;
	const sold = point && ( point.revenue > 0 || point.orders > 0 );
	const diff = point && lastWeek ? point.revenue - lastWeek.revenue : null;
	const thisMonth = now.toLocaleDateString( undefined, { month: 'long' } );
	const lastMonth = new Date( now.getFullYear(), now.getMonth() - 1, 1 ).toLocaleDateString( undefined, { month: 'long' } );

	let lastOrder = '';

	if ( summary.last_order_at ) {
		lastOrder = sprintf( /* translators: %s: "12 min ago" or a date. */ __( 'Last order %s', 'vulocart' ), when( summary.last_order_at ) );
	}

	return (
		<section className="vcd-today" aria-label={ __( 'Today', 'vulocart' ) }>
			<div className="vcd-today-head">
				<i className={ `vcd-status ${ sold ? 'is-good' : '' }` } aria-hidden="true" />
				{ __( 'Today', 'vulocart' ) }
				<span>{ lastOrder }</span>
			</div>
			<div className="vcd-today-value vcd-num">{ money( point?.revenue ?? 0, currency ) }</div>
			<div className="vcd-muted vcd-today-note">
				{ sold ? (
					<>
						{ sprintf( _n( '%d order', '%d orders', point.orders, 'vulocart' ), point.orders ) }
						{ null !== diff && 0 !== diff && (
							<>
								{ ' · ' }
								<b className={ diff > 0 ? 'is-up' : 'is-down' }>{ `${ diff > 0 ? '+' : '−' }${ money( Math.abs( diff ), currency ) }` }</b>{ ' ' }
								{ sprintf( /* translators: %s: weekday name. */ __( 'vs last %s', 'vulocart' ), weekday ) }
							</>
						) }
					</>
				) : (
					<>
						{ __( 'No orders yet today', 'vulocart' ) }
						{ null !== quietDays && quietDays >= 2 && ` · ${ sprintf( /* translators: %d: days. */ __( '%d quiet days', 'vulocart' ), quietDays ) }` }
					</>
				) }
			</div>

			{ month && month.revenue > 0 && (
				<div className="vcd-month">
					<div className="vcd-month-head">
						<b>{ sprintf( /* translators: %s: month name. */ __( '%s so far', 'vulocart' ), thisMonth ) }</b>
						<span className="vcd-num">
							<b>{ money( month.revenue, currency ) }</b>
							{ month.previous_total > 0 && ` / ${ money( month.previous_total, currency ) }` }
						</span>
					</div>
					{ month.previous_total > 0 && (
						<div className="vcd-track is-thick" aria-hidden="true">
							<i style={ { width: `${ Math.min( 100, ( month.revenue / month.previous_total ) * 100 ) }%` } } />
						</div>
					) }
					<div className="vcd-muted">
						{ month.previous_total > 0
							? sprintf(
									/* translators: 1: percent, 2: last month's name, 3: days left. */
									_n( '%1$d%% of %2$s · %3$d day left', '%1$d%% of %2$s · %3$d days left', month.days_left, 'vulocart' ),
									Math.round( ( month.revenue / month.previous_total ) * 100 ),
									lastMonth,
									month.days_left
							  )
							: sprintf( /* translators: %d: days left. */ _n( '%d day left this month', '%d days left this month', month.days_left, 'vulocart' ), month.days_left ) }
					</div>
				</div>
			) }
		</section>
	);
}

export default Dashboard;
