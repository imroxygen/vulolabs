/* global multivendorxAppLocalizer */
import { __ } from '@wordpress/i18n';
export default {
	id: 'payouts',
	priority: 2,
	headerTitle: __('Payouts', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Tailor your marketplace commission plan to fit your revenue sharing preferences.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'dollar',
	groupBySections: true,
	hideSettingHeader: true,
	submitUrl: 'settings',
	modal: [
		{
			key: 'section_payout_schedule',
			type: 'section',
			icon: 'dollar',
			title: __('Payout Schedule', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'When store earnings become payable, and how often they are paid out.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			key: 'store_rating_page',
			type: 'notice',
			message: __(
				'From MultiVendorX 5.0.0, Wallet Support has been introduced. <b> Workflow: Customer makes a purchase ➝ Commission is credited to the store wallet ➝ Payout is released from the wallet based on the configured payout frequency.</b>',
				'dc-woocommerce-multi-vendor'
			),
			noticeType: 'info',
			display: 'notice',
		},
		{
			key: 'disbursement_order_status',
			type: 'checkbox',
			label: __(
				'Eligible order statuses for store earning payout',
				'dc-woocommerce-multi-vendor'
			),
			settingDescription: __(
				'Select the order statuses after which earning will be added to the store wallet.',
				'dc-woocommerce-multi-vendor'
			),

			options: [
				{
					key: 'completed',
					label: __('Completed', 'dc-woocommerce-multi-vendor'),
					value: 'completed',
				},
				{
					key: 'delivered',
					label: __('Delivered', 'dc-woocommerce-multi-vendor'),
					value: 'delivered',
					proSetting: true,
				},
				{
					key: 'processing',
					label: __('Processing', 'dc-woocommerce-multi-vendor'),
					value: 'processing',
				},
				{
					key: 'shipped',
					label: __('Shipped', 'dc-woocommerce-multi-vendor'),
					value: 'shipped',
					proSetting: true,
				},
			],
			selectDeselect: true,
		},
		{
			key: 'commission_lock_period',
			label: __('Clearance period', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Set a clearance period to ensure transaction stability before releasing earnings. During this time, completed order payments remain in a pending balance to cover potential refunds, cancellations, or disputes. Once the clearance period ends, the pending funds automatically move to the store’s available wallet balance.',
				'dc-woocommerce-multi-vendor'
			),
			type: 'number',
			size: 8,
			beforeElement: {
				type: 'preposttext',
				textType: 'pre',
				preText: 'Wait',
			},
			afterElement: {
				type: 'preposttext',
				textType: 'post',
				postText:
					'as the clearance period before pending earnings become available for payout.',
			},
			postText: __('days', 'dc-woocommerce-multi-vendor'),
		},
		{
			key: 'payout_threshold_amount',
			label: __('Minimum payout threshold', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Set the minimum balance a store must reach in their wallet before receiving payouts.',
				'dc-woocommerce-multi-vendor'
			),
			type: 'number',
			preText: multivendorxAppLocalizer.currency_symbol,
			beforeElement: {
				type: 'preposttext',
				textType: 'pre',
				preText: 'Stores must accumulate at least',
			},
			afterElement: {
				type: 'preposttext',
				textType: 'post',
				postText: 'into wallet receive a payout.',
			},
			size: 8,
			options: [
				{
					key: 'commission_percentage',
					value: 'commission_percentage',
				},
			],
		},

		{
			key: 'wallet_threshold_amount',
			label: __('Minimum wallet reserve', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Always keep a fixed balance in the store’s wallet as a reserve. This amount cannot be withdrawn.',
				'dc-woocommerce-multi-vendor'
			),
			type: 'number',
			preText: multivendorxAppLocalizer.currency_symbol,
			beforeElement: {
				type: 'preposttext',
				textType: 'pre',
				preText: 'Stores must always keep at least',
			},
			afterElement: {
				type: 'preposttext',
				textType: 'post',
				postText: 'in their wallet as a safety reserve.',
			},
			size: 8,
			options: [
				{
					key: 'commission_percentage',
					value: 'commission_percentage',
				},
			],
		},
		{
			key: 'payment_schedules',
			type: 'choice-toggle',
			label: __('Automatic payout frequency', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Define how and when store earnings are automatically released from their wallet.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<ul><li>If Manual is selected, stores must request payouts from their dashboard. The admin can also manually release payouts to stores when needed.</li><li>Otherwise, commissions are automatically disbursed to stores based on the chosen schedule.</li></ul>',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'mannual',
					label: __('Manual', 'dc-woocommerce-multi-vendor'),
					value: 'mannual',
				},
				{
					key: 'hourly',
					label: __('Hourly', 'dc-woocommerce-multi-vendor'),
					value: 'hourly',
				},
				{
					key: 'daily',
					label: __('Daily', 'dc-woocommerce-multi-vendor'),
					value: 'daily',
				},
				{
					key: 'weekly',
					label: __('Weekly', 'dc-woocommerce-multi-vendor'),
					value: 'weekly',
				},
				{
					key: 'fortnightly',
					label: __('Fortnightly', 'dc-woocommerce-multi-vendor'),
					value: 'fortnightly',
				},
				{
					key: 'monthly',
					label: __('Monthly', 'dc-woocommerce-multi-vendor'),
					value: 'monthly',
				},
			],
		},
		//Hourly
		{
			key: 'disbursement_hourly',
			label: __('Hourly payouts', 'dc-woocommerce-multi-vendor'),
			type: 'number',
			size: 8,
			options: [
				{
					key: 'payouts_every_hour',
					value: 'payouts_every_hour',
				},
			],
			postText: __('th', 'dc-woocommerce-multi-vendor'),
			beforeElement: {
				type: 'preposttext',
				textType: 'pre',
				preText: __('At', 'dc-woocommerce-multi-vendor'),
			},
			afterElement: {
				type: 'preposttext',
				textType: 'post',
				postText: 'minute of every hour.',
			},
			dependent: {
				key: 'payment_schedules',
				set: true,
				value: 'hourly',
			},
		},
		//fort
		{
			key: 'disbursement_fortnightly', // updated key
			type: 'nested',
			label: __('Fortnightly disbursement', 'dc-woocommerce-multi-vendor'), // updated label
			before: __('Of', 'dc-woocommerce-multi-vendor'),
			single: true,
			desc: __(
				'Commissions are automatically sent to stores every 14 days based on your selected schedule. For example, if you choose "1st week Friday", payouts will occur on the first Friday of each two-week cycle.',
				'dc-woocommerce-multi-vendor'
			),
			nestedFields: [
				{
					key: 'payout_frequency',
					type: 'choice-toggle',
					label: __('On', 'dc-woocommerce-multi-vendor'),
					// label: __('Payout frequency', 'dc-woocommerce-multi-vendor'),
					options: [
						{
							key: 'first',
							label: __('1st', 'dc-woocommerce-multi-vendor'),
							value: 'first',
						},
						{
							key: 'second',
							label: __('2nd', 'dc-woocommerce-multi-vendor'),
							value: 'second',
						},
					],
				},
				{
					key: 'payout_day',
					type: 'select',
					// label: __('Payout Day', 'dc-woocommerce-multi-vendor'),
					// settingDescription: __("Select the day of the week to release store commissions:", 'dc-woocommerce-multi-vendor'),
					// desc: __("<ul><li>Choose the specific day when store commissions should be disbursed.</li></ul>", 'dc-woocommerce-multi-vendor'),
					options: [
						{
							key: 'monday',
							label: __('Monday', 'dc-woocommerce-multi-vendor'),
							value: 'monday',
						},
						{
							key: 'tuesday',
							label: __('Tuesday', 'dc-woocommerce-multi-vendor'),
							value: 'tuesday',
						},
						{
							key: 'wednesday',
							label: __('Wednesday', 'dc-woocommerce-multi-vendor'),
							value: 'wednesday',
						},
						{
							key: 'thursday',
							label: __('Thursday', 'dc-woocommerce-multi-vendor'),
							value: 'thursday',
						},
						{
							key: 'friday',
							label: __('Friday', 'dc-woocommerce-multi-vendor'),
							value: 'friday',
						},
						{
							key: 'saturday',
							label: __('Saturday', 'dc-woocommerce-multi-vendor'),
							value: 'saturday',
						},
						{
							key: 'sunday',
							label: __('Sunday', 'dc-woocommerce-multi-vendor'),
							value: 'sunday',
						},
					],
				},
				{
					key: 'store_opening_time',
					beforeElement: {
						type: 'preposttext',
						textType: 'pre',
						preText: __('at', 'dc-woocommerce-multi-vendor'),
					},
					type: 'time',
					// label: __('Store Opening Time', 'dc-woocommerce-multi-vendor'),
					// description: __('Select the time your store opens.', 'dc-woocommerce-multi-vendor'),
				},
			],
			dependent: {
				key: 'payment_schedules', // parent dependent key
				set: true,
				value: 'fortnightly', // updated value
			},
		},
		//monthly
		{
			key: 'disbursement_monthly', // main key for monthly nested
			type: 'nested',
			label: __('Monthly disbursement', 'dc-woocommerce-multi-vendor'), // main label
			single: true,
			desc: __(
				'Date of the month: (defaults to last day if shorter month)<br>Once per month: Set the day of the month and time for store commissions payout.',
				'dc-woocommerce-multi-vendor'
			),
			nestedFields: [
				{
					key: 'payouts_every_month', // day of month
					beforeElement: {
						type: 'preposttext',
						textType: 'pre',
						preText: __('On', 'dc-woocommerce-multi-vendor'),
					},
					type: 'number',
					size: 8,
					options: [
						{
							key: 'payouts_every_month',
							value: 'payouts_every_month',
						},
					],
					postText: __('day', 'dc-woocommerce-multi-vendor'),
				},
				{
					key: 'monthly_payout_time', // time of day
					type: 'time', // links to TimeSelect component
					beforeElement: {
						type: 'preposttext',
						textType: 'pre',
						preText: __('at', 'dc-woocommerce-multi-vendor'),
					},
					description: __(
						'Select the time of day your monthly payout should occur.',
						'dc-woocommerce-multi-vendor'
					),
					defaultValue: '09:00',
				},
			],
			dependent: {
				key: 'payment_schedules', // show only if monthly
				set: true,
				value: 'monthly',
			},
		},
		//daily
		{
			key: 'daily_payout_time', // unique key for daily payout time
			type: 'time', // links to TimeSelect component
			label: __('Daily payout time', 'dc-woocommerce-multi-vendor'),
			beforeElement: {
				type: 'preposttext',
				textType: 'pre',
				preText: __('At', 'dc-woocommerce-multi-vendor'),
			},
			description: __('Once per day<br/>Run payouts at:', 'dc-woocommerce-multi-vendor'),
			defaultValue: '09:00', // optional: default payout time
			dependent: {
				key: 'payment_schedules', // only show if payment schedule is daily
				set: true,
				value: 'daily',
			},
			size: 7,
			proSetting: false, // set true if this is a Pro feature
		},
		{
			key: 'disbursement_weekly', // main key for weekly nested
			type: 'nested',
			label: __('Weekly disbursement', 'dc-woocommerce-multi-vendor'), // main label
			single: true,
			desc: __(
				'Once per week: Select the day and time of the week for store commissions payout.',
				'dc-woocommerce-multi-vendor'
			),
			nestedFields: [
				{
					key: 'weekly_payout_day', // day of week toggle
					type: 'dropdown',
					beforeElement: {
						type: 'preposttext',
						textType: 'pre',
						preText: __('On', 'dc-woocommerce-multi-vendor'),
					},
					description: __(
						'Select the day of the week for payouts:',
						'dc-woocommerce-multi-vendor'
					),
					options: [
						{
							key: 'sunday',
							label: __('Sunday', 'dc-woocommerce-multi-vendor'),
							value: 'sunday',
						},
						{
							key: 'monday',
							label: __('Monday', 'dc-woocommerce-multi-vendor'),
							value: 'monday',
						},
						{
							key: 'tuesday',
							label: __('Tuesday', 'dc-woocommerce-multi-vendor'),
							value: 'tuesday',
						},
						{
							key: 'wednesday',
							label: __('Wednesday', 'dc-woocommerce-multi-vendor'),
							value: 'wednesday',
						},
						{
							key: 'thursday',
							label: __('Thursday', 'dc-woocommerce-multi-vendor'),
							value: 'thursday',
						},
						{
							key: 'friday',
							label: __('Friday', 'dc-woocommerce-multi-vendor'),
							value: 'friday',
						},
						{
							key: 'saturday',
							label: __('Saturday', 'dc-woocommerce-multi-vendor'),
							value: 'saturday',
						},
					],
				},
				{
					key: 'weekly_payout_time', // time of day
					type: 'time', // links to TimeSelect component
					beforeElement: {
						type: 'preposttext',
						textType: 'pre',
						preText: __('at', 'dc-woocommerce-multi-vendor'),
					},
					description: __(
						'Select the time of day for weekly payouts.',
						'dc-woocommerce-multi-vendor'
					),
					defaultValue: '09:00',
				},
			],
			dependent: {
				key: 'payment_schedules', // show only if weekly
				set: true,
				value: 'weekly',
			},
		},
		{
			key: 'section_withdrawal_rules_limits',
			type: 'section',
			icon: 'withdraw',
			title: __('Withdrawal Rules & Limits', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'How stores ask for their money, and what each withdrawal costs.',
				'dc-woocommerce-multi-vendor'
			),
		},
		{
			key: 'withdraw_type',
			type: 'choice-toggle',
			label: __('Withdrawal request approval', 'dc-woocommerce-multi-vendor'),
			settingDescription: __(
				'Control how withdrawl requests are handled when stores initiate withdrawals manually.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				"<strong>Depending on your chosen approval mode:</strong><br><br><strong>Automatic</strong><br> If the payment method is <em>Stripe Connect</em> or <em>PayPal Payout</em>, the withdrawal is automatically approved and transferred to the store's account as soon as it's requested. For all other payment methods, withdrawals must be processed manually.<br><strong>Example:</strong>A store's $150 commission becomes available after a 7-day clearance period. Once they request a withdrawal, Stripe instantly transfers the amount to their connected account.<br><br><strong>Manual</strong><br>The store submits a withdrawal request, and the admin must manually review and disburse the funds.<br><strong>Example:</strong> The same $150 request appears in the admin dashboard. The admin verifies the transaction and manually releases the payment.<br><br><strong>Block withdrawal</strong><br>Stores cannot request withdrawals themselves. The admin has full control over fund disbursement and must manually initiate payouts when needed.",
				'dc-woocommerce-multi-vendor'
			),

			options: [
				{
					key: 'automatic',
					label: __('Automatic', 'dc-woocommerce-multi-vendor'),
					value: 'automatic',
				},
				{
					key: 'manual',
					label: __('Manual', 'dc-woocommerce-multi-vendor'),
					value: 'manual',
				},
				{
					key: 'disable',
					label: __('Block withdrawal', 'dc-woocommerce-multi-vendor'),
					value: 'disable',
				},
			],
		},
		{
			key: 'withdrawals_fees',
			type: 'nested',
			label: __('Free withdrawals and fees', 'dc-woocommerce-multi-vendor'),
			single: true,
			settingDescription: __(
				'Define how many withdrawal requests a store can make without incurring additional fees. After the free limit is reached, a small service fee can be applied to each subsequent withdrawal to discourage frequent small payouts.',
				'dc-woocommerce-multi-vendor'
			),
			desc: __(
				'<strong>Example:</strong> You set <em>2 free withdrawals</em>.<br> If a store withdraws once or twice, no fee is applied.<br> On the <em>third withdrawal</em>, a processing fee (for example, $2 or 1% of the amount) is deducted before payout.',
				'dc-woocommerce-multi-vendor'
			),
			nestedFields: [
				{
					key: 'free_withdrawals', // updated key
					type: 'number',
					size: 8,
					options: [
						{
							key: 'free_withdrawals',
							value: 'free_withdrawals',
						},
					],
					beforeElement: {
						type: 'preposttext',
						textType: 'pre',
						preText: __('Stores get', 'dc-woocommerce-multi-vendor'),
					},
					afterElement: {
						type: 'preposttext',
						textType: 'post',
						postText: __(
							'free withdrawals. After that, each withdrawal costs fixed',
							'dc-woocommerce-multi-vendor'
						),
					},
				},
				{
					key: 'withdrawal_fixed', // updated key
					type: 'number',
					size: 8,
					preText: multivendorxAppLocalizer.currency_symbol,
					afterElement: {
						type: 'preposttext',
						textType: 'post',
						postText: __('+', 'dc-woocommerce-multi-vendor'),
					},
				},
				{
					key: 'withdrawal_percentage', // updated key
					type: 'number',
					size: 8,
					postText: __('%', 'dc-woocommerce-multi-vendor'),
				},
			],
		},
	],
};
