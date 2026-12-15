/* global multivendorxAppLocalizer */
import React from 'react';
import { __ } from '@wordpress/i18n';
import { ColumnComponent, ContainerComponent } from '@zyra/components';
import { TableCard } from '@zyra/table';
import LockedPreview from '../Popup/LockedPreview';
import { SAMPLE_DIRECT_TRANSACTIONS } from '../Popup/sampleRows';

/**
 * Transaction history → Direct transactions while MultiVendorX Pro isn't active: the table Pro shows
 * (multivendorx-pro/src/components/Transaction/direct-transaction.tsx, same columns), with sample rows behind the
 * "comes with MultiVendorX Pro" card.
 */
const DirectTransactionPreview: React.FC = () => {
	const headers = {
		id: { label: __('ID', 'dc-woocommerce-multi-vendor') },
		commission_id: { label: __('Commission Id', 'dc-woocommerce-multi-vendor') },
		created_at: { label: __('Date', 'dc-woocommerce-multi-vendor'), type: 'date' },
		order_id: { label: __('Order Id', 'dc-woocommerce-multi-vendor') },
		store_gateway_fee: {
			label: __('Store Gateway fee', 'dc-woocommerce-multi-vendor'),
			type: 'currency',
		},
		store_gross: {
			label: __('Store Amount', 'dc-woocommerce-multi-vendor'),
			type: 'currency',
		},
		narration: { label: __('Narration', 'dc-woocommerce-multi-vendor') },
	};

	return (
		<ContainerComponent>
			<ColumnComponent>
				<LockedPreview
					feature={{
						title: __('Direct transactions', 'dc-woocommerce-multi-vendor'),
						description: __(
							'Track every payment that goes straight to a store through Stripe Connect or PayPal Marketplace, with its order, commission and gateway fee.',
							'dc-woocommerce-multi-vendor'
						),
						icon: 'store-reactivated',
					}}
				>
					<TableCard
						headers={headers}
						rows={SAMPLE_DIRECT_TRANSACTIONS}
						totalRows={SAMPLE_DIRECT_TRANSACTIONS.length}
						search={{ placeholder: 'Search...' }}
						format={multivendorxAppLocalizer.date_format}
						currency={{
							currencySymbol: multivendorxAppLocalizer.currency_symbol,
							priceDecimals: multivendorxAppLocalizer.price_decimals,
							decimalSeparator: multivendorxAppLocalizer.decimal_separator,
							thousandSeparator: multivendorxAppLocalizer.thousand_separator,
							currencyPosition: multivendorxAppLocalizer.currency_position,
						}}
					/>
				</LockedPreview>
			</ColumnComponent>
		</ContainerComponent>
	);
};

export default DirectTransactionPreview;
