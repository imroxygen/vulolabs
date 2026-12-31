import { createPortal, useEffect, useRef, useState } from '@wordpress/element';
import type { RefObject } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useDockedPosition } from './useDockedPosition';

/** `group`: shown with the others of its group in one menu named after it ("Payment"), with `label` as the item. */
type Action = { label: string; value: string; group?: string };

/** Shown as buttons on the bar; past this many, the rest go in a "More" menu. */
const VISIBLE = 3;

/** A destructive action gets the red text and sits last, after a divider. */
const isDanger = ( action: Action ) => /delete|trash|remove/i.test( action.value );

/**
 * The bulk bar: a dark strip that floats just under the table (or at the bottom of the screen, for a long table) while rows are
 * ticked. It names how many rows are ticked, offers to tick the whole page, and shows the actions as buttons (the
 * first three, then "More"), a menu per action group, and Delete last and in red. Escape clears the selection.
 */
export function BulkBar( {
	anchor,
	count,
	pageCount,
	actions,
	onApply,
	onExport,
	onToggleAll,
	onClear,
}: {
	anchor: RefObject< HTMLDivElement | null >;
	count: number;
	pageCount: number;
	actions: Action[];
	// eslint-disable-next-line no-unused-vars -- a parameter name in a type signature, not a variable.
	onApply: ( action: string ) => void;
	onExport?: () => void;
	onToggleAll: () => void;
	onClear: () => void;
} ) {
	// The open menu: "more" or a group's name.
	const [ menu, setMenu ] = useState< string | null >( null );

	// Just under the table's last row, centred on it (see useDockedPosition).
	const barRef = useRef< HTMLDivElement >( null );
	const position = useDockedPosition( () => anchor.current?.querySelector< HTMLElement >( ':scope > .admin-table-wrapper' ), barRef );

	useEffect( () => {
		const onKey = ( event: KeyboardEvent ) => {
			if ( 'Escape' !== event.key ) {
				return;
			}

			if ( menu ) {
				setMenu( null );
			} else {
				onClear();
			}
		};
		const onDown = ( event: MouseEvent ) => {
			if ( menu && ! ( event.target as Element ).closest?.( '.vc-bulk-more' ) ) {
				setMenu( null );
			}
		};

		document.addEventListener( 'keydown', onKey );
		document.addEventListener( 'mousedown', onDown );

		return () => {
			document.removeEventListener( 'keydown', onKey );
			document.removeEventListener( 'mousedown', onDown );
		};
	}, [ menu, onClear ] );

	const groups = [ ...new Set( actions.flatMap( ( action ) => ( action.group ? [ action.group ] : [] ) ) ) ];
	const safe = actions.filter( ( action ) => ! action.group && ! isDanger( action ) );
	const danger = actions.filter( ( action ) => ! action.group && isDanger( action ) );

	const renderMenu = ( key: string, label: string, items: Action[] ) => (
		<div key={ key } className="vc-bulk-more">
			<button type="button" aria-haspopup="menu" aria-expanded={ key === menu } onClick={ () => setMenu( ( open ) => ( key === open ? null : key ) ) }>
				{ label }
				<i className="adminfont-keyboard-arrow-down" aria-hidden="true" />
			</button>
			{ key === menu && (
				<ul role="menu" aria-label={ label }>
					{ items.map( ( action ) => (
						<li key={ action.value } role="none">
							<button
								type="button"
								role="menuitem"
								onClick={ () => {
									setMenu( null );
									onApply( action.value );
								} }
							>
								{ action.label }
							</button>
						</li>
					) ) }
				</ul>
			) }
		</div>
	);
	const shown = safe.length > VISIBLE + 1 ? safe.slice( 0, VISIBLE ) : safe;
	const more = safe.length > VISIBLE + 1 ? safe.slice( VISIBLE ) : [];

	return createPortal(
		<div ref={ barRef } className="vc-bulk-bar" role="toolbar" aria-label={ __( 'Bulk actions', 'vulocart' ) } style={ position }>
			<span className="vc-bulk-count" aria-live="polite">
				{ sprintf( /* translators: %d: number of selected rows. */ _n( '%d selected', '%d selected', count, 'vulocart' ), count ) }
			</span>

			{ count < pageCount && (
				<button type="button" className="vc-bulk-link" onClick={ onToggleAll }>
					{ sprintf( /* translators: %d: rows on this page. */ __( 'Select all %d on this page', 'vulocart' ), pageCount ) }
				</button>
			) }

			{ ( shown.length > 0 || groups.length > 0 || onExport ) && <span className="vc-bulk-divider" aria-hidden="true" /> }

			{ shown.map( ( action ) => (
				<button key={ action.value } type="button" onClick={ () => onApply( action.value ) }>
					{ action.label }
				</button>
			) ) }

			{ groups.map( ( group ) =>
				renderMenu(
					`group:${ group }`,
					group,
					actions.filter( ( action ) => group === action.group )
				)
			) }

			{ more.length > 0 && renderMenu( 'more', __( 'More', 'vulocart' ), more ) }

			{ onExport && (
				<button type="button" onClick={ onExport }>
					<i className="adminfont-download" aria-hidden="true" />
					{ __( 'Export CSV', 'vulocart' ) }
				</button>
			) }

			{ danger.length > 0 && <span className="vc-bulk-divider" aria-hidden="true" /> }

			{ danger.map( ( action ) => (
				<button key={ action.value } type="button" className="is-danger" onClick={ () => onApply( action.value ) }>
					<i className="adminfont-delete" aria-hidden="true" />
					{ action.label }
				</button>
			) ) }

			<span className="vc-bulk-divider" aria-hidden="true" />
			<button type="button" className="vc-bulk-close" aria-label={ __( 'Clear selection', 'vulocart' ) } onClick={ onClear }>
				<i className="adminfont-close" aria-hidden="true" />
			</button>
		</div>,
		document.body
	);
}

export default BulkBar;
