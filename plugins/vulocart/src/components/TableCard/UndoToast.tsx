import { createPortal, useEffect, useRef, useState } from '@wordpress/element';
import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import { useDockedPosition } from './useDockedPosition';

type RowId = number;

/** How long the merchant has to press Undo before the delete is sent. */
const UNDO_MS = 8000;

type Options = {
	/**
	 * Sends the delete. `keepalive` is true when the page is being left: the request must then be a `fetch` with
	 * `keepalive: true` so the browser still sends it after the page is gone.
	 */
	// eslint-disable-next-line no-unused-vars -- parameter names in a type signature, not variables.
	commit: ( ids: RowId[], keepalive: boolean ) => Promise< unknown >;
	/** The toast's wording for this many rows, e.g. "3 products deleted". */
	// eslint-disable-next-line no-unused-vars -- a parameter name in a type signature, not a variable.
	message: ( count: number ) => string;
};

/** True when a key press lands in a field, where Cmd/Ctrl+Z belongs to the field. */
const typing = ( target: EventTarget | null ) => {
	const element = target as HTMLElement | null;

	return !! element && ( [ 'INPUT', 'TEXTAREA', 'SELECT' ].includes( element.tagName ) || element.isContentEditable );
};

/** The toast's box, docked under the list's table like the bulk bar it replaces. */
function DockedToast( { children }: { children: ReactNode } ) {
	const ref = useRef< HTMLDivElement >( null );
	const position = useDockedPosition( () => document.querySelector< HTMLElement >( '.vc-table-card > .admin-table-wrapper' ), ref );

	return (
		<div ref={ ref } className="vc-undo-toast" role="status" style={ position }>
			{ children }
		</div>
	);
}

/**
 * Delete with Undo instead of "Are you sure?": the rows leave the list at once and a toast offers Undo for a few
 * seconds; only then is the delete sent. Leaving the page, or starting another delete, sends a waiting one at once.
 *
 * `hidden` holds the ids to leave out of the rows on screen (the server still has them until the delete is sent).
 * `schedule( ids )` starts a delete; `toast` is the element to render.
 */
export function useUndoableDelete( { commit, message }: Options ) {
	const [ hidden, setHidden ] = useState< RowId[] >( [] );
	const [ waiting, setWaiting ] = useState< RowId[] >( [] );
	const batch = useRef< { ids: RowId[]; timer: number } | null >( null );
	const commitRef = useRef( commit );
	commitRef.current = commit;

	/** Sends the waiting delete now. A failure puts the rows back (the REST error toast says why). */
	const flush = ( keepalive = false ) => {
		const current = batch.current;

		if ( ! current ) {
			return;
		}

		window.clearTimeout( current.timer );
		batch.current = null;
		setWaiting( [] );

		commitRef.current( current.ids, keepalive ).catch( () => setHidden( ( ids ) => ids.filter( ( id ) => ! current.ids.includes( id ) ) ) );
	};

	const schedule = ( ids: RowId[] ) => {
		if ( ! ids.length ) {
			return;
		}

		flush();
		batch.current = { ids, timer: window.setTimeout( () => flush(), UNDO_MS ) };
		setWaiting( ids );
		setHidden( ( current ) => [ ...current, ...ids ] );
	};

	const undo = () => {
		const current = batch.current;

		if ( ! current ) {
			return;
		}

		window.clearTimeout( current.timer );
		batch.current = null;
		setWaiting( [] );
		setHidden( ( ids ) => ids.filter( ( id ) => ! current.ids.includes( id ) ) );
	};

	// Leaving the page (or this screen) never loses a delete the merchant asked for.
	useEffect( () => {
		const onLeave = () => flush( true );

		window.addEventListener( 'pagehide', onLeave );

		return () => {
			window.removeEventListener( 'pagehide', onLeave );
			flush();
		};
	}, [] );

	// Cmd/Ctrl+Z undoes, as in most apps, while the toast is up.
	useEffect( () => {
		if ( ! waiting.length ) {
			return undefined;
		}

		const onKey = ( event: KeyboardEvent ) => {
			if ( 'z' === event.key.toLowerCase() && ( event.metaKey || event.ctrlKey ) && ! event.shiftKey && ! typing( event.target ) ) {
				event.preventDefault();
				undo();
			}
		};

		document.addEventListener( 'keydown', onKey );

		return () => document.removeEventListener( 'keydown', onKey );
	}, [ waiting ] );

	const toast = waiting.length
		? createPortal(
				<DockedToast key={ waiting.join( ',' ) }>
					<span className="vc-undo-text">{ message( waiting.length ) }</span>
					<button type="button" className="vc-undo-button" onClick={ undo }>
						{ __( 'Undo', 'vulocart' ) }
					</button>
					<button type="button" className="vc-undo-close" aria-label={ __( 'Dismiss', 'vulocart' ) } onClick={ () => flush() }>
						<i className="adminfont-close" aria-hidden="true" />
					</button>
					<span className="vc-undo-timer" style={ { animationDuration: `${ UNDO_MS }ms` } } aria-hidden="true" />
				</DockedToast>,
				document.body
		  )
		: null;

	return { hidden, schedule, toast };
}
