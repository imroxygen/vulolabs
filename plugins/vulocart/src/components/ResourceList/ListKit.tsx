import { useEffect, useState } from '@wordpress/element';
import type { ReactNode } from 'react';
import type { AxiosInstance } from 'axios';
import { __ } from '@wordpress/i18n';
import { NoticeManager, PopupComponent } from '@zyra/components';
import { ButtonInput } from '@zyra/inputs';

/**
 * Small shared pieces for the list pages built on `ResourceList` (coupons, shipping zones and rates): the page's
 * primary "Add New" button in the header's top-right, one card holding a searchable table, create/edit in a popup,
 * and a lightbox confirm before anything destructive. vulocart-pro has its own copy (its bundle is separate).
 */

export interface HeaderButton {
	text: string;
	icon?: string;
	color?: string;
	disabled?: boolean;
	onClick: () => void;
}

/**
 * Puts any content in the top-right of the page header. The header belongs to the free plugin's engine
 * frame (`EngineScreen`), reached through `window.vulocartEngineHeader`; the content is removed when the
 * page unmounts. Pass `null` for pages with nothing to show.
 */
export function useHeaderNode( node: ReactNode ) {
	useEffect( () => {
		// eslint-disable-next-line no-unused-vars -- a parameter name in a type, not a variable.
		const channel = ( window as unknown as { vulocartEngineHeader?: { set: ( content: ReactNode ) => void } } ).vulocartEngineHeader;

		if ( ! channel ) {
			return undefined;
		}

		channel.set( node );

		return () => channel.set( null );
		// The content's handlers change every render; re-sending them is cheap (only the header re-renders).
	} );
}

/** The header buttons, as one zyra button row; a button without an icon gets the "+" of an add button. */
export function headerButtons( buttons: HeaderButton[] ) {
	return buttons.length ? <ButtonInput buttons={ buttons.map( ( button ) => ( { icon: 'plus', ...button } ) ) } /> : null;
}

/** Puts buttons in the top-right of the page header (see useHeaderNode()). Pass `null` for pages with nothing to add. */
export function useHeaderAction( action: HeaderButton | HeaderButton[] | null ) {
	useHeaderNode( headerButtons( action ? ( Array.isArray( action ) ? action : [ action ] ) : [] ) );
}

/** A floating success/error toast, through the admin's toast (`window.vulocartToast`), or a zyra notice before it exists. */
export function notify( type: 'success' | 'error', message: string, key = 'vulocart' ) {
	const toast = ( window as unknown as { vulocartToast?: ( kind: 'success' | 'error', text: string ) => void } ).vulocartToast;

	if ( toast ) {
		toast( type, message );

		return;
	}

	NoticeManager.add( { uniqueKey: key, type, position: 'float', message } );
}

interface ConfirmPopupProps {
	open: boolean;
	title: string;
	message: string;
	confirmText?: string;
	onConfirm: () => void;
	onCancel: () => void;
}

/** The lightbox confirmation used in place of `window.confirm()`. */
export function ConfirmPopup( { open, title, message, confirmText, onConfirm, onCancel }: ConfirmPopupProps ) {
	return (
		<PopupComponent position="lightbox" open={ open } onClose={ onCancel } width={ 31.25 } height="auto">
			<div className="popup-confirm">
				<i className="popup-icon adminfont-suspended admin-badge zyra-red"></i>
				<div className="title">{ title }</div>
				<div className="desc">{ message }</div>
				<ButtonInput
					position="center"
					buttons={ [
						{ icon: 'close', text: __( 'Cancel', 'vulocart' ), color: 'red', onClick: onCancel },
						{ icon: 'delete', text: confirmText ?? __( 'Delete', 'vulocart' ), onClick: onConfirm },
					] }
				/>
			</div>
		</PopupComponent>
	);
}

/** Status → badge colour shared by the list pages. */
export const STATUS_COLOR: Record< string, string > = {
	active: 'green',
	paid: 'green',
	published: 'green',
	past_due: 'red',
	failed: 'red',
	paused: 'yellow',
	pending: 'yellow',
	draft: 'yellow',
	canceled: 'red',
	cancelled: 'red',
	refunded: 'blue',
	inactive: 'yellow',
};

interface TableQuery {
	paged?: number | string;
	per_page?: number | string;
	searchValue?: string;
	filter?: Record< string, string >;
	categoryFilter?: string;
}

const DEFAULT_PER_PAGE = 10;

/**
 * Search, filter and paginate a list that was fetched whole - what these small admin lists need.
 * `matches` decides whether a row fits the search text; `filters` maps a TableCard filter key to a
 * test of a row against that filter's chosen value (a blank or `all` value matches everything).
 */
export function useClientTable< T >(
	items: T[],
	matches: ( item: T, search: string ) => boolean,
	filters: Record< string, ( item: T, value: string ) => boolean > = {},
	/** Which status tab a row belongs to - enables the TableCard's status tabs (`all` matches every row). */
	categoryOf?: ( item: T ) => string
) {
	const [ query, setQuery ] = useState< TableQuery >( {} );

	const search = ( query.searchValue ?? '' ).trim().toLowerCase();
	const perPage = Number( query.per_page ) || DEFAULT_PER_PAGE;
	const paged = Number( query.paged ) || 1;

	const visible = items.filter( ( item ) => {
		if ( search && ! matches( item, search ) ) {
			return false;
		}

		if ( categoryOf && query.categoryFilter && 'all' !== query.categoryFilter && categoryOf( item ) !== query.categoryFilter ) {
			return false;
		}

		return Object.entries( filters ).every( ( [ key, test ] ) => {
			const value = query.filter?.[ key ];

			return ! value || 'all' === value || test( item, value );
		} );
	} );

	return {
		rows: visible.slice( ( paged - 1 ) * perPage, paged * perPage ),
		/** Every row matching the search and filters, across all pages - what "Export CSV" writes. */
		matching: visible,
		total: visible.length,
		query,
		onQueryUpdate: ( next: TableQuery ) => setQuery( next ),
	};
}

/** Downloads rows as a CSV file: `columns` maps a column key to its heading and the text for a row. */
export function downloadCsv< T >( columns: Record< string, { label: string; value: ( row: T ) => string | number } >, rows: T[], filename: string ) {
	if ( ! rows.length ) {
		return;
	}

	const quote = ( value: string | number ) => `"${ String( value ?? '' ).replace( /"/g, '""' ) }"`;
	const lines = [
		Object.values( columns ).map( ( column ) => quote( column.label ) ).join( ',' ),
		...rows.map( ( row ) => Object.values( columns ).map( ( column ) => quote( column.value( row ) ) ).join( ',' ) ),
	];

	const url = URL.createObjectURL( new Blob( [ lines.join( '\n' ) ], { type: 'text/csv;charset=utf-8;' } ) );
	const link = document.createElement( 'a' );

	link.href = url;
	link.download = `${ filename }-${ new Date().toISOString().slice( 0, 10 ) }.csv`;
	link.click();
	URL.revokeObjectURL( url );
}

/**
 * Loads every row of a list endpoint. Most endpoints cap a page (often 20 or 100) and say how many pages there are in
 * `X-WP-TotalPages`; a search over only the first page would miss everything else, so this reads the rest too.
 * An endpoint that sends no such header is read once.
 */
export async function fetchAll< T >( client: AxiosInstance, path: string, params: Record< string, unknown > = {} ): Promise< T[] > {
	const perPage = Number( params.per_page ) || 100;
	const first = await client.get< T[] >( path, { params: { ...params, per_page: perPage, page: 1 } } );
	const pages = Math.min( Number( first.headers[ 'x-wp-totalpages' ] ) || 1, 50 );
	const rows = Array.isArray( first.data ) ? first.data : [];

	if ( pages <= 1 || ! Array.isArray( first.data ) ) {
		return first.data;
	}

	const rest = await Promise.all(
		Array.from( { length: pages - 1 }, ( _, index ) => client.get< T[] >( path, { params: { ...params, per_page: perPage, page: index + 2 } } ) )
	);

	return rest.reduce< T[] >( ( all, response ) => all.concat( response.data ), rows );
}

/** Loads a list once (dropdown options, lookup names); an empty list until it arrives or if it fails. */
export function useFetch< T >( client: AxiosInstance, path: string, params?: Record< string, unknown > ): T[] {
	const [ data, setData ] = useState< T[] >( [] );

	useEffect( () => {
		client
			.get< T[] >( path, { params } )
			.then( ( response ) => setData( Array.isArray( response.data ) ? response.data : [] ) )
			.catch( () => setData( [] ) );
	}, [ path ] );

	return data;
}
