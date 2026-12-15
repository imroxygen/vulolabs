/* global multivendorxAppLocalizer */
import React, { useState, useEffect } from 'react';
import axios from 'axios';
import { __ } from '@wordpress/i18n';
import { getApiLink } from '@zyra/core';

import { TextInput, ButtonInput } from '@zyra/inputs';
import {
	CardComponent,
	ContainerComponent,
	ColumnComponent,
	FormGroupWrapperComponent,
	FormGroupComponent,
	PopupComponent,
	ListComponent,
	NoticeManager,
	NoticeComponent,
	NavigatorHeaderComponent,
} from '@zyra/components';
import { formatCurrency } from '../services/commonFunction';
import { applyFilters } from '@wordpress/hooks';
interface WithdrawalData {
	available_balance?: number;
	locking_balance?: number;
	threshold?: number;
	payment_schedules?: string;
	free_withdrawal?: number;
	withdrawal_setting?: Array<{
		withdrawal_percentage?: number;
		withdrawal_fixed?: number;
		free_withdrawals?: number;
	}>;
}

interface WithdrawalItem {
	id: number;
	amount: number;
	date: string;
	payment_method: string;
}
const Withdrawals: React.FC = () => {
	const [data, setData] = useState<WithdrawalData>({});
	const [amount, setAmount] = useState<number>();
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [lastWithdraws, setLastWithdraws] = useState<WithdrawalItem[]>([]);
	const [storeData, setStoreData] = useState(null);
	const [requestWithdrawal, setRequestWithdrawal] = useState(false);
	const [showStoreDeatils, setShowStoreDeatils] = useState(true);

	useEffect(() => {
		const handled = applyFilters(
			'multivendorx_withdrawals_useeffect_request_handler',
			false,
			{
				data,
				setData,
				amount,
				setAmount,
				lastWithdraws,
				setLastWithdraws,
				storeData,
				setStoreData,
			}
		);

		// if custom handler already executed
		if (handled) {
			setShowStoreDeatils(false);
			return;
		}

		// default logic
		axios({
			method: 'GET',
			url: getApiLink(
				multivendorxAppLocalizer,
				`transactions/${multivendorxAppLocalizer.store_id}`
			),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			params: { id: multivendorxAppLocalizer.store_id },
		}).then((response) => {
			setData(response.data || {});
			setAmount(response.data.available_balance);
		});

		axios({
			method: 'GET',
			url: getApiLink(multivendorxAppLocalizer, 'transactions'),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			params: {
				page: 1,
				row: 5,
				store_id: multivendorxAppLocalizer.store_id,
				transaction_type: 'Withdrawal',
				status: 'completed',
				orderBy: 'created_at',
				order: 'DESC',
			},
		}).then((response) => {
			setLastWithdraws(response.data || []);
		});

		axios({
			method: 'GET',
			url: getApiLink(
				multivendorxAppLocalizer,
				`stores/${multivendorxAppLocalizer.store_id}`
			),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
		}).then((response) => {
			setStoreData(response.data || {});
		});
	}, []);

	const handleAmountChange = (value: number) => {
		setAmount(value);
		setErrors((prev) => ({
			...prev,
			amount:
				value > data.available_balance
					? `Amount cannot exceed ${data.available_balance}`
					: '',
		}));
	};

	const handleWithdrawal = () => {
		const newErrors = {};

		if (!storeData?.payment_method || storeData.payment_method === '') {
			newErrors.payment = __(
				'Please configure a valid payment method before requesting a withdrawal.',
				'dc-woocommerce-multi-vendor'
			);
		}

		if (amount > data.available_balance) {
			newErrors.amount = `Amount cannot be greater than available balance (${data.available_balance})`;
		}

		setErrors(newErrors);

		if (Object.keys(newErrors).length > 0) {
			return;
		}

		const shouldContinue = applyFilters(
			'multivendorx_before_withdrawal_request_submit',
			true,
			{
				amount,
				storeData,
				data,
			}
		);

		if (!shouldContinue) {
			setRequestWithdrawal(false);
			return;
		}

		axios({
			method: 'POST',
			url: getApiLink(
				multivendorxAppLocalizer,
				`transactions/${multivendorxAppLocalizer.store_id}`
			),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			data: {
				amount: amount,
				store_id: multivendorxAppLocalizer.store_id,
			},
		}).then((res) => {
			if (res.data.success) {
				setRequestWithdrawal(false);
			}
			NoticeManager.add({
				title: __('Great!', 'dc-woocommerce-multi-vendor'),
				message: res.data.message,
				type: 'success',
				position: 'float',
			});
		});
	};
	const formatMethod = (method) => {
		if (!method) {
			return '';
		}
		return method
			.replace(/-/g, ' ') // stripe-connect → stripe connect
			.replace(/\b\w/g, (c) => c.toUpperCase()); // Stripe connect → Stripe Connect
	};

	return (
		<>
			<NavigatorHeaderComponent
				headerTitle={__('Withdrawals', 'dc-woocommerce-multi-vendor')}
				headerDescription={__(
					'View and keep track of your withdrawals.',
					'dc-woocommerce-multi-vendor'
				)}
			/>

			<ContainerComponent className="store-withdrawals">
				<ColumnComponent grid={6}>
					<CardComponent title={__('Last Withdrawal', 'dc-woocommerce-multi-vendor')} titleIcon="withdraw" desc="View your most recent withdrawal details and payment status.">
						{lastWithdraws && lastWithdraws.length > 0 ? (
							lastWithdraws.map((item: WithdrawalItem) => (
								<div
									className="last-withdrawal-wrapper"
									key={item.id}
								>
									<div className="left">
										<div className="price">
											{formatCurrency(item.amount)}
										</div>
										<div className="des">
											{item.narration}
										</div>
									</div>
									<div className="right">
										<div className="date">{item.date}</div>
									</div>
								</div>
							))
						) : (
							<div className="no-data">
								{__(
									'Earnings will appear here once you make a withdrawal.',
									'dc-woocommerce-multi-vendor'
								)}
							</div>
						)}

						<ButtonInput
							buttons={{
								icon: 'eye',
								text: __(
									'View transaction history',
									'dc-woocommerce-multi-vendor'
								),
								onClick: () =>
									(window.location.href = `${multivendorxAppLocalizer.site_url}/dashboard/transactions/`),
							}}
						/>
					</CardComponent>
				</ColumnComponent>
				<ColumnComponent grid={6}>
					<CardComponent>
						<div className="payout-card-wrapper">
							<div className="price-wrapper">
								<div className="admin-badge green">
									{__('Ready to withdraw', 'dc-woocommerce-multi-vendor')}
								</div>
								<div className="price">
									{formatCurrency(
										data.available_balance
									)}{' '}
								</div>
								{showStoreDeatils && (
									<>
										<div className="desc">
											{__('Minimum required to withdraw - ', 'dc-woocommerce-multi-vendor')}
											{data?.threshold > 0 ? (
												<>
													<b>
														{formatCurrency(
															data.threshold
														)}{' '}
													</b>
													{__('minimum required to withdraw', 'dc-woocommerce-multi-vendor'
													)}
												</>
											) : (
												__('No minimum', 'dc-woocommerce-multi-vendor')
											)}
										</div>
										<div className="desc">
											{__('Reserve balance - ', 'dc-woocommerce-multi-vendor')}
											{data?.reserve_balance > 0 ? (
												<>
													<b>
														{formatCurrency(
															data.reserve_balance
														)}{' '}
													</b>
													{__(
														'reserve balance',
														'dc-woocommerce-multi-vendor'
													)}
												</>
											) : (
												__('No reserve set', 'dc-woocommerce-multi-vendor')
											)}
										</div>
									</>
								)}

							</div>
							{showStoreDeatils && (
								<>
									{Number(data?.locking_balance) > 0 ? (
										<ColumnComponent row>
											<ListComponent
												className="mini-card"
												background
												items={[
													{
														title: __(
															'Upcoming Balance',
															'dc-woocommerce-multi-vendor'
														),
														desc: (
															<>
																{__(
																	'This amount is being processed and will be released ',
																	'dc-woocommerce-multi-vendor'
																)}
																{data?.payment_schedules ? (
																	<>
																		{
																			data.payment_schedules
																		}{' '}
																		{__(
																			' by the admin.',
																			'dc-woocommerce-multi-vendor'
																		)}
																	</>
																) : (
																	<>
																		{__(
																			'automatically every hour.',
																			'dc-woocommerce-multi-vendor'
																		)}
																	</>
																)}
															</>
														),
														value: formatCurrency(
															data.locking_balance
														),
													},
												]}
											/>
										</ColumnComponent>
									) : (
										<NoticeComponent
											type="info"
											displayPosition="inline-notice"
											title={__(
												'No pending earning in clearence',
												'dc-woocommerce-multi-vendor'
											)}
										/>
									)}

									{data?.withdrawal_setting?.length > 0 && (
										<ListComponent
											className="mini-card"
											background
											border
											items={[
												{
													title: __(
														'Free Withdrawals',
														'dc-woocommerce-multi-vendor'
													),
													desc: (
														<>
															{__(
																'Then',
																'dc-woocommerce-multi-vendor'
															)}{' '}
															{Number(
																data
																	?.withdrawal_setting?.[0]
																	?.withdrawal_percentage
															) || 0}
															% +{' '}
															{formatCurrency(
																Number(
																	data
																		?.withdrawal_setting?.[0]
																		?.withdrawal_fixed
																) || 0
															)}{' '}
															{__(
																'fee',
																'dc-woocommerce-multi-vendor'
															)}
														</>
													),
													value: (
														<>
															{Math.max(
																0,
																(data
																	?.withdrawal_setting?.[0]
																	?.free_withdrawals ??
																	0) -
																(data?.free_withdrawal ??
																	0)
															)}{' '}
															<span>
																{__(
																	'Left',
																	'dc-woocommerce-multi-vendor'
																)}
															</span>
														</>
													),
												},
											]}
										/>
									)}
								</>
							)}
							<ButtonInput
								buttons={{
									icon: 'withdraw',
									text: __(
										'Request Withdrawal',
										'dc-woocommerce-multi-vendor'
									),
									onClick: () => setRequestWithdrawal(true),
								}}
							/>
						</div>
					</CardComponent>
				</ColumnComponent>
			</ContainerComponent>

			{requestWithdrawal && (
				<>
					<PopupComponent
						open={requestWithdrawal}
						onClose={() => setRequestWithdrawal(false)}
						width={28.125}
						height="75%"
						className="popup-drawer"
						header={{
							icon: 'wallet',
							title: __('Disburse payment', 'dc-woocommerce-multi-vendor'),
							description: __(
								'Release earnings to your stores in a few simple steps - amount, payment processor, and an optional note.',
								'dc-woocommerce-multi-vendor'
							),
						}}
						footer={
							<ButtonInput
								buttons={[
									{
										icon: 'wallet',
										text: __('Disburse', 'dc-woocommerce-multi-vendor'),
										color: 'purple',
										onClick: () => handleWithdrawal(),
									},
								]}
							/>
						}
					>
						<>
							{/* start left section */}
							<FormGroupWrapperComponent>
								<div className="available-balance">
									{__('Withdrawable balance', 'dc-woocommerce-multi-vendor')}{' '}
									<div>
										{formatCurrency(data.available_balance)}
									</div>
								</div>
								<FormGroupComponent
									label={__(
										'Payment Processor',
										'dc-woocommerce-multi-vendor'
									)}
									htmlFor="payment_method"
									notice={errors.payment}
								>
									<div className="payment-method">
										{storeData?.payment_method ? (
											<div className="method">
												<i className="adminfont-bank"></i>
												{formatMethod(
													storeData.payment_method
												)}
											</div>
										) : (
											<span>
												{__(
													'No payment method saved',
													'dc-woocommerce-multi-vendor'
												)}
											</span>
										)}
									</div>
								</FormGroupComponent>

								<FormGroupComponent
									label={__('Amount', 'dc-woocommerce-multi-vendor')}
									htmlFor="Amount"
									notice={errors.amount}
								>
									<TextInput
										type="number"
										name="amount"
										value={amount}
										min={0}
										max={data.available_balance}
										onChange={(value) =>
											handleAmountChange(Number(value))
										}
									/>
								</FormGroupComponent>
							</FormGroupWrapperComponent>
						</>
					</PopupComponent>
				</>
			)}
		</>
	);
};

export default Withdrawals;