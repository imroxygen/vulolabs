import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { ButtonInput } from '@zyra/inputs';
import { addDays, parse, shortDate, ymd } from './report';

export interface Range {
	from: string;
	to: string;
}

type Preset = '7' | '30' | '90' | 'month' | 'last-month' | 'year';

const PRESETS: { value: Preset; label: string }[] = [
	{ value: '7', label: __( 'Last 7 days', 'vulocart' ) },
	{ value: '30', label: __( 'Last 30 days', 'vulocart' ) },
	{ value: '90', label: __( 'Last 90 days', 'vulocart' ) },
	{ value: 'month', label: __( 'This month', 'vulocart' ) },
	{ value: 'last-month', label: __( 'Last month', 'vulocart' ) },
	{ value: 'year', label: __( 'This year', 'vulocart' ) },
];

/** The dates a preset covers, counted back from the store's today. */
function rangeOf( preset: Preset, today: string ): Range {
	const end = parse( today );

	switch ( preset ) {
		case 'month':
			return { from: ymd( new Date( end.getFullYear(), end.getMonth(), 1 ) ), to: today };
		case 'last-month':
			return { from: ymd( new Date( end.getFullYear(), end.getMonth() - 1, 1 ) ), to: ymd( new Date( end.getFullYear(), end.getMonth(), 0 ) ) };
		case 'year':
			return { from: ymd( new Date( end.getFullYear(), 0, 1 ) ), to: today };
		default:
			return { from: ymd( addDays( end, 1 - Number( preset ) ) ), to: today };
	}
}

/** `Nov 25 – Dec 24`. */
export const rangeText = ( { from, to }: Range ) =>
	from === to ? shortDate( from ) : sprintf( /* translators: 1: first day, 2: last day. */ __( '%1$s – %2$s', 'vulocart' ), shortDate( from ), shortDate( to ) );

/** The dates of the report: one button that says them, opening the usual periods and any two dates. */
export function DatesMenu( { value, today, onChange }: { value: Range; today: string; onChange: ( range: Range ) => void } ) { // eslint-disable-line no-unused-vars -- a parameter name in a type.
	const [ open, setOpen ] = useState( false );
	const [ picked, setPicked ] = useState< Preset >( '30' );
	const [ own, setOwn ] = useState< Range >( value );
	const ref = useRef< HTMLDivElement >( null );
	const button = useRef< HTMLButtonElement >( null );

	useEffect( () => {
		if ( ! open ) {
			return undefined;
		}

		const close = ( event: MouseEvent ) => {
			if ( ! ref.current?.contains( event.target as Node ) ) {
				setOpen( false );
			}
		};
		const escape = ( event: KeyboardEvent ) => {
			if ( 'Escape' === event.key ) {
				setOpen( false );
				button.current?.focus();
			}
		};

		document.addEventListener( 'mousedown', close );
		document.addEventListener( 'keydown', escape );

		return () => {
			document.removeEventListener( 'mousedown', close );
			document.removeEventListener( 'keydown', escape );
		};
	}, [ open ] );

	const covers = ( preset: Preset ) => {
		const range = rangeOf( preset, today );
		return range.from === value.from && range.to === value.to;
	};
	// On some days two periods are the same dates (This month and Last 7 days on the 7th): the one that was picked wins.
	const current = PRESETS.find( ( preset ) => preset.value === picked && covers( picked ) ) ?? PRESETS.find( ( preset ) => covers( preset.value ) );

	const choose = ( range: Range ) => {
		onChange( range );
		setOpen( false );
		button.current?.focus();
	};

	return (
		<div className="vcr-dates" ref={ ref }>
			<button
				ref={ button }
				type="button"
				className="admin-btn btn-purple"
				aria-haspopup="dialog"
				aria-expanded={ open }
				onClick={ () => {
					setOwn( value );
					setOpen( ! open );
				} }
			>
				<i className="adminfont-calendar" aria-hidden="true" />
				{ current && <span>{ current.label }</span> }
				<span className={ current ? 'vcr-dates-range' : undefined }>{ rangeText( value ) }</span>
				<i className="adminfont-keyboard-arrow-down" aria-hidden="true" />
			</button>

			{ open && (
				<div className="vcr-dates-panel" role="dialog" aria-label={ __( 'Dates', 'vulocart' ) }>
					<ul>
						{ PRESETS.map( ( preset ) => (
							<li key={ preset.value }>
								<button
									type="button"
									aria-pressed={ preset === current }
									onClick={ () => {
										setPicked( preset.value );
										choose( rangeOf( preset.value, today ) );
									} }
								>
									<span>{ preset.label }</span>
									<span className="vcr-dates-range">{ rangeText( rangeOf( preset.value, today ) ) }</span>
								</button>
							</li>
						) ) }
					</ul>
					<form
						onSubmit={ ( event ) => {
							event.preventDefault();
							choose( own );
						} }
					>
						<label>
							<span>{ __( 'From', 'vulocart' ) }</span>
							<input type="date" required value={ own.from } max={ own.to || today } onChange={ ( event ) => setOwn( { ...own, from: event.target.value } ) } />
						</label>
						<label>
							<span>{ __( 'To', 'vulocart' ) }</span>
							<input type="date" required value={ own.to } min={ own.from } max={ today } onChange={ ( event ) => setOwn( { ...own, to: event.target.value } ) } />
						</label>
						<ButtonInput
							wrapperClass="is-inline"
							buttons={ [ {
								text: __( 'Show these dates', 'vulocart' ),
								disabled: ! own.from || ! own.to || own.from > own.to || own.to > today,
								onClick: () => choose( own ),
							} ] }
						/>
					</form>
				</div>
			) }
		</div>
	);
}
