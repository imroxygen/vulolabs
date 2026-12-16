/* global multivendorxAppLocalizer */
import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { getApiLink } from '@zyra/core';

import { TextAreaInput } from '@zyra/inputs';
import {
	ContainerComponent,
	ColumnComponent,
	CardComponent,
	FormGroupWrapperComponent,
	FormGroupComponent,
	NoticeManager,
	NavigatorHeaderComponent,
} from '@zyra/components';
import { __ } from '@wordpress/i18n';

const ShopPolicies = () => {
	const id = multivendorxAppLocalizer.store_id;
	const [formData, setFormData] = useState<{ [key: string]: string }>({});

	useEffect(() => {
		if (!id) {
			return;
		}

		axios({
			method: 'GET',
			url: getApiLink(multivendorxAppLocalizer, `stores/${id}`),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
		}).then((res) => {
			const data = res.data || {};
			setFormData((prev) => ({ ...prev, ...data }));
		});
	}, [id]);

	const handleChange = (
		e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>
	) => {
		const { name, value } = e.target;
		const updated = { ...formData, [name]: value };
		setFormData(updated);
		autoSave(updated);
	};

	const autoSave = (updatedData: { [key: string]: string }) => {
		axios({
			method: 'POST',
			url: getApiLink(multivendorxAppLocalizer, `stores/${id}`),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			data: updatedData,
		}).then((res) => {
			if (res.data.success) {
				NoticeManager.add({
					title: __('Great!', 'dc-woocommerce-multi-vendor'),
					message: __('Store saved successfully!', 'dc-woocommerce-multi-vendor'),
					type: 'success',
					position: 'float',
				});
			}
		});
	};

	return (
		<>
			<NavigatorHeaderComponent
				headerTitle={__('Policy', 'dc-woocommerce-multi-vendor')}
				headerDescription={__(
					'Manage your store information and preferences',
					'dc-woocommerce-multi-vendor'
				)}
			/>

			<ContainerComponent>
				<ColumnComponent>
					<CardComponent title={__('Shipping Policy', 'dc-woocommerce-multi-vendor')} titleIcon="shipping" desc="Describe shipping methods, delivery timelines, and shipping costs.">
						<FormGroupWrapperComponent>
							<FormGroupComponent
								label={__('Title', 'dc-woocommerce-multi-vendor')}
								htmlFor="title"
							>
								<TextAreaInput
									name="shipping_policy"
									value={formData.shipping_policy}
									onChange={handleChange}
								/>
							</FormGroupComponent>
						</FormGroupWrapperComponent>
					</CardComponent>

					<CardComponent title={__('Refund Policy', 'dc-woocommerce-multi-vendor')} titleIcon="store-policy" desc="Outline refund eligibility, conditions, and processing timelines.">
						<FormGroupWrapperComponent>
							<TextAreaInput
								name="refund_policy"
								value={formData.refund_policy}
								onChange={handleChange}
							/>
						</FormGroupWrapperComponent>
					</CardComponent>

					<CardComponent
						title={__(
							'Cancellation / Return / Exchange Policy',
							'dc-woocommerce-multi-vendor'
						)}
						titleIcon="store-policy"
						desc="Define the rules for order cancellations, product returns, and exchanges."
					>
						<FormGroupWrapperComponent>
							<TextAreaInput
								name="cancellation_policy"
								value={formData.cancellation_policy}
								onChange={handleChange}
							/>
						</FormGroupWrapperComponent>
					</CardComponent>
				</ColumnComponent>
			</ContainerComponent>
		</>
	);
};

export default ShopPolicies;
