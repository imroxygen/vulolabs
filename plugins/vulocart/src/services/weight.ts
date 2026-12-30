/**
 * Weights are stored in kilograms (shipping rates, variants and carriers read kg). A product remembers the unit the
 * merchant works in (`meta.weight_unit`), and the editors convert at load and save.
 */
export type WeightUnit = 'kg' | 'g' | 'lb' | 'oz';

const KG_PER_UNIT: Record< WeightUnit, number > = { kg: 1, g: 0.001, lb: 0.45359237, oz: 0.028349523125 };

export const WEIGHT_UNITS = Object.keys( KG_PER_UNIT ) as WeightUnit[];

export const toWeightUnit = ( value: unknown ): WeightUnit => ( WEIGHT_UNITS.includes( value as WeightUnit ) ? ( value as WeightUnit ) : 'kg' );

/**
 * A stored kg value in `unit`, with no more decimals than `kgDecimals` of a kilogram can tell apart (so 0.142 kg
 * reads 5 oz, not 5.009). Empty stays empty.
 */
export function fromKg( kg: unknown, unit: WeightUnit, kgDecimals = 6 ): string {
	if ( null === kg || undefined === kg || '' === kg ) {
		return '';
	}

	const value = Number( kg );

	if ( Number.isNaN( value ) ) {
		return String( kg );
	}

	const decimals = Math.max( 0, Math.floor( kgDecimals + Math.log10( KG_PER_UNIT[ unit ] ) ) );

	return String( Number( ( value / KG_PER_UNIT[ unit ] ).toFixed( decimals ) ) );
}

/** A value typed in `unit`, in kg for saving. Empty stays empty. */
export function toKg( value: string, unit: WeightUnit, kgDecimals = 6 ): string {
	if ( '' === value.trim() || Number.isNaN( Number( value ) ) ) {
		return '';
	}

	return String( Number( ( Number( value ) * KG_PER_UNIT[ unit ] ).toFixed( kgDecimals ) ) );
}
