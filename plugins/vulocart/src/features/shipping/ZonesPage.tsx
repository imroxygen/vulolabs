import { __ } from '@wordpress/i18n';
import { InformationItemComponent } from '@zyra/components';
import { ResourceList } from '../../components/ResourceList/ResourceList';
import { countryName } from '../../blocks/shared/geo';
import { client } from './client';

type Zone = {
	id: number;
	name: string;
	countries: string[];
	regions: string[];
	priority: number;
};

/** Splits comma-separated text into trimmed upper-case codes (country codes, or `US:NY` regions). */
const codes = ( value: unknown ): string[] =>
	String( value ?? '' )
		.split( ',' )
		.map( ( part ) => part.trim().toUpperCase() )
		.filter( Boolean );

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
			searchText={ ( row ) => `${ row.name } ${ row.countries.join( ' ' ) } ${ row.countries.map( countryName ).join( ' ' ) }` }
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
									value: `${ row.countries.map( countryName ).join( ', ' ) }${ row.regions.length > 0 ? ` (${ row.regions.join( ', ' ) })` : '' }`,
								},
							] }
						/>
					),
				},
			} }
			fields={ [
				{ key: 'name', label: __( 'Name', 'vulocart' ), type: 'text', required: true, placeholder: __( 'e.g. Domestic', 'vulocart' ) },
				{ key: 'countries', label: __( 'Countries', 'vulocart' ), type: 'text', required: true, hint: __( 'Two-letter country codes, separated by commas, e.g. US, CA.', 'vulocart' ) },
				{ key: 'regions', label: __( 'Regions (optional)', 'vulocart' ), type: 'text', hint: __( 'Country:state codes, e.g. US:CA, US:NY. A country with regions listed matches only those regions.', 'vulocart' ) },
				{ key: 'priority', label: __( 'Priority', 'vulocart' ), type: 'number', hint: __( 'When an address is in more than one zone, the higher priority wins.', 'vulocart' ) },
			] }
			emptyForm={ { name: '', countries: '', regions: '', priority: '' } }
			toForm={ ( row ) => ( {
				name: row.name,
				countries: row.countries.join( ', ' ),
				regions: row.regions.join( ', ' ),
				priority: row.priority ? String( row.priority ) : '',
			} ) }
			toPayload={ ( form ) => ( {
				name: form.name,
				countries: codes( form.countries ),
				regions: codes( form.regions ),
				priority: form.priority ? Number( form.priority ) : 0,
			} ) }
		/>
	);
}
