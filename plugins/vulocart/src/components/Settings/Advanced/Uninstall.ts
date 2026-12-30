import { __ } from '@wordpress/i18n';

/** Settings → Advanced → Uninstall: what deleting the plugin does with the store's data (`Install::uninstall()`). */
export default {
	id: 'uninstall',
	priority: 2,
	headerTitle: __( 'Uninstall', 'vulocart' ),
	headerDescription: __( 'What happens to your store if you delete VuloCart.', 'vulocart' ),
	groupBySections: true,
	hideSettingHeader: true,
	headerIcon: 'database',
	submitUrl: 'settings',
	modal: [
		{
			key: 'uninstall-section',
			type: 'section',
			icon: 'database',
			title: __( 'Your store data', 'vulocart' ),
			desc: __( 'What happens to your products, orders, customers and settings when VuloCart is deleted.', 'vulocart' ),
		},
		{
			key: 'keep_data_uninstall',
			type: 'choice-toggle',
			iconEnable: true,
			defaultValue: 'keep_data',
			label: __( 'When VuloCart is deleted', 'vulocart' ),
			options: [
				{
					key: 'keep_data',
					value: 'keep_data',
					label: __( 'Keep data', 'vulocart' ),
					desc: __( 'Reinstalling picks up where you left off.', 'vulocart' ),
					icon: 'database',
				},
				{
					key: 'delete_everything',
					value: 'delete_everything',
					label: __( 'Delete everything', 'vulocart' ),
					desc: __( 'Removes products, orders, customers, settings and private download files for good.', 'vulocart' ),
					icon: 'delete',
				},
			],
		},
	],
};
