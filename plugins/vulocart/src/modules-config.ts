import { __ } from '@wordpress/i18n';

/**
 * Static module metadata for zyra's `ModuleGridComponent` (components/Settings/ModulesPanel.tsx). The list of
 * available modules is frontend-only config; only which ids are active comes from the REST layer
 * (classes/RestAPI/Controllers/Modules.php).
 *
 * - `proModule: true` entries ship in vulocart-pro and are locked unless Pro is active and licensed (`ZyraVariable.is_data_populated`).
 * - `freeFeatures` lists what the module gives you in this plugin; `proFeatures` what vulocart-pro adds on top (or, for a Pro-only module, everything it does). A feature belongs here only if the code ships it.
 * - `{ type: 'separator' }` rows are the category pills, not modules; a module's `category` must match its separator's `id`.
 * - A module id must equal the kebab-cased `modules/{Name}` folder name, otherwise the loader drops it.
 */
export interface ModuleCatalogEntry {
	id: string;
	name: string;
	desc: string;
	proModule: boolean;
	category: string;
	icon?: string;
	/** Where this module is configured or used - zyra shows it as the card's Settings link. */
	settingsLink?: string;
	freeFeatures?: string[];
	proFeatures?: string[];
}

/** A category-pill-bar heading, not a real module. */
export interface ModuleCatalogSeparator {
	type: 'separator';
	id: string;
	label: string;
}

export type ModuleCatalogItem = ModuleCatalogEntry | ModuleCatalogSeparator;

/**
 * Modules that have no card of their own: each switches on and off with the card named here (the companions map in
 * `Modules::with_companions()`). Lets a "turn on the X module" prompt for a page name and activate the card.
 */
export const MODULE_CARD_OF: Record< string, string > = {
	fulfillment: 'shipping',
	'stripe-tax': 'taxes',
	'tax-ids': 'taxes',
	'gift-cards': 'coupons',
	'pricing-rules': 'coupons',
	'abandoned-checkout': 'coupons',
	'checkout-links': 'coupons',
	upsells: 'coupons',
	'order-bumps': 'coupons',
	'stock-alerts': 'inventory',
	'product-templates': 'bulk-editor',
	'csv-import': 'bulk-editor',
	suppliers: 'inventory',
	'catalog-ai': 'ai',
	'checkout-ai': 'ai',
	'support-ai': 'ai',
	'vector-search': 'ai',
	'mcp-server': 'mcp',
};

export const isModuleCatalogEntry = (
	item: ModuleCatalogItem
): item is ModuleCatalogEntry => ! ( 'type' in item );

/** The card that switches a module: the module itself when it has one, else the card it belongs to. */
export const moduleCardId = ( id: string ): string => MODULE_CARD_OF[ id ] ?? id;

const MODULES_CATALOG: {
	category: boolean;
	tab: string;
	modules: ModuleCatalogItem[];
} = {
	category: true,
	tab: 'settings',
	modules: [
		// Store setup: Shipping, taxes and the rules your checkout runs on
		{
			type: 'separator',
			id: 'store-setup',
			label: __( 'Store setup', 'vulocart' ),
		},
		{
			id: 'shipping',
			settingsLink: '?page=vulocart#&tab=settings&subtab=shipping',
			icon: 'shipping',
			name: __( 'Shipping', 'vulocart' ),
			desc: __(
				'Checkout Shipping step: shipping zones with rates by weight, free shipping above an order total, and a flat rate everywhere else, all set up under Shipping & Tax. With Pro, the same card also turns on live carrier rates, packaging and the Shipment page (tracked shipments, carriers, returns, local pickup). Switch it off for a store that does not ship.',
				'vulocart'
			),
			proModule: false,
			category: 'store-setup',
			freeFeatures: [
				__( 'Shipping zones by country and region', 'vulocart' ),
				__( 'Zone rates by weight band, with a cost per weight unit', 'vulocart' ),
				__( 'Free shipping above an order total', 'vulocart' ),
				__( 'Flat rate for addresses outside every zone', 'vulocart' ),
			],
			proFeatures: [
				__( 'Live carrier rates and labels', 'vulocart' ),
				__( 'Packaging presets', 'vulocart' ),
				__( 'Multi-shipment fulfillment with tracking', 'vulocart' ),
				__( 'Returns (RMA) with automatic refunds', 'vulocart' ),
				__( 'Local pickup', 'vulocart' ),
			],
		},
		{
			id: 'taxes',
			settingsLink: '?page=vulocart#&tab=settings&subtab=taxes',
			icon: 'tax-compliance',
			name: __( 'Taxes', 'vulocart' ),
			desc: __(
				'Charges tax by where the order is going and what each product is: rates per country, state and postcode, tax classes, tax on shipping, tax-inclusive prices, and ready-made sets (EU VAT, UK VAT, India GST and more). Set it up under Shipping & Tax.',
				'vulocart'
			),
			proModule: false,
			category: 'store-setup',
			freeFeatures: [
				__( 'Rates by country, state and postcode', 'vulocart' ),
				__( 'Tax classes (standard, reduced, zero, your own)', 'vulocart' ),
				__( 'Stacked taxes such as CGST + SGST', 'vulocart' ),
				__( 'Tax-inclusive or tax-exclusive prices', 'vulocart' ),
			],
			proFeatures: [
				__( 'Automatic rates with Stripe Tax', 'vulocart' ),
				__( 'EU VAT reverse charge and GSTIN capture for business buyers', 'vulocart' ),
			],
		},
		{
			id: 'multi-currency',
			settingsLink: '?page=vulocart#&tab=settings&subtab=general',
			icon: 'price',
			name: __( 'Multi-currency', 'vulocart' ),
			desc: __(
				'Shoppers see prices and pay in their own currency. You keep one price per product, and your reports stay in your own currency.',
				'vulocart'
			),
			proModule: true,
			category: 'store-setup',
			freeFeatures: [],
			proFeatures: [
				__( 'Daily exchange rates, or your own', 'vulocart' ),
				__( 'Prices rounded per currency, such as ending in .99', 'vulocart' ),
				__( 'A currency menu in the corner, as a block or as a shortcode', 'vulocart' ),
				__( 'Start with the currency of the visitor’s country', 'vulocart' ),
			],
		},

		// Catalog: What you sell and how it is described and stocked
		{
			type: 'separator',
			id: 'catalog',
			label: __( 'Catalog', 'vulocart' ),
		},
		{
			id: 'product-variants',
			settingsLink: '?page=products',
			icon: 'catalog',
			name: __( 'Product Variants', 'vulocart' ),
			desc: __(
				'Sell one product in several options, such as Colour × Size: up to 3 options and 250 variants, each with its own price, sale price, stock, SKU, weight and image, and an option picker on the product page.',
				'vulocart'
			),
			proModule: false,
			category: 'catalog',
			freeFeatures: [
				__( 'Up to 3 options and 250 variants per product', 'vulocart' ),
				__( 'Per-variant price, sale price, stock, SKU, weight and image', 'vulocart' ),
				__( 'Option picker on the product page', 'vulocart' ),
				__( '"From" prices on product cards', 'vulocart' ),
			],
		},
		{
			id: 'bulk-editor',
			settingsLink: '?page=products',
			icon: 'bulk-action',
			name: __( 'Product tools', 'vulocart' ),
			desc: __(
				'Work on products faster: bulk edit and CSV import from the Products list, and reusable product templates that pre-fill a new product.',
				'vulocart'
			),
			proModule: true,
			category: 'catalog',
			freeFeatures: [],
			proFeatures: [
				__( 'Bulk edit status, price and stock', 'vulocart' ),
				__( 'Bulk-create products from a CSV with column mapping and preview', 'vulocart' ),
				__( 'Save a product as a reusable preset', 'vulocart' ),
				__( 'Start new products from a template', 'vulocart' ),
			],
		},
		{
			id: 'passport',
			settingsLink: '?page=products',
			icon: 'identity-verification',
			name: __( 'Digital Product Passport', 'vulocart' ),
			desc: __(
				'The EU Digital Product Passport for each product - identifiers, manufacturer, compliance, materials, carbon footprint, durability and repair, and end of life - published on a public page you can share as a QR code.',
				'vulocart'
			),
			proModule: true,
			category: 'catalog',
			freeFeatures: [],
			proFeatures: [
				__( 'Passport data on every product, with a completeness checklist', 'vulocart' ),
				__( 'Compliance, materials, footprint, repair and end-of-life details', 'vulocart' ),
				__( 'Public passport page with a QR code', 'vulocart' ),
				__( 'Machine-readable JSON for each passport', 'vulocart' ),
			],
		},
		{
			id: 'inventory',
			settingsLink: '?page=inventory',
			icon: 'store-inventory',
			name: __( 'Inventory', 'vulocart' ),
			desc: __(
				'Warehouses and stock locations, purchase orders, transfers, reservations, low-stock alerts, batch/serial tracking, a full history ledger, demand forecasting and suppliers - stock decrements automatically on paid orders and stays synced with each product\'s own stock field.',
				'vulocart'
			),
			proModule: true,
			category: 'catalog',
			freeFeatures: [],
			proFeatures: [
				__( 'Warehouses, locations and transfers', 'vulocart' ),
				__( 'Purchase orders with receiving', 'vulocart' ),
				__( 'Reservations and low-stock alerts', 'vulocart' ),
				__( 'Batch/serial tracking and history ledger', 'vulocart' ),
				__( 'Demand forecasting', 'vulocart' ),
				__( 'Supplier directory', 'vulocart' ),
				__( 'Assign one supplier per product', 'vulocart' ),
				__( 'Back-in-stock email alerts for sold-out products', 'vulocart' ),
			],
		},

		// Sales & Marketing: Selling more and billing again
		{
			type: 'separator',
			id: 'sales-marketing',
			label: __( 'Sales & Marketing', 'vulocart' ),
		},
		{
			id: 'coupons',
			settingsLink: '?page=marketing&view=coupons',
			icon: 'coupon',
			name: __( 'Marketing', 'vulocart' ),
			desc: __(
				'Everything for promoting and recovering sales, under the Marketing menu: coupon codes, and with Pro gift cards, automatic pricing rules, order bumps at checkout, abandoned-checkout recovery and shareable payment links with QR codes. One switch for the whole menu.',
				'vulocart'
			),
			proModule: false,
			category: 'sales-marketing',
			freeFeatures: [
				__( 'Percentage and fixed coupon codes', 'vulocart' ),
				__( 'Minimum order, usage limit and expiry date', 'vulocart' ),
				__( 'Coupon field at checkout', 'vulocart' ),
			],
			proFeatures: [
				__( 'Stored-value gift card codes', 'vulocart' ),
				__( 'Partial or full redemption toward an order', 'vulocart' ),
				__( 'Automatic pricing rules, percentage or fixed', 'vulocart' ),
				__( 'Scope to all, a type, a category or one product', 'vulocart' ),
				__( 'Effective-price lookup per product', 'vulocart' ),
				__( 'List of started-but-unfinished checkouts', 'vulocart' ),
				__( 'Shareable checkout links', 'vulocart' ),
				__( 'Upsell and "bought together" blocks on the product page', 'vulocart' ),
				__( 'Order bumps: one-tick offers at checkout', 'vulocart' ),
				__( 'QR codes for in-person sales', 'vulocart' ),
			],
		},
		{
			id: 'affiliates',
			settingsLink: '?page=marketing&view=affiliates',
			icon: 'cohort',
			name: __( 'Affiliates', 'vulocart' ),
			desc: __(
				'Let bloggers, partners and happy customers earn a commission on the orders they bring in through their own link or coupon.',
				'vulocart'
			),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'A link and a coupon for each affiliate', 'vulocart' ),
				__( 'Rates for the store, a person or a product', 'vulocart' ),
				__( 'Refunds taken off by themselves', 'vulocart' ),
				__( 'Their own page in the customer account', 'vulocart' ),
			],
		},
		{
			id: 'recurring-billing',
			settingsLink: '?page=orders&view=subscriptions',
			icon: 'subscription',
			name: __( 'Recurring Billing', 'vulocart' ),
			desc: __(
				'Makes Subscription products bill automatically: recurring prices, renewal charges through a gateway that can charge a saved card, retries for failed payments, and a page where customers manage their plan.',
				'vulocart'
			),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'Automatic renewal charges', 'vulocart' ),
				__( 'Dunning retries for failed payments', 'vulocart' ),
				__( 'Customer self-service: update payment method', 'vulocart' ),
			],
		},
		{
			id: 'bookings',
			settingsLink: '?page=orders&view=bookings',
			icon: 'calendar',
			name: __( 'Bookings', 'vulocart' ),
			desc: __(
				'Makes Booking products bookable: weekly opening hours, a date and time picker on the product page, seats per slot, staff and rooms, and bookings that follow the order from payment to completion.',
				'vulocart'
			),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'Customer date and time picker with live availability', 'vulocart' ),
				__( 'No double bookings: slots are held in the cart and re-checked at checkout', 'vulocart' ),
				__( 'Staff, rooms and equipment with their own hours', 'vulocart' ),
				__( 'Customer cancellation within your cancellation window', 'vulocart' ),
			],
		},
		{
			id: 'donations',
			settingsLink: '?page=orders&view=donations',
			icon: 'price',
			name: __( 'Donations', 'vulocart' ),
			desc: __(
				'Makes Donation products work: donors pick an amount or enter their own, campaigns show progress toward a goal, and every paid donation gets a receipt.',
				'vulocart'
			),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'Suggested amounts and the donor’s own amount, with limits', 'vulocart' ),
				__( 'Goal, progress bar and recent donors', 'vulocart' ),
				__( 'Donors can cover the processing fee', 'vulocart' ),
				__( 'Anonymous gifts and gifts in someone’s name', 'vulocart' ),
				__( 'Receipts by email and PDF', 'vulocart' ),
			],
		},
		{
			id: 'auctions',
			settingsLink: '?page=orders&view=auctions',
			icon: 'price',
			name: __( 'Auctions', 'vulocart' ),
			desc: __(
				'Sells a product to whoever bids most: the product page shows the current bid and the time left, and the winner pays through your normal checkout.',
				'vulocart'
			),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'Reserve price, buy now price and automatic bidding', 'vulocart' ),
				__( 'Extra time after late bids', 'vulocart' ),
				__( 'Guests can bid once they confirm their email address', 'vulocart' ),
				__( 'Emails when someone is outbid, wins or has to pay', 'vulocart' ),
				__( 'Offer the item to the next bidder when a winner does not pay', 'vulocart' ),
			],
		},
		{
			id: 'memberships',
			settingsLink: '?page=customers&view=memberships',
			icon: 'membership',
			name: __( 'Memberships', 'vulocart' ),
			desc: __(
				'Makes Membership products work: members-only pages and products, member discounts, and access that starts on payment and ends on time.',
				'vulocart'
			),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'Fixed-term, recurring and lifetime plans', 'vulocart' ),
				__( 'Members-only pages, posts, categories and tags', 'vulocart' ),
				__( 'Member discounts and members-only products', 'vulocart' ),
				__( 'Welcome, reminder and ended emails', 'vulocart' ),
				__( 'Member list, with members added by hand', 'vulocart' ),
			],
		},

		{
			id: 'courses',
			settingsLink: '?page=customers&view=students',
			icon: 'cohort',
			name: __( 'Courses', 'vulocart' ),
			desc: __(
				'Makes Course products work: write lessons with video and files, enroll buyers when they pay, and let students follow their progress in their account.',
				'vulocart'
			),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'Sections and lessons with text, video and files', 'vulocart' ),
				__( 'Lessons open at once, by date or one after another', 'vulocart' ),
				__( 'Free preview lessons', 'vulocart' ),
				__( 'Student limits, start dates and live sessions', 'vulocart' ),
				__( 'Student list with progress, and students added by hand', 'vulocart' ),
			],
		},

		{
			id: 'bundles',
			settingsLink: '?page=products',
			icon: 'category',
			name: __( 'Bundles', 'vulocart' ),
			desc: __(
				'Makes Bundle products work: sell a fixed set, or let customers fill a box from a list. Stock comes off the products inside, and the order shows what to pack.',
				'vulocart'
			),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'Fixed sets, and mix & match boxes with a set number of items', 'vulocart' ),
				__( 'Your own price, or a percentage off what the products cost', 'vulocart' ),
				__( 'Optional products customers can add', 'vulocart' ),
				__( 'Bundles that repeat every month, and tax per product', 'vulocart' ),
				__( 'Sold out as soon as a product inside runs out', 'vulocart' ),
				__( 'Customers choose size or colour of the products inside', 'vulocart' ),
				__( 'Downloads inside a bundle are delivered too', 'vulocart' ),
			],
		},

		{
			id: 'rentals',
			settingsLink: '?page=orders&view=rentals',
			icon: 'calendar',
			name: __( 'Rentals', 'vulocart' ),
			desc: __( 'Unlocks Rental products: customers pick their dates, pay per day and leave a refundable deposit.', 'vulocart' ),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'A calendar on the product page that shows what is free', 'vulocart' ),
				__( 'The same item is never rented twice on the same day', 'vulocart' ),
				__( 'A refundable deposit, returned with one click', 'vulocart' ),
				__( 'See what is out, due back and late, with reminders to customers', 'vulocart' ),
			],
		},

		{
			id: 'services',
			settingsLink: '?page=orders&view=services',
			icon: 'feature',
			name: __( 'Services', 'vulocart' ),
			desc: __( 'Unlocks Service products: customers send their details after they pay, and you deliver the work in one place.', 'vulocart' ),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'Your own questions, answered after checkout', 'vulocart' ),
				__( 'A private page per order with messages, files and deliveries', 'vulocart' ),
				__( 'Customers approve the work or ask for changes, up to the number you include', 'vulocart' ),
				__( 'Take a part of the price at checkout and the rest when the work is ready', 'vulocart' ),
				__( 'Send a price when somebody asks for one, or ask for more along the way', 'vulocart' ),
				__( 'See what is due, overdue and waiting for the customer', 'vulocart' ),
			],
		},

		{
			id: 'pre-orders',
			settingsLink: '?page=orders&view=pre-orders',
			icon: 'calendar',
			name: __( 'Pre-orders', 'vulocart' ),
			desc: __(
				'Unlocks the Pre-order and Made to order kinds of Physical products: take orders before a product is in stock, or show how long each one takes to make.',
				'vulocart'
			),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'Release date on the product page, in the cart and on the order', 'vulocart' ),
				__( 'A limit on how many you take', 'vulocart' ),
				__( 'Released on the date or by hand, with an email to every customer', 'vulocart' ),
				__( 'Customers are told when the date changes', 'vulocart' ),
				__( 'Production time for products made to order', 'vulocart' ),
			],
		},

		{
			id: 'digital-files',
			settingsLink: '?page=products',
			icon: 'download',
			name: __( 'Digital Files', 'vulocart' ),
			desc: __( 'Sell several files in one Digital product, and see every download of an order.', 'vulocart' ),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'As many files as you need, each with its own link', 'vulocart' ),
				__( 'Give a file only to buyers of certain prices', 'vulocart' ),
				__( 'A download log on every order: when, which file, IP address and device', 'vulocart' ),
			],
		},

		{
			id: 'licensing',
			settingsLink: '?page=orders&view=licenses',
			icon: 'identity-verification',
			name: __( 'Software Licensing', 'vulocart' ),
			desc: __(
				'Unlocks the Software & keys kind of Digital products: sell plugins and apps with a license key, a limit on sites and automatic updates.',
				'vulocart'
			),
			proModule: true,
			category: 'sales-marketing',
			freeFeatures: [],
			proFeatures: [
				__( 'A license key for every copy sold, emailed and in the customer account', 'vulocart' ),
				__( 'A limit on sites or devices, per price', 'vulocart' ),
				__( 'Licenses that end after a time, last for life, or follow a subscription', 'vulocart' ),
				__( 'Customers can remove a site themselves', 'vulocart' ),
				__( 'Updates for your WordPress plugins, with a ready-made client', 'vulocart' ),
			],
		},

		// Customers: Reviews and keeping customers coming back
		{
			type: 'separator',
			id: 'customers',
			label: __( 'Customers', 'vulocart' ),
		},
		{
			id: 'product-reviews',
			settingsLink: '?page=vulocart#&tab=reviews',
			icon: 'review',
			name: __( 'Product Reviews', 'vulocart' ),
			desc: __(
				'Customer reviews on your products: a moderation queue where you approve, reject or delete them, and a count of reviews waiting on the dashboard. Switching it off hides the Reviews screen and its routes; your stored reviews are kept.',
				'vulocart'
			),
			proModule: false,
			category: 'customers',
			freeFeatures: [
				__( 'Approve, reject or delete reviews', 'vulocart' ),
				__( 'Filter by status and product, export to CSV', 'vulocart' ),
				__( 'Reviews-to-moderate count on the dashboard', 'vulocart' ),
			],
		},
		{
			id: 'customer-growth',
			settingsLink: '?page=customers&view=segments',
			icon: 'cohort',
			name: __( 'Customer Growth', 'vulocart' ),
			desc: __(
				'Wishlist, saved carts, manual groups, dynamic segments, a unified loyalty points/credits/wallet ledger (spendable at checkout), communication history, and a merged customer timeline.',
				'vulocart'
			),
			proModule: true,
			category: 'customers',
			freeFeatures: [],
			proFeatures: [
				__( 'Wishlists and saved carts', 'vulocart' ),
				__( 'Customer groups and dynamic segments', 'vulocart' ),
				__( 'Loyalty points, credits and wallet ledger', 'vulocart' ),
				__( 'Communication history and customer timeline', 'vulocart' ),
			],
		},

		// Reports & Documents: Numbers and paperwork
		{
			type: 'separator',
			id: 'reports',
			label: __( 'Reports & Documents', 'vulocart' ),
		},
		{
			id: 'analytics',
			settingsLink: '?page=vulocart#&tab=dashboard',
			icon: 'analytics',
			name: __( 'Analytics', 'vulocart' ),
			desc: __(
				'Deeper analytics on top of the free sales reports (VuloCart → Reports): customers, funnels, abandonment, conversion, lifetime value, retention and forecasts on the dashboard.',
				'vulocart'
			),
			proModule: true,
			category: 'reports',
			freeFeatures: [],
			proFeatures: [
				__( 'Customer and product insights', 'vulocart' ),
				__( 'Funnels, conversion and abandonment', 'vulocart' ),
				__( 'Lifetime value, retention and forecasts', 'vulocart' ),
			],
		},
		{
			id: 'eu-vat',
			settingsLink: '?page=vulocart#&tab=reports',
			icon: 'tax-compliance',
			name: __( 'EU VAT Report', 'vulocart' ),
			desc: __(
				'The figures for your quarterly EU VAT return (One Stop Shop): sales and VAT per country and rate, in euro.',
				'vulocart'
			),
			proModule: true,
			category: 'reports',
			freeFeatures: [],
			proFeatures: [
				__( 'VAT per country, rate, goods and services', 'vulocart' ),
				__( 'Refunds of earlier quarters as corrections', 'vulocart' ),
				__( 'Sales to businesses by VAT number', 'vulocart' ),
				__( 'CSV with every sale behind the figures', 'vulocart' ),
			],
		},
		{
			id: 'pdf-invoices',
			settingsLink: '?page=orders',
			icon: 'invoice',
			name: __( 'PDF Invoices & Packing Slips', 'vulocart' ),
			desc: __(
				'Invoice, packing slip and credit notes for every order, for you and your customers - as a PDF, a print-ready page or an e-invoice.',
				'vulocart'
			),
			proModule: true,
			category: 'reports',
			freeFeatures: [],
			proFeatures: [
				__( 'PDF invoice with your business details and VAT per rate', 'vulocart' ),
				__( 'E-invoices: European standard, XRechnung, Peppol', 'vulocart' ),
				__( 'Customers download theirs, or get it by email', 'vulocart' ),
				__( 'Credit note for every refund', 'vulocart' ),
				__( 'Packing slip without prices', 'vulocart' ),
			],
		},

		// Automation & AI: Workflows, AI and assistants
		{
			type: 'separator',
			id: 'automation-ai',
			label: __( 'Automation & AI', 'vulocart' ),
		},
		{
			id: 'workflow-builder',
			settingsLink: '?page=workflows',
			icon: 'automation',
			name: __( 'Workflow Builder', 'vulocart' ),
			desc: __(
				'Automate what happens after an order, payment, refund, low-stock alert, new customer or delivery - triggers, conditions and actions such as email, webhook and Slack.',
				'vulocart'
			),
			proModule: true,
			category: 'automation-ai',
			freeFeatures: [],
			proFeatures: [
				__( 'Seven triggers and seven actions', 'vulocart' ),
				__( 'Conditions, loops and waits', 'vulocart' ),
				__( 'Run history', 'vulocart' ),
			],
		},
		{
			id: 'webhooks',
			settingsLink: '?page=workflows&view=webhooks',
			icon: 'link',
			name: __( 'Webhooks', 'vulocart' ),
			desc: __(
				'Tell Zapier, your bookkeeping or your own system about orders, customers, products and more, the moment something happens.',
				'vulocart'
			),
			proModule: true,
			category: 'automation-ai',
			freeFeatures: [],
			proFeatures: [
				__( 'Twenty events to choose from', 'vulocart' ),
				__( 'Signed messages, tried again when the other side is down', 'vulocart' ),
				__( 'A log of every message, with “Send again”', 'vulocart' ),
			],
		},
		{
			id: 'email-design',
			settingsLink: '?page=workflows&view=emails',
			icon: 'mail',
			name: __( 'Email Design', 'vulocart' ),
			desc: __(
				'Give every email to your customers your logo and colours. Without it they are plain text.',
				'vulocart'
			),
			proModule: true,
			category: 'automation-ai',
			freeFeatures: [],
			proFeatures: [
				__( 'One design for all emails: logo, colours, footer', 'vulocart' ),
				__( 'Your own sender name', 'vulocart' ),
				__( 'A live preview, and a test email to yourself', 'vulocart' ),
			],
		},
		{
			id: 'ai',
			settingsLink: '?page=ai',
			icon: 'ai',
			name: __( 'AI', 'vulocart' ),
			desc: __(
				'The AI toolkit on one switch: product and upsell recommendations, and with Pro catalog drafting, checkout fraud scoring, support assistants and semantic search. Connect a provider under Settings → Integrations.',
				'vulocart'
			),
			proModule: false,
			category: 'automation-ai',
			freeFeatures: [
				__( 'AI-generated product recommendations', 'vulocart' ),
				__( 'Upsell suggestions', 'vulocart' ),
				__( 'Provider configured on the AI settings tab', 'vulocart' ),
			],
			proFeatures: [
				__( 'Generate products and descriptions', 'vulocart' ),
				__( 'SEO, specifications, FAQs and translations', 'vulocart' ),
				__( 'Pricing and inventory suggestions', 'vulocart' ),
				__( 'Real-time fraud scoring', 'vulocart' ),
				__( 'Review queue for risky orders', 'vulocart' ),
				__( 'Co-purchase recommendations', 'vulocart' ),
				__( 'Merchant assistant in wp-admin', 'vulocart' ),
				__( 'Customer assistant on the storefront', 'vulocart' ),
				__( 'Search by meaning', 'vulocart' ),
				__( 'Built on your AI provider embeddings', 'vulocart' ),
			],
		},
		{
			id: 'mcp',
			settingsLink: '?page=vulocart#&tab=settings&subtab=integrations',
			icon: 'centralized-connections',
			name: __( 'MCP', 'vulocart' ),
			desc: __(
				'Model Context Protocol server - exposes VuloCart\'s catalog/orders to MCP-compatible AI clients.',
				'vulocart'
			),
			proModule: false,
			category: 'automation-ai',
			freeFeatures: [
				__( 'MCP endpoint for AI clients', 'vulocart' ),
				__( 'API key authentication', 'vulocart' ),
			],
			proFeatures: [],
		},

	],
};

export default MODULES_CATALOG;
