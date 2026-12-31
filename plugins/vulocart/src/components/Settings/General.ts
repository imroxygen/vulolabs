import { __ } from '@wordpress/i18n';
import { listingPreview } from '../../services/listingPreviews';
import { CURRENCIES, currencyLabel } from '../../services/currencies';
import { getCountries } from '../../blocks/shared/geo';

/**
 * Settings → General. Merged from the former `General/General.ts` +
 * `General/Frontend.ts` pair (two fields each) into one top-level file -
 * same "don't nest a folder for two three-field tabs" consolidation
 * applied to Commerce/Integrations below. Backed by
 * `Utill::SETTINGS_DEFAULTS`'s General and Frontend sections
 * (classes/Utill.php) via `classes/RestAPI/Controllers/Settings.php` -
 * field keys are unchanged, so no PHP-side change was needed to merge
 * these two tabs into one.
 */
export default {
	id: 'general',
	priority: 1,
	headerTitle: __( 'General', 'vulocart' ),
	headerIcon: 'setting',
	groupBySections: true,
	hideSettingHeader: true,
	submitUrl: 'settings',
	modal: [
		{
			key: 'general-section-store',
			type: 'section',
			icon: 'setting',
			title: __( 'Store', 'vulocart' ),
			desc: __( 'The basics every product and order uses.', 'vulocart' ),
		},
		{
			key: 'default_currency',
			type: 'select',
			label: __( 'Store currency', 'vulocart' ),
			settingDescription: __( 'New products are priced in it. A product can still use its own currency.', 'vulocart' ),
			options: CURRENCIES.map( ( { code, name } ) => ( {
				label: currencyLabel( code, name ),
				value: code,
			} ) ),
		},
		{
			key: 'currency_position',
			type: 'select',
			label: __( 'Currency position', 'vulocart' ),
			settingDescription: __( 'Where the symbol goes in a price. "As the site language writes it" follows each language\'s own habit.', 'vulocart' ),
			options: [
				{ label: __( 'As the site language writes it', 'vulocart' ), value: 'auto' },
				{ label: __( 'Left ($99.99)', 'vulocart' ), value: 'left' },
				{ label: __( 'Right (99.99$)', 'vulocart' ), value: 'right' },
				{ label: __( 'Left with space ($ 99.99)', 'vulocart' ), value: 'left_space' },
				{ label: __( 'Right with space (99.99 $)', 'vulocart' ), value: 'right_space' },
			],
		},
		{
			key: 'thousand_separator',
			type: 'text',
			label: __( 'Thousand separator', 'vulocart' ),
			settingDescription: __( 'Between groups of thousands, e.g. "," in 1,000. Leave empty to follow the site language.', 'vulocart' ),
		},
		{
			key: 'decimal_separator',
			type: 'text',
			label: __( 'Decimal separator', 'vulocart' ),
			settingDescription: __( 'Before the cents, e.g. "." in 9.99. Leave empty to follow the site language. Decimals follow the currency.', 'vulocart' ),
		},
		{
			key: 'general-section-selling',
			type: 'section',
			icon: 'global-community',
			title: __( 'Where you sell', 'vulocart' ),
			desc: __( 'The countries checkout offers. Orders from other countries are refused.', 'vulocart' ),
		},
		{
			key: 'selling_locations',
			type: 'select',
			label: __( 'Sell to', 'vulocart' ),
			settingDescription: __( 'Follows the billing address.', 'vulocart' ),
			options: [
				{ label: __( 'All countries', 'vulocart' ), value: 'all' },
				{ label: __( 'Only these countries', 'vulocart' ), value: 'specific' },
				{ label: __( 'All countries except…', 'vulocart' ), value: 'all_except' },
			],
		},
		{
			key: 'selling_countries',
			type: 'multi-select',
			label: __( 'Countries you sell to', 'vulocart' ),
			settingDescription: __( 'Leave empty to sell everywhere.', 'vulocart' ),
			dependent: { key: 'selling_locations', value: 'specific' },
			options: getCountries(),
		},
		{
			key: 'selling_countries_except',
			type: 'multi-select',
			label: __( 'Countries you do not sell to', 'vulocart' ),
			dependent: { key: 'selling_locations', value: 'all_except' },
			options: getCountries(),
		},
		{
			key: 'shipping_locations',
			type: 'select',
			label: __( 'Ship to', 'vulocart' ),
			settingDescription: __( 'Follows the shipping address. Downloads and other orders with nothing to ship are not limited by it.', 'vulocart' ),
			options: [
				{ label: __( 'The countries you sell to', 'vulocart' ), value: 'selling' },
				{ label: __( 'All countries', 'vulocart' ), value: 'all' },
				{ label: __( 'Only these countries', 'vulocart' ), value: 'specific' },
			],
		},
		{
			key: 'shipping_countries',
			type: 'multi-select',
			label: __( 'Countries you ship to', 'vulocart' ),
			settingDescription: __( 'Leave empty to ship everywhere.', 'vulocart' ),
			dependent: { key: 'shipping_locations', value: 'specific' },
			options: getCountries(),
		},
		{
			key: 'general-section-location',
			type: 'section',
			icon: 'geo-location',
			title: __( 'Store location', 'vulocart' ),
			desc: __(
				'Where you sell from. Tax uses it when it is based on the store address, and when an order has no address yet.',
				'vulocart'
			),
		},
		{
			key: 'store_address',
			type: 'text',
			label: __( 'Address', 'vulocart' ),
			settingDescription: __( 'Street and number.', 'vulocart' ),
		},
		{
			key: 'store_city',
			type: 'text',
			label: __( 'City', 'vulocart' ),
		},
		{
			key: 'store_postcode',
			type: 'text',
			label: __( 'Postcode / ZIP', 'vulocart' ),
		},
		{
			key: 'store_country',
			type: 'select',
			label: __( 'Country', 'vulocart' ),
			options: [ { label: __( 'Select a country…', 'vulocart' ), value: '' }, ...getCountries() ],
		},
		{
			key: 'store_state',
			type: 'text',
			// Settings.tsx turns this into a dropdown of the country's regions when geo.ts has a list for it.
			statesOf: 'store_country',
			label: __( 'State / region', 'vulocart' ),
			settingDescription: __( 'The code your tax rates use, e.g. a state abbreviation. Leave empty if you have none.', 'vulocart' ),
		},
		{
			key: 'general-section-products',
			type: 'section',
			icon: 'add-product',
			title: __( 'Adding products', 'vulocart' ),
			desc: __( 'How the Add Product screen starts.', 'vulocart' ),
		},
		{
			key: 'ask_product_type',
			type: 'checkbox',
			look: 'toggle',
			label: __( 'Start with "What are you selling?"', 'vulocart' ),
			settingDescription: __(
				'Adding a product opens a screen to pick its type first. Turn off to go straight to the product page and pick the type there.',
				'vulocart'
			),
			options: [
				{ key: 'ask_product_type', label: '', value: 'ask_product_type' },
			],
		},
		{
			key: 'general-section-inventory',
			type: 'section',
			icon: 'database',
			title: __( 'Inventory', 'vulocart' ),
			desc: __( 'When a product counts as running low, and what the shop does with sold-out products.', 'vulocart' ),
		},
		{
			key: 'low_stock_threshold',
			type: 'number',
			label: __( 'Low stock threshold', 'vulocart' ),
			minNumber: 0,
			settingDescription: __(
				'A product with this many units or fewer is shown as low stock on the Dashboard and in Inventory, and you get a low-stock email (Settings → Integrations → Email).',
				'vulocart'
			),
		},
		{
			key: 'hide_out_of_stock',
			type: 'checkbox',
			look: 'toggle',
			label: __( 'Hide sold-out products from the shop', 'vulocart' ),
			settingDescription: __( 'They leave the shop and related-product lists. Their own page still opens, so links keep working.', 'vulocart' ),
			options: [ { key: 'hide_out_of_stock', label: '', value: 'hide_out_of_stock' } ],
		},
		{
			key: 'general-section-listing',
			type: 'section',
			icon: 'catalog',
			title: __( 'Product listing', 'vulocart' ),
			desc: __(
				'How your products catalog looks on the storefront. A single page can still override it from the block settings.',
				'vulocart'
			),
		},
		{
			key: 'listing_template',
			type: 'choice-toggle',
			options: [
				{
					key: 'grid',
					label: __( 'Grid', 'vulocart' ),
					desc: __( 'Image cards in a tidy grid. A good default for most catalogs.', 'vulocart' ),
					img: listingPreview( 'grid' ),
					value: 'grid',
				},
				{
					key: 'compact',
					label: __( 'Compact', 'vulocart' ),
					desc: __( 'Small tiles, more per row. Best for large catalogs.', 'vulocart' ),
					img: listingPreview( 'compact' ),
					value: 'compact',
				},
				{
					key: 'list',
					label: __( 'List', 'vulocart' ),
					desc: __( 'One row per product with a short description.', 'vulocart' ),
					img: listingPreview( 'list' ),
					value: 'list',
				},
				{
					key: 'showcase',
					label: __( 'Showcase', 'vulocart' ),
					desc: __( 'Large image-first cards with a soft shadow.', 'vulocart' ),
					img: listingPreview( 'showcase' ),
					value: 'showcase',
				},
			],
		},
		{
			key: 'listing_columns',
			type: 'choice-toggle',
			label: __( 'Columns on wide screens', 'vulocart' ),
			settingDescription: __(
				'How many products sit side by side. Smaller screens show fewer automatically; the List layout ignores this.',
				'vulocart'
			),
			options: [
				{ key: '2', label: '2', value: '2' },
				{ key: '3', label: '3', value: '3' },
				{ key: '4', label: '4', value: '4' },
				{ key: '5', label: '5', value: '5' },
			],
		},
	],
};
