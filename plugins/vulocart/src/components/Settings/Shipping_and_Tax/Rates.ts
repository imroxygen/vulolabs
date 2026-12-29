import { __ } from '@wordpress/i18n';
import ShippingRatesExtra from '../ShippingRatesExtra';

/**
 * Settings → Shipping & Tax → Rates. The flat rate an order gets when its address is in no zone, or its zone has no rate
 * for the cart's weight (0 = free shipping), then the zone rates (ShippingRatesExtra). The Shipping module being active
 * is what turns shipping on. Backed by `Utill::SETTINGS_DEFAULTS`' Shipping section and read by
 * `Shipping\Application\ShippingService`.
 */
export default {
	id: 'shipping',
	priority: 1,
	headerTitle: __( 'Shipping rates', 'vulocart' ),
	headerIcon: 'shipping',
	groupBySections: true,
	hideSettingHeader: true,
	submitUrl: 'settings',
	modal: [
		{
			key: 'shipping-section-flat-rate',
			type: 'section',
			icon: 'shipping',
			title: __( 'Flat rate', 'vulocart' ),
			desc: __(
				'The shipping charge an order gets when no zone rate applies.',
				'vulocart'
			),
		},
		{
			key: 'flat_rate_shipping_cost',
			type: 'number',
			moduleEnabled: 'shipping',
			label: __( 'Flat rate shipping cost', 'vulocart' ),
			minNumber: 0,
			settingDescription: __(
				'Charged when the address is in no zone, or its zone has no rate for the cart. Leave it at 0 for free shipping.',
				'vulocart'
			),
		},
		{
			key: 'shipping-section-pickup',
			type: 'section',
			icon: 'store-inventory',
			title: __( 'Local pickup', 'vulocart' ),
			desc: __( 'Let buyers collect their order from you instead of having it shipped.', 'vulocart' ),
		},
		{
			key: 'local_pickup_enabled',
			type: 'checkbox',
			look: 'toggle',
			moduleEnabled: 'shipping',
			label: __( 'Offer local pickup', 'vulocart' ),
			settingDescription: __( 'Shown at checkout next to the other shipping methods, wherever the order would go. Tax is worked out for your store address.', 'vulocart' ),
			options: [ { key: 'local_pickup_enabled', label: '', value: 'local_pickup_enabled' } ],
		},
		{
			key: 'local_pickup_label',
			type: 'text',
			label: __( 'Name at checkout', 'vulocart' ),
			placeholder: __( 'Local pickup', 'vulocart' ),
			dependent: { key: 'local_pickup_enabled', set: true },
		},
		{
			key: 'local_pickup_cost',
			type: 'number',
			label: __( 'Pickup cost', 'vulocart' ),
			minNumber: 0,
			settingDescription: __( 'Leave it at 0 to make pickup free.', 'vulocart' ),
			dependent: { key: 'local_pickup_enabled', set: true },
		},
		{
			key: 'local_pickup_details',
			type: 'textarea',
			label: __( 'Where and when to collect', 'vulocart' ),
			settingDescription: __( 'The buyer sees this when they choose pickup, and in their order confirmation email.', 'vulocart' ),
			dependent: { key: 'local_pickup_enabled', set: true },
		},
	],
	AfterComponent: ShippingRatesExtra,
};
