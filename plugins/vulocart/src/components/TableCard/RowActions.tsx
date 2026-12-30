import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { IconComponent, TooltipComponent } from '@zyra/components';
import { ButtonInput } from '@zyra/inputs';

type Row = Record< string, unknown >;
type Value< T > = T | ( ( row: Row ) => T );

/** One entry of a table column's `actions` (same shape zyra's `type: 'action'` column takes). */
export interface RowAction {
	label: Value< string >;
	icon?: Value< string | ReactNode >;
	color?: Value< string >;
	className?: string;
	/** `button`: a worded action (Approve, Adjust stock). Anything else is an icon action. */
	type?: string;
	/** Always in the "more" menu, for steps that are seldom needed. */
	menu?: boolean;
	hidden?: ( row: Row ) => boolean;
	// eslint-disable-next-line no-unused-vars -- a parameter name in a type, not a variable.
	onClick: ( row: Row ) => void;
}

/** Up to this many icon actions show inline (one less beside a worded button); past it, the first two do and the rest go in the "more" menu. */
export const MAX_INLINE_ACTIONS = 4;
const INLINE_WHEN_OVERFLOWING = 2;

/** The same order in every list: view, edit, whatever else the row can do, then cancel and delete at the end. */
const ICON_ORDER: Record< string, number > = { eye: 0, edit: 1, close: 3, delete: 4 };
const DEFAULT_ORDER = 2;

const resolve = < T, >( value: Value< T > | undefined, row: Row ) => ( 'function' === typeof value ? ( value as ( row: Row ) => T )( row ) : value );

/**
 * A row's actions, in zyra's own markup (so the table styles in styles/admin.scss apply unchanged), with a different overflow
 * rule: zyra always shows two icons and puts the rest behind "more"; here every icon shows while there are at most
 * four, and only a fifth one sends all but the first two into the menu. Worded actions (`type: 'button'`) come first,
 * and the icons follow in the order of ICON_ORDER, whatever order the page lists them in.
 */
export function RowActions( { row, actions }: { row: Row; actions: RowAction[] } ) {
	const [ open, setOpen ] = useState( false );
	const ref = useRef< HTMLDivElement >( null );

	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}

		const close = ( event: MouseEvent ) => {
			if ( ! ref.current?.contains( event.target as Node ) ) {
				setOpen( false );
			}
		};
		const onKey = ( event: KeyboardEvent ) => 'Escape' === event.key && setOpen( false );

		document.addEventListener( 'mousedown', close );
		document.addEventListener( 'keydown', onKey );

		return () => {
			document.removeEventListener( 'mousedown', close );
			document.removeEventListener( 'keydown', onKey );
		};
	}, [ open ] );

	const visible = actions.filter( ( action ) => ! action.hidden?.( row ) );
	const worded = visible.filter( ( action ) => 'button' === action.type );
	const orderOf = ( action: RowAction ) => ICON_ORDER[ String( resolve( action.icon, row ) ?? '' ) ] ?? DEFAULT_ORDER;
	const icons = visible.filter( ( action ) => 'button' !== action.type ).sort( ( a, b ) => orderOf( a ) - orderOf( b ) );
	const direct = icons.filter( ( action ) => ! action.menu );
	const overflowing = direct.length > MAX_INLINE_ACTIONS - ( worded.length ? 1 : 0 );
	const inline = overflowing ? direct.slice( 0, INLINE_WHEN_OVERFLOWING ) : direct;
	const menu = icons.filter( ( action ) => ! inline.includes( action ) );

	return (
		<div className="table-action" ref={ ref }>
			{ worded.length > 0 && (
				<div className="table-action-buttons">
					{ worded.map( ( action, index ) => {
						const icon = resolve( action.icon, row );

						return (
							<ButtonInput
								key={ index }
								buttons={ {
									text: resolve( action.label, row ) ?? '',
									rightIcon: 'string' === typeof icon ? icon : 'pagination-next-arrow',
									color: resolve( action.color, row ) ?? 'text-purple',
									className: action.className,
									onClick: () => action.onClick( row ),
								} }
							/>
						);
					} ) }
				</div>
			) }
			{ inline.length > 0 && (
				<div className="inline-actions">
					{ inline.map( ( action, index ) => (
						<TooltipComponent key={ index } text={ resolve( action.label, row ) ?? '' } position="top-right">
							<IconComponent name={ String( resolve( action.icon, row ) ?? '' ) } onClick={ () => action.onClick( row ) } />
						</TooltipComponent>
					) ) }
				</div>
			) }
			{ menu.length > 0 && (
				<div className="action-icons">
					<IconComponent name="more-vertical" title={ __( 'More actions', 'vulocart' ) } onClick={ () => setOpen( ( value ) => ! value ) } />
					<div className={ `action-dropdown ${ open ? 'show' : '' }` }>
						<ul>
							{ menu.map( ( action, index ) => (
								<li
									key={ index }
									role="button"
									tabIndex={ 0 }
									onClick={ () => {
										action.onClick( row );
										setOpen( false );
									} }
									onKeyDown={ ( event ) => {
										if ( 'Enter' === event.key || ' ' === event.key ) {
											event.preventDefault();
											action.onClick( row );
											setOpen( false );
										}
									} }
								>
									<IconComponent name={ String( resolve( action.icon, row ) ?? '' ) } />
									<span className="tooltip-name">{ resolve( action.label, row ) }</span>
								</li>
							) ) }
						</ul>
					</div>
				</div>
			) }
		</div>
	);
}

export default RowActions;
