/* global vulocartLocalizer */
import { Fragment, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { addFilter, removeFilter } from '@wordpress/hooks';
import { __, _n, sprintf } from '@wordpress/i18n';
import axios from 'axios';
import type { ReactNode } from 'react';
import { ButtonInput } from '@zyra/inputs';
import { notify } from '../../../src/components/ResourceList/ListKit';
import { ImagePicker, type MediaItem } from './ImagePicker';
import { Swatch } from './Swatch';
import {
	activeOptions,
	blankVariant,
	combos,
	fromConfig,
	generatedSku,
	guessColor,
	keyOf,
	money,
	priceRange,
	SYMBOLS,
	toConfig,
	uid,
	type Combo,
	type Option,
	type ShowAs,
	type Variant,
	type VariantsConfig,
} from './variantsModel';
import { getState, patchVariant, restructure, selectDefault, setState, shapeStyle, useVariantsState } from './variantsStore';
import './product-variants.scss';
import { client } from '../../../src/services/client';
import { toWeightUnit, type WeightUnit } from '../../../src/services/weight';

export interface EditorContext {
	id: number | null;
	currency: string;
	markDirty: () => void;
	productName: string;
	/** The product's weight, in `weightUnit`. */
	weight: string;
	weightUnit?: WeightUnit;
	images: MediaItem[];
	addImages: ( items: MediaItem[] ) => void;
	removeImage: ( id: number ) => void;
}

const MAX_OPTIONS = 3;
const DRAFT_KEY = ( id: number ) => `vulocart_variant_draft_${ id }`;

const TYPE_LABEL: Record< ShowAs, string > = {
	color: __( 'Colour swatch', 'vulocart' ),
	image: __( 'Image swatch', 'vulocart' ),
	button: __( 'Button', 'vulocart' ),
	dropdown: __( 'Dropdown', 'vulocart' ),
};

const SHORT_TYPE: Record< ShowAs, string > = {
	color: __( 'Colour', 'vulocart' ),
	image: __( 'Image', 'vulocart' ),
	button: __( 'Button', 'vulocart' ),
	dropdown: __( 'Dropdown', 'vulocart' ),
};

const PRESETS: Array< { name: string; label: string; showAs: ShowAs; values: string[] } > = [
	{ name: 'Colour', label: __( 'Colour', 'vulocart' ), showAs: 'color', values: [ __( 'Red', 'vulocart' ), __( 'Blue', 'vulocart' ) ] },
	{ name: 'Size', label: __( 'Size', 'vulocart' ), showAs: 'button', values: [ 'S', 'M', 'L', 'XL' ] },
	{ name: 'Material', label: __( 'Material', 'vulocart' ), showAs: 'image', values: [ __( 'Cotton', 'vulocart' ), __( 'Linen', 'vulocart' ) ] },
	{ name: 'Style', label: __( 'Style', 'vulocart' ), showAs: 'dropdown', values: [ __( 'Classic', 'vulocart' ), __( 'Relaxed', 'vulocart' ) ] },
];

const NAME_SUGGESTIONS = [ 'Colour', 'Size', 'Material', 'Style', 'Pattern', 'Fit' ];

const decimal = ( value: string ) => value.replace( /[^0-9.]/g, '' );
const digits = ( value: string ) => value.replace( /[^0-9]/g, '' );

/** Uploads files into the media library; the caller adds them to the product gallery. */
function uploadFiles( files: File[] ): Promise< MediaItem[] > {
	return Promise.all(
		files.map( ( file ) => {
			const body = new FormData();
			body.append( 'file', file, file.name );

			return axios
				.post( `${ vulocartLocalizer.apiUrl }/wp/v2/media`, body, { headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } } )
				.then( ( response ) => ( { id: Number( response.data.id ), url: String( response.data.source_url ) } ) );
		} )
	);
}

/** The steps strip, the save checks and the "Price every active variant" check all read the same rules. */
export function variantChecks( options: Option[], variants: Record< string, Variant >, editing: string[] ) {
	const all = combos( options );
	const enabled = all.filter( ( combo ) => variants[ keyOf( combo ) ]?.enabled );
	const missing = enabled.filter( ( combo ) => '' === ( variants[ keyOf( combo ) ]?.price ?? '' ) ).length;

	return {
		all,
		enabled,
		missing,
		optionsDone: activeOptions( options ).length > 0 && 0 === editing.length,
		pricesDone: all.length > 0 && 0 === missing,
		photosDone: all.some( ( combo ) => null !== ( variants[ keyOf( combo ) ]?.imageId ?? null ) ),
	};
}

/** Save problems in the order the spec lists them. */
export function saveProblems(): string[] {
	const { options, variants, editing } = getState();
	const check = variantChecks( options, variants, editing );
	const problems: string[] = [];

	if ( editing.length ) {
		problems.push( __( 'Finish editing your options – click Done', 'vulocart' ) );
	}

	if ( ! check.all.length ) {
		problems.push( __( 'Add at least one option with values', 'vulocart' ) );
	} else {
		if ( ! check.enabled.length ) {
			problems.push( __( 'Turn on at least one variant', 'vulocart' ) );
		}

		if ( check.missing ) {
			/* translators: %d: number of variants. */
			problems.push( sprintf( _n( '%d variant needs a price', '%d variants need a price', check.missing, 'vulocart' ), check.missing ) );
		}
	}

	return problems;
}

/**
 * The Variants card of a Variable product (`vulocart_product_variants_section`), as in the Variable product
 * prototype: steps strip, options with "Show as" and swatches, a grouped variant table with bulk tools and a detail
 * row, and an image picker. Everything is kept in the shared store and saved with the product's Save button.
 */
export function ProductVariantsEditor( { context }: { context: EditorContext } ) {
	const s = useVariantsState();
	const [ picker, setPicker ] = useState< null | { title: string; current: number | null; extra?: ReactNode; onPick: ( id: number | null, all: boolean ) => void } >( null );
	const [ allPrice, setAllPrice ] = useState( '' );
	const [ bulk, setBulk ] = useState( { price: '', sale: '', qty: '' } );
	const [ groupPrices, setGroupPrices ] = useState< Record< string, string > >( {} );
	const [ nameError, setNameError ] = useState< string | null >( null );
	const [ drag, setDrag ] = useState< null | { option: string; index: number; over: number | null } >( null );
	const card = useRef< HTMLDivElement >( null );
	const latest = useRef( context );
	latest.current = context;

	const currency = context.currency || 'USD';
	const symbol = SYMBOLS[ currency ] ?? currency;
	const images: MediaItem[] = useMemo( () => {
		const known = new Map( context.images.map( ( image ) => [ image.id, image ] ) );

		Object.entries( s.imageUrls ).forEach( ( [ id, url ] ) => ! known.has( Number( id ) ) && known.set( Number( id ), { id: Number( id ), url } ) );

		return Array.from( known.values() );
	}, [ context.images, s.imageUrls ] );
	const urlOf = ( id: number | null ) => ( null === id ? null : images.find( ( image ) => image.id === id )?.url ?? null );

	/* ------------------------------------------------------------ load */

	useEffect( () => {
		if ( getState().loaded ) {
			return;
		}

		const start = ( config: VariantsConfig | null ) => {
			const loaded = config && config.options.length ? fromConfig( config, toWeightUnit( latest.current.weightUnit ) ) : null;

			setState( {
				loaded: true,
				// A new product starts empty: the merchant adds options one step at a time.
				options: loaded?.options ?? [],
				variants: loaded?.variants ?? {},
				defaultKey: loaded?.defaultKey ?? null,
				swatchShape: loaded?.swatchShape ?? 'round',
				imageUrls: Object.fromEntries( ( config?.images ?? [] ).map( ( image ) => [ image.id, image.url ] ) ),
			} );
			restructure( getState().options );
			selectDefault();
		};

		if ( null === context.id ) {
			start( null );
			return;
		}

		const draft = window.sessionStorage?.getItem( DRAFT_KEY( context.id ) );

		if ( draft ) {
			const parsed = JSON.parse( draft ) as { config: VariantsConfig; error: string };
			start( parsed.config );
			notify( 'error', parsed.error );
			latest.current.markDirty();
			return;
		}

		client
			.get< { variants_config: VariantsConfig } >( `/products/${ context.id }/variant-setup` )
			.then( ( response ) => start( response.data.variants_config ) )
			.catch( () => notify( 'error', __( 'The variants could not be loaded. Reload the page before saving.', 'vulocart' ) ) );
		// Loads once per page.
	}, [] );

	/* ------------------------------------------------------------ save hooks */

	useEffect( () => {
		addFilter( 'vulocart_product_save_problems', 'vulocart/product-variants', ( problems: Array< { message: string; target?: string } > ) => {
			const found = saveProblems();

			setState( { tried: true } );

			if ( ! found.length ) {
				return problems;
			}

			// Scroll the card into the middle of the screen and pulse it once.
			const node = card.current?.closest( '.vulocart-card, .card, section' ) ?? card.current;
			node?.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			node?.classList.remove( 'vx-flash' );
			void ( node as HTMLElement | undefined )?.offsetWidth;
			node?.classList.add( 'vx-flash' );

			/* translators: %d: number of other problems. */
			const more = found.length > 1 ? sprintf( __( ' (+%d more)', 'vulocart' ), found.length - 1 ) : '';

			return [ ...problems, { message: found[ 0 ] + more } ];
		} );

		addFilter( 'vulocart_product_after_save', 'vulocart/product-variants', ( pending: Array< Promise< string | null > >, info: { id: number; isNew: boolean } ) => {
			const { options, variants, defaultKey, swatchShape } = getState();
			const config = toConfig( options, variants, defaultKey, swatchShape, toWeightUnit( latest.current.weightUnit ) );

			const save = client
				.put( `/products/${ info.id }/variant-setup`, { variants_config: config } )
				.then( () => {
					window.sessionStorage?.removeItem( DRAFT_KEY( info.id ) );
					setState( { tried: false } );
					return null;
				} )
				.catch( ( error ) => {
					const message = error?.response?.data?.message || __( 'The variants could not be saved.', 'vulocart' );

					// A new product moves to its edit page: keep the variants for it there instead of losing them.
					if ( info.isNew ) {
						window.sessionStorage?.setItem( DRAFT_KEY( info.id ), JSON.stringify( { config, error: message } ) );
					}

					return message;
				} );

			return [ ...pending, save ];
		} );

		return () => {
			removeFilter( 'vulocart_product_save_problems', 'vulocart/product-variants' );
			removeFilter( 'vulocart_product_after_save', 'vulocart/product-variants' );
		};
	}, [] );

	const dirty = () => latest.current.markDirty();

	// An image removed from the product gallery is cleared from every variant and swatch that used it.
	const galleryIds = useRef< number[] >( context.images.map( ( image ) => image.id ) );

	useEffect( () => {
		const now = context.images.map( ( image ) => image.id );
		const gone = galleryIds.current.filter( ( id ) => ! now.includes( id ) );
		galleryIds.current = now;

		if ( gone.length ) {
			setState( ( current ) => ( {
				variants: Object.fromEntries( Object.entries( current.variants ).map( ( [ key, variant ] ) => [ key, gone.includes( variant.imageId ?? -1 ) ? { ...variant, imageId: null } : variant ] ) ),
				options: current.options.map( ( option ) => ( { ...option, values: option.values.map( ( value ) => ( gone.includes( value.imageId ?? -1 ) ? { ...value, imageId: null } : value ) ) } ) ),
				imageUrls: Object.fromEntries( Object.entries( current.imageUrls ).filter( ( [ id ] ) => ! gone.includes( Number( id ) ) ) ),
				pickImage: gone.includes( current.pickImage ?? -1 ) ? null : current.pickImage,
			} ) );
		}
	}, [ context.images ] );

	if ( ! s.loaded ) {
		return <p className="vulocart-field-hint">{ __( 'Loading variants…', 'vulocart' ) }</p>;
	}

	const check = variantChecks( s.options, s.variants, s.editing );
	const active = activeOptions( s.options );
	const grouped = active.length > 1;

	/* ------------------------------------------------------------ option actions */

	const setOptions = ( options: Option[] ) => {
		restructure( options );
		dirty();
	};

	const updateOption = ( id: string, change: ( option: Option ) => Option, structural = true ) => {
		const options = s.options.map( ( option ) => ( option.id === id ? change( option ) : option ) );

		if ( structural ) {
			setOptions( options );
		} else {
			setState( { options } );
			dirty();
		}
	};

	const focusSoon = ( selector: string ) => window.setTimeout( () => ( card.current?.querySelector( selector ) as HTMLInputElement | null )?.focus(), 30 );

	const addOption = ( preset?: ( typeof PRESETS )[ number ] ) => {
		if ( s.options.length >= MAX_OPTIONS ) {
			return;
		}

		const option: Option = {
			id: uid( 'o' ),
			name: preset?.label ?? '',
			showAs: preset?.showAs ?? 'button',
			attributeId: null,
			values: ( preset?.values ?? [] ).map( ( label ) => ( { id: uid( 'v' ), label, color: 'color' === preset?.showAs ? guessColor( label ) : null, imageId: null } ) ),
		};

		// Adding an option closes the others that are complete.
		const stillEditing = s.editing.filter( ( id ) => {
			const other = s.options.find( ( o ) => o.id === id );

			return other && ( ! other.name.trim() || ! other.values.length );
		} );

		setState( { editing: [ ...stillEditing, option.id ] } );
		setOptions( [ ...s.options, option ] );
		focusSoon( preset ? `#vadd-${ option.id }` : `[data-oname="${ option.id }"]` );
	};

	const done = ( editedOption: Option ) => {
		// Values still sitting in the box (typed, Enter not pressed) count too.
		const input = card.current?.querySelector< HTMLInputElement >( `#vadd-${ editedOption.id }` );
		const latest = getState().options;
		const typed = withTyped( latest.find( ( o ) => o.id === editedOption.id ) ?? editedOption, input?.value ?? '' );
		const option = typed.option;
		const options = latest.map( ( o ) => ( o.id === option.id ? option : o ) );

		if ( input ) {
			input.value = '';
		}

		if ( typed.added ) {
			setOptions( options );
		}

		if ( ! option.name.trim() ) {
			notify( 'error', __( 'Give the option a name', 'vulocart' ) );
			setNameError( option.id );
			return;
		}

		if ( ! option.values.length ) {
			notify( 'error', __( 'Add at least one value', 'vulocart' ) );
			focusSoon( `#vadd-${ option.id }` );
			return;
		}

		if ( options.some( ( other ) => other.id !== option.id && other.name.trim().toLowerCase() === option.name.trim().toLowerCase() ) ) {
			notify( 'error', __( 'Another option already uses that name', 'vulocart' ) );
			return;
		}

		if ( 'image' === option.showAs && option.values.some( ( value ) => null === value.imageId ) ) {
			notify( 'success', __( 'Tip: some image swatches have no picture yet', 'vulocart' ) );
		}

		setState( ( current ) => ( { editing: current.editing.filter( ( id ) => id !== option.id ) } ) );
		restructure( options );
	};

	const deleteOption = ( option: Option ) => {
		const priced = Object.values( s.variants ).some( ( variant ) => '' !== variant.price );

		/* translators: %s: option name. */
		if ( priced && ! window.confirm( sprintf( __( 'Delete “%s”? Variants will be regenerated.', 'vulocart' ), option.name || __( 'this option', 'vulocart' ) ) ) ) {
			return;
		}

		setState( { editing: s.editing.filter( ( id ) => id !== option.id ) } );
		setOptions( s.options.filter( ( o ) => o.id !== option.id ) );
		notify( 'success', __( 'Option removed', 'vulocart' ) );
	};

	const setShowAs = ( option: Option, showAs: ShowAs ) =>
		updateOption(
			option.id,
			( o ) => ( { ...o, showAs, values: 'color' === showAs ? o.values.map( ( v ) => ( { ...v, color: v.color ?? guessColor( v.label ) } ) ) : o.values } ),
			false
		);

	const renameOption = ( option: Option, name: string ) => {
		setNameError( null );
		const toColor = /^colou?rs?$/i.test( name.trim() ) && 'button' === option.showAs;

		updateOption( option.id, ( o ) => ( {
			...o,
			name,
			showAs: toColor ? 'color' : o.showAs,
			values: toColor ? o.values.map( ( v ) => ( { ...v, color: v.color ?? guessColor( v.label ) } ) ) : o.values,
		} ) );
	};

	// The option with the comma-separated text added as values (duplicates skipped).
	const withTyped = ( option: Option, text: string ) => {
		const labels = text.split( ',' ).map( ( label ) => label.trim() ).filter( Boolean );
		const fresh = [ ...option.values ];

		for ( const label of labels ) {
			if ( ! fresh.some( ( value ) => value.label.toLowerCase() === label.toLowerCase() ) ) {
				fresh.push( { id: uid( 'v' ), label, color: 'color' === option.showAs ? guessColor( label ) : null, imageId: null } );
			}
		}

		return { labels, option: { ...option, values: fresh }, added: fresh.length - option.values.length };
	};

	const addValues = ( option: Option, input: HTMLInputElement, refocus = true ) => {
		const typed = withTyped( option, input.value );

		if ( typed.labels.length && ! typed.added ) {
			notify( 'error', __( 'That value already exists', 'vulocart' ) );
		}

		input.value = '';

		if ( typed.added ) {
			updateOption( option.id, () => typed.option );
		}

		if ( refocus ) {
			input.focus();
		}
	};

	const moveValue = ( option: Option, from: number, to: number ) => {
		if ( from === to ) {
			return;
		}

		const values = [ ...option.values ];
		const [ moved ] = values.splice( from, 1 );
		values.splice( to, 0, moved );
		updateOption( option.id, ( o ) => ( { ...o, values } ), false );
	};

	/* ------------------------------------------------------------ images */

	const upload = ( files: File[] ) =>
		uploadFiles( files )
			.then( ( added ) => {
				latest.current.addImages( added );
				setState( ( current ) => ( { imageUrls: { ...current.imageUrls, ...Object.fromEntries( added.map( ( image ) => [ image.id, image.url ] ) ) } } ) );
				/* translators: %d: number of images. */
				notify( 'success', sprintf( _n( '%d image added', '%d images added', added.length, 'vulocart' ), added.length ) );
				return added;
			} )
			.catch( () => {
				notify( 'error', __( 'The image could not be uploaded.', 'vulocart' ) );
				return [];
			} );

	const variantPhoto = ( combo: Combo ) => {
		const key = keyOf( combo );
		const visual = combo.find( ( part ) => 'color' === part.o.showAs || 'image' === part.o.showAs ) ?? combo[ 0 ];

		setPicker( {
			title: sprintf( /* translators: %s: variant, e.g. "Red / S". */ __( 'Image for %s', 'vulocart' ), combo.map( ( part ) => part.v.label ).join( ' / ' ) ),
			current: s.variants[ key ]?.imageId ?? null,
			extra:
				combo.length > 1 ? (
					<>
						{ __( 'Also use for every', 'vulocart' ) }{ ' ' }
						<b>
							{ visual.o.name }: { visual.v.label }
						</b>{ ' ' }
						{ __( 'variant', 'vulocart' ) }
					</>
				) : undefined,
			onPick: ( id, all ) => {
				if ( all ) {
					let n = 0;
					setState( ( current ) => {
						const variants = { ...current.variants };

						for ( const other of combos( current.options ) ) {
							if ( other.some( ( part ) => part.v.id === visual.v.id ) ) {
								variants[ keyOf( other ) ] = { ...variants[ keyOf( other ) ], imageId: id };
								n++;
							}
						}

						return { variants };
					} );
					/* translators: %d: number of variants. */
					notify( 'success', sprintf( __( 'Image set on %d variants', 'vulocart' ), n ) );
				} else {
					patchVariant( key, { imageId: id } );
				}

				dirty();
			},
		} );
	};

	/* ------------------------------------------------------------ bulk */

	const enabledKeys = ( keys: string[] ) => keys.filter( ( key ) => s.variants[ key ]?.enabled );

	const setPrices = ( keys: string[], price: string ) =>
		setState( ( current ) => ( { variants: { ...current.variants, ...Object.fromEntries( keys.map( ( key ) => [ key, { ...current.variants[ key ], price } ] ) ) } } ) );

	const applyAll = ( input: HTMLInputElement | null ) => {
		const price = decimal( allPrice );

		if ( '' === price ) {
			notify( 'error', __( 'Enter a price first', 'vulocart' ) );
			input?.focus();
			return;
		}

		const keys = enabledKeys( check.all.map( keyOf ) );
		setPrices( keys, price );
		dirty();
		/* translators: 1: price, 2: number of variants. */
		notify( 'success', sprintf( __( '%1$s applied to %2$d variants', 'vulocart' ), money( price, currency ), keys.length ) );
	};

	const applyGroup = ( valueId: string, label: string ) => {
		const price = decimal( groupPrices[ valueId ] ?? '' );

		if ( '' === price ) {
			notify( 'error', __( 'Type a price first', 'vulocart' ) );
			return;
		}

		const keys = enabledKeys( check.all.filter( ( combo ) => combo[ 0 ].v.id === valueId ).map( keyOf ) );
		setPrices( keys, price );
		dirty();
		/* translators: 1: price, 2: number of variants. */
		notify( 'success', sprintf( __( '%1$s set on %2$d variants', 'vulocart' ), money( price, currency ), keys.length ) );
		void label;
	};

	const generateSkus = () => {
		let n = 0;
		setState( ( current ) => {
			const variants = { ...current.variants };

			for ( const combo of combos( current.options ) ) {
				const key = keyOf( combo );

				if ( ! variants[ key ].sku ) {
					variants[ key ] = { ...variants[ key ], sku: generatedSku( latest.current.productName, combo ) };
					n++;
				}
			}

			return { variants };
		} );
		dirty();
		/* translators: %d: number of SKUs. */
		notify( 'success', n ? sprintf( __( 'Generated %d SKUs', 'vulocart' ), n ) : __( 'All variants already have SKUs', 'vulocart' ) );
	};

	const applyBulk = () => {
		const price = decimal( bulk.price );
		const sale = decimal( bulk.sale );
		const qty = digits( bulk.qty );

		if ( '' === price && '' === sale && '' === qty ) {
			notify( 'error', __( 'Enter a price, sale price or quantity', 'vulocart' ) );
			return;
		}

		setState( ( current ) => ( {
			variants: {
				...current.variants,
				...Object.fromEntries(
					current.selected.map( ( key ) => [
						key,
						{ ...current.variants[ key ], ...( '' !== price && { price } ), ...( '' !== sale && { salePrice: sale } ), ...( '' !== qty && { stock: qty } ) },
					] )
				),
			},
		} ) );
		dirty();
		/* translators: %d: number of variants. */
		notify( 'success', sprintf( __( 'Updated %d variants', 'vulocart' ), s.selected.length ) );
	};

	const setEnabled = ( keys: string[], enabled: boolean ) => {
		setState( ( current ) => ( { variants: { ...current.variants, ...Object.fromEntries( keys.map( ( key ) => [ key, { ...current.variants[ key ], enabled } ] ) ) } } ) );
		dirty();
	};

	const toggleSelected = ( keys: string[], on: boolean ) =>
		setState( ( current ) => ( { selected: on ? Array.from( new Set( [ ...current.selected, ...keys ] ) ) : current.selected.filter( ( key ) => ! keys.includes( key ) ) } ) );

	/* ------------------------------------------------------------ render pieces */

	const steps = [
		{ title: __( 'Add options', 'vulocart' ), hint: __( 'Colour, size…', 'vulocart' ), done: check.optionsDone },
		{ title: __( 'Set prices', 'vulocart' ), hint: __( 'Per group or all at once', 'vulocart' ), done: check.pricesDone },
		{ title: __( 'Add photos', 'vulocart' ), hint: __( 'Click + next to a variant', 'vulocart' ), done: check.photosDone },
	];
	const current = steps.findIndex( ( step ) => ! step.done );

	const optionView = ( option: Option ) => (
		<div className="opt" key={ option.id }>
			<div className="opt-head">
				<div>
					<div className="opt-name">
						{ option.name } <span className="tag">{ TYPE_LABEL[ option.showAs ] }</span>
					</div>
					<div className="vals">
						{ option.values.length ? (
							option.values.map( ( value ) => (
								<span key={ value.id } className={ `val${ 'color' === option.showAs || 'image' === option.showAs ? '' : ' plain' }` }>
									<Swatch option={ option } value={ value } url={ urlOf( value.imageId ) } />
									{ value.label }
								</span>
							) )
						) : (
							<span className="muted">{ __( 'No values', 'vulocart' ) }</span>
						) }
					</div>
				</div>
				<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Edit', 'vulocart' ), color: 'text-purple', onClick: () => setState( { editing: [ ...s.editing, option.id ] } ) } } />
			</div>
		</div>
	);

	const optionEdit = ( option: Option ) => (
		<div className="opt editing" key={ option.id }>
			<label className="fld">
				<span>{ __( 'Option name', 'vulocart' ) }</span>
				<input
					data-oname={ option.id }
					className={ nameError === option.id || ( s.tried && ! option.name.trim() ) ? 'err' : undefined }
					value={ option.name }
					list="vx-option-names"
					placeholder={ __( 'e.g. Colour, Size', 'vulocart' ) }
					onChange={ ( event ) => renameOption( option, event.target.value ) }
				/>
			</label>
			<div className="showas">
				<span>{ __( 'Show as', 'vulocart' ) }</span>
				<div className="seg" role="group" aria-label={ __( 'Show as', 'vulocart' ) }>
					{ ( Object.keys( TYPE_LABEL ) as ShowAs[] ).map( ( type ) => (
						<button key={ type } type="button" className={ option.showAs === type ? 'on' : '' } aria-pressed={ option.showAs === type } onClick={ () => setShowAs( option, type ) }>
							{ SHORT_TYPE[ type ] }
						</button>
					) ) }
				</div>
				{ ( 'color' === option.showAs || 'image' === option.showAs ) && (
					<div className="seg" role="group" aria-label={ __( 'Swatch shape', 'vulocart' ) }>
						{ ( [ 'round', 'square' ] as const ).map( ( shape ) => (
							<button
								key={ shape }
								type="button"
								className={ s.swatchShape === shape ? 'on' : '' }
								aria-pressed={ s.swatchShape === shape }
								onClick={ () => {
									setState( { swatchShape: shape } );
									dirty();
								} }
							>
								{ 'round' === shape ? __( '● Round', 'vulocart' ) : __( '■ Square', 'vulocart' ) }
							</button>
						) ) }
					</div>
				) }
			</div>
			<div className="vlist">
				{ option.values.map( ( value, index ) => (
					<div
						key={ value.id }
						className={ `vrow${ drag?.option === option.id && drag.index === index ? ' drag' : '' }${ drag?.option === option.id && drag.over === index ? ' over' : '' }` }
						draggable
						onDragStart={ ( event ) => {
							event.dataTransfer.effectAllowed = 'move';
							setDrag( { option: option.id, index, over: null } );
						} }
						onDragOver={ ( event ) => {
							if ( drag?.option === option.id ) {
								event.preventDefault();
								drag.over !== index && setDrag( { ...drag, over: index } );
							}
						} }
						onDrop={ ( event ) => {
							event.preventDefault();

							if ( drag?.option === option.id ) {
								moveValue( option, drag.index, index );
							}

							setDrag( null );
						} }
						onDragEnd={ () => setDrag( null ) }
					>
						<span className="grip" aria-hidden="true">
							⋮⋮
						</span>
						{ 'color' === option.showAs && (
							<input
								type="color"
								title={ __( 'Swatch colour', 'vulocart' ) }
								aria-label={ sprintf( /* translators: %s: value. */ __( 'Colour of %s', 'vulocart' ), value.label ) }
								value={ value.color ?? '#cccccc' }
								onChange={ ( event ) => updateOption( option.id, ( o ) => ( { ...o, values: o.values.map( ( v ) => ( v.id === value.id ? { ...v, color: event.target.value } : v ) ) } ), false ) }
							/>
						) }
						{ 'image' === option.showAs && (
							<button
								type="button"
								className={ `vimgbtn${ urlOf( value.imageId ) ? ' has' : '' }` }
								title={ __( 'Swatch image', 'vulocart' ) }
								aria-label={ sprintf( /* translators: %s: value. */ __( 'Swatch image for %s', 'vulocart' ), value.label ) }
								style={ urlOf( value.imageId ) ? { backgroundImage: `url('${ urlOf( value.imageId ) }')` } : undefined }
								onClick={ () =>
									setPicker( {
										/* translators: %s: value. */
										title: sprintf( __( 'Swatch image for “%s”', 'vulocart' ), value.label ),
										current: value.imageId,
										onPick: ( id ) => updateOption( option.id, ( o ) => ( { ...o, values: o.values.map( ( v ) => ( v.id === value.id ? { ...v, imageId: id } : v ) ) } ), false ),
									} )
								}
							>
								+
							</button>
						) }
						<input
							className="vlabel"
							aria-label={ __( 'Value', 'vulocart' ) }
							value={ value.label }
							onChange={ ( event ) => updateOption( option.id, ( o ) => ( { ...o, values: o.values.map( ( v ) => ( v.id === value.id ? { ...v, label: event.target.value } : v ) ) } ), false ) }
						/>
						<button
							type="button"
							className="x"
							title={ __( 'Remove value', 'vulocart' ) }
							aria-label={ sprintf( /* translators: %s: value. */ __( 'Remove %s', 'vulocart' ), value.label ) }
							onClick={ () => {
								updateOption( option.id, ( o ) => ( { ...o, values: o.values.filter( ( v ) => v.id !== value.id ) } ) );
								focusSoon( `#vadd-${ option.id }` );
							} }
						>
							×
						</button>
					</div>
				) ) }
			</div>
			<input
				className="vadd"
				id={ `vadd-${ option.id }` }
				aria-label={ __( 'Add values', 'vulocart' ) }
				placeholder={ __( 'Type a value and press Enter – e.g. Red, Blue, Green', 'vulocart' ) }
				onKeyDown={ ( event ) => {
					if ( 'Enter' === event.key ) {
						event.preventDefault();
						addValues( option, event.currentTarget );
					}
				} }
				onBlur={ ( event ) => {
					// Done/Delete handle the typed text themselves; adding it here would shift the button away from the click.
					const next = event.relatedTarget as HTMLElement | null;

					if ( event.currentTarget.value.trim() && ! next?.closest( '.opt-foot' ) ) {
						addValues( option, event.currentTarget, false );
					}
				} }
			/>
			<div className="opt-foot">
				<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Delete option', 'vulocart' ), color: 'red', className: 'is-small', onClick: () => deleteOption( option ) } } />
				<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Done', 'vulocart' ), className: 'is-small', onClick: () => done( option ) } } />
			</div>
		</div>
	);

	const usedNames = s.options.map( ( option ) => option.name.trim().toLowerCase() );
	const presets = PRESETS.filter( ( preset ) => ! usedNames.includes( preset.label.toLowerCase() ) && ! usedNames.includes( preset.name.toLowerCase() ) && ! ( 'Colour' === preset.name && usedNames.includes( 'color' ) ) );

	const variantRow = ( combo: Combo ) => {
		const key = keyOf( combo );
		const variant = s.variants[ key ] ?? blankVariant();
		const shown = grouped ? combo.slice( 1 ) : combo;
		const photo = urlOf( variant.imageId );
		const priceError = s.tried && variant.enabled && '' === variant.price;
		const saleWarn = '' !== variant.salePrice && '' !== variant.price && Number( variant.salePrice ) >= Number( variant.price );
		const isOpen = s.open.includes( key );
		const isSelected = s.selected.includes( key );
		const label = combo.map( ( part ) => part.v.label ).join( ' / ' );

		return (
			<Fragment key={ key }>
				<tr className={ [ variant.enabled ? '' : 'off', isSelected ? 'sel' : '', grouped ? 'in-grp' : '' ].join( ' ' ).trim() || undefined }>
					<td>
						<input type="checkbox" aria-label={ sprintf( /* translators: %s: variant. */ __( 'Select %s', 'vulocart' ), label ) } checked={ isSelected } onChange={ ( event ) => toggleSelected( [ key ], event.target.checked ) } />
					</td>
					<td>
						<button type="button" className={ `vthumb${ photo ? ' has' : '' }` } title={ photo ? __( 'Change photo', 'vulocart' ) : __( 'Add photo', 'vulocart' ) } onClick={ () => variantPhoto( combo ) }>
							{ photo ? <img src={ photo } alt="" /> : '+' }
						</button>
					</td>
					<td className="vname">
						<span className="sws">
							{ shown.slice( 0, 2 ).map( ( part ) => (
								<Swatch key={ part.v.id } option={ part.o } value={ part.v } url={ urlOf( part.v.imageId ) } size="xs" />
							) ) }
						</span>
						{ shown.map( ( part ) => part.v.label ).join( ' / ' ) }
						{ s.defaultKey === key && (
							<>
								{ ' ' }
								<span className="tag def">{ __( 'Default', 'vulocart' ) }</span>
							</>
						) }
						{ ! variant.enabled ? (
							<span className="sub">{ __( 'Hidden from store', 'vulocart' ) }</span>
						) : (
							( '' !== variant.salePrice || variant.sku ) && (
								<span className="sub">
									{ '' !== variant.salePrice && (
										<span className="mini sale">
											{ sprintf( /* translators: %s: price. */ __( 'Sale %s', 'vulocart' ), money( variant.salePrice, currency ) ) }
										</span>
									) }
									{ variant.sku && <span className="mini">{ variant.sku }</span> }
								</span>
							)
						) }
					</td>
					<td>
						<div className={ `money-in${ priceError ? ' err' : '' }` }>
							<span>{ symbol }</span>
							<input
								inputMode="decimal"
								placeholder="0.00"
								aria-label={ sprintf( /* translators: %s: variant. */ __( 'Price of %s', 'vulocart' ), label ) }
								value={ variant.price }
								onChange={ ( event ) => {
									patchVariant( key, { price: decimal( event.target.value ) } );
									dirty();
								} }
							/>
						</div>
					</td>
					<td>
						<input
							className="c"
							inputMode="numeric"
							placeholder={ __( 'Unlimited', 'vulocart' ) }
							aria-label={ sprintf( /* translators: %s: variant. */ __( 'Stock of %s', 'vulocart' ), label ) }
							value={ variant.stock }
							onChange={ ( event ) => {
								patchVariant( key, { stock: digits( event.target.value ) } );
								dirty();
							} }
						/>
					</td>
					<td>
						<label className="switch" title={ __( 'Available to buy', 'vulocart' ) }>
							<input
								type="checkbox"
								aria-label={ sprintf( /* translators: %s: variant. */ __( '%s can be bought', 'vulocart' ), label ) }
								checked={ variant.enabled }
								onChange={ ( event ) => setEnabled( [ key ], event.target.checked ) }
							/>
							<i />
						</label>
					</td>
					<td>
						<button
							type="button"
							className={ `chev${ isOpen ? ' open' : '' }` }
							title={ __( 'Sale price, SKU & more', 'vulocart' ) }
							aria-expanded={ isOpen }
							onClick={ () => setState( { open: isOpen ? s.open.filter( ( k ) => k !== key ) : [ ...s.open, key ] } ) }
						>
							▾
						</button>
					</td>
				</tr>
				{ isOpen && (
					<tr className="more">
						<td colSpan={ 7 }>
							<div className="more-grid">
								<label className="fld">
									<span>{ __( 'Sale price', 'vulocart' ) }</span>
									<div className="money-in" style={ saleWarn ? { borderColor: 'var(--warn)' } : undefined }>
										<span>{ symbol }</span>
										<input
											inputMode="decimal"
											placeholder="—"
											value={ variant.salePrice }
											onChange={ ( event ) => {
												patchVariant( key, { salePrice: decimal( event.target.value ) } );
												dirty();
											} }
										/>
									</div>
									{ saleWarn && <div className="warn-line">{ __( 'Should be lower than the price', 'vulocart' ) }</div> }
								</label>
								<label className="fld">
									<span>{ __( 'SKU', 'vulocart' ) }</span>
									<input
										value={ variant.sku }
										onChange={ ( event ) => {
											patchVariant( key, { sku: event.target.value } );
											dirty();
										} }
									/>
								</label>
								<label className="fld">
									<span>
										{ __( 'Weight', 'vulocart' ) } <em>{ __( 'if different', 'vulocart' ) }</em>
									</span>
									<div className="unit">
										<input
											inputMode="decimal"
											placeholder={ latest.current.weight || '0' }
											value={ variant.weight }
											onChange={ ( event ) => {
												patchVariant( key, { weight: decimal( event.target.value ) } );
												dirty();
											} }
										/>
										<b>{ toWeightUnit( context.weightUnit ) }</b>
									</div>
								</label>
								<label className="fld">
									<span>{ __( 'Barcode', 'vulocart' ) }</span>
									<input
										value={ variant.barcode }
										onChange={ ( event ) => {
											patchVariant( key, { barcode: event.target.value } );
											dirty();
										} }
									/>
								</label>
								<label className="fld" style={ { gridColumn: 'span 3' } }>
									<span>
										{ __( 'Note', 'vulocart' ) } <em>{ __( 'shown when chosen', 'vulocart' ) }</em>
									</span>
									<input
										placeholder={ __( 'e.g. Ships in 3–5 days', 'vulocart' ) }
										value={ variant.note }
										onChange={ ( event ) => {
											patchVariant( key, { note: event.target.value } );
											dirty();
										} }
									/>
								</label>
								<label className="chk" style={ { margin: 0 } }>
									<input
										type="radio"
										name="vx-default-variant"
										checked={ s.defaultKey === key }
										onChange={ () => {
											setState( { defaultKey: key } );
											selectDefault();
											dirty();
										} }
									/>{ ' ' }
									{ __( 'Show this one first', 'vulocart' ) }
								</label>
							</div>
						</td>
					</tr>
				) }
			</Fragment>
		);
	};

	const allKeys = check.all.map( keyOf );
	const first = active[ 0 ];

	const table = check.all.length ? (
		<>
			{ s.selected.length ? (
				<div className="bulk on">
					<b>{ sprintf( /* translators: %d: number selected. */ __( '%d selected', 'vulocart' ), s.selected.length ) }</b>
					<input aria-label={ __( 'Price', 'vulocart' ) } placeholder={ `${ __( 'Price', 'vulocart' ) } ${ symbol }` } inputMode="decimal" value={ bulk.price } onChange={ ( event ) => setBulk( { ...bulk, price: decimal( event.target.value ) } ) } />
					<input aria-label={ __( 'Sale price', 'vulocart' ) } placeholder={ `${ __( 'Sale', 'vulocart' ) } ${ symbol }` } inputMode="decimal" value={ bulk.sale } onChange={ ( event ) => setBulk( { ...bulk, sale: decimal( event.target.value ) } ) } />
					<input aria-label={ __( 'Stock', 'vulocart' ) } placeholder={ __( 'Qty', 'vulocart' ) } inputMode="numeric" value={ bulk.qty } onChange={ ( event ) => setBulk( { ...bulk, qty: digits( event.target.value ) } ) } />
					<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Apply', 'vulocart' ), className: 'is-small', onClick: applyBulk } } />
					<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Set image', 'vulocart' ), color: 'purple', className: 'is-small', onClick: () =>
							setPicker( {
								/* translators: %d: number of variants. */
								title: sprintf( __( 'Image for %d variants', 'vulocart' ), s.selected.length ),
								current: null,
								onPick: ( id ) => {
									setState( ( current ) => ( { variants: { ...current.variants, ...Object.fromEntries( current.selected.map( ( key ) => [ key, { ...current.variants[ key ], imageId: id } ] ) ) } } ) );
									dirty();
								},
							} ) } } />
					<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Turn on', 'vulocart' ), color: 'purple', className: 'is-small', onClick: () => setEnabled( s.selected, true ) } } />
					<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Turn off', 'vulocart' ), color: 'purple', className: 'is-small', onClick: () => setEnabled( s.selected, false ) } } />
					<span className="sp" />
					<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Clear', 'vulocart' ), color: 'text-purple', onClick: () => setState( { selected: [] } ) } } />
				</div>
			) : (
				<div className="bulk">
					<b>{ sprintf( /* translators: %d: number of variants. */ _n( '%d variant', '%d variants', check.all.length, 'vulocart' ), check.all.length ) }</b>
					{ check.enabled.length < check.all.length && (
						<span className="muted">{ sprintf( /* translators: %d: number of variants that are on. */ __( '· %d available', 'vulocart' ), check.enabled.length ) }</span>
					) }
					<span className="sp" />
					<div className="money-in">
						<span>{ symbol }</span>
						<input
							id="vx-all-price"
							aria-label={ __( 'Same price for all', 'vulocart' ) }
							placeholder={ __( 'Same price for all', 'vulocart' ) }
							inputMode="decimal"
							value={ allPrice }
							onChange={ ( event ) => setAllPrice( decimal( event.target.value ) ) }
						/>
					</div>
					<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Apply to all', 'vulocart' ), color: 'purple', className: 'is-small', onClick: () => applyAll( card.current?.querySelector( '#vx-all-price' ) ?? null ) } } />
					<ButtonInput wrapperClass="is-inline" buttons={ { text: __( '⚙ Generate SKUs', 'vulocart' ), color: 'purple', className: 'is-small', tooltip: __( 'Fill empty SKUs', 'vulocart' ), onClick: generateSkus } } />
				</div>
			) }
			<div className="tbl-wrap">
				<table className="vt">
					<thead>
						<tr>
							<th style={ { width: 30 } }>
								<input type="checkbox" aria-label={ __( 'Select all variants', 'vulocart' ) } checked={ s.selected.length === allKeys.length } onChange={ ( event ) => setState( { selected: event.target.checked ? allKeys : [] } ) } />
							</th>
							<th style={ { width: 52 } }>{ __( 'Photo', 'vulocart' ) }</th>
							<th>{ __( 'Variant', 'vulocart' ) }</th>
							<th style={ { width: 130 } }>{ __( 'Price', 'vulocart' ) }</th>
							<th style={ { width: 120 } }>{ __( 'Stock', 'vulocart' ) }</th>
							<th style={ { width: 44 } }>{ __( 'On', 'vulocart' ) }</th>
							<th style={ { width: 34 } } aria-label={ __( 'More', 'vulocart' ) } />
						</tr>
					</thead>
					<tbody>
						{ grouped
							? first.values.map( ( value ) => {
									const group = check.all.filter( ( combo ) => combo[ 0 ].v.id === value.id );
									const keys = group.map( keyOf );
									const prices = keys.map( ( key ) => s.variants[ key ] ).filter( ( v ) => v?.enabled && '' !== v.price ).map( ( v ) => Number( v.price ) );
									const missing = keys.filter( ( key ) => s.variants[ key ]?.enabled && '' === s.variants[ key ].price ).length;
									const isOpen = ! s.collapsed.includes( value.id );
									const range = priceRange( prices, currency );

									return (
										<Fragment key={ value.id }>
											<tr className="grp">
												<td>
													<input
														type="checkbox"
														aria-label={ sprintf( /* translators: %s: value. */ __( 'Select every %s variant', 'vulocart' ), value.label ) }
														checked={ keys.every( ( key ) => s.selected.includes( key ) ) }
														onChange={ ( event ) => toggleSelected( keys, event.target.checked ) }
													/>
												</td>
												<td colSpan={ 2 }>
													<button
														type="button"
														className="gtog"
														aria-expanded={ isOpen }
														onClick={ () => setState( { collapsed: isOpen ? [ ...s.collapsed, value.id ] : s.collapsed.filter( ( id ) => id !== value.id ) } ) }
													>
														<span className={ `chev${ isOpen ? ' open' : '' }` } style={ { display: 'inline-block' } }>
															▾
														</span>
														<Swatch option={ first } value={ value } url={ urlOf( value.imageId ) } />
														<b>{ value.label }</b>{ ' ' }
														<span className="muted">{ sprintf( /* translators: %d: number of variants. */ __( '· %d variants', 'vulocart' ), group.length ) }</span>
														{ missing ? (
															<>
																{ ' ' }
																<span className="mini need">{ sprintf( /* translators: %d: number of variants. */ __( '%d need a price', 'vulocart' ), missing ) }</span>
															</>
														) : (
															range && <span className="muted"> · { range }</span>
														) }
													</button>
												</td>
												<td colSpan={ 4 }>
													<div className="gprice">
														<div className="money-in">
															<span>{ symbol }</span>
															<input
																inputMode="decimal"
																/* translators: %s: value, e.g. Red. */
																placeholder={ sprintf( __( 'Price for all %s', 'vulocart' ), value.label ) }
																aria-label={ sprintf( /* translators: %s: value. */ __( 'Price for all %s', 'vulocart' ), value.label ) }
																value={ groupPrices[ value.id ] ?? '' }
																onChange={ ( event ) => setGroupPrices( { ...groupPrices, [ value.id ]: decimal( event.target.value ) } ) }
																onKeyDown={ ( event ) => {
																	if ( 'Enter' === event.key ) {
																		event.preventDefault();
																		applyGroup( value.id, value.label );
																	}
																} }
															/>
														</div>
														<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Set', 'vulocart' ), color: 'purple', className: 'is-small', onClick: () => applyGroup( value.id, value.label ) } } />
													</div>
												</td>
											</tr>
											{ isOpen && group.map( variantRow ) }
										</Fragment>
									);
							  } )
							: check.all.map( variantRow ) }
					</tbody>
				</table>
			</div>
			{ s.tried && check.missing > 0 && (
				<div className="warn-line" style={ { color: 'var(--err)' } }>
					{ sprintf( /* translators: %d: number of variants. */ _n( '%d active variant needs a price.', '%d active variants need a price.', check.missing, 'vulocart' ), check.missing ) }
				</div>
			) }
		</>
	) : (
		<div className="empty">{ __( 'Add an option with at least one value – every combination becomes a variant with its own price, stock and image.', 'vulocart' ) }</div>
	);

	return (
		<div className="vx" style={ shapeStyle( s.swatchShape ) } ref={ card }>
			<datalist id="vx-option-names">
				{ NAME_SUGGESTIONS.map( ( name ) => (
					<option key={ name } value={ name } />
				) ) }
			</datalist>

			<div className="vsteps">
				{ steps.map( ( step, index ) => (
					<div key={ step.title } className={ `vstep${ step.done ? ' done' : index === current ? ' cur' : '' }` }>
						<span>{ step.done ? '✓' : index + 1 }</span>
						<div>
							<b>{ step.title }</b>
							<small>{ step.hint }</small>
						</div>
					</div>
				) ) }
			</div>

			<div>{ s.options.map( ( option ) => ( s.editing.includes( option.id ) ? optionEdit( option ) : optionView( option ) ) ) }</div>

			{ s.options.length >= MAX_OPTIONS ? (
				<div className="hint">{ __( 'Up to 3 options per product.', 'vulocart' ) }</div>
			) : (
				<div>
					<ButtonInput wrapperClass="is-inline" buttons={ { text: s.options.length ? __( '+ Add another option', 'vulocart' ) : __( '+ Add an option', 'vulocart' ), color: 'text-purple', onClick: () => addOption() } } />
					<div className="presets">
						<span className="faint" style={ { fontSize: 12 } }>
							{ __( 'Quick add:', 'vulocart' ) }
						</span>
						{ presets.map( ( preset ) => (
							<button key={ preset.name } type="button" className="chipbtn" onClick={ () => addOption( preset ) }>
								{ preset.label }
							</button>
						) ) }
					</div>
				</div>
			) }

			{ table }

			<div className="hint">{ __( 'Leave Stock empty for unlimited, 0 shows it as sold out. Use ▾ on a row for sale price, SKU and more.', 'vulocart' ) }</div>

			{ picker && (
				<ImagePicker
					title={ picker.title }
					images={ images }
					current={ picker.current }
					extra={ picker.extra }
					upload={ upload }
					onClose={ () => setPicker( null ) }
					onPick={ ( id, all ) => {
						setPicker( null );
						picker.onPick( id, all );
					} }
				/>
			) }
		</div>
	);
}

/** Price every active variant - the Setup progress check, same rule as step 2. */
export function pricedCheck(): boolean {
	const { options, variants, editing } = getState();
	return variantChecks( options, variants, editing ).pricesDone;
}

