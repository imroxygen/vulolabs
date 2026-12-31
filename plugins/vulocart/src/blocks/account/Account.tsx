/* global vulocartFrontendData */
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { OrderSections, type OrderSection } from '../shared/OrderSections';
import { AddressesTab } from './Addresses';
import { client, errorMessage } from './client';
import { Icon } from './Icon';
import { AccountBox, AccountShell, Empty, ErrorText, GuestCards, PanelHead, Skeleton, Status, type AccountTab } from './parts';
import { OrderDetail, OrdersTab, type AccountOrder } from './Orders';
import './account.scss';

/**
 * The customer account page (`vulocart/account` block).
 *
 * - A signed-in customer gets a menu: Orders, Downloads, Addresses, and whatever modules add through the
 *   `vulocart_account_tabs` filter (classes/Customer/AccountRest.php). A module tab shows the sections its
 *   `vulocart_account_tab_{id}` filter returns, unless a renderer was registered for it in the browser:
 *   `( window.vulocartAccountTabs = window.vulocartAccountTabs || {} )[ id ] = ( context ) => ReactNode`. The object
 *   is read when a tab opens, so a script that loads before or after this one can register. The page puts the tab's
 *   name above it.
 * - A guest following the link in their order email (`?vc_order=…&vc_token=…`) sees that one order. Otherwise a guest
 *   is offered to sign in, to create an account (when the store allows it, classes/Customer/Registration.php), or to
 *   look an order up by its number and access token.
 *
 * What is open is in the address (`?tab=…`, `?vc_order=…`), so the browser's Back button and a bookmark work.
 *
 * Plain axios and useState, like the other storefront blocks: there is no wp-admin context here.
 */

interface Customer {
	name: string;
	email: string;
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

/** What a browser-registered tab renderer receives. */
export interface AccountTabContext {
	tab: AccountTab;
	client: typeof client;
	customer: Customer;
}

declare global {
	interface Window {
		vulocartAccountTabs?: Record< string, ( context: AccountTabContext ) => ReactNode >;
	}
}

/** Every download the customer bought, with what is left on each link. */
function DownloadsTab( { title }: { title: string } ) {
	const [ downloads, setDownloads ] = useState< Download[] | null >( null );
	const [ failed, setFailed ] = useState( false );

	useEffect( () => {
		client
			.get< Download[] >( '/customer/me/downloads' )
			.then( ( response ) => setDownloads( response.data ) )
			.catch( () => setFailed( true ) );
	}, [] );

	return (
		<>
			<PanelHead title={ title } />
			{ failed && <ErrorText>{ __( 'Your downloads could not be loaded.', 'vulocart' ) }</ErrorText> }
			{ ! downloads && ! failed && <Skeleton label={ __( 'Loading your downloads…', 'vulocart' ) } /> }
			{ downloads && ! downloads.length && (
				<Empty icon="download" title={ __( 'No downloads yet', 'vulocart' ) } text={ __( 'Files and online access you buy will appear here.', 'vulocart' ) } />
			) }
			{ !! downloads?.length && (
				<ul className="vulocart-account-list">
					{ downloads.map( ( download ) => (
						<li key={ download.id }>
							<span className="vulocart-account-thumb">
								<Icon name="file" size={ 20 } />
							</span>
							<span className="vulocart-account-list-main">
								<strong>{ download.title }</strong>
								<small>{ [ download.file_name, download.status_text ].filter( Boolean ).join( ' · ' ) }</small>
							</span>
							{ download.available && download.url ? (
								<a className="vulocart-account-action" href={ download.url } rel="nofollow">
									{ 'access' === download.kind ? __( 'Open', 'vulocart' ) : __( 'Download', 'vulocart' ) }
									<span className="vulocart-account-hidden"> { download.title }</span>
								</a>
							) : (
								<Status tone="off" label={ __( 'Unavailable', 'vulocart' ) } />
							) }
						</li>
					) ) }
				</ul>
			) }
		</>
	);
}

/** A tab a module added: its browser renderer when it registered one, else the sections its PHP filter returns. */
function ModuleTab( { tab, customer }: { tab: AccountTab; customer: Customer } ) {
	const renderer = window.vulocartAccountTabs?.[ tab.id ];
	const [ sections, setSections ] = useState< OrderSection[] | null >( null );
	const [ failed, setFailed ] = useState( false );

	useEffect( () => {
		if ( renderer ) {
			return;
		}

		client
			.get< OrderSection[] >( `/customer/me/account/${ tab.id }` )
			.then( ( response ) => setSections( response.data ) )
			.catch( () => setFailed( true ) );
	}, [ tab.id, renderer ] );

	return (
		<>
			<PanelHead title={ tab.label } />
			{ renderer && renderer( { tab, client, customer } ) }
			{ failed && <ErrorText>{ __( 'This could not be loaded. Please try again.', 'vulocart' ) }</ErrorText> }
			{ ! renderer && ! sections && ! failed && <Skeleton rows={ 2 } /> }
			{ sections && ! sections.length && <Empty icon={ tab.icon } title={ __( 'Nothing here yet', 'vulocart' ) } /> }
			<OrderSections sections={ sections } />
		</>
	);
}

interface OrderLink {
	number: string;
	token: string;
}

/** The order number and token from an order email's account link, when this page was opened from one. */
const linkedOrder = (): OrderLink | null => {
	const params = new URLSearchParams( window.location.search );
	const number = params.get( 'vc_order' );
	const token = params.get( 'vc_token' );

	return number && token ? { number, token } : null;
};

/** This page's address with other parameters. */
const pageUrl = ( params: Record< string, string | null | undefined > ) => {
	const url = new URL( window.location.href );

	[ 'tab', 'vc_order', 'vc_token', 'pay' ].forEach( ( name ) => url.searchParams.delete( name ) );
	Object.entries( params ).forEach( ( [ name, value ] ) => value && url.searchParams.set( name, value ) );
	url.hash = '';

	return url.toString();
};

/** A guest: the order from their email link, or a way to sign in or look an order up by its number and access token. */
function GuestAccount( { linked }: { linked: OrderLink | null } ) {
	const [ order, setOrder ] = useState< AccountOrder | null >( null );
	const [ error, setError ] = useState< string | null >( null );
	const [ busy, setBusy ] = useState( !! linked );
	const [ number, setNumber ] = useState( linked?.number ?? '' );
	const [ token, setToken ] = useState( linked?.token ?? '' );
	const [ signUp, setSignUp ] = useState< { busy: boolean; error: string | null; sentTo: string | null } >( { busy: false, error: null, sentTo: null } );

	const createAccount = ( details: { name: string; email: string; website: string } ) => {
		setSignUp( { busy: true, error: null, sentTo: null } );
		client
			.post( '/customer/register', details )
			.then( () => setSignUp( { busy: false, error: null, sentTo: details.email } ) )
			.catch( ( reason ) => setSignUp( { busy: false, error: errorMessage( reason, __( 'Your account could not be created. Please try again.', 'vulocart' ) ), sentTo: null } ) );
	};

	const lookUp = () => {
		setBusy( true );
		setError( null );
		client
			.get< AccountOrder >( '/orders/track', { params: { order_number: number.trim(), access_token: token.trim() } } )
			.then( ( response ) => setOrder( response.data ) )
			.catch( () => setError( __( 'No order found with that order number and access token.', 'vulocart' ) ) )
			.finally( () => setBusy( false ) );
	};

	useEffect( () => {
		if ( linked ) {
			lookUp();
		}
		// eslint-disable-next-line react-hooks/exhaustive-deps -- the link's order is looked up once.
	}, [] );

	if ( order ) {
		const back = vulocartFrontendData.isLoggedIn ? { href: pageUrl( {} ), label: __( 'Your account', 'vulocart' ) } : undefined;

		return <OrderDetail order={ order } back={ back } onPaid={ lookUp } />;
	}

	if ( linked && busy ) {
		return <Skeleton label={ __( 'Loading your order…', 'vulocart' ) } />;
	}

	return (
		<GuestCards
			loginUrl={ vulocartFrontendData.isLoggedIn ? undefined : vulocartFrontendData.currentUser?.loginUrl }
			number={ number }
			token={ token }
			busy={ busy }
			error={ error }
			onNumber={ setNumber }
			onToken={ setToken }
			onFind={ lookUp }
			signUp={ vulocartFrontendData.canSignUp ? { ...signUp, onSubmit: createAccount } : undefined }
		/>
	);
}

/** What the address says is open. */
const readRoute = () => {
	const params = new URLSearchParams( window.location.search );

	return { tab: params.get( 'tab' ) ?? 'orders', order: params.get( 'vc_order' ) };
};

/** The signed-in customer's menu and the part of the account they chose. */
function CustomerAccount( { customer, tabs }: { customer: Customer; tabs: AccountTab[] } ) {
	const [ route, setRoute ] = useState( readRoute );
	const top = useRef< HTMLDivElement >( null );
	const isFirst = useRef( true );
	const current = tabs.find( ( tab ) => tab.id === route.tab ) ?? tabs[ 0 ];

	useEffect( () => {
		const onBack = () => setRoute( readRoute() );

		window.addEventListener( 'popstate', onBack );

		return () => window.removeEventListener( 'popstate', onBack );
	}, [] );

	// A part that opens is where the reader goes on, also with a keyboard or a screen reader.
	useEffect( () => {
		if ( isFirst.current ) {
			isFirst.current = false;
			return;
		}

		top.current?.focus( { preventScroll: true } );

		if ( top.current && top.current.getBoundingClientRect().top < 0 ) {
			top.current.scrollIntoView( { block: 'start' } );
		}
	}, [ route.tab, route.order ] );

	const go = ( tab: string, order: string | null = null ) => {
		window.history.pushState( null, '', pageUrl( { tab, vc_order: order } ) );
		setRoute( { tab, order } );
	};

	let content: ReactNode;

	switch ( current?.id ) {
		case 'orders':
			content = (
				<OrdersTab
					title={ current.label }
					open={ route.order }
					hrefOf={ ( number ) => pageUrl( { tab: 'orders', vc_order: number } ) }
					onOpen={ ( number ) => go( 'orders', number ) }
				/>
			);
			break;
		case 'downloads':
			content = <DownloadsTab title={ current.label } />;
			break;
		case 'addresses':
			content = <AddressesTab title={ current.label } />;
			break;
		default:
			content = current ? <ModuleTab key={ current.id } tab={ current } customer={ customer } /> : null;
	}

	return (
		<AccountShell
			customer={ customer }
			tabs={ tabs }
			active={ current?.id ?? '' }
			hrefOf={ ( id ) => pageUrl( { tab: id } ) }
			onChoose={ ( id ) => go( id ) }
			signOutUrl={ vulocartFrontendData.currentUser?.logoutUrl }
		>
			<div ref={ top } className="vulocart-account-content" tabIndex={ -1 }>
				{ content }
			</div>
		</AccountShell>
	);
}

/** The account page: a guest view, or the signed-in customer's account. */
export function Account() {
	const [ linked ] = useState( linkedOrder );
	const [ account, setAccount ] = useState< { customer: Customer; tabs: AccountTab[] } | null >( null );
	const [ failed, setFailed ] = useState( false );
	const isGuest = !! linked || ! vulocartFrontendData.isLoggedIn || failed;

	useEffect( () => {
		if ( isGuest ) {
			return;
		}

		client
			.get< { customer: Customer; tabs: AccountTab[] } >( '/customer/me/account' )
			.then( ( response ) => setAccount( response.data ) )
			// A page served from a cache can carry an expired nonce: offer the guest view rather than nothing.
			.catch( () => setFailed( true ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- loaded once.
	}, [] );

	return (
		<AccountBox>
			{ isGuest && <GuestAccount linked={ linked } /> }
			{ ! isGuest && ! account && <Skeleton label={ __( 'Loading your account…', 'vulocart' ) } rows={ 4 } /> }
			{ ! isGuest && account && <CustomerAccount { ...account } /> }
		</AccountBox>
	);
}
