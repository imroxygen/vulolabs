/* global vulocartLocalizer */
import { __ } from '@wordpress/i18n';

/**
 * What each product type is, how it splits into subtypes, and which cards the editor needs to sell it.
 *
 * The rule: a card or field appears only if the merchant cannot deliver that kind of product without it. Everything
 * else stays out of the way, so a course never asks for a package weight and a donation never asks for a shipping
 * policy. The rows below are the single source of that decision - the editor reads `profileFor()` and renders from it,
 * and the REST controller's SUBTYPES / TYPE_DETAIL_FIELDS mirror the same lists so nothing else is ever stored.
 *
 * Always shown: Product Details, Pricing, Images, Catalog & Sourcing, Search & content, Embed code, Passport.
 * Decided here: Attributes & Variations, Inventory, Shipping, the Type Details card (and which of its fields), the
 * shipping policy, the cancellation policy and the Specifications table.
 */

export interface TypeDetailField {
	key: string;
	label: string;
	/** `file`: a private upload or a pasted link (DownloadFileField). */
	kind: 'text' | 'lines' | 'number' | 'select' | 'checkbox' | 'date' | 'datetime' | 'file';
	options?: { label: string; value: string }[];
	hint?: string;
	/** Show only for these subtypes; omitted = every subtype of the type. */
	subtypes?: string[];
	/** Show only while this module is active. What was saved is kept while it is off. */
	module?: string;
}

export interface Subtype {
	value: string;
	label: string;
	/** One line for the picker: what the merchant is selling. */
	hint: string;
	/** Overrides of the type's card needs for this subtype. */
	cards?: Partial< CardNeeds >;
	/** Title of the Type Details card, when the type's own does not fit. */
	detailsTitle?: string;
}

export interface CardNeeds {
	/** Attributes & Variations (size, colour, ...). */
	variants: boolean;
	/** Inventory card: units on hand, availability, warehouses. */
	inventory: boolean;
	/** Shipping card: weight, package size, class. */
	shipping: boolean;
	/** Shipping policy field. */
	shippingPolicy: boolean;
	/** Cancellation policy field. */
	cancellation: boolean;
	/** Specifications table in Search & content. */
	specs: boolean;
}

export interface TypeProfile {
	value: string;
	/** `adminfont-*` icon for the chooser and pickers. */
	icon: string;
	/** What the name field is called for this type, e.g. "Course name". */
	nameLabel: string;
	label: string;
	hint: string;
	subtypes: Subtype[];
	cards: CardNeeds;
	/** Title of the Type Details card, when the type has one. */
	detailsTitle?: string;
	fields: TypeDetailField[];
}

const NONE: CardNeeds = { variants: false, inventory: false, shipping: false, shippingPolicy: false, cancellation: false, specs: false };

export const TYPE_PROFILES: TypeProfile[] = [
	{
		value: 'physical',
		// A parcel: the "product" glyph is a lettered disc that reads as a "P" badge.
		icon: 'delivery',
		nameLabel: __( 'Product name', 'vulocart' ),
		label: __( 'Physical', 'vulocart' ),
		hint: __( 'A product you ship to the buyer.', 'vulocart' ),
		cards: { ...NONE, inventory: true, shipping: true, shippingPolicy: true, specs: true },
		detailsTitle: __( 'Fulfilment', 'vulocart' ),
		subtypes: [
			{ value: 'standard', label: __( 'Simple', 'vulocart' ), hint: __( 'One product, one price and one stock count.', 'vulocart' ) },
			{ value: 'variable', label: __( 'Variable', 'vulocart' ), hint: __( 'Comes in options like size or colour, each with its own price and stock.', 'vulocart' ), cards: { variants: true } },
			{ value: 'preorder', label: __( 'Pre-order', 'vulocart' ), hint: __( 'Sold before it is in stock.', 'vulocart' ) },
			{
				value: 'made_to_order',
				label: __( 'Made to order', 'vulocart' ),
				hint: __( 'Produced after the order, no stock held.', 'vulocart' ),
				cards: { inventory: false },
			},
			{ value: 'auction', label: __( 'Auction', 'vulocart' ), hint: __( 'One item, sold to whoever bids most.', 'vulocart' ), cards: { inventory: false }, detailsTitle: __( 'Auction', 'vulocart' ) },
		],
		fields: [
			{ key: 'release_date', label: __( 'Release date', 'vulocart' ), kind: 'date', subtypes: [ 'preorder' ], hint: __( 'Customers see this date. On that day pre-orders are released and the product sells from stock. Leave blank if you do not know it yet.', 'vulocart' ) },
			{ key: 'preorder_limit', label: __( 'Pre-order limit', 'vulocart' ), kind: 'number', subtypes: [ 'preorder' ], hint: __( 'The most units you will take before release. Leave blank for no limit.', 'vulocart' ) },
			{ key: 'preorder_fee', label: __( 'Pre-order fee', 'vulocart' ), kind: 'number', subtypes: [ 'preorder' ], hint: __( 'Added to the price of each unit before release. Leave blank for none.', 'vulocart' ) },
			{ key: 'charge_on_release', label: __( 'Charge on release', 'vulocart' ), kind: 'checkbox', subtypes: [ 'preorder' ], hint: __( 'Customers pay nothing when they order. On release we charge the card they saved, or email them a link to pay. Such a product is ordered by itself.', 'vulocart' ) },
			{ key: 'show_countdown', label: __( 'Countdown', 'vulocart' ), kind: 'checkbox', subtypes: [ 'preorder' ], hint: __( 'Shows the time left until the release date on the product page.', 'vulocart' ) },
			{ key: 'allow_cancel', label: __( 'Customers can cancel', 'vulocart' ), kind: 'checkbox', subtypes: [ 'preorder' ], hint: __( 'Until release, from their order. What they paid is refunded.', 'vulocart' ) },
			{ key: 'lead_time_days', label: __( 'Production time (days)', 'vulocart' ), kind: 'number', subtypes: [ 'made_to_order' ], hint: __( 'Shown to the customer as the wait before shipping.', 'vulocart' ) },
			{ key: 'auction_ends', label: __( 'Auction ends', 'vulocart' ), kind: 'datetime', subtypes: [ 'auction' ], hint: __( 'Needed before anybody can bid, in your store’s time zone. The product’s price is the lowest first bid. To auction it again later, enter a new end.', 'vulocart' ) },
			{ key: 'auction_starts', label: __( 'Auction starts', 'vulocart' ), kind: 'datetime', subtypes: [ 'auction' ], hint: __( 'Leave blank to start at once.', 'vulocart' ) },
			{ key: 'auction_step', label: __( 'Smallest raise', 'vulocart' ), kind: 'number', subtypes: [ 'auction' ], hint: __( 'How much more than the current bid the next one has to be. Leave blank for 1.', 'vulocart' ) },
			{ key: 'auction_reserve', label: __( 'Reserve price', 'vulocart' ), kind: 'number', subtypes: [ 'auction' ], hint: __( 'The item is only sold if the bids reach this. Bidders see whether they have, but not the amount. Leave blank to sell to the highest bidder in any case.', 'vulocart' ) },
			{ key: 'auction_buy_now', label: __( 'Buy now price', 'vulocart' ), kind: 'number', subtypes: [ 'auction' ], hint: __( 'Someone can buy it at once for this, until the bids reach it. Leave blank to only take bids.', 'vulocart' ) },
			{ key: 'auction_proxy', label: __( 'Bid automatically', 'vulocart' ), kind: 'checkbox', subtypes: [ 'auction' ], hint: __( 'Bidders enter the most they would pay, and the shop bids for them, only as much as it takes to lead.', 'vulocart' ) },
			{ key: 'auction_extend', label: __( 'Extra time after a late bid (minutes)', 'vulocart' ), kind: 'number', subtypes: [ 'auction' ], hint: __( 'A bid in the last minutes gives the others this much time to answer. Leave blank to always end on time.', 'vulocart' ) },
			{ key: 'auction_pay_days', label: __( 'Days to pay', 'vulocart' ), kind: 'number', subtypes: [ 'auction' ], hint: __( 'How long the winner has. After that, you can offer it to the next bidder. Leave blank for 5.', 'vulocart' ) },
			{ key: 'hs_code', label: __( 'Customs code (HS)', 'vulocart' ), kind: 'text', module: 'fulfillment', hint: __( 'For parcels to other countries: the number customs uses for this kind of product, such as 6912.00. Printed on the customs papers of labels you buy.', 'vulocart' ) },
			{ key: 'made_in', label: __( 'Made in', 'vulocart' ), kind: 'text', module: 'fulfillment', hint: __( 'The two-letter code of the country, such as DE or US. Leave blank if it is your own.', 'vulocart' ) },
			{ key: 'no_returns', label: __( 'Cannot be returned', 'vulocart' ), kind: 'checkbox', module: 'fulfillment', hint: __( 'Customers cannot ask to return it, for example because it is made for them or cannot be resold for hygiene reasons.', 'vulocart' ) },
		],
	},
	{
		value: 'digital',
		icon: 'download',
		nameLabel: __( 'Product name', 'vulocart' ),
		label: __( 'Digital', 'vulocart' ),
		hint: __( 'A file, key or online access delivered instantly.', 'vulocart' ),
		cards: { ...NONE, specs: true },
		detailsTitle: __( 'Digital Delivery', 'vulocart' ),
		subtypes: [
			{ value: 'download', label: __( 'File download', 'vulocart' ), hint: __( 'E-book, template, music, design files.', 'vulocart' ) },
			{ value: 'software', label: __( 'Software & keys', 'vulocart' ), hint: __( 'An app or plugin with a license key.', 'vulocart' ) },
			{ value: 'access', label: __( 'Online access', 'vulocart' ), hint: __( 'A private link, community or stream.', 'vulocart' ) },
		],
		fields: [
			{ key: 'download_url', label: __( 'File', 'vulocart' ), kind: 'file', subtypes: [ 'download', 'software' ], hint: __( 'Upload the file to keep it private, or paste a link. Buyers get their own link once they have paid.', 'vulocart' ) },
			{ key: 'download_files', label: __( 'More files', 'vulocart' ), kind: 'lines', subtypes: [ 'download', 'software' ], module: 'digital-files', hint: __( 'Each file gets its own link, with the download limit and expiry below. New buyers get files you add later; after saving, you can also give them to earlier buyers.', 'vulocart' ) },
			{ key: 'download_limit', label: __( 'Download limit', 'vulocart' ), kind: 'number', subtypes: [ 'download', 'software' ], hint: __( 'Leave blank for unlimited downloads.', 'vulocart' ) },
			{ key: 'download_expiry_days', label: __( 'Link expires after (days)', 'vulocart' ), kind: 'number', subtypes: [ 'download', 'software' ], hint: __( 'Leave blank to never expire.', 'vulocart' ) },
			{ key: 'stamp_pdf', label: __( 'Write the buyer’s name on PDF files', 'vulocart' ), kind: 'checkbox', subtypes: [ 'download' ], module: 'digital-files', hint: __( 'Name, email address and order number, in small letters at the foot of every page.', 'vulocart' ) },
			{ key: 'stream_media', label: __( 'Play audio and video instead of downloading', 'vulocart' ), kind: 'checkbox', subtypes: [ 'download' ], module: 'digital-files', hint: __( 'The buyer’s link opens a page with a player. Other files are downloaded as usual.', 'vulocart' ) },
			{ key: 'activations_limit', label: __( 'Sites / devices per key', 'vulocart' ), kind: 'number', subtypes: [ 'software' ], hint: __( 'Leave blank for no limit. With several prices, each can have its own number.', 'vulocart' ) },
			{ key: 'validity_days', label: __( 'License valid for (days)', 'vulocart' ), kind: 'number', subtypes: [ 'software' ], hint: __( 'Leave blank for a lifetime license. One bought as a subscription lasts as long as the subscription.', 'vulocart' ) },
			{ key: 'renewal_discount', label: __( 'Renewal discount (%)', 'vulocart' ), kind: 'number', subtypes: [ 'software' ], hint: __( 'Off today’s price when a customer renews a license that ends. They keep their key. Leave blank for the full price.', 'vulocart' ) },
			{ key: 'own_keys', label: __( 'Sell keys from my own list', 'vulocart' ), kind: 'checkbox', subtypes: [ 'software' ], hint: __( 'For keys you got from somewhere else. Save the product, then add the keys. It can be bought as long as there are keys left.', 'vulocart' ) },
			{ key: 'software_version', label: __( 'Current version', 'vulocart' ), kind: 'text', subtypes: [ 'software' ], hint: __( 'Such as 1.4.0. After uploading a new file, raise it so that customers’ sites offer the update.', 'vulocart' ) },
			{ key: 'software_changelog', label: __( 'What is new', 'vulocart' ), kind: 'lines', subtypes: [ 'software' ], hint: __( 'Shown to customers with the update.', 'vulocart' ) },
			{ key: 'access_url', label: __( 'Access link', 'vulocart' ), kind: 'text', subtypes: [ 'access' ], hint: __( 'Where the customer goes after paying. They reach it through their own link, which you can reset from the order.', 'vulocart' ) },
			{ key: 'validity_days', label: __( 'Access lasts (days)', 'vulocart' ), kind: 'number', subtypes: [ 'access' ], module: 'digital-files', hint: __( 'Counted from the payment. Leave blank for access without an end. A page of this site is locked again then; a link to another site stops opening from the customer’s account.', 'vulocart' ) },
		],
	},
	{
		value: 'subscription',
		icon: 'subscription',
		nameLabel: __( 'Plan name', 'vulocart' ),
		label: __( 'Subscription', 'vulocart' ),
		hint: __( 'Billed on a schedule until cancelled.', 'vulocart' ),
		cards: { ...NONE, cancellation: true },
		detailsTitle: __( 'Subscription Terms', 'vulocart' ),
		subtypes: [
			{ value: 'access', label: __( 'Access plan', 'vulocart' ), hint: __( 'Software, content or a service.', 'vulocart' ) },
			{
				value: 'box',
				label: __( 'Recurring box', 'vulocart' ),
				hint: __( 'A physical product sent every cycle.', 'vulocart' ),
				cards: { inventory: true, shipping: true, shippingPolicy: true },
			},
		],
		fields: [
			{ key: 'trial_period_days', label: __( 'Free trial (days)', 'vulocart' ), kind: 'number', hint: __( 'Leave blank for no trial.', 'vulocart' ) },
			{ key: 'sign_up_fee', label: __( 'Sign-up fee', 'vulocart' ), kind: 'number', hint: __( 'A one-time charge added to the first payment. Leave blank for none.', 'vulocart' ) },
			{ key: 'subscription_length_cycles', label: __( 'Ends after (billing cycles)', 'vulocart' ), kind: 'number', hint: __( 'Leave blank to renew until cancelled.', 'vulocart' ) },
			{
				key: 'purchase_limit',
				label: __( 'Purchase limit', 'vulocart' ),
				kind: 'select',
				hint: __( 'Stops a customer stacking multiples of this plan.', 'vulocart' ),
				options: [
					{ label: __( 'No limit', 'vulocart' ), value: 'no_limit' },
					{ label: __( 'One active subscription per customer', 'vulocart' ), value: 'one_active' },
					{ label: __( 'One per customer, ever', 'vulocart' ), value: 'one_ever' },
				],
			},
			{
				key: 'sync_renewal_day',
				label: __( 'Align renewals to day of month', 'vulocart' ),
				kind: 'number',
				hint: __( 'E.g. 1 bills monthly and yearly renewals on the 1st, and the first payment covers only the days until then. Leave blank to bill from the signup date.', 'vulocart' ),
			},
			{ key: 'one_time_shipping', label: __( 'Ship only with the first payment', 'vulocart' ), kind: 'checkbox', subtypes: [ 'box' ], hint: __( 'Later renewals bill the customer but nothing new is shipped - for an access add-on billed alongside a one-off physical item.', 'vulocart' ) },
			{ key: 'allow_gifting', label: __( 'Allow gifting', 'vulocart' ), kind: 'checkbox', hint: __( 'Lets a customer buy this subscription for someone else.', 'vulocart' ) },
			{ key: 'allow_switching', label: __( 'Let customers change plan', 'vulocart' ), kind: 'checkbox', hint: __( 'Subscribers can move to another subscription price of this product, or to the plans chosen below. A dearer plan starts at once and they pay the difference; a cheaper one starts at their next renewal.', 'vulocart' ) },
			{ key: 'switch_products', label: __( 'Other plans they can change to', 'vulocart' ), kind: 'text', hint: __( 'Turn on changing plans on those products too, if customers may change back.', 'vulocart' ) },
			{ key: 'allow_skip', label: __( 'Let customers skip a renewal', 'vulocart' ), kind: 'checkbox', hint: __( 'They can move their next renewal one period later, one at a time. Meant for deliveries: an access plan stays open during the skipped period.', 'vulocart' ) },
			{ key: 'allow_early_renewal', label: __( 'Let customers renew early', 'vulocart' ), kind: 'checkbox', hint: __( 'They can pay their next period before it is due. Their renewal day stays the same.', 'vulocart' ) },
		],
	},
	{
		value: 'course',
		icon: 'cohort',
		nameLabel: __( 'Course name', 'vulocart' ),
		label: __( 'Course', 'vulocart' ),
		hint: __( 'Lessons a student works through.', 'vulocart' ),
		cards: { ...NONE, cancellation: true },
		detailsTitle: __( 'Course Details', 'vulocart' ),
		subtypes: [
			{ value: 'self_paced', label: __( 'Self-paced', 'vulocart' ), hint: __( 'Learn any time, at your own speed.', 'vulocart' ) },
			{ value: 'cohort', label: __( 'Live cohort', 'vulocart' ), hint: __( 'Fixed dates, taught live.', 'vulocart' ) },
		],
		fields: [
			// Lessons and live sessions are written, and counted, in vulocart-pro's Course content card.
			{ key: 'duration_hours', label: __( 'Total duration (hours)', 'vulocart' ), kind: 'number' },
			{
				key: 'skill_level',
				label: __( 'Skill level', 'vulocart' ),
				kind: 'select',
				options: [
					{ label: __( 'Beginner', 'vulocart' ), value: 'beginner' },
					{ label: __( 'Intermediate', 'vulocart' ), value: 'intermediate' },
					{ label: __( 'Advanced', 'vulocart' ), value: 'advanced' },
				],
			},
			{ key: 'start_date', label: __( 'Starts on', 'vulocart' ), kind: 'date', subtypes: [ 'cohort' ], hint: __( 'Lessons stay closed until this day.', 'vulocart' ) },
			{ key: 'enrollment_limit', label: __( 'Enrollment limit', 'vulocart' ), kind: 'number', hint: __( 'Most students at a time. Leave blank for unlimited.', 'vulocart' ) },
		],
	},
	{
		value: 'service',
		icon: 'feature',
		nameLabel: __( 'Service name', 'vulocart' ),
		label: __( 'Service', 'vulocart' ),
		hint: __( 'Work you do for the customer.', 'vulocart' ),
		cards: { ...NONE, cancellation: true },
		detailsTitle: __( 'Service Details', 'vulocart' ),
		subtypes: [
			{ value: 'project', label: __( 'Fixed project', 'vulocart' ), hint: __( 'A defined piece of work with a deadline.', 'vulocart' ) },
			{ value: 'session', label: __( 'Session', 'vulocart' ), hint: __( 'Time with you: consulting, coaching, repair.', 'vulocart' ) },
		],
		fields: [
			{ key: 'brief_questions', label: __( 'Questions for the customer', 'vulocart' ), kind: 'lines', hint: __( 'Asked after they pay, or with their request when the price is on request. Leave blank to ask what they need in one open question.', 'vulocart' ) },
			{ key: 'delivery_days', label: __( 'Delivered within (days)', 'vulocart' ), kind: 'number', subtypes: [ 'project' ], hint: __( 'Counted from the day you get their answers. Leave blank for no date.', 'vulocart' ) },
			{ key: 'revisions', label: __( 'Revisions included', 'vulocart' ), kind: 'number', subtypes: [ 'project' ], hint: __( 'Leave blank for no limit; 0 for none.', 'vulocart' ) },
			{ key: 'approval_days', label: __( 'Approved without an answer after (days)', 'vulocart' ), kind: 'number', subtypes: [ 'project' ], hint: __( 'Delivered work counts as approved when the customer says nothing for this long. They are told so, and reminded the day before. Leave blank to always wait for them.', 'vulocart' ) },
			{ key: 'deposit_percent', label: __( 'Paid at checkout (%)', 'vulocart' ), kind: 'number', subtypes: [ 'project' ], hint: __( 'For example 30: the customer pays 30% now and the rest before they can open the finished work. Leave blank to be paid in full at checkout. Only for one-time prices.', 'vulocart' ) },
			{ key: 'duration_minutes', label: __( 'Session length (minutes)', 'vulocart' ), kind: 'number', subtypes: [ 'session' ] },
			{
				key: 'location_type',
				label: __( 'Location', 'vulocart' ),
				kind: 'select',
				options: [
					{ label: __( 'In person', 'vulocart' ), value: 'in_person' },
					{ label: __( 'Remote', 'vulocart' ), value: 'remote' },
					{ label: __( 'Either', 'vulocart' ), value: 'either' },
				],
			},
			{ key: 'service_extras', label: __( 'Paid extras', 'vulocart' ), kind: 'lines', hint: __( 'Shoppers can add these on the product page, and later while you work on it, each for its own price.', 'vulocart' ) },
			{ key: 'service_tasks', label: __( 'Your task list', 'vulocart' ), kind: 'lines', hint: __( 'Your usual steps, one per line. Each new project starts with this list to tick off. Customers do not see it.', 'vulocart' ) },
			{ key: 'price_on_request', label: __( 'Price on request', 'vulocart' ), kind: 'checkbox', hint: __( 'Shoppers cannot buy it right away: they tell you what they need, you send a price, and they pay once they accept it. The price above is not shown.', 'vulocart' ) },
		],
	},
	{
		value: 'membership',
		icon: 'membership',
		nameLabel: __( 'Membership name', 'vulocart' ),
		label: __( 'Membership', 'vulocart' ),
		hint: __( 'Ongoing access to perks or a members area.', 'vulocart' ),
		cards: { ...NONE, cancellation: true },
		detailsTitle: __( 'Membership Details', 'vulocart' ),
		subtypes: [
			{ value: 'fixed_term', label: __( 'Fixed term', 'vulocart' ), hint: __( 'Access for a set number of days.', 'vulocart' ) },
			{ value: 'recurring', label: __( 'Recurring', 'vulocart' ), hint: __( 'Renews until cancelled.', 'vulocart' ) },
			{ value: 'lifetime', label: __( 'Lifetime', 'vulocart' ), hint: __( 'One payment, access forever.', 'vulocart' ), cards: { cancellation: false } },
		],
		fields: [
			{ key: 'membership_duration_days', label: __( 'Membership duration (days)', 'vulocart' ), kind: 'number', subtypes: [ 'fixed_term' ], hint: __( 'Needed before it can be sold. Someone who renews early keeps the days they have left.', 'vulocart' ) },
			{ key: 'member_discount_percent', label: __( 'Member discount (%)', 'vulocart' ), kind: 'number', hint: __( 'Taken off one-time prices when a member buys signed in. Leave blank for none.', 'vulocart' ) },
			{ key: 'member_only_products', label: __( 'Members-only products', 'vulocart' ), kind: 'text', hint: __( 'Only members can buy these. To lock a page or post, use "Who can read this" when you edit it.', 'vulocart' ) },
		],
	},
	{
		value: 'booking',
		icon: 'calendar',
		nameLabel: __( 'Booking name', 'vulocart' ),
		label: __( 'Booking', 'vulocart' ),
		hint: __( 'A time slot, seat or ticket.', 'vulocart' ),
		cards: { ...NONE, cancellation: true },
		detailsTitle: __( 'Booking Details', 'vulocart' ),
		subtypes: [
			{ value: 'appointment', label: __( 'Appointment', 'vulocart' ), hint: __( 'One person books one slot.', 'vulocart' ) },
			{ value: 'class', label: __( 'Group class', 'vulocart' ), hint: __( 'Several people share a slot.', 'vulocart' ) },
			{ value: 'event', label: __( 'Event ticket', 'vulocart' ), hint: __( 'Entry to a dated event.', 'vulocart' ) },
		],
		fields: [
			{ key: 'slot_duration_minutes', label: __( 'Slot length (minutes)', 'vulocart' ), kind: 'number', subtypes: [ 'appointment', 'class' ] },
			{ key: 'buffer_minutes', label: __( 'Buffer time (minutes)', 'vulocart' ), kind: 'number', subtypes: [ 'appointment', 'class' ], hint: __( 'Blocked off before and after each slot for prep, travel or cleanup.', 'vulocart' ) },
			{ key: 'min_notice_hours', label: __( 'Minimum notice (hours)', 'vulocart' ), kind: 'number', subtypes: [ 'appointment', 'class' ], hint: __( 'How far ahead a customer must book. Leave blank for none.', 'vulocart' ) },
			{ key: 'max_advance_days', label: __( 'Bookable up to (days ahead)', 'vulocart' ), kind: 'number', subtypes: [ 'appointment', 'class' ], hint: __( 'How far into the future customers can book. Leave blank for no limit.', 'vulocart' ) },
			{ key: 'max_attendees_per_slot', label: __( 'Seats per slot', 'vulocart' ), kind: 'number', subtypes: [ 'class' ] },
			{ key: 'assigned_resource', label: __( 'Staff or room', 'vulocart' ), kind: 'text', subtypes: [ 'appointment', 'class' ], hint: __( 'Who or where this is booked with, shown to the customer. Optional.', 'vulocart' ) },
			{ key: 'event_date', label: __( 'Event date', 'vulocart' ), kind: 'date', subtypes: [ 'event' ] },
			{ key: 'venue', label: __( 'Venue', 'vulocart' ), kind: 'text', subtypes: [ 'event' ], hint: __( 'Address or online link.', 'vulocart' ) },
			{ key: 'capacity', label: __( 'Tickets available', 'vulocart' ), kind: 'number', subtypes: [ 'event' ] },
			{ key: 'requires_confirmation', label: __( 'Requires manual confirmation', 'vulocart' ), kind: 'checkbox', hint: __( 'Hold the booking as pending until you approve it, instead of confirming it automatically.', 'vulocart' ) },
			{ key: 'cancellation_window_hours', label: __( 'Free cancellation up to (hours before)', 'vulocart' ), kind: 'number', hint: __( 'How late a customer can still cancel for a refund. Leave blank to not allow self-service cancellation.', 'vulocart' ) },
		],
	},
	{
		value: 'rental',
		icon: 'cart',
		nameLabel: __( 'Rental name', 'vulocart' ),
		label: __( 'Rental', 'vulocart' ),
		hint: __( 'Something customers use for a period and return.', 'vulocart' ),
		cards: { ...NONE, cancellation: true },
		detailsTitle: __( 'Rental Terms', 'vulocart' ),
		subtypes: [
			{
				value: 'equipment',
				label: __( 'Equipment', 'vulocart' ),
				hint: __( 'Gear that is shipped or collected. Stock is how many you can rent out at once.', 'vulocart' ),
				cards: { inventory: true, shipping: true, shippingPolicy: true },
			},
			{ value: 'space', label: __( 'Space or venue', 'vulocart' ), hint: __( 'Used on site, nothing ships. One customer at a time.', 'vulocart' ) },
		],
		fields: [
			{ key: 'rental_min_days', label: __( 'Shortest rental (days)', 'vulocart' ), kind: 'number', hint: __( 'Leave blank for one day.', 'vulocart' ) },
			{ key: 'rental_max_days', label: __( 'Longest rental (days)', 'vulocart' ), kind: 'number', hint: __( 'Leave blank for no limit.', 'vulocart' ) },
			{ key: 'rental_notice_days', label: __( 'Notice (days)', 'vulocart' ), kind: 'number', hint: __( 'How many days ahead a rental can start at the earliest. Leave blank to allow today.', 'vulocart' ) },
			{ key: 'rental_prep_days', label: __( 'Days between rentals', 'vulocart' ), kind: 'number', hint: __( 'Kept free after each rental, to get it back, clean and check it.', 'vulocart' ) },
			{ key: 'deposit_amount', label: __( 'Refundable deposit', 'vulocart' ), kind: 'number', hint: __( 'For each unit, charged with the order. You return it when the rental comes back.', 'vulocart' ) },
			{ key: 'capacity', label: __( 'Capacity (people)', 'vulocart' ), kind: 'number', subtypes: [ 'space' ] },
		],
	},
	{
		value: 'bundle',
		icon: 'category',
		nameLabel: __( 'Bundle name', 'vulocart' ),
		label: __( 'Bundle', 'vulocart' ),
		hint: __( 'Several products sold together.', 'vulocart' ),
		cards: { ...NONE, inventory: true, shipping: true, shippingPolicy: true },
		detailsTitle: __( 'Bundle Contents', 'vulocart' ),
		subtypes: [
			{ value: 'fixed', label: __( 'Fixed set', 'vulocart' ), hint: __( 'Everything is included.', 'vulocart' ) },
			{ value: 'mix_and_match', label: __( 'Mix & match', 'vulocart' ), hint: __( 'Customer picks some from a list.', 'vulocart' ) },
			{ value: 'steps', label: __( 'Step by step', 'vulocart' ), hint: __( 'Customer builds it, one choice after another.', 'vulocart' ) },
		],
		fields: [
			{ key: 'bundle_items', label: __( 'Bundle items', 'vulocart' ), kind: 'text', hint: __( 'Physical and digital products.', 'vulocart' ) },
			{ key: 'pick_count', label: __( 'Items the customer picks', 'vulocart' ), kind: 'number', hint: __( 'How many items make one bundle, for example 6.', 'vulocart' ), subtypes: [ 'mix_and_match' ] },
			{
				key: 'bundle_pricing',
				label: __( 'What the bundle costs', 'vulocart' ),
				kind: 'select',
				options: [
					{ label: __( 'The price above', 'vulocart' ), value: 'fixed' },
					{ label: __( 'What the products in it cost', 'vulocart' ), value: 'items' },
				],
				hint: __( 'With the second, the price follows your products and what the customer chooses, and the amount above is not used.', 'vulocart' ),
			},
			{ key: 'bundle_discount', label: __( 'Discount (%)', 'vulocart' ), kind: 'number', hint: __( 'Taken off what the products cost on their own. With a price of its own, only off optional products. Leave blank for none.', 'vulocart' ) },
			{ key: 'ship_separately', label: __( 'Ship the products separately', 'vulocart' ), kind: 'checkbox', hint: __( 'Shipping counts each product’s own weight, even if the bundle has one, and the packing slip lists them one by one.', 'vulocart' ) },
			{ key: 'tax_per_item', label: __( 'Tax each product on its own', 'vulocart' ), kind: 'checkbox', hint: __( 'For products with different tax rates: the price is shared by what they cost on their own, and each share is taxed with that product’s tax settings.', 'vulocart' ) },
			{ key: 'allow_swaps', label: __( 'Subscribers can change their next box', 'vulocart' ), kind: 'checkbox', subtypes: [ 'mix_and_match', 'steps' ], module: 'recurring-billing', hint: __( 'With a subscription price: customers can pick other items before each renewal, on their subscription page.', 'vulocart' ) },
			{ key: 'swap_days', label: __( 'Box closes before the renewal (days)', 'vulocart' ), kind: 'number', subtypes: [ 'mix_and_match', 'steps' ], module: 'recurring-billing', hint: __( 'For example 5, to have time to pack. Customers get an email three days before it closes. Leave blank to close it on the day of the renewal.', 'vulocart' ) },
		],
	},
	{
		value: 'donation',
		icon: 'price',
		nameLabel: __( 'Campaign name', 'vulocart' ),
		label: __( 'Donation', 'vulocart' ),
		hint: __( 'A contribution of any amount.', 'vulocart' ),
		cards: { ...NONE },
		detailsTitle: __( 'Donation Details', 'vulocart' ),
		subtypes: [
			{ value: 'general', label: __( 'General', 'vulocart' ), hint: __( 'An open, ongoing cause.', 'vulocart' ) },
			{ value: 'campaign', label: __( 'Campaign', 'vulocart' ), hint: __( 'A fundraiser with a goal.', 'vulocart' ) },
		],
		fields: [
			{ key: 'goal_amount', label: __( 'Fundraising goal', 'vulocart' ), kind: 'number', subtypes: [ 'campaign' ] },
			{ key: 'allow_custom_amount', label: __( 'Let donors choose the amount', 'vulocart' ), kind: 'checkbox', hint: __( 'Shown next to the prices you set.', 'vulocart' ) },
			{ key: 'min_amount', label: __( 'Lowest amount', 'vulocart' ), kind: 'number', hint: __( 'For an amount the donor chooses.', 'vulocart' ) },
			{ key: 'max_amount', label: __( 'Highest amount', 'vulocart' ), kind: 'number', hint: __( 'Leave blank for no limit.', 'vulocart' ) },
			{ key: 'fee_percent', label: __( 'Processing fee (%)', 'vulocart' ), kind: 'number', hint: __( 'What your payment gateway charges. Donors can choose to cover it. Leave both fees blank to not ask.', 'vulocart' ) },
			{ key: 'fee_fixed', label: __( 'Processing fee (fixed)', 'vulocart' ), kind: 'number', hint: __( 'The fixed part of the fee, such as 0.30.', 'vulocart' ) },
			{ key: 'allow_tribute', label: __( 'Allow gifts in someone’s name', 'vulocart' ), kind: 'checkbox', hint: __( 'In honour or in memory of a person, with a card to print or email to someone.', 'vulocart' ) },
			{ key: 'show_donors', label: __( 'Show recent donors', 'vulocart' ), kind: 'checkbox', hint: __( 'First name, initial and amount. Donors can choose not to be named.', 'vulocart' ) },
			{ key: 'offer_at_checkout', label: __( 'Offer at checkout', 'vulocart' ), kind: 'checkbox', hint: __( 'Shoppers can add one of your one-time amounts to any order.', 'vulocart' ) },
			{ key: 'offer_round_up', label: __( 'Round up at checkout', 'vulocart' ), kind: 'checkbox', hint: __( 'Shoppers can round their total up to a whole amount and give the difference.', 'vulocart' ) },
			{ key: 'supporter_pages', label: __( 'Let supporters raise money', 'vulocart' ), kind: 'checkbox', subtypes: [ 'campaign' ], hint: __( 'People can open their own page or a team page for this campaign. You approve each page.', 'vulocart' ) },
			{ key: 'gift_aid', label: __( 'Ask for Gift Aid (UK)', 'vulocart' ), kind: 'checkbox', hint: __( 'For UK charities and donations in pounds. Collects the declaration and the details for your claim.', 'vulocart' ) },
			{ key: 'receipt_note', label: __( 'Text on the receipt', 'vulocart' ), kind: 'text', hint: __( 'For example your charity number.', 'vulocart' ) },
		],
	},
	{
		value: 'gift_card',
		icon: 'gift-card',
		nameLabel: __( 'Gift card name', 'vulocart' ),
		label: __( 'Gift card', 'vulocart' ),
		hint: __( 'A balance someone redeems later.', 'vulocart' ),
		cards: { ...NONE },
		detailsTitle: __( 'Gift Card Details', 'vulocart' ),
		subtypes: [
			{ value: 'digital', label: __( 'Digital', 'vulocart' ), hint: __( 'Code sent by email.', 'vulocart' ) },
			{
				value: 'physical',
				label: __( 'Physical card', 'vulocart' ),
				hint: __( 'A printed card in the post.', 'vulocart' ),
				cards: { inventory: true, shipping: true, shippingPolicy: true },
			},
		],
		fields: [
			{ key: 'expiry_days', label: __( 'Expires after (days)', 'vulocart' ), kind: 'number', hint: __( 'Leave blank to never expire.', 'vulocart' ) },
			{ key: 'allow_custom_amount', label: __( 'Let buyers choose the amount', 'vulocart' ), kind: 'checkbox', hint: __( 'Shown next to the prices you set.', 'vulocart' ) },
			{ key: 'min_amount', label: __( 'Lowest amount', 'vulocart' ), kind: 'number', hint: __( 'For an amount the buyer chooses.', 'vulocart' ) },
			{ key: 'max_amount', label: __( 'Highest amount', 'vulocart' ), kind: 'number', hint: __( 'Leave blank for no limit.', 'vulocart' ) },
			{ key: 'bonus_amount', label: __( 'Bonus card for the buyer', 'vulocart' ), kind: 'number', hint: __( 'Value of a free extra card. Leave blank for none.', 'vulocart' ) },
			{ key: 'bonus_min_spend', label: __( 'Bonus from', 'vulocart' ), kind: 'number', hint: __( 'Smallest card that earns the bonus.', 'vulocart' ) },
		],
	},
	{
		value: 'license',
		icon: 'identity-verification',
		nameLabel: __( 'License name', 'vulocart' ),
		label: __( 'License', 'vulocart' ),
		hint: __( 'Older license products, kept as they are.', 'vulocart' ),
		cards: { ...NONE },
		subtypes: [{ value: 'standard', label: __( 'Standard', 'vulocart' ), hint: __( 'A license key.', 'vulocart' ) }],
		fields: [],
	},
];

export const PRODUCT_TYPE_OPTIONS = TYPE_PROFILES.map( ( profile ) => ( { label: profile.label, value: profile.value } ) );

/** Returns the profile (cards and fields) of a product type, falling back to the first profile. */
export function profileFor( type: string ): TypeProfile {
	return TYPE_PROFILES.find( ( profile ) => profile.value === type ) ?? TYPE_PROFILES[ 0 ];
}

/** The subtype in effect: the saved one if it belongs to the type, else the type's first. */
export function subtypeFor( type: string, subtype: string ): Subtype {
	const profile = profileFor( type );

	return profile.subtypes.find( ( candidate ) => candidate.value === subtype ) ?? profile.subtypes[ 0 ];
}

/** Returns which cards the product form shows for a type and subtype. */
export function cardsFor( type: string, subtype: string ): CardNeeds {
	return { ...profileFor( type ).cards, ...( subtypeFor( type, subtype ).cards ?? {} ) };
}

/** Returns the type-specific fields shown for the active subtype. */
export function fieldsFor( type: string, subtype: string ): TypeDetailField[] {
	const active = subtypeFor( type, subtype ).value;

	return profileFor( type ).fields.filter(
		( field ) => ( ! field.subtypes || field.subtypes.includes( active ) ) && ( ! field.module || vulocartLocalizer.active_modules.includes( field.module ) )
	);
}

/**
 * Kinds that need a module (mirrors `ProductTypes::SUBTYPE_MODULES` in PHP, which enforces it): type =>
 * subtype => module id and the module's name.
 */
export const SUBTYPE_MODULES: Record< string, Record< string, { module: string; name: string; soon?: boolean } > > = {
	physical: {
		variable: { module: 'product-variants', name: __( 'Product Variants', 'vulocart' ) },
		preorder: { module: 'pre-orders', name: __( 'Pre-orders', 'vulocart' ) },
		made_to_order: { module: 'pre-orders', name: __( 'Pre-orders', 'vulocart' ) },
		auction: { module: 'auctions', name: __( 'Auctions', 'vulocart' ) },
	},
	digital: { software: { module: 'licensing', name: __( 'Software Licensing', 'vulocart' ) } },
};

/** The module a kind needs while it is switched off, or null when the kind can be used. */
export function lockedSubtypeModule( type: string, subtype: string, activeModules: string[] ): { module: string; name: string; soon?: boolean } | null {
	const needs = SUBTYPE_MODULES[ type ]?.[ subtype ];

	return needs && ! activeModules.includes( needs.module ) ? needs : null;
}
