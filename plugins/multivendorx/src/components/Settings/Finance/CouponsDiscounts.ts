import { __ } from '@wordpress/i18n';

export default {
	id: 'coupons-discounts',
	priority: 4,
	headerTitle: __('Coupons & Discounts', 'dc-woocommerce-multi-vendor'),
	headerDescription: __(
		'Manage how discounts and coupons affect commission calculations.',
		'dc-woocommerce-multi-vendor'
	),
	headerIcon: 'coupon',
	submitUrl: 'settings',
	modal: [
		{
			key: 'commission_include_coupon',
			label: __('Who will bear the coupon cost', 'dc-woocommerce-multi-vendor'),
			type: 'choice-toggle',
			desc: __(
				'<strong>Example setup:</strong><br>product/listing price = $100<br>Coupon applied = 20% / $20 (Fixed)<br>Marketplace commission rate = 20%<ul><li>Stores - Marketplace passes coupon cost to the store.<br>Customer pays = $100<br>Marketplace commission = 20% of $100 = $20<br>Store payout before coupon = $80<br>Coupon amount deducted from store = $20<br>Final store payout = $60<br>Marketplace final earning = $20 (commission only, store bears coupon)</li><li>Admin - Marketplace absorbs full coupon cost.<br>Customer pays = $80 (after coupon)<br>Marketplace commission = 20% of $100 = $20<br>Store payout = $60 (Customer payment − commission)<br>Coupon absorbed by marketplace = $20<br>Marketplace final earning = $0 (commission − absorbed coupon)</li><li>His His Whose Whose - Coupon cost split between marketplace and store according to commission rate.<br>Customer pays = $80 (after coupon)<br>Marketplace commission = 20% of $100 = $20<br>Store payout before coupon = $80<br>Store share of coupon = 80% of $20 = $16<br>Final store payout = $64<br>Marketplace absorbs remaining coupon = $4<br>Marketplace final earning = $16 (commission − absorbed coupon)</li></ul>',
				'dc-woocommerce-multi-vendor'
			),
			options: [
				{
					key: 'store',
					label: __('Stores', 'dc-woocommerce-multi-vendor'),
					value: 'store',
				},
				{
					key: 'admin',
					label: __('Admin', 'dc-woocommerce-multi-vendor'),
					value: 'admin',
				},
				{
					key: 'seperate',
					label: __('His His Whose Whose', 'dc-woocommerce-multi-vendor'),
					value: 'seperate',
				},
			],
			look: 'toggle',
		},
		{
			key: 'admin_coupon_excluded',
			label: __('Exclude admin created coupons', 'dc-woocommerce-multi-vendor'),
			desc: __(
				'<ul><li>Enabled - admin-created coupons will not reduce store commission.</li><li>Disabled - store commission adjusts according to the ‘Who will bear the coupon cost’ setting.</li></ul>',
				'dc-woocommerce-multi-vendor'
			),
			type: 'checkbox',
			options: [
				{
					key: 'admin_coupon_excluded',
					value: 'admin_coupon_excluded',
				},
			],
			look: 'toggle',
		},
	],
};
