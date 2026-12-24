import { useSyncExternalStore } from '@wordpress/element';
import { combos, keyOf, syncVariants, type Option, type SwatchShape, type Variant } from './variantsModel';

/**
 * One store shared by the Variants card and the live-preview picker, which Free renders in two different places.
 * It lives for the page, so switching the product to Simple and back keeps everything.
 */
export interface VariantsState {
	loaded: boolean;
	options: Option[];
	variants: Record< string, Variant >;
	defaultKey: string | null;
	swatchShape: SwatchShape;
	editing: string[];
	selected: string[];
	collapsed: string[];
	open: string[];
	tried: boolean;
	/** Preview: chosen value id per option id, and a thumbnail that overrides the main image. */
	pick: Record< string, string >;
	pickImage: number | null;
	/** Image urls by attachment id: the product gallery plus images only variants use. */
	imageUrls: Record< number, string >;
}

const initial: VariantsState = {
	loaded: false,
	options: [],
	variants: {},
	defaultKey: null,
	swatchShape: 'round',
	editing: [],
	selected: [],
	collapsed: [],
	open: [],
	tried: false,
	pick: {},
	pickImage: null,
	imageUrls: {},
};

let state: VariantsState = initial;
const listeners = new Set< () => void >();

export const getState = () => state;

export function setState( patch: Partial< VariantsState > | ( ( current: VariantsState ) => Partial< VariantsState > ) ) {
	state = { ...state, ...( 'function' === typeof patch ? patch( state ) : patch ) };
	listeners.forEach( ( listener ) => listener() );
}

/** After a structural change: regenerate variants and drop selections and a default that no longer exist. */
export function restructure( options: Option[] ) {
	setState( ( current ) => {
		const variants = syncVariants( options, current.variants );

		return {
			options,
			variants,
			selected: current.selected.filter( ( key ) => variants[ key ] ),
			defaultKey: current.defaultKey && variants[ current.defaultKey ] ? current.defaultKey : null,
		};
	} );
}

export function patchVariant( key: string, patch: Partial< Variant > ) {
	setState( ( current ) => ( { variants: { ...current.variants, [ key ]: { ...current.variants[ key ], ...patch } } } ) );
}

/** The preview starts on the default variant's values. */
export function selectDefault() {
	const { options, defaultKey } = state;
	const match = defaultKey ? combos( options ).find( ( combo ) => keyOf( combo ) === defaultKey ) : null;

	setState( { pick: match ? Object.fromEntries( match.map( ( part ) => [ part.o.id, part.v.id ] ) ) : {}, pickImage: null } );
}

export const subscribe = ( listener: () => void ) => {
	listeners.add( listener );

	return () => listeners.delete( listener );
};

export const useVariantsState = () => useSyncExternalStore( subscribe, getState, getState );

/** The shape CSS variable: round 50%, square 5px. */
export const shapeStyle = ( shape: SwatchShape ) => ( { '--shape': 'square' === shape ? '5px' : '50%' } as Record< string, string > );
