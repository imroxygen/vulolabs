import type { MouseEvent, ReactNode } from 'react';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { applyThemeTokens } from '../checkout-engine/themeTokens';
import { formatMoney } from '../shared/money';
import { Icon } from './Icon';

/**
 * What the account page is made of: only what things look like. Nothing here asks the server or needs
 * `vulocartFrontendData`, so the block editor's preview (Preview.tsx) is built from the same pieces.
 */

export interface AccountTab {
	id: string;
	label: string;
	/** A name from Icon.tsx. */
	icon?: string;
}

export interface OrderLine {
	id: number;
	title: string;
	quantity: number;
	subtotal: number;
	currency: string | null;
	details?: Array< { label: string; value: string } >;
	image?: string | null;
}

/** What a row of the order list needs. */
export interface OrderSummary {
	order_number: string;
	created_at: string;
	payment_status: string;
	fulfillment_status: string;
	currency: string | null;
	total: number;
	item_count: number;
	items: OrderLine[];
}

/** A stored time (UTC) as a date where the visitor is. */
export const formatDate = ( value: string ) => {
	const date = new Date( value.replace( ' ', 'T' ) + ( value.includes( 'Z' ) ? '' : 'Z' ) );

	return Number.isNaN( date.getTime() ) ? value : date.toLocaleDateString( document.documentElement.lang || undefined, { year: 'numeric', month: 'short', day: 'numeric' } );
};

export type Tone = 'good' | 'waiting' | 'bad' | 'off';

/**
 * Where an order is, in one status: what the customer has to know first. A problem with the payment comes before how
 * far the parcel is.
 */
export function orderStatus( { payment_status: payment, fulfillment_status: fulfillment }: Pick< OrderSummary, 'payment_status' | 'fulfillment_status' > ): { label: string; tone: Tone } {
	if ( 'cancelled' === fulfillment ) {
		return { label: __( 'Cancelled', 'vulocart' ), tone: 'off' };
	}

	switch ( payment ) {
		case 'refunded':
			return { label: __( 'Refunded', 'vulocart' ), tone: 'off' };
		case 'failed':
			return { label: __( 'Payment failed', 'vulocart' ), tone: 'bad' };
	}

	switch ( fulfillment ) {
		case 'shipped':
			return { label: __( 'Shipped', 'vulocart' ), tone: 'good' };
		case 'completed':
			return { label: __( 'Completed', 'vulocart' ), tone: 'good' };
	}

	if ( 'pending' === payment ) {
		return { label: __( 'Awaiting payment', 'vulocart' ), tone: 'waiting' };
	}

	return 'processing' === fulfillment ? { label: __( 'Processing', 'vulocart' ), tone: 'waiting' } : { label: __( 'Paid', 'vulocart' ), tone: 'good' };
}

/** A dot and a word. */
export function Status( { label, tone }: { label: string; tone: Tone } ) {
	return <span className={ `vulocart-account-status is-${ tone }` }>{ label }</span>;
}

/** A product's picture, or a parcel when it has none. */
export function Thumb( { image }: { image?: string | null } ) {
	return <span className="vulocart-account-thumb">{ image ? <img src={ image } alt="" loading="lazy" /> : <Icon name="package" size={ 20 } /> }</span>;
}

/** The heading of a part of the account, with its own action beside it. */
export function PanelHead( { title, children }: { title: string; children?: ReactNode } ) {
	return (
		<header className="vulocart-account-panel-head">
			<h2>{ title }</h2>
			{ children }
		</header>
	);
}

/** Nothing here yet: why, and what to do about it. */
export function Empty( { icon, title, text, children }: { icon?: string; title: string; text?: string; children?: ReactNode } ) {
	return (
		<div className="vulocart-account-empty">
			<Icon name={ icon } size={ 28 } />
			<strong>{ title }</strong>
			{ text && <p>{ text }</p> }
			{ children }
		</div>
	);
}

/** The shape of what is on its way. */
export function Skeleton( { label = __( 'Loading…', 'vulocart' ), rows = 3 }: { label?: string; rows?: number } ) {
	return (
		<div className="vulocart-account-skeleton" role="status">
			<span className="vulocart-account-hidden">{ label }</span>
			{ Array.from( { length: rows }, ( _, index ) => (
				<span key={ index } className="vulocart-account-skeleton-row" />
			) ) }
		</div>
	);
}

/** Something that went wrong, read out at once. */
export function ErrorText( { children }: { children: ReactNode } ) {
	return (
		<p className="vulocart-account-error" role="alert">
			{ children }
		</p>
	);
}

/**
 * Runs `go` for a plain click, and leaves the browser its own ways to open a link (a new tab, a new window).
 *
 * @param go What the click does on this page.
 */
export const onPlainClick = ( go?: () => void ) => ( event: MouseEvent ) => {
	if ( ! go || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || 0 !== event.button ) {
		return;
	}

	event.preventDefault();
	go();
};

/** One order in the list: what was bought, when, where it is and what it cost. */
export function OrderRow( { order, href, onOpen }: { order: OrderSummary; href: string; onOpen?: () => void } ) {
	const [ first ] = order.items;
	const others = order.items.length - 1;

	return (
		<li>
			<a className="vulocart-account-row" href={ href } onClick={ onPlainClick( onOpen ) }>
				<Thumb image={ first?.image } />
				<span className="vulocart-account-list-main">
					<strong>
						{ first?.title ?? order.order_number }
						{ others > 0 &&
							' ' +
								sprintf(
									/* translators: %d: how many other products are in the order. */
									_n( 'and %d more', 'and %d more', others, 'vulocart' ),
									others
								) }
					</strong>
					<small>
						{ [
							order.order_number,
							formatDate( order.created_at ),
							/* translators: %d: number of items. */
							order.item_count > 1 && sprintf( _n( '%d item', '%d items', order.item_count, 'vulocart' ), order.item_count ),
						]
							.filter( Boolean )
							.join( ' · ' ) }
					</small>
				</span>
				<Status { ...orderStatus( order ) } />
				<span className="vulocart-account-list-total">{ formatMoney( order.total, order.currency ) }</span>
				<Icon name="next" />
			</a>
		</li>
	);
}

/** Up to two letters for somebody without a picture: "Pat Buyer" is PB. */
const initials = ( name: string ) => {
	const words = name.trim().split( /[\s@._-]+/ ).filter( Boolean );
	const chosen = words.length > 1 ? [ words[ 0 ], words[ words.length - 1 ] ] : words;

	return chosen
		.map( ( word ) => Array.from( word )[ 0 ] )
		.join( '' )
		.toUpperCase();
};

/** The page's outer box. It takes the button colours and corners of the theme. */
export function AccountBox( { children }: { children: ReactNode } ) {
	const box = useRef< HTMLDivElement >( null );

	useEffect( () => applyThemeTokens( box.current ), [] );

	return (
		<div ref={ box } className="vulocart-account">
			{ children }
		</div>
	);
}

interface ShellProps {
	customer: { name: string; email: string };
	tabs: AccountTab[];
	active: string;
	/** The address of a tab, so it can be opened in a new browser tab. */
	hrefOf: ( id: string ) => string;
	onChoose?: ( id: string ) => void;
	signOutUrl?: string;
	children: ReactNode;
}

/** The signed-in customer's page: who they are and the menu on one side, the chosen part on the other. */
export function AccountShell( { customer, tabs, active, hrefOf, onChoose, signOutUrl, children }: ShellProps ) {
	const nav = useRef< HTMLElement >( null );

	// On a phone the menu is a row that scrolls sideways: bring the chosen tab into it.
	useEffect( () => {
		const row = nav.current;
		const item = row?.querySelector< HTMLElement >( '[aria-current]' );

		if ( row && item && row.scrollWidth > row.clientWidth ) {
			row.scrollLeft += item.getBoundingClientRect().left - row.getBoundingClientRect().left - ( row.clientWidth - item.offsetWidth ) / 2;
		}
	}, [ active ] );

	return (
		<div className="vulocart-account-shell">
			<header className="vulocart-account-head">
				<span className="vulocart-account-avatar" aria-hidden="true">
					{ initials( customer.name || customer.email ) }
				</span>
				<span className="vulocart-account-who">
					<strong>{ customer.name || customer.email }</strong>
					{ customer.name !== customer.email && <small>{ customer.email }</small> }
				</span>
			</header>
			<nav ref={ nav } className="vulocart-account-nav" aria-label={ __( 'Your account', 'vulocart' ) }>
				{ tabs.map( ( tab ) => (
					<a key={ tab.id } href={ hrefOf( tab.id ) } aria-current={ tab.id === active ? 'page' : undefined } onClick={ onPlainClick( onChoose && ( () => onChoose( tab.id ) ) ) }>
						<Icon name={ tab.icon || 'folder' } />
						{ tab.label }
					</a>
				) ) }
			</nav>
			{ signOutUrl && (
				<a className="vulocart-account-sign-out" href={ signOutUrl }>
					<Icon name="sign-out" />
					<span>{ __( 'Sign out', 'vulocart' ) }</span>
				</a>
			) }
			<div className="vulocart-account-panel">{ children }</div>
		</div>
	);
}

export interface SignUpProps {
	busy?: boolean;
	error?: string | null;
	/** The address the link to set a password went to, once it is sent. */
	sentTo?: string | null;
	/** `website` is a field people never see; only a bot fills it. */
	onSubmit?: ( details: { name: string; email: string; website: string } ) => void;
}

/** "Create an account": a name and an email address, then a note to look for the link to set a password. */
function SignUpCard( { busy = false, error, sentTo, onSubmit }: SignUpProps ) {
	const [ name, setName ] = useState( '' );
	const [ email, setEmail ] = useState( '' );
	const [ website, setWebsite ] = useState( '' );

	return (
		<section>
			<Icon name="user-plus" size={ 24 } />
			<h2>{ __( 'Create an account', 'vulocart' ) }</h2>
			{ sentTo ? (
				<p className="vulocart-account-sent" role="status">
					<Icon name="check" size={ 18 } />
					<span>
						{ sprintf( /* translators: %s: email address. */ __( 'Check your inbox: we sent a link to %s. Open it to set your password, then sign in.', 'vulocart' ), sentTo ) }
					</span>
				</p>
			) : (
				<>
					<p>{ __( 'New here? We email you a link to set your password.', 'vulocart' ) }</p>
					<form
						className="vulocart-account-find"
						onSubmit={ ( event ) => {
							event.preventDefault();
							onSubmit?.( { name: name.trim(), email: email.trim(), website } );
						} }
					>
						<label>
							<span>{ __( 'Name', 'vulocart' ) }</span>
							<input type="text" required autoComplete="name" value={ name } onChange={ ( event ) => setName( event.target.value ) } />
						</label>
						<label>
							<span>{ __( 'Email address', 'vulocart' ) }</span>
							<input type="email" required autoComplete="email" value={ email } onChange={ ( event ) => setEmail( event.target.value ) } />
						</label>
						<label className="vulocart-account-trap" aria-hidden="true">
							<span>Website</span>
							<input type="text" tabIndex={ -1 } autoComplete="off" value={ website } onChange={ ( event ) => setWebsite( event.target.value ) } />
						</label>
						{ error && <ErrorText>{ error }</ErrorText> }
						<button type="submit" className="vulocart-account-action" disabled={ busy }>
							{ busy ? __( 'Creating…', 'vulocart' ) : __( 'Create account', 'vulocart' ) }
						</button>
					</form>
				</>
			) }
		</section>
	);
}

interface GuestCardsProps {
	/** Where to sign in, or empty when they are. */
	loginUrl?: string;
	number: string;
	token: string;
	busy?: boolean;
	error?: string | null;
	onNumber?: ( value: string ) => void;
	onToken?: ( value: string ) => void;
	onFind?: () => void;
	/** The "Create an account" card, when the store lets shoppers make one. */
	signUp?: SignUpProps;
}

/** What somebody who is not signed in sees: a way in, a way to make an account, and a way to one order without one. */
export function GuestCards( { loginUrl, number, token, busy = false, error, onNumber, onToken, onFind, signUp }: GuestCardsProps ) {
	return (
		<div className="vulocart-account-guest">
			{ loginUrl && (
				<section>
					<Icon name="user" size={ 24 } />
					<h2>{ __( 'Sign in to your account', 'vulocart' ) }</h2>
					<p>{ __( 'See all your orders, downloads and saved addresses.', 'vulocart' ) }</p>
					<a className="vulocart-account-primary wp-element-button" href={ loginUrl }>
						{ __( 'Sign in', 'vulocart' ) }
					</a>
				</section>
			) }
			{ signUp && <SignUpCard { ...signUp } /> }
			<section>
				<Icon name="search" size={ 24 } />
				<h2>{ __( 'Find an order', 'vulocart' ) }</h2>
				<p>{ __( 'Checked out as a guest? Use the order number and access token from your order email.', 'vulocart' ) }</p>
				<form
					className="vulocart-account-find"
					onSubmit={ ( event ) => {
						event.preventDefault();
						onFind?.();
					} }
				>
					<label>
						<span>{ __( 'Order number', 'vulocart' ) }</span>
						<input type="text" required value={ number } onChange={ ( event ) => onNumber?.( event.target.value ) } />
					</label>
					<label>
						<span>{ __( 'Access token', 'vulocart' ) }</span>
						<input type="text" required value={ token } onChange={ ( event ) => onToken?.( event.target.value ) } />
					</label>
					{ error && <ErrorText>{ error }</ErrorText> }
					{ /* One filled button on the page: signing in, when that is possible. */ }
					<button type="submit" className={ loginUrl ? 'vulocart-account-action' : 'vulocart-account-primary wp-element-button' } disabled={ busy }>
						{ busy ? __( 'Looking…', 'vulocart' ) : __( 'Find order', 'vulocart' ) }
					</button>
				</form>
			</section>
		</div>
	);
}
