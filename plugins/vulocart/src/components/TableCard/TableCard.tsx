import { createPortal, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import type { ComponentProps, CSSProperties } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { TableCard as ZyraTableCard, type QueryProps, type TableLabels } from '@zyra/table';
import { CalendarInput, SelectInput } from '@zyra/inputs';
import { RowActions, type RowAction } from './RowActions';
import { BulkBar } from './BulkBar';
import './table-card.scss';

type ZyraProps = ComponentProps< typeof ZyraTableCard >;
type Filter = NonNullable< ZyraProps[ 'filters' ] >[ number ];
type FilterValues = NonNullable< QueryProps[ 'filter' ] >;
type RowId = number;

/** A button in an empty state: a link when it has `href`, otherwise it runs `onClick`. */
export type EmptyAction = { label: string; href?: string; onClick?: () => void; primary?: boolean; icon?: string };

/** What a list shows when it has nothing at all yet (not when a search or filter hides everything). */
export type EmptyState = { title: string; description?: string; icon?: string; actions?: EmptyAction[] };

/** Wording for every list: short, sentence case, translatable (zyra's defaults are "2 Rows selected", "CSV"). */
const LABELS: TableLabels = {
	rowsSelected: ( count ) => sprintf( /* translators: %d: number of selected rows. */ _n( '%d selected', '%d selected', count, 'vulocart' ), count ),
	selectAll: __( 'Select all', 'vulocart' ),
	deselectAll: __( 'Clear selection', 'vulocart' ),
	bulkActions: __( 'Bulk actions', 'vulocart' ),
	csv: __( 'Export CSV', 'vulocart' ),
	filter: __( 'Filter', 'vulocart' ),
	reset: __( 'Clear filters', 'vulocart' ),
	showing: ( start, end, total ) => sprintf( /* translators: 1: first row, 2: last row, 3: all rows. */ __( '%1$d–%2$d of %3$d', 'vulocart' ), start, end, total ),
	previousPage: __( 'Previous page', 'vulocart' ),
	nextPage: __( 'Next page', 'vulocart' ),
	manageDisplay: __( 'Columns', 'vulocart' ),
};

const isSet = ( value: unknown ) => ( Array.isArray( value ) ? value.length > 0 : !! value );

/**
 * The filter row: one pill per filter. An unset filter is a dashed "+ Type" pill; a set one is a chip that names
 * the filter ("Type") with its value, and an × that removes just that filter. "Clear filters" once any is set.
 */
function FilterRow( {
	filters,
	values,
	onChange,
	onRemove,
	onClear,
	format,
	clearLabel,
}: {
	filters: Filter[];
	values: FilterValues;
	// eslint-disable-next-line no-unused-vars -- parameter names in a type signature, not variables.
	onChange: ( key: string, value: FilterValues[ string ] ) => void;
	// eslint-disable-next-line no-unused-vars -- a parameter name in a type signature, not a variable.
	onRemove: ( key: string ) => void;
	onClear: () => void;
	format?: string;
	clearLabel: string;
} ) {
	const active = Object.values( values ).filter( isSet ).length;

	return (
		<div className="table-filter-wrapper">
			<div className="table-filter">
				{ filters.map( ( filter ) => {
					const set = isSet( values[ filter.key ] );

					return (
						<div className={ `group-field vc-filter-pill${ set ? ' is-set' : '' }${ 'date' === filter.type ? ' is-date' : '' }` } key={ filter.key }>
							{ set && <span className="vc-filter-name">{ filter.label }</span> }
							{ 'date' === filter.type ? (
								// Only a range that is really applied is shown; until one is picked the field reads as the
								// filter's name, like the pills beside it.
								<CalendarInput
									value={ values[ filter.key ] || undefined }
									placeholder={ filter.label }
									onChange={ ( range: FilterValues[ string ] ) => range && onChange( filter.key, range ) }
									format={ format }
								/>
							) : (
								<SelectInput
									type={ filter.multiple ? 'multi-select' : 'single-select' }
									options={ ( filter.options || [] ).map( ( option ) => ( { label: option.label, value: String( option.value ) } ) ) }
									value={ values[ filter.key ] }
									placeholder={ filter.label }
									onChange={ ( selected: FilterValues[ string ] ) => onChange( filter.key, selected ) }
								/>
							) }
							{ set && (
								<button
									type="button"
									className="vc-filter-remove"
									aria-label={ sprintf( /* translators: %s: filter name. */ __( 'Remove the %s filter', 'vulocart' ), filter.label ) }
									onClick={ () => onRemove( filter.key ) }
								>
									<i className="adminfont-close" aria-hidden="true" />
								</button>
							) }
						</div>
					);
				} ) }
				{ active > 1 && (
					<button type="button" className="vc-filter-clear" onClick={ onClear }>
						{ clearLabel }
					</button>
				) }
			</div>
		</div>
	);
}

/** One empty state: an icon, a title, a line of help and its buttons. Drawn inside zyra's empty-table cell. */
function EmptyPanel( { icon = 'info', title, description, actions = [] }: EmptyState ) {
	return (
		<div className="vc-table-empty">
			<span className="vc-table-empty-icon" aria-hidden="true">
				<i className={ `adminfont-${ icon }` } />
			</span>
			<p className="vc-table-empty-title">{ title }</p>
			{ description && <p className="vc-table-empty-desc">{ description }</p> }
			{ actions.length > 0 && (
				<div className="vc-table-empty-actions">
					{ actions.map( ( action ) => {
						const className = `vc-table-empty-button${ action.primary ? ' is-primary' : '' }`;
						const content = (
							<>
								{ action.icon && <i className={ `adminfont-${ action.icon }` } aria-hidden="true" /> }
								{ action.label }
							</>
						);

						return action.href ? (
							<a key={ action.label } className={ className } href={ action.href }>
								{ content }
							</a>
						) : (
							<button key={ action.label } type="button" className={ className } onClick={ action.onClick }>
								{ content }
							</button>
						);
					} ) }
				</div>
			) }
		</div>
	);
}

/** How a set filter reads in a sentence: "Type: Physical". A date range just names the filter. */
const describeFilter = ( filter: Filter, value: FilterValues[ string ] ) => {
	if ( 'date' === filter.type ) {
		return filter.label;
	}

	const picked = ( Array.isArray( value ) ? value : [ value ] ).map( ( item ) => {
		const option = ( filter.options || [] ).find( ( candidate ) => String( candidate.value ) === String( item ) );

		return option ? option.label : String( item );
	} );

	return `${ filter.label }: ${ picked.join( ', ' ) }`;
};

/**
 * Every `type: 'action'` column is drawn by RowActions (up to four icon actions inline, more than four: two plus a
 * "more" menu) instead of zyra's own cell, which always keeps only two inline. zyra calls a column's `render` before its
 * action branch, and the column keeps `type: 'action'`, so the cell keeps its `action` class and styles.
 */
const withRowActions = ( headers: ZyraProps[ 'headers' ] ): ZyraProps[ 'headers' ] =>
	Object.fromEntries(
		Object.entries( headers ?? {} ).map( ( [ key, header ] ) => {
			const column = header as { type?: string; actions?: RowAction[]; render?: unknown };

			return [
				key,
				'action' === column.type && Array.isArray( column.actions ) && ! column.render
					? { ...( header as object ), render: ( row: Record< string, unknown > ) => <RowActions row={ row } actions={ column.actions as RowAction[] } /> }
					: header,
			];
		} )
	) as ZyraProps[ 'headers' ];

/** True when a key press lands in a field, where "/" is just a character. */
const typing = ( target: EventTarget | null ) => {
	const element = target as HTMLElement | null;

	return !! element && ( [ 'INPUT', 'TEXTAREA', 'SELECT' ].includes( element.tagName ) || element.isContentEditable );
};

/**
 * zyra's TableCard, laid out as one card: search and filter pills in a toolbar at the top, the rows, and the pager
 * at the bottom. Use it everywhere a list would use `TableCard` from '@zyra/table'; it takes exactly the same props.
 *
 * Filters: zyra builds its filter row only while fewer than two rows are ticked, and swaps it for the bulk bar from
 * the first tick, so filtering and selecting couldn't happen together. Here zyra gets no `filters`; this component
 * keeps their values and draws the row itself, in a slot it adds to zyra's `.admin-table-wrapper` (CSS places it
 * beside the search box). Every `onQueryUpdate` the list receives still carries `query.filter`, so list pages need
 * no other change. A changed filter clears the selection and refetches from page 1. zyra's page number is internal,
 * so when the list is past page 1 this presses zyra's own "1" pager button, which makes zyra report the query again
 * with the new filters merged in.
 *
 * Bulk actions: zyra keeps the ticked rows to itself and offers the actions in a dropdown. This reads the ticks from
 * the checkboxes (zyra renders one per row, in `ids` order) and shows BulkBar instead: the actions as buttons, on a
 * dark bar that floats at the bottom of the screen. zyra's own bar stays in the DOM, hidden, for its clear button.
 *
 * Empty states (drawn into zyra's empty-table cell, which only takes a plain string): while a search or a filter is
 * on, "No products match …" names what is on and offers Clear search / Clear all filters; otherwise `emptyState`
 * (when given) is the first-run panel with its buttons, and `emptyMessage` the plain fallback.
 */
export function TableCard( {
	filters = [],
	onQueryUpdate,
	labels,
	rows = [],
	ids = [],
	format,
	headers,
	emptyMessage,
	emptyState,
	noun,
	bulkActions = [],
	onBulkActionApply,
	onSelectCsvDownloadApply,
	...props
}: ZyraProps & {
	/** The first-run panel, for a list that has nothing at all yet. */
	emptyState?: EmptyState;
	/** What the rows are, plural and lower case ("products"), for "No products match …". */
	noun?: string;
} ) {
	const host = useRef< HTMLDivElement >( null );
	const [ slot, setSlot ] = useState< HTMLElement | null >( null );
	const [ values, setValues ] = useState< FilterValues >( {} );
	const [ searchText, setSearchText ] = useState( '' );
	const [ emptyCell, setEmptyCell ] = useState< HTMLElement | null >( null );
	const [ selected, setSelected ] = useState< RowId[] >( [] );
	const valuesRef = useRef< FilterValues >( {} );
	const lastQuery = useRef< QueryProps >( {} );
	const merged = { ...LABELS, ...labels };
	const hasFilters = filters.length > 0;
	const canSelect = bulkActions.length > 0 || !! onSelectCsvDownloadApply;

	useLayoutEffect( () => {
		const wrapper = host.current?.querySelector( ':scope > .admin-table-wrapper' );

		if ( ! hasFilters || ! wrapper ) {
			return;
		}

		const element = document.createElement( 'div' );
		element.className = 'filter-wrapper vc-table-filters';
		wrapper.appendChild( element );
		setSlot( element );

		return () => {
			element.remove();
			setSlot( null );
		};
	}, [ hasFilters ] );

	// zyra draws its empty-table cell itself, and redraws it at will; keep hold of whichever one is on screen.
	useLayoutEffect( () => {
		const element = host.current;

		if ( ! element ) {
			return undefined;
		}

		const find = () => {
			const cell = element.querySelector< HTMLElement >( '.admin-table-body .admin-column.empty-table' );

			setEmptyCell( ( current ) => ( current === cell ? current : cell ) );
		};

		find();
		const observer = new MutationObserver( find );
		observer.observe( element, { childList: true, subtree: true } );

		return () => observer.disconnect();
	}, [] );

	// The ticked rows, read from zyra's checkboxes after each change (zyra re-renders them from its own state).
	const readSelection = () => {
		const boxes = Array.from( host.current?.querySelectorAll< HTMLInputElement >( '.admin-table-body .admin-column.select > input[type="checkbox"]' ) ?? [] );
		const next = boxes.flatMap( ( box, index ) => {
			const id = ( ids as RowId[] )[ index ] ?? ( rows[ index ] as { id?: RowId } | undefined )?.id;

			return box.checked && undefined !== id ? [ id ] : [];
		} );

		setSelected( ( current ) => ( current.length === next.length && current.every( ( id, index ) => id === next[ index ] ) ? current : next ) );
	};

	useEffect( () => {
		const element = host.current;

		if ( ! element || ! canSelect ) {
			return undefined;
		}

		const onChange = ( event: Event ) => {
			if ( 'checkbox' === ( event.target as HTMLInputElement ).type ) {
				window.setTimeout( readSelection, 0 );
			}
		};

		element.addEventListener( 'change', onChange );

		return () => element.removeEventListener( 'change', onChange );
	} );

	// New rows (a page, a search): zyra may have kept or dropped ticks; read them again.
	useEffect( () => {
		window.setTimeout( readSelection, 0 );
	}, [ rows ] );

	// "/" jumps to this list's search box, as in most web apps.
	useEffect( () => {
		const onKey = ( event: KeyboardEvent ) => {
			if ( '/' !== event.key || event.metaKey || event.ctrlKey || event.altKey || typing( event.target ) ) {
				return;
			}

			const input = host.current?.querySelector< HTMLInputElement >( '.search-field input' );

			if ( input ) {
				event.preventDefault();
				input.focus();
			}
		};

		document.addEventListener( 'keydown', onKey );

		return () => document.removeEventListener( 'keydown', onKey );
	}, [] );

	/** Unticks every row, through zyra's own clear button (its selection is internal). */
	const clearSelection = () => {
		host.current?.querySelector< HTMLElement >( '.table-filter.bulk .action-item.count i' )?.click();
		setSelected( [] );
	};

	/** Ticks (or unticks) every row on this page, through zyra's header checkbox. */
	const toggleAll = () => {
		host.current?.querySelector< HTMLInputElement >( '.admin-table-header .header-col.select input' )?.click();
	};

	const report = ( query: QueryProps ) => onQueryUpdate?.( { ...query, filter: { ...( query.filter || {} ), ...valuesRef.current } } );

	const applyFilters = ( next: FilterValues ) => {
		valuesRef.current = next;
		setValues( next );

		// A new filter changes which rows are on screen; a bulk action must never reach rows the merchant can no
		// longer see, so the selection is cleared.
		clearSelection();

		if ( Number( lastQuery.current.paged || 1 ) > 1 ) {
			const firstPage = Array.from( host.current?.querySelectorAll< HTMLElement >( '.admin-pagination .pagination button' ) ?? [] ).find(
				( button ) => '1' === button.textContent?.trim()
			);

			if ( firstPage ) {
				firstPage.click();
				return;
			}
		}

		report( { ...lastQuery.current, paged: 1 } );
	};

	const removeFilter = ( key: string ) => {
		const next = { ...valuesRef.current };
		delete next[ key ];
		applyFilters( next );
	};

	/** Empties zyra's search box as if the merchant had, so zyra reports the query again. */
	const clearSearch = () => {
		const input = host.current?.querySelector< HTMLInputElement >( '.search-field input' );

		if ( ! input ) {
			return;
		}

		Object.getOwnPropertyDescriptor( HTMLInputElement.prototype, 'value' )?.set?.call( input, '' );
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.focus();
	};

	const clearEverything = () => {
		if ( ! searchText ) {
			applyFilters( {} );
			return;
		}

		// One refetch, not two: the filters go first without a report, then emptying the search makes zyra report
		// the query, which picks up the (now empty) filters.
		valuesRef.current = {};
		setValues( {} );
		clearSelection();
		clearSearch();
	};

	const setFilters = filters.filter( ( filter ) => isSet( values[ filter.key ] ) );
	const narrowed = !! searchText || setFilters.length > 0;

	let emptyPanel: EmptyState | null = null;

	if ( narrowed ) {
		const what = setFilters.map( ( filter ) => describeFilter( filter, values[ filter.key ] ) ).join( ' · ' );
		let title = noun
			? sprintf( /* translators: %s: what the list holds, plural, e.g. "products". */ __( 'No %s match these filters', 'vulocart' ), noun )
			: __( 'Nothing matches these filters', 'vulocart' );
		let description = __( 'Try removing a filter.', 'vulocart' );

		if ( searchText ) {
			title = noun
				? sprintf( /* translators: 1: what the list holds, plural, e.g. "products"; 2: the search text. */ __( 'No %1$s match “%2$s”', 'vulocart' ), noun, searchText )
				: sprintf( /* translators: %s: the search text. */ __( 'Nothing matches “%s”', 'vulocart' ), searchText );
			description = what
				? sprintf( /* translators: %s: the filters that are on, e.g. "Type: Physical". */ _n( '%s is also on. Check the spelling, or remove the filter.', '%s are also on. Check the spelling, or remove a filter.', setFilters.length, 'vulocart' ), what )
				: __( 'Check the spelling, or try a shorter search.', 'vulocart' );
		} else if ( what ) {
			description = sprintf( /* translators: %s: the filters that are on, e.g. "Type: Physical". */ __( 'On now: %s.', 'vulocart' ), what );
		}

		emptyPanel = {
			icon: 'search',
			title,
			description,
			actions: [
				...( searchText ? [ { label: __( 'Clear search', 'vulocart' ), onClick: clearSearch } ] : [] ),
				...( setFilters.length ? [ { label: searchText ? __( 'Clear all', 'vulocart' ) : __( 'Clear all filters', 'vulocart' ), onClick: clearEverything, primary: true } ] : [] ),
			],
		};
	} else if ( emptyState ) {
		emptyPanel = emptyState;
	} else if ( emptyMessage ) {
		// A list that only names its empty state still gets the panel, not zyra's grey "i" guard.
		emptyPanel = { icon: 'folder-open', title: emptyMessage };
	}

	// zyra hides its filter row on an empty table; here the row stays while a search or filter is on, so a filter
	// that matches nothing can still be changed.
	const showRow = rows.length > 0 || narrowed;

	return (
		<div
			ref={ host }
			className={ `vc-table-card${ hasFilters ? ' has-filters' : '' }${ selected.length ? ' has-selection' : '' }${ emptyPanel ? ' has-empty-panel' : '' }` }
			style={ { '--vc-rows-label': JSON.stringify( __( 'Rows per page', 'vulocart' ) ) } as CSSProperties }
		>
			<ZyraTableCard
				{ ...props }
				ids={ ids }
				headers={ withRowActions( headers ) }
				rows={ rows }
				format={ format }
				labels={ merged }
				filters={ [] }
				bulkActions={ bulkActions }
				onBulkActionApply={ onBulkActionApply }
				onSelectCsvDownloadApply={ onSelectCsvDownloadApply }
				emptyMessage={ narrowed ? __( 'Nothing matches. Try another search, or remove a filter.', 'vulocart' ) : emptyMessage }
				onQueryUpdate={ ( query: QueryProps ) => {
					lastQuery.current = query;
					setSearchText( String( query.searchValue ?? '' ).trim() );
					report( query );
				} }
			/>
			{ slot &&
				showRow &&
				createPortal(
					<FilterRow
						filters={ filters }
						values={ values }
						onChange={ ( key, value ) => applyFilters( { ...valuesRef.current, [ key ]: value } ) }
						onRemove={ removeFilter }
						onClear={ () => applyFilters( {} ) }
						format={ format }
						clearLabel={ merged.reset as string }
					/>,
					slot
				) }
			{ emptyCell && emptyPanel && createPortal( <EmptyPanel { ...emptyPanel } />, emptyCell ) }
			{ canSelect && selected.length > 0 && (
				<BulkBar
					anchor={ host }
					count={ selected.length }
					pageCount={ rows.length }
					actions={ bulkActions }
					onApply={ ( action ) => {
						onBulkActionApply?.( action, selected );
						clearSelection();
					} }
					onExport={ onSelectCsvDownloadApply ? () => onSelectCsvDownloadApply( selected ) : undefined }
					onToggleAll={ toggleAll }
					onClear={ clearSelection }
				/>
			) }
		</div>
	);
}

export default TableCard;
