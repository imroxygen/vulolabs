/* global multivendorxAppLocalizer */
import React, { useEffect, useState } from 'react';
import axios from 'axios';

import {
	ContainerComponent,
	ColumnComponent,
	FormGroupWrapperComponent,
	FormGroupComponent,
	CardComponent,
	NoticeManager,
	InformationItemComponent,
} from '@zyra/components';
import { SelectInput, ButtonInput } from '@zyra/inputs';
import { getApiLink, useModules } from '@zyra/core';
import { __ } from '@wordpress/i18n';
import { applyFilters } from '@wordpress/hooks';

// Define proper interfaces
interface StoreOwner {
	label: string;
	value: string;
	email?: string;
	[key: string]: unknown;
}

interface AdditionalOwner {
	id: string;
	label: string;
	email: string;
}

interface StaffMember {
	id: string;
	name: string;
	email: string;
	role: string;
	permissions: string[];
	status: 'active' | 'inactive';
	avatarInitials: string;
}

interface StoreSquadFormData {
	store_owners?: string[];
	primary_owner?: string;
	state?: string;
	staff_members?: StaffMember[];
	[key: string]: string | string[] | StaffMember[] | undefined;
}

interface StoreSquadProps {
	id: string | null;
}

const StoreSquad: React.FC<StoreSquadProps> = ({ id }) => {
	const { modules } = useModules();
	const [formData, setFormData] = useState<StoreSquadFormData>({});
	const [showPrimaryOwnerSelect, setShowPrimaryOwnerSelect] =
		useState<boolean>(false);
	const [selectedOwnerInfo, setSelectedOwnerInfo] =
		useState<StoreOwner | null>(null);
	const [showAdditionalOwnerSelect, setShowAdditionalOwnerSelect] =
		useState<boolean>(false);
	const [additionalOwners, setAdditionalOwners] = useState<AdditionalOwner[]>(
		[]
	);

	useEffect(() => {
		if (!id) {
			return;
		}

		axios({
			method: 'GET',
			url: getApiLink(multivendorxAppLocalizer, `stores/${id}`),
			params: { fetch_user: true },
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
		}).then((res) => {
			const data = res.data || {};
			setFormData((prev) => ({ ...prev, ...data }));

			// If there's an existing primary owner, show the InformationItemComponent instead of select
			if (data.primary_owner) {
				const owner = (multivendorxAppLocalizer.store_owners || []).find(
					(opt: StoreOwner) => opt.value === data.primary_owner
				);
				if (owner) {
					setSelectedOwnerInfo(owner);
					setShowPrimaryOwnerSelect(false);
				}
			}

			const ownerOptions = multivendorxAppLocalizer.store_owners || [];
			setAdditionalOwners(
				(data.store_owners || [])
					.filter(
						(ownerId: string | number) =>
							String(ownerId) !== String(data.primary_owner)
					)
					.map((ownerId: string | number) => {
						const owner = ownerOptions.find(
							(opt: StoreOwner) =>
								String(opt.value) === String(ownerId)
						);
						return {
							id: String(ownerId),
							label: owner?.label || String(ownerId),
							email: owner?.email || '',
						};
					})
			);
		});
	}, [id]);

	const autoSave = (updatedData: StoreSquadFormData) => {
		axios({
			method: 'POST',
			url: getApiLink(multivendorxAppLocalizer, `stores/${id}`),
			headers: { 'X-WP-Nonce': multivendorxAppLocalizer.nonce },
			data: {
				...updatedData,
				user: 'true',
			},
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

	const handlePrimaryOwnerSelect = (primary_owner: string | string[]) => {
		if (Array.isArray(primary_owner)) {
			return;
		}

		const selectedOwner = (multivendorxAppLocalizer.store_owners || []).find(
			(opt: StoreOwner) => opt.value === primary_owner
		);

		if (selectedOwner) {
			setSelectedOwnerInfo(selectedOwner);
			setShowPrimaryOwnerSelect(false);
		}

		const updated = {
			...formData,
			primary_owner: primary_owner || '',
		};

		setFormData(updated);
		autoSave(updated);
	};

	const handleAddAdditionalOwner = () => {
		setShowAdditionalOwnerSelect(true);
	};

	const handleAdditionalOwnerSelect = (selectedOwners: string | string[]) => {
		const ownersArray = Array.isArray(selectedOwners)
			? selectedOwners
			: selectedOwners
				? [selectedOwners]
				: [];

		if (ownersArray.length > 0) {
			const newOwner = ownersArray[0];
			const ownerInfo = (multivendorxAppLocalizer.store_owners || []).find(
				(opt: StoreOwner) => opt.value === newOwner
			);

			if (
				ownerInfo &&
				!additionalOwners.some((owner) => owner.id === newOwner)
			) {
				const newAdditionalOwner: AdditionalOwner = {
					id: newOwner,
					label: ownerInfo.label,
					email: ownerInfo.value,
				};

				const updatedAdditionalOwners = [
					...additionalOwners,
					newAdditionalOwner,
				];
				setAdditionalOwners(updatedAdditionalOwners);

				const updatedStoreOwners = updatedAdditionalOwners.map(
					(owner) => owner.id
				);
				const updated = {
					...formData,
					store_owners: updatedStoreOwners,
				};
				setFormData(updated);
				autoSave(updated);
			}
		}

		setShowAdditionalOwnerSelect(false);
	};

	const handleRemoveAdditionalOwner = (ownerId: string) => {
		const updatedAdditionalOwners = additionalOwners.filter(
			(owner) => owner.id !== ownerId
		);
		setAdditionalOwners(updatedAdditionalOwners);

		const updatedStoreOwners = updatedAdditionalOwners.map(
			(owner) => owner.id
		);
		const updated = {
			...formData,
			store_owners: updatedStoreOwners,
		};
		setFormData(updated);
		autoSave(updated);
	};

	return (
		<ContainerComponent>
			{applyFilters(
				'multivendorx_store_edit_staff_top_section',
				null,
				id,
				modules
			)}

			<ColumnComponent grid={4}>
				<CardComponent
					id="primary-owner"
					title={__('Store ownership', 'dc-woocommerce-multi-vendor')}
					titleIcon="storefront"
					desc="Manage store ownership and assign the primary owner."
				>
					<FormGroupWrapperComponent>
						<FormGroupComponent
							label={__('Primary owner', 'dc-woocommerce-multi-vendor')}
							desc={__(
								'Primary owner cannot be removed.',
								'dc-woocommerce-multi-vendor'
							)}
						>
							<>
								<InformationItemComponent
									title={
										selectedOwnerInfo?.label ||
										__('Store Owner', 'dc-woocommerce-multi-vendor')
									}
									titleLink={selectedOwnerInfo?.value || '#'}
									avatar={{
										iconClass:
											'item-icon adminfont-person admin-color-green',
									}}
									descriptions={[
										{
											label: __('Email', 'dc-woocommerce-multi-vendor'),
											value:
												formData?.primary_owner_info?.user_email,
										},
									]}
									badges={[
										{
											text: __(
												'Primary Owner',
												'dc-woocommerce-multi-vendor'
											),
											className: 'green',
										},
									]}
									rightContent={
										<ButtonInput
											buttons={[
												{
													text: __(
														'Transfer',
														'dc-woocommerce-multi-vendor'
													),
													onClick: () =>
														setShowPrimaryOwnerSelect((prev) => !prev),
													color: 'blue',
													icon: 'switch-store',
												},
											]}
										/>
									}
								/>
							</>
						</FormGroupComponent>
						<FormGroupComponent>
							{showPrimaryOwnerSelect && (
								<SelectInput
									name="primary_owner"
									options={multivendorxAppLocalizer?.store_owners || []}
									value={formData.primary_owner}
									onChange={handlePrimaryOwnerSelect}
								/>
							)}
						</FormGroupComponent>
						<FormGroupComponent
							label={__('Additional owners', 'dc-woocommerce-multi-vendor')}
						>
							<div className="additional-owners-wrapper">
								{additionalOwners.map((owner) => (
									<InformationItemComponent
										key={owner.id}
										title={owner.label}
										avatar={{
											iconClass: `item-icon adminfont-person admin-color-green`,
										}}
										descriptions={[
											{
												label: __(
													'Email: ',
													'dc-woocommerce-multi-vendor'
												),
												value: owner.email,
											},
										]}
										badges={[
											{
												text: __(
													'Co-owner',
													'dc-woocommerce-multi-vendor'
												),
												className: 'blue',
											},
										]}
										rightContent={
											<ButtonInput
												buttons={[
													{
														text: __(
															'Remove',
															'dc-woocommerce-multi-vendor'
														),
														color: 'red',
														icon: 'delete',
														onClick: () =>
															handleRemoveAdditionalOwner(
																owner.id
															),
													},
												]}
											/>
										}
									/>
								))}
							</div>

							{showAdditionalOwnerSelect && (
								<SelectInput
									name="store_owners"
									options={multivendorxAppLocalizer.store_owners || []}
									type="multi-select"
									value={[]}
									size="20rem"
									onChange={handleAdditionalOwnerSelect}
								/>
							)}

							<ButtonInput
								buttons={[
									{
										text: __(
											'Add additional owner',
											'dc-woocommerce-multi-vendor'
										),
										color: 'purple',
										icon: 'plus',
										onClick: handleAddAdditionalOwner,
									},
								]}
							/>
						</FormGroupComponent>
					</FormGroupWrapperComponent>
				</CardComponent>
			</ColumnComponent>
		</ContainerComponent>
	);
};

export default StoreSquad;
