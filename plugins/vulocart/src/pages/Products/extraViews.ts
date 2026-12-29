import { __ } from '@wordpress/i18n';
import type { EngineView } from '../../components/EngineScreen/EngineScreen';

/**
 * Header/"module required" metadata for the Products sub-pages vulocart-pro's modules register
 * into `vulocart_products_extra_view` (and Customers' `vulocart_customers_extra_view`). Free
 * only knows the ids and copy; the pages themselves come from the modules.
 */
export const productsExtraViews: Record< string, EngineView > = {
	'product-templates': {
		title: __( 'Product templates', 'vulocart' ),
		description: __( 'Presets that pre-fill a new product - pick one when you add a product.', 'vulocart' ),
		icon: 'form-section',
		module: 'product-templates',
		pro: true,
	},
};

/**
 * Pages that aren't about products - promotions, cart recovery and checkout setup. They live in the Marketing menu
 * (MarketingEngine.tsx), one submenu each, filled in through `vulocart_marketing_view`: Coupons by this plugin
 * (modules/Coupons/src), the rest by vulocart-pro.
 */
export const storeExtraViews: Record< string, EngineView > = {
	coupons: {
		title: __( 'Coupons', 'vulocart' ),
		description: __( 'Discount codes a shopper can enter at checkout.', 'vulocart' ),
		icon: 'coupon',
		module: 'coupons',
	},
	'pricing-rules': {
		title: __( 'Pricing rules', 'vulocart' ),
		description: __( 'Automatic discounts. When several rules match, the lowest price wins.', 'vulocart' ),
		icon: 'price',
		module: 'pricing-rules',
		pro: true,
	},
	'order-bumps': {
		title: __( 'Order bumps', 'vulocart' ),
		description: __( 'Offers a shopper adds with one tick, right above the Place order button.', 'vulocart' ),
		icon: 'cart',
		module: 'order-bumps',
		pro: true,
	},
	'gift-cards': {
		title: __( 'Gift cards', 'vulocart' ),
		description: __( 'Stored-value codes a shopper can redeem, partially or fully, toward their order total.', 'vulocart' ),
		icon: 'gift-card',
		module: 'gift-cards',
		pro: true,
	},
	'abandoned-checkouts': {
		title: __( 'Cart abandoned', 'vulocart' ),
		description: __( 'Checkout sessions that were started but never resulted in an order.', 'vulocart' ),
		icon: 'cart',
		module: 'abandoned-checkout',
		pro: true,
	},
	'checkout-links': {
		title: __( 'Payment links', 'vulocart' ),
		description: __( 'Links that open checkout with products already in the cart.', 'vulocart' ),
		icon: 'link',
		module: 'checkout-links',
		pro: true,
	},
	affiliates: {
		title: __( 'Affiliates', 'vulocart' ),
		description: __( 'People who share a link to your store and earn a commission on what is bought through it.', 'vulocart' ),
		icon: 'cohort',
		module: 'affiliates',
		pro: true,
	},
};

/**
 * Pro pages that belong with orders. Subscriptions are recurring orders, so they live in the Orders
 * menu (Orders.tsx), filled in by vulocart-pro through `vulocart_orders_view`.
 */
export const ordersExtraViews: Record< string, EngineView > = {
	subscriptions: {
		title: __( 'Subscriptions', 'vulocart' ),
		description: __( 'Recurring payments, renewals and retries.', 'vulocart' ),
		icon: 'subscription',
		module: 'recurring-billing',
		pro: true,
	},
	bookings: {
		title: __( 'Bookings', 'vulocart' ),
		description: __( 'Booked slots, their status, and the staff and resources they are booked with.', 'vulocart' ),
		icon: 'calendar',
		module: 'bookings',
		pro: true,
	},
	donations: {
		title: __( 'Donations', 'vulocart' ),
		description: __( 'What people gave, to which campaign, and their receipts.', 'vulocart' ),
		icon: 'price',
		module: 'donations',
		pro: true,
	},
	auctions: {
		title: __( 'Auctions', 'vulocart' ),
		description: __( 'What is being auctioned, who bids most, and who won and still has to pay.', 'vulocart' ),
		icon: 'price',
		module: 'auctions',
		pro: true,
	},
	rentals: {
		title: __( 'Rentals', 'vulocart' ),
		description: __( 'What is out, when it is due back, and what is late.', 'vulocart' ),
		icon: 'calendar',
		module: 'rentals',
		pro: true,
	},
	services: {
		title: __( 'Services', 'vulocart' ),
		description: __( 'What customers ordered you to do: their details, messages, deliveries and approvals.', 'vulocart' ),
		icon: 'feature',
		module: 'services',
		pro: true,
	},
	'service-quotes': {
		title: __( 'Price requests', 'vulocart' ),
		description: __( 'What people asked a price for, and what you answered.', 'vulocart' ),
		icon: 'feature',
		module: 'services',
		pro: true,
	},
	'pre-orders': {
		title: __( 'Pre-orders', 'vulocart' ),
		description: __( 'Units sold before release, and releasing them when they arrive.', 'vulocart' ),
		icon: 'calendar',
		module: 'pre-orders',
		pro: true,
	},
	licenses: {
		title: __( 'Licenses', 'vulocart' ),
		description: __( 'License keys customers bought, and the sites that use them.', 'vulocart' ),
		icon: 'identity-verification',
		module: 'licensing',
		pro: true,
	},
	'download-log': {
		title: __( 'Download log', 'vulocart' ),
		description: __( 'Which files were downloaded or played, when, and by which customer.', 'vulocart' ),
		icon: 'export',
		module: 'digital-files',
		pro: true,
	},
};

export const customersExtraViews: Record< string, EngineView > = {
	memberships: {
		title: __( 'Memberships', 'vulocart' ),
		description: __( 'Who is a member, of which plan and until when.', 'vulocart' ),
		icon: 'membership',
		module: 'memberships',
		pro: true,
	},
	'member-files': {
		title: __( 'Member files', 'vulocart' ),
		description: __( 'Files only members can open, and which plans open them.', 'vulocart' ),
		icon: 'lock',
		module: 'memberships',
		pro: true,
	},
	students: {
		title: __( 'Students', 'vulocart' ),
		description: __( 'Who is enrolled in your courses, and how far they are.', 'vulocart' ),
		icon: 'cohort',
		module: 'courses',
		pro: true,
	},
	groups: {
		title: __( 'Customer groups', 'vulocart' ),
		description: __( 'Labels you give customers, such as VIP or Wholesale.', 'vulocart' ),
		icon: 'membership',
		module: 'customer-growth',
		pro: true,
	},
	segments: {
		title: __( 'Segments', 'vulocart' ),
		description: __( 'Customer audiences built from rules, always up to date.', 'vulocart' ),
		icon: 'cohort',
		module: 'customer-growth',
		pro: true,
	},
};

/** Pro page in the Inventory menu; Free's own stock-levels view (`stock`) is rendered by InventoryEngine itself. */
export const inventoryExtraViews: Record< string, EngineView > = {
	suppliers: {
		title: __( 'Suppliers', 'vulocart' ),
		description: __( 'The vendors you source products from, and what each one supplies.', 'vulocart' ),
		icon: 'store-inventory',
		module: 'suppliers',
		pro: true,
	},
	waitlists: {
		title: __( 'Waitlists', 'vulocart' ),
		description: __( 'Who wants to know when something is back in stock or released, and what is pre-ordered.', 'vulocart' ),
		icon: 'mail',
		module: 'stock-alerts',
		pro: true,
	},
};
