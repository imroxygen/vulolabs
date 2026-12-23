import { createPortal, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import type { RefObject } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';

type Action = { label: string; value: string };

/** Shown as buttons on the bar; past this many, the rest go in a "More" menu. */
const VISIBLE = 3;

/** A destructive action gets the red text and sits last, after a divider. */
const isDanger = ( action: Action ) => /delete|trash|remove/i.test( action.value );

/**
 * The bulk bar: a dark strip that floats at the bottom of the screen, centred under the table, while rows are
 * ticked. It names how many rows are ticked, offers to tick the whole page, and shows the actions as buttons (the
 * first three, then "More"), with Delete last and in red. Escape clears the selection.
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
	const [ left, setLeft ] = useState< number | null >( null );
	const [ menu, setMenu ] = useState( false );
	const menuRef = useRef< HTMLDivElement >( null );

	// Centre the bar under the table (the admin menu takes the left of the screen).
	useLayoutEffect( () => {
		const place = () => {
			const table = anchor.current?.querySelector( '.admin-table-wrapper' ) as HTMLElement | null;
			const rect = table?.getBoundingClientRect();

			setLeft( rect ? rect.left + rect.width / 2 : null );
		};

		place();
		window.addEventListener( 'resize', place );

		return () => window.removeEventListener( 'resize', place );
	}, [ anchor ] );

	useEffect( () => {
		const onKey = ( event: KeyboardEvent ) => {
			if ( 'Escape' !== event.key ) {
				return;
			}

			if ( menu ) {
				setMenu( false );
			} else {
				onClear();
			}
		};
		const onDown = ( event: MouseEvent ) => {
			if ( menu && ! menuRef.current?.contains( event.target as Node ) ) {
				setMenu( false );
			}
		};

		document.addEventListener( 'keydown', onKey );
		document.addEventListener( 'mousedown', onDown );

		return () => {
			document.removeEventListener( 'keydown', onKey );
			document.removeEventListener( 'mousedown', onDown );
		};
	}, [ menu, onClear ] );

	const safe = actions.filter( ( action ) => ! isDanger( action ) );
	const danger = actions.filter( isDanger );
	const shown = safe.length > VISIBLE + 1 ? safe.slice( 0, VISIBLE ) : safe;
	const more = safe.length > VISIBLE + 1 ? safe.slice( VISIBLE ) : [];

	return createPortal(
		<div className="vc-bulk-bar" role="toolbar" aria-label={ __( 'Bulk actions', 'vulocart' ) } style={ null !== left ? { left } : undefined }>
			<span className="vc-bulk-count" aria-live="polite">
				{ sprintf( /* translators: %d: number of selected rows. */ _n( '%d selected', '%d selected', count, 'vulocart' ), count ) }
			</span>

			{ count < pageCount && (
				<button type="button" className="vc-bulk-link" onClick={ onToggleAll }>
					{ sprintf( /* translators: %d: rows on this page. */ __( 'Select all %d on this page', 'vulocart' ), pageCount ) }
				</button>
			) }

			{ ( shown.length > 0 || onExport ) && <span className="vc-bulk-divider" aria-hidden="true" /> }

			{ shown.map( ( action ) => (
				<button key={ action.value } type="button" onClick={ () => onApply( action.value ) }>
					{ action.label }
				</button>
			) ) }

			{ more.length > 0 && (
				<div className="vc-bulk-more" ref={ menuRef }>
					<button type="button" aria-haspopup="menu" aria-expanded={ menu } onClick={ () => setMenu( ( open ) => ! open ) }>
						{ __( 'More', 'vulocart' ) }
						<i className="adminfont-keyboard-arrow-down" aria-hidden="true" />
					</button>
					{ menu && (
						<ul role="menu">
							{ more.map( ( action ) => (
								<li key={ action.value } role="none">
									<button
										type="button"
										role="menuitem"
										onClick={ () => {
											setMenu( false );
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
			) }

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
