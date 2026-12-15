import { __ } from '@wordpress/i18n';

interface AppLocalizer {
	site_url: string;
	admin_url?: string;
	apiUrl?: string;
	nonce?: string;
	[key: string]: unknown;
}

interface TourStep {
	selector: string;
	placement: string;
	title: string;
	description: string;
	next?: {
		link: string;
		step: number;
	};
	finish?: boolean;
}

export const getTourSteps = (multivendorxAppLocalizer: AppLocalizer): TourStep[] => [
	{
		selector: '.card-content',
		placement: 'auto',
		title: __('Dashboard', 'dc-woocommerce-multi-vendor'),
		description: __(
			'View and configure your disbursement settings here.',
			'dc-woocommerce-multi-vendor'
		),
		next: {
			link: `${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=commissions`,
			step: 1,
		},
	},
	{
		selector:
			'.form-group:has(.settings-form-label[for="commission_type"])',
		placement: 'right',
		title: __('Marketplace commissions', 'dc-woocommerce-multi-vendor'),
		description: __(
			'View and configure your disbursement settings here.',
			'dc-woocommerce-multi-vendor'
		),
		next: {
			link: `${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=payouts`,
			step: 2,
		},
	},
	{
		selector:
			'.form-group:has(.settings-form-label[for="disbursement_order_status"])',
		placement: 'right',
		title: __('Store Configure', 'dc-woocommerce-multi-vendor'),
		description: __(
			'View and configure your disbursement settings here.',
			'dc-woocommerce-multi-vendor'
		),
		next: {
			link: `${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=onboarding`,
			step: 3,
		},
	},
	{
		selector: '.form-group:has(.settings-form-label[for="approve_store"])',
		placement: 'right',
		title: __('Commission Value', 'dc-woocommerce-multi-vendor'),
		description: __(
			'View and configure your disbursement settings here.',
			'dc-woocommerce-multi-vendor'
		),
		next: {
			link: `${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=modules`,
			step: 4,
		},
	},
	{
		selector: '.category-filter .category-item:nth-child(3)',
		placement: 'right',
		title: __('Modules', 'dc-woocommerce-multi-vendor'),
		description: __(
			'Here you can enable or disable marketplace modules.',
			'dc-woocommerce-multi-vendor'
		),
		next: {
			link: `${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=modules`,
			step: 5,
		},
	},
	{
		selector: '[data-tour="simple-showcase-tour"]',
		placement: 'right',
		title: __('Modules', 'dc-woocommerce-multi-vendor'),
		description: __(
			'Here you can enable or disable marketplace modules.',
			'dc-woocommerce-multi-vendor'
		),
		next: {
			link: `${multivendorxAppLocalizer.site_url}/wp-admin/admin.php?page=multivendorx#&tab=settings&subtab=modules`,
			step: 6,
		},
	},
	{
		selector: '.category-filter .category-item:nth-child(5)',
		placement: 'right',
		title: __('Modules', 'dc-woocommerce-multi-vendor'),
		description: __(
			'Here you can enable or disable marketplace modules.',
			'dc-woocommerce-multi-vendor'
		),
		finish: true,
	},
];
