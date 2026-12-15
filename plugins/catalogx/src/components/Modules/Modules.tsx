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

/**
 * Settings → Modules, laid out like VuloCart's: category pills, an All / Active / Inactive switch with search, then a
 * compact card per module (icon, name, category, settings link and switch, two lines of description, what is
 * included free and what Pro adds). The cards are zyra's `ModuleGridComponent`; modules.scss restyles it.
 *
 * zyra reads the active state from its `useModules()` store and POSTs `{ id, action }` to `catalogx/v1/modules` when a
 * switch is flipped. A locked Pro module opens the Pro popup instead.
 */
const PluginModules: React.FC = () => (
	<>
		<NavigatorHeaderComponent
			headerIcon="module"
			headerTitle={__('Modules', 'woocommerce-catalog-enquiry')}
			headerDescription={__(
				'Turn on only the features your store uses. A module’s settings and pages appear once it is on; turning it off hides them again.',
				'woocommerce-catalog-enquiry'
			)}
		/>
		<ContainerComponent general>
			<ModuleGridComponent
				modulesArray={getModuleData()}
				apiLink="modules"
				pluginName="catalogx"
				proPopupContent={ShowProPopup}
				freeBadgeText={__('Included', 'woocommerce-catalog-enquiry')}
				proBadgeText={__('With Pro', 'woocommerce-catalog-enquiry')}
				labels={{
					all: __('All', 'woocommerce-catalog-enquiry'),
					allStatus: __('All', 'woocommerce-catalog-enquiry'),
					active: __('Active', 'woocommerce-catalog-enquiry'),
					inactive: __('Inactive', 'woocommerce-catalog-enquiry'),
					searchPlaceholder: __('Search modules', 'woocommerce-catalog-enquiry'),
					moduleCount: (count: number) =>
						sprintf(
							/* translators: %d: number of modules shown. */
							_n('%d module', '%d modules', count, 'woocommerce-catalog-enquiry'),
							count
						),
					clearAll: __('Clear all', 'woocommerce-catalog-enquiry'),
					requires: __('Requires:', 'woocommerce-catalog-enquiry'),
					install: __('Install', 'woocommerce-catalog-enquiry'),
					requiredPluginsTitle: __('Required plugins missing', 'woocommerce-catalog-enquiry'),
					requiredPluginsDesc: __(
						'This module needs the following plugins to work.',
						'woocommerce-catalog-enquiry'
					),
					pluginsRequired: __('Plugins required', 'woocommerce-catalog-enquiry'),
					successTitle: __('Saved', 'woocommerce-catalog-enquiry'),
					errorTitle: __('Could not save', 'woocommerce-catalog-enquiry'),
					activated: __('Module turned on', 'woocommerce-catalog-enquiry'),
					deactivated: __('Module turned off', 'woocommerce-catalog-enquiry'),
					activateFailed: __('The module could not be turned on.', 'woocommerce-catalog-enquiry'),
					deactivateFailed: __('The module could not be turned off.', 'woocommerce-catalog-enquiry'),
				}}
			/>
		</ContainerComponent>
	</>
);

export default PluginModules;
