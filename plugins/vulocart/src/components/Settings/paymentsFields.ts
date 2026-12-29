import { __ } from '@wordpress/i18n';

/**
 * The Payments tab's field schema, in zyra's settings-field format. A `section` starts a group; a
 * group that holds an on/off toggle is a payment method (a row in the list, its other fields in the
 * Configure popup), any other group is shown as a plain settings section.
 *
 * Other gateways (`vulocart-pro`'s Razorpay) append their own sections through the
 * `vulocart_settings_fields` filter (`settingId: 'payments'`), which PaymentsPanel applies - so they
 * show up as methods here without this file knowing they exist.
 *
 * Backed by `Utill::SETTINGS_DEFAULTS`'s Payments section: each toggle is a real
 * `PaymentGatewayInterface::is_configured()` check (`enable_stripe` → StripeGateway, `enable_paypal` →
 * PaypalGateway, `enable_manual_payment` → ManualGateway, `enable_bank_transfer` → BankTransferGateway,
 * `enable_cash_on_delivery` → CashOnDeliveryGateway).
 */
export interface PaymentField {
	key: string;
	type: string;
	label?: string;
	icon?: string;
	title?: string;
	desc?: string;
	settingDescription?: string;
	options?: { key?: string; label: string; value: string }[];
	/**
	 * `{ key, value }`: shown in the Configure popup only while setting `key` has `value` (a mode's own keys). Pro's
	 * gateways pass a plain key, which the popup ignores.
	 */
	dependent?: string | { key: string; value: string };
	[ key: string ]: unknown;
}

const paymentsFields: PaymentField[] = [
	{
		key: 'payments-section-capture',
		type: 'section',
		icon: 'payment',
		title: __( 'Card charging', 'vulocart' ),
		desc: __( 'When an online gateway (Stripe, PayPal) takes the money.', 'vulocart' ),
	},
	{
		key: 'payment_capture_mode',
		type: 'select',
		label: __( 'Charge the card', 'vulocart' ),
		settingDescription: __(
			'Charge at checkout, or only hold the amount and capture it yourself later from the order screen. Offline methods are not affected.',
			'vulocart'
		),
		options: [
			{ label: __( 'At checkout', 'vulocart' ), value: 'immediate' },
			{ label: __( 'Later, when I capture it', 'vulocart' ), value: 'manual' },
		],
	},
	{
		key: 'payments-section-stripe',
		type: 'section',
		icon: 'stripe-connect',
		title: __( 'Stripe', 'vulocart' ),
		desc: __( 'Credit and debit cards. Card details go from the buyer straight to Stripe, never through your site.', 'vulocart' ),
	},
	{
		key: 'enable_stripe',
		type: 'checkbox',
		look: 'toggle',
		label: __( 'Enable Stripe', 'vulocart' ),
		options: [ { key: 'enable_stripe', label: '', value: 'enable_stripe' } ],
	},
	{
		key: 'stripe_mode',
		type: 'choice-toggle',
		label: __( 'Mode', 'vulocart' ),
		settingDescription: __( 'Sandbox uses your Stripe test keys, so no real money moves. Switch to Live to take real payments.', 'vulocart' ),
		options: [
			{ key: 'live', label: __( 'Live', 'vulocart' ), value: 'live' },
			{ key: 'sandbox', label: __( 'Sandbox', 'vulocart' ), value: 'sandbox' },
		],
	},
	{
		key: 'stripe_publishable_key',
		type: 'text',
		label: __( 'Live publishable key', 'vulocart' ),
		settingDescription: __( 'Stripe Dashboard → Developers → API keys. Starts with pk_live_.', 'vulocart' ),
		dependent: { key: 'stripe_mode', value: 'live' },
	},
	{
		key: 'stripe_secret_key',
		type: 'password',
		label: __( 'Live secret key', 'vulocart' ),
		settingDescription: __( 'From the same page. Starts with sk_live_.', 'vulocart' ),
		dependent: { key: 'stripe_mode', value: 'live' },
	},
	{
		key: 'stripe_webhook_secret',
		type: 'password',
		label: __( 'Live webhook signing secret', 'vulocart' ),
		settingDescription: __(
			'Add a webhook endpoint in Stripe pointing at /wp-json/vulocart/v1/payments/webhook/stripe on your site, with the payment_intent events, and paste its signing secret (whsec_…). It keeps orders up to date when a payment finishes after checkout.',
			'vulocart'
		),
		dependent: { key: 'stripe_mode', value: 'live' },
	},
	{
		key: 'stripe_test_publishable_key',
		type: 'text',
		label: __( 'Test publishable key', 'vulocart' ),
		settingDescription: __( 'Stripe Dashboard → Developers → API keys, with Test mode on. Starts with pk_test_.', 'vulocart' ),
		dependent: { key: 'stripe_mode', value: 'sandbox' },
	},
	{
		key: 'stripe_test_secret_key',
		type: 'password',
		label: __( 'Test secret key', 'vulocart' ),
		settingDescription: __( 'From the same page. Starts with sk_test_.', 'vulocart' ),
		dependent: { key: 'stripe_mode', value: 'sandbox' },
	},
	{
		key: 'stripe_test_webhook_secret',
		type: 'password',
		label: __( 'Test webhook signing secret', 'vulocart' ),
		settingDescription: __(
			'The signing secret (whsec_…) of the same webhook endpoint, added in Stripe with Test mode on. Test and live endpoints have different secrets.',
			'vulocart'
		),
		dependent: { key: 'stripe_mode', value: 'sandbox' },
	},
	{
		key: 'payments-section-paypal',
		type: 'section',
		icon: 'paypal-marketplace',
		title: __( 'PayPal', 'vulocart' ),
		desc: __( 'The buyer pays with their PayPal account, or a card through PayPal.', 'vulocart' ),
	},
	{
		key: 'enable_paypal',
		type: 'checkbox',
		look: 'toggle',
		label: __( 'Enable PayPal', 'vulocart' ),
		options: [ { key: 'enable_paypal', label: '', value: 'enable_paypal' } ],
	},
	{
		key: 'paypal_mode',
		type: 'choice-toggle',
		label: __( 'Mode', 'vulocart' ),
		settingDescription: __( 'Sandbox uses PayPal’s test environment with your sandbox credentials, so no real money moves. Switch to Live to take real payments.', 'vulocart' ),
		options: [
			{ key: 'live', label: __( 'Live', 'vulocart' ), value: 'live' },
			{ key: 'sandbox', label: __( 'Sandbox', 'vulocart' ), value: 'sandbox' },
		],
	},
	// Sandbox before live: Pro's "Charge renewals automatically" goes after paypal_webhook_id, so it stays last in both modes.
	{
		key: 'paypal_test_client_id',
		type: 'text',
		label: __( 'Sandbox client ID', 'vulocart' ),
		settingDescription: __( 'PayPal Developer Dashboard → Apps & Credentials, with Sandbox selected → your app.', 'vulocart' ),
		dependent: { key: 'paypal_mode', value: 'sandbox' },
	},
	{
		key: 'paypal_test_client_secret',
		type: 'password',
		label: __( 'Sandbox client secret', 'vulocart' ),
		dependent: { key: 'paypal_mode', value: 'sandbox' },
	},
	{
		key: 'paypal_test_webhook_id',
		type: 'text',
		label: __( 'Sandbox webhook ID', 'vulocart' ),
		settingDescription: __(
			'The ID of the same webhook, added to your sandbox app. Sandbox and live apps have different webhooks.',
			'vulocart'
		),
		dependent: { key: 'paypal_mode', value: 'sandbox' },
	},
	{
		key: 'paypal_client_id',
		type: 'text',
		label: __( 'Live client ID', 'vulocart' ),
		settingDescription: __( 'PayPal Developer Dashboard → Apps & Credentials, with Live selected → your app.', 'vulocart' ),
		dependent: { key: 'paypal_mode', value: 'live' },
	},
	{
		key: 'paypal_client_secret',
		type: 'password',
		label: __( 'Live client secret', 'vulocart' ),
		dependent: { key: 'paypal_mode', value: 'live' },
	},
	{
		key: 'paypal_webhook_id',
		type: 'text',
		label: __( 'Live webhook ID', 'vulocart' ),
		settingDescription: __(
			'Add a webhook in your PayPal app pointing at /wp-json/vulocart/v1/payments/webhook/paypal on your site, and paste its ID. It keeps orders up to date when a payment finishes after checkout.',
			'vulocart'
		),
		dependent: { key: 'paypal_mode', value: 'live' },
	},
	{
		key: 'payments-section-manual',
		type: 'section',
		icon: 'payment',
		title: __( 'Manual payment', 'vulocart' ),
		desc: __( 'You and the buyer arrange payment outside the store, for example by phone or invoice.', 'vulocart' ),
	},
	{
		key: 'enable_manual_payment',
		type: 'checkbox',
		look: 'toggle',
		label: __( 'Enable manual payment', 'vulocart' ),
		options: [ { key: 'enable_manual_payment', label: '', value: 'enable_manual_payment' } ],
	},
	{
		key: 'default_payment_status',
		type: 'select',
		label: __( 'Payment status of new orders', 'vulocart' ),
		settingDescription: __( 'The payment status a new manual-payment order starts with. Choose Pending if you confirm payment yourself.', 'vulocart' ),
		options: [
			{ label: __( 'Pending', 'vulocart' ), value: 'pending' },
			{ label: __( 'Paid', 'vulocart' ), value: 'paid' },
			{ label: __( 'Failed', 'vulocart' ), value: 'failed' },
			{ label: __( 'Refunded', 'vulocart' ), value: 'refunded' },
		],
	},
	{
		key: 'payments-section-bank',
		type: 'section',
		icon: 'bank-payment',
		title: __( 'Bank transfer', 'vulocart' ),
		desc: __( 'The buyer sends the money to your bank. The order stays pending until you mark it paid.', 'vulocart' ),
	},
	{
		key: 'enable_bank_transfer',
		type: 'checkbox',
		look: 'toggle',
		label: __( 'Enable bank transfer', 'vulocart' ),
		options: [ { key: 'enable_bank_transfer', label: '', value: 'enable_bank_transfer' } ],
	},
	{
		key: 'bank_transfer_account_name',
		type: 'text',
		label: __( 'Account name', 'vulocart' ),
		settingDescription: __( 'Who the account belongs to, as the bank knows it.', 'vulocart' ),
	},
	{
		key: 'bank_transfer_bank_name',
		type: 'text',
		label: __( 'Bank name', 'vulocart' ),
	},
	{
		key: 'bank_transfer_account_number',
		type: 'text',
		label: __( 'Account number', 'vulocart' ),
	},
	{
		key: 'bank_transfer_routing_number',
		type: 'text',
		label: __( 'Sort code / routing number', 'vulocart' ),
		settingDescription: __( 'Sort code, routing number, IFSC or BSB, whichever your bank uses.', 'vulocart' ),
	},
	{
		key: 'bank_transfer_iban',
		type: 'text',
		label: __( 'IBAN', 'vulocart' ),
	},
	{
		key: 'bank_transfer_bic',
		type: 'text',
		label: __( 'BIC / SWIFT', 'vulocart' ),
	},
	{
		key: 'bank_transfer_instructions',
		type: 'textarea',
		label: __( 'Other instructions', 'vulocart' ),
		settingDescription: __(
			'The buyer sees these details on the thank-you page and in the order email, with their order number as the payment reference. Leave a field empty to hide it.',
			'vulocart'
		),
	},
	{
		key: 'payments-section-cod',
		type: 'section',
		icon: 'wallet',
		title: __( 'Cash on delivery', 'vulocart' ),
		desc: __( 'The buyer pays in cash when the order arrives.', 'vulocart' ),
	},
	{
		key: 'enable_cash_on_delivery',
		type: 'checkbox',
		look: 'toggle',
		label: __( 'Enable cash on delivery', 'vulocart' ),
		options: [ { key: 'enable_cash_on_delivery', label: '', value: 'enable_cash_on_delivery' } ],
	},
];

export default paymentsFields;
