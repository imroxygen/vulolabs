import React from 'react';
import { __ } from '@wordpress/i18n';
import {
	FormGroupComponent,
	FormGroupWrapperComponent,
	PopupComponent,
	SectionComponent,
} from '@zyra/components';
import {
	formatCurrency,
	formatDate,
	formatStatusLabel,
} from '@/services/commonFunction';

type TransactionRow = {
	id: number;
	date: string;
	order_details: string;
	transaction_type: string;
	payment_mode: string;
	credit: number;
	debit: number;
	balance: number;
	status: string;
};

type Props = {
	transaction: TransactionRow;
	onClose: () => void;
};

const TransactionDetailsModal: React.FC<Props> = ({ transaction, onClose }) => {
	return (
		<>
			<PopupComponent
				open={open}
				onClose={onClose}
				width={33}
				height="70%"
				className="popup-drawer"
				header={{
					icon: 'wallet-in',
					title: __('Transaction Details', 'dc-woocommerce-multi-vendor'),
					description: __(
						'Track your order commissions and watch your earnings grow.',
						'dc-woocommerce-multi-vendor'
					),
				}}
			>
				<>
					<SectionComponent title={__('Order Overview', 'dc-woocommerce-multi-vendor')} />

					<FormGroupWrapperComponent>
						<FormGroupComponent row label={__('Date', 'dc-woocommerce-multi-vendor')}>
							{formatDate(transaction.created_at)}
						</FormGroupComponent>
						<FormGroupComponent
							row
							label={__('Order Details', 'dc-woocommerce-multi-vendor')}
						>
							{transaction.order_details ? (
								<a
									href={`/dashboard/orders/#view/${transaction.order_details}`}
								>
									#{transaction.order_details}
								</a>
							) : (
								'-'
							)}
						</FormGroupComponent>
						<FormGroupComponent
							row
							label={__('Transaction Type', 'dc-woocommerce-multi-vendor')}
						>
							{transaction.transaction_type}
						</FormGroupComponent>
						<FormGroupComponent
							row
							label={__('Payment Mode', 'dc-woocommerce-multi-vendor')}
						>
							{transaction.payment_mode}
						</FormGroupComponent>
						<FormGroupComponent row label={__('Credit', 'dc-woocommerce-multi-vendor')}>
							{formatCurrency(transaction.credit)}
						</FormGroupComponent>
						<FormGroupComponent row label={__('Debit', 'dc-woocommerce-multi-vendor')}>
							{formatCurrency(transaction.debit)}
						</FormGroupComponent>
						<FormGroupComponent row label={__('Balance', 'dc-woocommerce-multi-vendor')}>
							{formatCurrency(transaction.balance)}
						</FormGroupComponent>
						<FormGroupComponent row label={__('Status', 'dc-woocommerce-multi-vendor')}>
							<span
								className={`admin-badge ${
									transaction.status === 'Completed'
										? 'green'
										: 'red'
								}`}
							>
								{formatStatusLabel(transaction.status)}
							</span>
						</FormGroupComponent>
					</FormGroupWrapperComponent>
				</>
			</PopupComponent>
		</>
	);
};

export default TransactionDetailsModal;
