import { __ } from '@wordpress/i18n';
import { InformationItemComponent } from '@zyra/components';
import { ResourceList } from '../../../src/components/ResourceList/ResourceList';
import { useFetch } from '../../../src/components/ResourceList/ListKit';
import { client } from './client';

type Zone = {
	id: number;
	name: string;
};

type Rate = {
	id: number;
	zone_id: number;
	label: string;
	base_cost: number;
	min_weight: number;
	max_weight: number | null;
	cost_per_weight_unit: number;
	free_shipping_threshold: number | null;
};

/** A nullable number as form text: empty for none. */
const text = ( value: number | null ) => ( null === value ? '' : String( value ) );

/**
 * Settings → Shipping & Tax → Shipping rates, under the flat rate: what each zone costs. A rate is a base cost for a
 * weight band, plus an optional cost per weight unit above the band's minimum and an optional order subtotal above which
 * it is free. A shopper in a zone chooses from that zone's rates that fit the cart's weight.
 */
export function RatesPage() {
	const zones = useFetch< Zone >( client, '/shipping/zones' );
	const zoneName = ( id: number ) => zones.find( ( zone ) => zone.id === id )?.name ?? `#${ id }`;
	const zoneOptions = zones.map( ( zone ) => ( { label: zone.name, value: String( zone.id ) } ) );

	return (
		<ResourceList< Rate >
			// The cells are cached: redraw once the zone names have arrived.
			key={ zones.length }
			inlineAdd
			client={ client }
			path="/shipping/rates"
			singular={ __( 'Rate', 'vulocart' ) }
			plural={ __( 'Rates', 'vulocart' ) }
			icon="shipping"
			emptyDesc={ zones.length > 0
				? __( 'Pick a zone and add its first rate: a base cost for a weight band, and optionally a cost per weight unit or a free-shipping threshold.', 'vulocart' )
				: __( 'Add a zone under Zones first, then give it rates here.', 'vulocart' ) }
			deleteMessage={ __( 'Delete this rate?', 'vulocart' ) }
			searchText={ ( row ) => `${ row.label } ${ zoneName( row.zone_id ) }` }
			filters={ [ { key: 'zone_id', label: __( 'Zone', 'vulocart' ), options: zoneOptions, test: ( row, value ) => String( row.zone_id ) === value } ] }
			columns={ {
				label: {
					label: __( 'Rate', 'vulocart' ),
					render: ( row, _reload, edit ) => (
						<InformationItemComponent
							title={ row.label }
							onClick={ edit }
							badges={ [ { text: zoneName( row.zone_id ), className: 'badge-info' } ] }
							descriptions={ [
								{ icon: 'shipping', label: __( 'Weight', 'vulocart' ), value: `${ row.min_weight } – ${ row.max_weight ?? '∞' } kg` },
								...( null !== row.free_shipping_threshold ? [ { icon: 'price', label: __( 'Free above', 'vulocart' ), value: String( row.free_shipping_threshold ) } ] : [] ),
							] }
						/>
					),
				},
				cost: {
					label: __( 'Cost', 'vulocart' ),
					render: ( row ) => ( row.cost_per_weight_unit > 0 ? `${ row.base_cost } + ${ row.cost_per_weight_unit } / kg` : String( row.base_cost ) ),
				},
			} }
			fields={ [
				{ key: 'zone_id', label: __( 'Zone', 'vulocart' ), type: 'select', required: true, options: zoneOptions },
				{ key: 'label', label: __( 'Label', 'vulocart' ), type: 'text', required: true, placeholder: __( 'e.g. Standard shipping', 'vulocart' ) },
				{ key: 'base_cost', label: __( 'Base cost', 'vulocart' ), type: 'number' },
				{ key: 'min_weight', label: __( 'Min weight (kg)', 'vulocart' ), type: 'number' },
				{ key: 'max_weight', label: __( 'Max weight (kg)', 'vulocart' ), type: 'number', hint: __( 'Leave empty for no upper limit.', 'vulocart' ) },
				{ key: 'cost_per_weight_unit', label: __( 'Cost per kg', 'vulocart' ), type: 'number', hint: __( 'Added for each kg above the min weight. Product weights entered in g, lb or oz are converted.', 'vulocart' ) },
				{ key: 'free_shipping_threshold', label: __( 'Free shipping above', 'vulocart' ), type: 'number', hint: __( 'Order subtotal at which this rate is free. Leave empty for never.', 'vulocart' ) },
			] }
			emptyForm={ { zone_id: '', label: '', base_cost: '', min_weight: '0', max_weight: '', cost_per_weight_unit: '', free_shipping_threshold: '' } }
			toForm={ ( row ) => ( {
				zone_id: String( row.zone_id ),
				label: row.label,
				base_cost: String( row.base_cost ),
				min_weight: String( row.min_weight ),
				max_weight: text( row.max_weight ),
				cost_per_weight_unit: row.cost_per_weight_unit ? String( row.cost_per_weight_unit ) : '',
				free_shipping_threshold: text( row.free_shipping_threshold ),
			} ) }
			toPayload={ ( form ) => ( {
				zone_id: Number( form.zone_id ),
				label: form.label,
				base_cost: Number( form.base_cost || 0 ),
				min_weight: Number( form.min_weight || 0 ),
				max_weight: '' !== form.max_weight ? Number( form.max_weight ) : null,
				cost_per_weight_unit: Number( form.cost_per_weight_unit || 0 ),
				free_shipping_threshold: '' !== form.free_shipping_threshold ? Number( form.free_shipping_threshold ) : null,
			} ) }
		/>
	);
}
