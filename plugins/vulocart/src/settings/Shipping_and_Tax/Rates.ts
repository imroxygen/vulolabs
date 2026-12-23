import { __ } from '@wordpress/i18n';
import ShippingRatesExtra from '../../components/Settings/ShippingRatesExtra';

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
	],
	AfterComponent: ShippingRatesExtra,
};
