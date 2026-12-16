import { __ } from '@wordpress/i18n';

/**
 * Settings → Modules, drawn by zyra's `ModuleGridComponent` (Modules.tsx), the same way VuloCart's is.
 *
 * - `{ type: 'separator' }` rows are the category pills, not modules; a module's `category` must match its separator's
 *   `id`.
 * - `proModule: true` modules ship in CatalogX Pro and stay locked until Pro is active (`catalogxAppLocalizer.is_data_populated`).
 * - `freeFeatures` is what the module does in CatalogX; `proFeatures` what CatalogX Pro adds (for a Pro module,
 *   everything it does). Both follow the Free vs Pro table on the dashboard (AdminDashboard/FreeVsProTab.tsx).
 * - A module id is the one the server stores; never rename it. A category id uses `_`: zyra prints it as the card's
 *   category line (`customer_engagement` → "Customer Engagement").
 * - No `docLink`: like VuloCart's, a card carries only its settings link and switch, so the name has room.
 */
export default {
	category: true,
	tab: 'modules',
	modules: [
		{
			type: 'separator',
			id: 'customer_engagement',
			label: __('Customer engagement', 'woocommerce-catalog-enquiry'),
		},
		{
			id: 'enquiry',
			name: __('Enquiry & Communication', 'woocommerce-catalog-enquiry'),
			desc: __(
				'An enquiry button on product pages, so customers can ask about a product and you reply from one inbox.',
				'woocommerce-catalog-enquiry'
			),
			settingsLink: `${catalogxAppLocalizer.admin_url}#&tab=settings&subtab=customer-engagement`,
			proModule: false,
			category: 'customer_engagement',
			icon: 'enquiry',
			freeFeatures: [
				__('Enquiry button and form on product pages', 'woocommerce-catalog-enquiry'),
				__('Product links in enquiry emails', 'woocommerce-catalog-enquiry'),
				__('WPML compatibility', 'woocommerce-catalog-enquiry'),
			],
			proFeatures: [
				__('Enquiry inbox with replies and files', 'woocommerce-catalog-enquiry'),
				__('Enquiry cart for several products', 'woocommerce-catalog-enquiry'),
				__('Form builder', 'woocommerce-catalog-enquiry'),
				__('Enquiry email templates', 'woocommerce-catalog-enquiry'),
				__('Custom form position', 'woocommerce-catalog-enquiry'),
			],
		},
		{
			id: 'quote',
			name: __('Quotation', 'woocommerce-catalog-enquiry'),
			desc: __(
				'Customers request a quote for one or more products, and you answer with your own price. Ideal for B2B and bulk orders.',
				'woocommerce-catalog-enquiry'
			),
			settingsLink: `${catalogxAppLocalizer.admin_url}#&tab=settings&subtab=customer-engagement`,
			proModule: false,
			category: 'customer_engagement',
			icon: 'quote',
			freeFeatures: [
				__('Add to quote button', 'woocommerce-catalog-enquiry'),
				__('Variable product support', 'woocommerce-catalog-enquiry'),
				__('Cart to quote conversion', 'woocommerce-catalog-enquiry'),
			],
			proFeatures: [
				__('Create quotes for customers', 'woocommerce-catalog-enquiry'),
				__('Accept, reject and expire quotes', 'woocommerce-catalog-enquiry'),
				__('PDF quotes', 'woocommerce-catalog-enquiry'),
				__('Quote list in My Account', 'woocommerce-catalog-enquiry'),
				__('Custom thank-you page', 'woocommerce-catalog-enquiry'),
			],
		},
		{
			type: 'separator',
			id: 'catalog',
			label: __('Catalog', 'woocommerce-catalog-enquiry'),
		},
		{
			id: 'catalog',
			name: __('Catalog Showcase', 'woocommerce-catalog-enquiry'),
			desc: __(
				'Show products without selling them: hide prices, the Add to cart button, and the cart and checkout pages.',
				'woocommerce-catalog-enquiry'
			),
			settingsLink: `${catalogxAppLocalizer.admin_url}#&tab=settings&subtab=customer-engagement`,
			proModule: true,
			category: 'catalog',
			icon: 'catalog',
			proFeatures: [
				__('Hide prices and Add to cart', 'woocommerce-catalog-enquiry'),
				__('Restrict cart and checkout', 'woocommerce-catalog-enquiry'),
				__('Selling and enquiry side by side', 'woocommerce-catalog-enquiry'),
			],
		},
		{
			type: 'separator',
			id: 'pricing',
			label: __('Pricing', 'woocommerce-catalog-enquiry'),
		},
		{
			id: 'wholesale',
			name: __('Wholesale Pricing', 'woocommerce-catalog-enquiry'),
			desc: __(
				'Separate prices and minimum quantities for approved wholesale buyers.',
				'woocommerce-catalog-enquiry'
			),
			settingsLink: `${catalogxAppLocalizer.admin_url}#&tab=settings&subtab=wholesale`,
			proModule: true,
			category: 'pricing',
			icon: 'wholesale',
			proFeatures: [
				__('Wholesale customer role and approval', 'woocommerce-catalog-enquiry'),
				__('Wholesale prices per product or store-wide', 'woocommerce-catalog-enquiry'),
				__('Minimum quantities per product or cart', 'woocommerce-catalog-enquiry'),
				__('Wholesale order form', 'woocommerce-catalog-enquiry'),
				__('Show or hide retail prices', 'woocommerce-catalog-enquiry'),
			],
		},
		{
			id: 'rules',
			name: __('Dynamic Pricing Rules', 'woocommerce-catalog-enquiry'),
			desc: __(
				'Discounts or markups that apply automatically by quantity, product, category or customer.',
				'woocommerce-catalog-enquiry'
			),
			settingsLink: `${catalogxAppLocalizer.admin_url}#&tab=rules`,
			proModule: true,
			category: 'pricing',
			icon: 'rules',
			proFeatures: [
				__('Rules by role, customer, product or category', 'woocommerce-catalog-enquiry'),
				__('Quantity-based and multi-tier pricing', 'woocommerce-catalog-enquiry'),
				__('Percentage or fixed discounts and markups', 'woocommerce-catalog-enquiry'),
				__('Drag-and-drop rule priority', 'woocommerce-catalog-enquiry'),
			],
		},
	],
};
