/* global multivendorxAppLocalizer */
import React, { useState, useEffect } from 'react';
import { __ } from '@wordpress/i18n';
import { NavigatorComponent } from '@zyra/components';
import NotificationsTable from './notificationsTable';
import ActivitiesTable from './activityTable';
import AnnouncementsTable from './AnnouncementsTable';

const ViewNotifications = (React.FC = () => {
	const SimpleLink = ({ to, children, onClick, className }) => (
		<a href={to} onClick={onClick} className={className}>
			{children}
		</a>
	);

	const getCurrentTabFromUrl = () => {
		const hash = window.location.hash.replace(/^#/, '');
		const hashParams = new URLSearchParams(hash);
		return hashParams.get('subtab') || 'notifications';
	};

	const [currentTab, setCurrentTab] = useState(getCurrentTabFromUrl());

	useEffect(() => {
		const handleHashChange = () => setCurrentTab(getCurrentTabFromUrl());
		window.addEventListener('hashchange', handleHashChange);
		return () => window.removeEventListener('hashchange', handleHashChange);
	}, []);

	// Build hash URL for a given tab
	const prepareUrl = (tabId: string) => `#subtab=${tabId}`;

	const settingContent = [
		{
			type: 'file',
			content: {
				id: 'notifications',
				headerTitle: __('Notifications', 'dc-woocommerce-multi-vendor'),
				hideSettingHeader: true,
				headerIcon: 'notification',
			},
		},
		{
			type: 'file',
			content: {
				id: 'activity',
				headerTitle: __('Activities', 'dc-woocommerce-multi-vendor'),
				hideSettingHeader: true,
				headerIcon: 'tools',
			},
		},
		{
			type: 'file',
			content: {
				id: 'announcements',
				headerTitle: __('Announcements', 'dc-woocommerce-multi-vendor'),
				hideSettingHeader: true,
				headerIcon: 'announcement',
			},
		},
	];

	const getForm = (tabId: string) => {
		switch (tabId) {
			case 'notifications':
				return <NotificationsTable />;
			case 'activity':
				return <ActivitiesTable />;
			case 'announcements':
				return <AnnouncementsTable />;
			default:
				return <div></div>;
		}
	};
	return (
		<>
			<NavigatorComponent
				settingContent={settingContent}
				currentSetting={currentTab}
				headerTitle={__('Notifications', 'dc-woocommerce-multi-vendor')}
				headerDescription={__(
					'Track important marketplace updates and activities, including order alerts, store notifications, and recent actions across the platform.',
					'dc-woocommerce-multi-vendor'
				)}
				getForm={getForm}
				prepareUrl={prepareUrl}
				menuIcon={true}
				multivendorxAppLocalizer={multivendorxAppLocalizer}
				settingName="Settings"
				variant={'compact'}
				Link={SimpleLink}
			/>
		</>
	);
});

export default ViewNotifications;
