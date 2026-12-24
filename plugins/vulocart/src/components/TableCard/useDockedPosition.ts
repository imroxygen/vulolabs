import { useLayoutEffect, useState } from '@wordpress/element';
import type { CSSProperties, RefObject } from 'react';

/** Space between the table's last row and the bar, and between the bar and the screen's edge. */
const GAP = 12;
const EDGE = 24;

/**
 * Where a floating bar (the bulk bar, the Undo toast) sits: centred under the table, just below its last row; once the
 * table runs past the bottom of the screen, pinned to the screen's bottom edge instead. Without this a short list left
 * the bar stranded at the foot of an empty screen, far from the rows it acts on.
 */
export function useDockedPosition( findTable: () => HTMLElement | null | undefined, bar: RefObject< HTMLElement | null > ): CSSProperties | undefined {
	const [ style, setStyle ] = useState< CSSProperties | undefined >( undefined );

	useLayoutEffect( () => {
		let frame = 0;

		const place = () => {
			const table = findTable();
			const rect = table?.getBoundingClientRect();

			if ( ! rect ) {
				setStyle( undefined );
				return;
			}

			const height = bar.current?.offsetHeight ?? 0;
			const bottom = Math.max( EDGE, window.innerHeight - rect.bottom - GAP - height );
			const left = rect.left + rect.width / 2;

			setStyle( ( current ) => ( current && current.bottom === bottom && current.left === left ? current : { left, bottom } ) );
		};

		const schedule = () => {
			window.cancelAnimationFrame( frame );
			frame = window.requestAnimationFrame( place );
		};

		place();
		window.addEventListener( 'resize', schedule );
		window.addEventListener( 'scroll', schedule, true );

		// Rows coming and going (a delete, a page change) move the table's end.
		const table = findTable();
		const observer = 'undefined' !== typeof ResizeObserver && table ? new ResizeObserver( schedule ) : null;
		observer?.observe( table as HTMLElement );

		return () => {
			window.cancelAnimationFrame( frame );
			window.removeEventListener( 'resize', schedule );
			window.removeEventListener( 'scroll', schedule, true );
			observer?.disconnect();
		};
	}, [] );

	return style;
}
