import { __ } from '@wordpress/i18n';
import { InformationItemComponent } from '@zyra/components';
import { ResourceList } from '../../../src/components/ResourceList/ResourceList';
import { countryName, getCountries, getStates } from '../../../src/blocks/shared/geo';
import type { Form } from '../../../src/components/ResourceList/ResourceList';
import { client } from './client';

type Zone = {
	id: number;
	name: string;
	countries: string[];
	regions: string[];
	priority: number;
};

/** Trimmed upper-case codes (country codes, or `US:NY` regions) from a picker's values. */
const codes = ( value: unknown ): string[] =>
	( Array.isArray( value ) ? value : String( value ?? '' ).split( ',' ) )
		.map( ( part ) => String( part ).trim().toUpperCase() )
		.filter( Boolean );

/** A region code (`US:CA`) as the list shows it: "California, United States". */
function regionLabel( code: string ): string {
	const [ country, state ] = code.split( ':' );
	const name = getStates( country )?.find( ( option ) => option.value === state )?.label;

	return name ? `${ name }, ${ countryName( country ) }` : code;
}

/** The regions of the countries picked so far, plus any region code already chosen (typed, or of a country without a list). */
function regionOptions( form: Form ): { label: string; value: string }[] {
	const options = codes( form.countries ).flatMap( ( country ) =>
		( getStates( country ) || [] ).map( ( state ) => ( { value: `${ country }:${ state.value }`, label: `${ state.label }, ${ countryName( country ) }` } ) )
	);
	const known = new Set( options.map( ( option ) => option.value ) );

	return [ ...options, ...codes( form.regions ).filter( ( code ) => ! known.has( code ) ).map( ( code ) => ( { value: code, label: code } ) ) ];
}

/**
 * Settings → Shipping & Tax → Zones: where you ship. Each zone is a set of countries, optionally narrowed to some of
 * their regions. What a zone costs is set under Shipping rates; an address in no zone gets the flat rate.
 */
export function ZonesPage() {
	return (
		<ResourceList< Zone >
			inlineAdd
			client={ client }
			path="/shipping/zones"
			singular={ __( 'Zone', 'vulocart' ) }
			plural={ __( 'Zones', 'vulocart' ) }
			icon="shipping"
			emptyDesc={ __( 'Add a shipping zone (the countries and regions you ship to), then give it rates under Shipping rates.', 'vulocart' ) }
			deleteMessage={ __( 'Delete this zone? Every rate under it is removed too.', 'vulocart' ) }
			searchText={ ( row ) => `${ row.name } ${ row.countries.join( ' ' ) } ${ row.countries.map( countryName ).join( ' ' ) } ${ row.regions.map( regionLabel ).join( ' ' ) }` }
			columns={ {
				name: {
					label: __( 'Zone', 'vulocart' ),
					render: ( row, _reload, edit ) => (
						<InformationItemComponent
							title={ row.name }
							onClick={ edit }
							badges={ [ { text: `${ __( 'Priority', 'vulocart' ) } ${ row.priority }`, className: 'blue' } ] }
							descriptions={ [
								{
									icon: 'shipping',
									label: __( 'Countries', 'vulocart' ),
									value: `${ row.countries.map( countryName ).join( ', ' ) }${ row.regions.length > 0 ? ` (${ row.regions.map( regionLabel ).join( '; ' ) })` : '' }`,
								},
							] }
						/>
					),
				},
			} }
			fields={ [
				{ key: 'name', label: __( 'Name', 'vulocart' ), type: 'text', required: true, placeholder: __( 'e.g. Domestic', 'vulocart' ) },
				{
					key: 'countries',
					label: __( 'Countries', 'vulocart' ),
					type: 'multiselect',
					required: true,
					options: getCountries(),
					placeholder: __( 'Search for a country…', 'vulocart' ),
				},
				{
					key: 'regions',
					label: __( 'Regions (optional)', 'vulocart' ),
					type: 'multiselect',
					creatable: true,
					options: regionOptions,
					placeholder: __( 'Every region', 'vulocart' ),
					hint: __( 'A country with regions picked matches only those regions. For a country without a list, type its code as country:region, e.g. FR:IDF.', 'vulocart' ),
				},
				{ key: 'priority', label: __( 'Priority', 'vulocart' ), type: 'number', hint: __( 'When an address is in more than one zone, the higher priority wins.', 'vulocart' ) },
			] }
			emptyForm={ { name: '', countries: [], regions: [], priority: '' } }
			toForm={ ( row ) => ( {
				name: row.name,
				countries: row.countries,
				regions: row.regions,
				priority: row.priority ? String( row.priority ) : '',
			} ) }
			toPayload={ ( form ) => ( {
				name: form.name,
				countries: codes( form.countries ),
				// A region of a country taken off the zone would never match; drop it.
				regions: codes( form.regions ).filter( ( region ) => codes( form.countries ).includes( region.split( ':' )[ 0 ] ) ),
				priority: form.priority ? Number( form.priority ) : 0,
			} ) }
		/>
	);
}
