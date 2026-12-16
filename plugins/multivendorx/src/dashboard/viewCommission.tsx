/* global multivendorxAppLocalizer */
import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { __ } from '@wordpress/i18n';
import { getApiLink } from '@zyra/core';
import {
	FormGroupComponent,
	FormGroupWrapperComponent,
	NoticeComponent,
	PopupComponent,
	SectionComponent,
} from '@zyra/components';
import { TableCard, TableRow } from '@zyra/table';
import {
	dashNavigate,
	formatCurrency,
	formatStatusLabel,
} from '@/services/commonFunction';
import { useNavigate } from 'react-router-dom';

type ViewCommissionProps = {
	open: boolean;
	onClose: () => void;
	commissionId: number;
};
interface CommissionData {
	order_id?: number;
	store_id?: number;
	status?: string;
	amount?: number;
	total_order_amount?: number | string;
	shipping?: number;
	tax?: number;
	shipping_tax_amount?: number;
	commission_refunded?: number;
	commission_note?: string;
	store_refunded?: number | string;
	[key: string]: unknown;
}

interface OrderData {
	status?: string;
	shipping_lines?: Array<{
		method_title: string;
		total: string;
		total_tax: string;
	}>;
	line_items?: Array<{
		name: string;
		price: string;
		quantity: number;
		total?: string;
		total_tax?: string;
	}>;
	[key: string]: unknown;
}

const ViewCommission: React.FC<ViewCommissionProps> = ({
	open,
	onClose,
	commissionId,
}) => {
	const [commissionData, setCommissionData] = useState<CommissionData | null>(
		null
	);
	const [orderData, setOrderData] = useState<OrderData | null>(null);
	const [shippingItems, setShippingItems] = useState<TableRow[][]>([]);
	const [loading, setLoading] = useState(false);
	// Add new state
	const [orderItems, setOrderItems] = useState<TableRow[][]>([]);
	const navigate = useNavigate();
	useEffect(() => {
		if (!commissionId) {
			setCommissionData(null);
			setOrderData(null);
			setOrderItems([]);
			return;
		}
		axios({
			method: 'GET',
			url: getApiLink(multivendorxAppLocalizer, `commissions/${commissionId}`),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
		})
			.then((res) => {
				const commission = res.data || {};
				setCommissionData(commission);
				setLoading(true);

				if (commission.order_id) {
					axios({
						method: 'GET',
						url: `${multivendorxAppLocalizer.apiUrl}/wc/v3/orders/${commission.order_id}`,
						headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
					})
						.then((orderRes) => {
							const order = orderRes.data || {};

							setOrderData(order);
							setOrderItems(order.line_items);
							setShippingItems(order.shipping_lines);
							setLoading(false);
						})
						.catch(() => {
							setOrderData(null);
							setOrderItems([]);
							setLoading(false);
						});
				}
			})
			.catch(() => {
				setCommissionData(null);
				setOrderData(null);
				setOrderItems([]);
			});
	}, [commissionId]);

	const popupColumns = {
		name: {
			label: __('Product', 'dc-woocommerce-multi-vendor'),
			type: 'info',
			iconKey: 'info_icon',
			descriptionKey: 'info_descriptions',
		},
		action: {
			type: 'action',
			label: __('Action', 'dc-woocommerce-multi-vendor'),
			actions: [
				{
					label: __('Edit Product', 'dc-woocommerce-multi-vendor'),
					icon: 'edit',
					onClick: (row) =>
						dashNavigate(navigate, [
							'products',
							'edit',
							String(row.product_id),
						]),
				},
			],
		},
	};

	const orderItemRows = orderItems.map((row: any) => ({
		...row,
		info_icon: 'single-product',
		info_descriptions: [
			{
				label: __('SKU', 'dc-woocommerce-multi-vendor'),
				icon: 'single-product',
				value: row.sku || '—',
			},
			{
				label: __('Cost', 'dc-woocommerce-multi-vendor'),
				icon: 'dollar',
				value: formatCurrency(row.price),
			},
			{
				label: __('Qty', 'dc-woocommerce-multi-vendor'),
				icon: 'cart',
				value: row.quantity ?? '—',
			},
			{
				label: __('Total', 'dc-woocommerce-multi-vendor'),
				icon: 'dollar',
				value: formatCurrency(row.total),
			},
			{
				label: __('Tax', 'dc-woocommerce-multi-vendor'),
				icon: 'tax-compliance',
				value: formatCurrency(row.total_tax),
			},
		],
	}));

	const shippingColumns = {
		method_title: {
			label: __('Method', 'dc-woocommerce-multi-vendor'),
			type: 'info',
			iconKey: 'info_icon',
			descriptionKey: 'info_descriptions',
		},
	};

	const shippingRows = shippingItems.map((row: any) => ({
		...row,
		info_icon: 'shipping',
		info_descriptions: [
			{
				label: __('Amount', 'dc-woocommerce-multi-vendor'),
				icon: 'dollar',
				value: formatCurrency(row.total),
			},
			{
				label: __('Tax', 'dc-woocommerce-multi-vendor'),
				icon: 'tax-compliance',
				value: formatCurrency(row.total_tax),
			},
		],
	}));

	return (
		<PopupComponent
			open={open}
			onClose={onClose}
			width="40%"
			height="80%"
			className="popup-drawer"
			header={{
				icon: 'commission',
				title: `${__('View Commission', 'dc-woocommerce-multi-vendor')}${commissionId ? ` #${commissionId}` : ''}`,
				description: __(
					'Details of this commission including stores, order breakdown, and notes.',
					'dc-woocommerce-multi-vendor'
				),
			}}
		>
			<div className="content multi">
				<div className="section right">
					<div className="order-overview">
						<FormGroupWrapperComponent>
							<SectionComponent
								title={__('Order Overview', 'dc-woocommerce-multi-vendor')}
							/>

							<FormGroupComponent
								row
								label={__('Associated Order', 'dc-woocommerce-multi-vendor')}
								className="space-between"
							>
								{commissionData?.order_id ? (
									<span
										className="link-item"
										onClick={() =>
											dashNavigate(navigate, [
												'orders',
												'view',
												String(commissionData.order_id),
											])
										}
									>
										#{commissionData.order_id}
									</span>
								) : (
									'-'
								)}
							</FormGroupComponent>

							<FormGroupComponent
								row
								label={__('Order Status', 'dc-woocommerce-multi-vendor')}
								className="space-between"
							>
								<span className="admin-badge blue">
									{formatStatusLabel(orderData?.status)}
								</span>
							</FormGroupComponent>
							{commissionData?.commission_note && (
								<>
									<SectionComponent
										title={__('Commission Notes', 'dc-woocommerce-multi-vendor')}
									/>
									<NoticeComponent
										type="info"
										displayPosition="inline-notice"
										message={commissionData?.commission_note}
									/>
								</>
							)}
						</FormGroupWrapperComponent>
					</div>

					<div className="commission-overview">
						<FormGroupWrapperComponent>
							<SectionComponent
								title={__('Commission Overview', 'dc-woocommerce-multi-vendor')}
							/>

							<FormGroupComponent
								row
								label={__('Commission Status', 'dc-woocommerce-multi-vendor')}
								className="space-between"
							>
								<span
									className={`admin-badge ${commissionData?.status === 'paid'
										? 'green'
										: 'red'
										}`}
								>
									{formatStatusLabel(commissionData?.status)}
								</span>
							</FormGroupComponent>

							<FormGroupComponent
								row
								label={__('Commission Amount', 'dc-woocommerce-multi-vendor')}
								className="space-between"
							>
								<b>{formatCurrency(
									parseFloat(commissionData?.store_earning ?? 0)
								)}</b>
							</FormGroupComponent>

							<FormGroupComponent row label={__('Shipping', 'dc-woocommerce-multi-vendor')} className="space-between">
								<b>{formatCurrency(commissionData?.shipping_amount)}</b>
							</FormGroupComponent>

							<FormGroupComponent row label={__('Tax', 'dc-woocommerce-multi-vendor')} className="space-between">
								<b>{formatCurrency(
									Number(commissionData?.tax_amount || 0)
								)}</b>
							</FormGroupComponent>

							{commissionData?.store_refunded > 0 && (
								<FormGroupComponent
									row
									label={__('Commission refund', 'dc-woocommerce-multi-vendor')}
									className="space-between"
								>
									<b>{formatCurrency(commissionData.store_refunded)}</b>
								</FormGroupComponent>
							)}

							<FormGroupComponent row label={__('Total', 'dc-woocommerce-multi-vendor')} className="space-between">
								<b>{formatCurrency(commissionData?.total_order_amount)}</b>
							</FormGroupComponent>
						</FormGroupWrapperComponent>
					</div>
				</div>
				<div className="section left">
					<SectionComponent title={__('Order Details', 'dc-woocommerce-multi-vendor')} />
					<TableCard
						headers={popupColumns}
						variant="transparent"
						rows={orderItemRows}
						isLoading={loading}
						currency={{
							currencySymbol: multivendorxAppLocalizer.currency_symbol,
							priceDecimals: multivendorxAppLocalizer.price_decimals,
							decimalSeparator: multivendorxAppLocalizer.decimal_separator,
							thousandSeparator: multivendorxAppLocalizer.thousand_separator,
							currencyPosition: multivendorxAppLocalizer.currency_position,
						}}
						showMenu={false}
					/>

					{Array.isArray(shippingItems) &&
					shippingItems.length > 0 && (
						<TableCard
							title={__('Shipping', 'dc-woocommerce-multi-vendor')}
							headers={shippingColumns}
							variant="transparent"
							rows={shippingRows}
							isLoading={loading}
							currency={{
								currencySymbol:
									multivendorxAppLocalizer.currency_symbol,
								priceDecimals: multivendorxAppLocalizer.price_decimals,
								decimalSeparator:
									multivendorxAppLocalizer.decimal_separator,
								thousandSeparator:
									multivendorxAppLocalizer.thousand_separator,
								currencyPosition:
									multivendorxAppLocalizer.currency_position,
							}}
							showMenu={false}
						/>
					)}
				</div>
			</div>
		</PopupComponent>
	);
};

export default ViewCommission;
