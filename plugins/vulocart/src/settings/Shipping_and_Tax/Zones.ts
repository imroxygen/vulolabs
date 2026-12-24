import { __ } from '@wordpress/i18n';
import { proSettingsPanel } from '../../components/Settings/ProSettingsPanel';

/**
 * Settings → Shipping & Tax → Zones. The Shipping module fills it in (src/features/shipping/ZonesPage.tsx, through
 * `vulocart_settings_panel_shipping-zones`); with the module off the panel offers to turn it on.
 */
const view = {
	title: __( 'Zones', 'vulocart' ),
	description: __( 'Where you ship: countries and regions. What each zone costs is set under Shipping rates.', 'vulocart' ),
	icon: 'shipping',
	module: 'shipping',
};

export default {
	id: 'shipping-zones',
	priority: 2,
	headerTitle: view.title,
	headerDescription: view.description,
	headerIcon: view.icon,
	hideSettingHeader: true,
	submitUrl: 'settings',
	modal: [],
	PanelComponent: proSettingsPanel( 'shipping-zones', view ),
};
