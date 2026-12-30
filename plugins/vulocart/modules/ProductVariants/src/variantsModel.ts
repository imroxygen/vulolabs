/**
 * The Variants model: options, values and the variants made from them, with the rules of the editor
 * (keys from stable ids, inheriting data when options or values are added, prices, availability, SKUs) and the
 * mapping to and from the `variants_config` the REST route stores. No React here.
 */

import { fromKg, toKg, type WeightUnit } from '../../../src/services/weight';
import { formatMoney } from '../../../src/blocks/shared/money';

export type ShowAs = 'color' | 'image' | 'button' | 'dropdown';
export type SwatchShape = 'round' | 'square';

export interface OptionValue {
	id: string;
	label: string;
	color: string | null;
	imageId: number | null;
}

export interface Option {
	id: string;
	name: string;
	showAs: ShowAs;
	attributeId: number | null;
	values: OptionValue[];
}

export interface Variant {
	enabled: boolean;
	price: string;
	salePrice: string;
	stock: string;
	sku: string;
	imageId: number | null;
	weight: string;
	barcode: string;
	note: string;
}

export type Combo = Array< { o: Option; v: OptionValue } >;

export const COLORS: Record< string, string > = {
	red: '#e11d48',
	blue: '#2563eb',
	green: '#16a34a',
	black: '#111827',
	white: '#f9fafb',
	grey: '#9ca3af',
	gray: '#9ca3af',
	yellow: '#facc15',
	orange: '#f97316',
	purple: '#7c3aed',
	pink: '#ec4899',
	brown: '#92400e',
	navy: '#1e3a8a',
	beige: '#e7d8c1',
	teal: '#0d9488',
	maroon: '#7f1d1d',
	olive: '#65730f',
	cream: '#f5efe0',
	gold: '#d4a017',
	silver: '#c0c4cc',
};

export const SYMBOLS: Record< string, string > = { USD: '$', EUR: '€', GBP: '£', INR: '₹' };

export const uid = ( prefix: string ) => `${ prefix }_${ Math.random().toString( 36 ).slice( 2, 9 ) }`;

/** A colour for a value label: a known colour word, otherwise a random one. */
export function guessColor( label: string ): string {
	const words = label.toLowerCase().trim().split( /\s+/ );

	for ( const name of Object.keys( COLORS ) ) {
		if ( words.includes( name ) || label.toLowerCase().trim() === name ) {
			return COLORS[ name ];
		}
	}

	return '#' + Math.floor( Math.random() * 0xffffff ).toString( 16 ).padStart( 6, '0' );
}

export const blankVariant = (): Variant => ( { enabled: true, price: '', salePrice: '', stock: '', sku: '', imageId: null, weight: '', barcode: '', note: '' } );

/** Options that make variants: named, with at least one value (options being edited count too). */
export const activeOptions = ( options: Option[] ) => options.filter( ( option ) => option.values.length > 0 && '' !== option.name.trim() );

/** Every combination of the active options, in option order and value order. */
export function combos( options: Option[] ): Combo[] {
	const active = activeOptions( options );

	if ( ! active.length ) {
		return [];
	}

	let rows: Combo[] = [ [] ];

	for ( const o of active ) {
		const next: Combo[] = [];

		for ( const row of rows ) {
			for ( const v of o.values ) {
				next.push( [ ...row, { o, v } ] );
			}
		}

		rows = next;
	}

	return rows;
}

export const keyOf = ( combo: Combo ) => combo.map( ( part ) => part.v.id ).join( '|' );

/**
 * The variants for the current options. Existing keys keep their data. A new key inherits from an older key whose ids
 * it all contains (a new option was added: SKU reset), or else from one of the same length differing in exactly one
 * id (a new value: SKU and stock reset, switched on). Anything else starts blank.
 */
export function syncVariants( options: Option[], variants: Record< string, Variant > ): Record< string, Variant > {
	const next: Record< string, Variant > = {};
	const old = Object.entries( variants );

	for ( const combo of combos( options ) ) {
		const key = keyOf( combo );

		if ( variants[ key ] ) {
			next[ key ] = variants[ key ];
			continue;
		}

		const ids = new Set( key.split( '|' ) );
		const contained = old.find( ( [ oldKey ] ) => oldKey && oldKey.split( '|' ).every( ( id ) => ids.has( id ) ) );

		if ( contained ) {
			next[ key ] = { ...contained[ 1 ], sku: '', enabled: true };
			continue;
		}

		const parts = key.split( '|' );
		const sibling = old.find( ( [ oldKey ] ) => {
			const other = oldKey.split( '|' );

			return other.length === parts.length && 1 === other.filter( ( id, index ) => id !== parts[ index ] ).length;
		} );

		next[ key ] = sibling ? { ...sibling[ 1 ], sku: '', stock: '', enabled: true } : blankVariant();
	}

	return next;
}

/** What the shopper pays: the sale price when set and lower, otherwise the price. */
export function effectivePrice( variant: Variant ): number {
	return '' !== variant.salePrice && Number( variant.salePrice ) < Number( variant.price ) ? Number( variant.salePrice ) : Number( variant.price );
}

export const isOnSale = ( variant: Variant ) => '' !== variant.salePrice && '' !== variant.price && Number( variant.salePrice ) < Number( variant.price );

export function money( value: string | number, currency: string ): string {
	if ( '' === value || null === value || Number.isNaN( Number( value ) ) ) {
		return '';
	}

	return formatMoney( Number( value ), currency );
}

/** "$28.00" or "$28.00 – $34.00", or '' when there is no price. */
export function priceRange( prices: number[], currency: string ): string {
	if ( ! prices.length ) {
		return '';
	}

	const min = Math.min( ...prices );
	const max = Math.max( ...prices );

	return min === max ? money( min, currency ) : `${ money( min, currency ) } – ${ money( max, currency ) }`;
}

/** SKUs for variants that have none: product initials, then the first three letters/digits of each value. */
export function generatedSku( productName: string, combo: Combo ): string {
	const prefix =
		productName
			.toLowerCase()
			.replace( /[^a-z0-9]+/g, ' ' )
			.trim()
			.split( ' ' )
			.filter( Boolean )
			.map( ( word ) => word[ 0 ] )
			.join( '' )
			.toUpperCase()
			.slice( 0, 5 ) || 'SKU';

	return [ prefix, ...combo.map( ( part ) => part.v.label.replace( /[^a-z0-9]/gi, '' ).slice( 0, 3 ).toUpperCase() ) ].join( '-' );
}

/** Value `v` of option `o` can still be chosen given the shopper's other choices. */
export function isAvailable( enabledCombos: Combo[], o: Option, v: OptionValue, selection: Record< string, string > ): boolean {
	return enabledCombos.some( ( combo ) =>
		combo.every( ( part ) => ( part.o.id === o.id ? part.v.id === v.id : ! selection[ part.o.id ] || selection[ part.o.id ] === part.v.id ) )
	);
}

/* ------------------------------------------------------------ REST mapping */

export interface ConfigVariant {
	key: string;
	enabled: boolean;
	price: string | null;
	sale_price: string | null;
	stock: number | null;
	sku: string | null;
	image_id: number | null;
	weight: number | null;
	barcode: string | null;
	note: string | null;
}

export interface VariantsConfig {
	swatch_shape: SwatchShape;
	default_variant: string | null;
	options: Array< {
		id: string;
		name: string;
		show_as: ShowAs;
		attribute_id: number | null;
		values: Array< { id: string; label: string; color: string | null; image_id: number | null } >;
	} >;
	variants: ConfigVariant[];
	images?: Array< { id: number; url: string } >;
}

const str = ( value: unknown ) => ( null === value || undefined === value ? '' : String( value ) );
const orNull = ( value: string ) => ( '' === value.trim() ? null : value.trim() );

// Variant weights are kept in kg to 3 decimals (1 g); the editor shows them in the product's weight unit.
export function fromConfig( config: VariantsConfig, weightUnit: WeightUnit = 'kg' ) {
	const options: Option[] = config.options.map( ( option ) => ( {
		id: option.id,
		name: option.name,
		showAs: option.show_as,
		attributeId: option.attribute_id ?? null,
		values: option.values.map( ( value ) => ( { id: value.id, label: value.label, color: value.color ?? null, imageId: value.image_id ?? null } ) ),
	} ) );

	const variants: Record< string, Variant > = {};

	for ( const variant of config.variants ) {
		variants[ variant.key ] = {
			enabled: variant.enabled,
			price: str( variant.price ),
			salePrice: str( variant.sale_price ),
			stock: str( variant.stock ),
			sku: str( variant.sku ),
			imageId: variant.image_id ?? null,
			weight: fromKg( variant.weight, weightUnit, 3 ),
			barcode: str( variant.barcode ),
			note: str( variant.note ),
		};
	}

	return { options, variants: syncVariants( options, variants ), defaultKey: config.default_variant, swatchShape: config.swatch_shape };
}

export function toConfig( options: Option[], variants: Record< string, Variant >, defaultKey: string | null, swatchShape: SwatchShape, weightUnit: WeightUnit = 'kg' ): VariantsConfig {
	return {
		swatch_shape: swatchShape,
		default_variant: defaultKey,
		options: options.map( ( option ) => ( {
			id: option.id,
			name: option.name.trim(),
			show_as: option.showAs,
			attribute_id: option.attributeId,
			values: option.values.map( ( value ) => ( { id: value.id, label: value.label.trim(), color: 'color' === option.showAs ? value.color : null, image_id: 'image' === option.showAs ? value.imageId : null } ) ),
		} ) ),
		variants: combos( options ).map( ( combo ) => {
			const key = keyOf( combo );
			const variant = variants[ key ] ?? blankVariant();
			const kg = toKg( variant.weight, weightUnit, 3 );

			return {
				key,
				enabled: variant.enabled,
				price: orNull( variant.price ),
				sale_price: orNull( variant.salePrice ),
				stock: '' === variant.stock ? null : Number( variant.stock ),
				sku: orNull( variant.sku ),
				image_id: variant.imageId,
				weight: '' === kg ? null : Number( kg ),
				barcode: orNull( variant.barcode ),
				note: orNull( variant.note ),
			};
		} ),
	};
}
