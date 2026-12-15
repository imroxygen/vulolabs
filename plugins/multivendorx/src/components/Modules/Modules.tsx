import React from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	ContainerComponent,
	NavigatorHeaderComponent,
	ModuleGridComponent,
} from '@zyra/components';
import { getModuleData } from '../../services/templateService';
import ShowProPopup from '../Popup/Popup';
import './modules.scss';

/** ModuleGridComponent's texts, shared by Settings → Modules and the dashboard's Modules card. */
export const MODULE_GRID_LABELS = {
	all: __('All', 'dc-woocommerce-multi-vendor'),
	allStatus: __('All', 'dc-woocommerce-multi-vendor'),
	active: __('Active', 'dc-woocommerce-multi-vendor'),
	inactive: __('Inactive', 'dc-woocommerce-multi-vendor'),
	searchPlaceholder: __('Search modules', 'dc-woocommerce-multi-vendor'),
	moduleCount: (count: number) =>
		sprintf(
			/* translators: %d: number of modules shown. */
			_n('%d module', '%d modules', count, 'dc-woocommerce-multi-vendor'),
			count
		),
	clearAll: __('Clear all', 'dc-woocommerce-multi-vendor'),
	requires: __('Requires:', 'dc-woocommerce-multi-vendor'),
	install: __('Install', 'dc-woocommerce-multi-vendor'),
	requiredPluginsTitle: __('Required plugins missing', 'dc-woocommerce-multi-vendor'),
	requiredPluginsDesc: __(
		'This module needs the following plugins to work.',
		'dc-woocommerce-multi-vendor'
	),
	pluginsRequired: __('Plugins required', 'dc-woocommerce-multi-vendor'),
	successTitle: __('Saved', 'dc-woocommerce-multi-vendor'),
	errorTitle: __('Could not save', 'dc-woocommerce-multi-vendor'),
	activated: __('Module turned on', 'dc-woocommerce-multi-vendor'),
	deactivated: __('Module turned off', 'dc-woocommerce-multi-vendor'),
	activateFailed: __('The module could not be turned on.', 'dc-woocommerce-multi-vendor'),
	deactivateFailed: __('The module could not be turned off.', 'dc-woocommerce-multi-vendor'),
};

/**
 * Settings → Modules, laid out like VuloCart's: category pills, an All / Active / Inactive switch with search, then a
 * compact card per module (icon, name, category, settings link and switch, two lines of description, what is
 * included free and what Pro adds). The cards are zyra's `ModuleGridComponent`; modules.scss restyles it.
 *
 * zyra reads the active state from its `useModules()` store and POSTs `{ id, action }` to `multivendorx/v1/modules` when a
 * switch is flipped. A locked Pro module opens the Pro popup instead.
 */
const PluginModules: React.FC = () => (
	<>
		<NavigatorHeaderComponent
			headerIcon="module"
			headerTitle={__('Modules', 'dc-woocommerce-multi-vendor')}
			headerDescription={__(
				'Turn on only the features your marketplace uses. A module’s settings and pages appear once it is on; turning it off hides them from the admin and from stores.',
				'dc-woocommerce-multi-vendor'
			)}
		/>
		<ContainerComponent general>
			<ModuleGridComponent
				modulesArray={getModuleData()}
				apiLink="modules"
				pluginName="multivendorx"
				proPopupContent={ShowProPopup}
				freeBadgeText={__('Included', 'dc-woocommerce-multi-vendor')}
				proBadgeText={__('With Pro', 'dc-woocommerce-multi-vendor')}
				labels={MODULE_GRID_LABELS}
			/>
		</ContainerComponent>
	</>
);

export default PluginModules;
