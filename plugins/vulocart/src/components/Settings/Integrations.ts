import { __ } from '@wordpress/i18n';
import IntegrationPanels from './IntegrationPanels';

/**
 * Integrations: one flat page with one section per integration (Email, MCP, VuloMail, VuloCloud AI). The declarative sections
 * are drawn and autosaved by InputRenderer; the last two are panels, not field lists, so they are rendered
 * after them through `AfterComponent` (Settings.tsx).
 *
 * Backed by the Email and MCP sections of `Utill::SETTINGS_DEFAULTS`:
 *
 * - Email: `send_order_confirmation_email` and `send_status_update_email` turn each email on or off, and `notification_from_email` is the `From:` address (Notifications\OrderEmails).
 * - MCP: there is no "Enable MCP server" toggle; activating the MCP module on the Modules screen is the switch (`moduleEnabled: 'mcp'`).
 * - AI: a VuloCloud connection (classes/AI/VuloCloudConnection.php); nothing is stored as a setting.
 */
export default {
	id: 'integrations',
	priority: 7,
	headerTitle: __( 'Integrations', 'vulocart' ),
	headerIcon: 'centralized-connections',
	groupBySections: true,
	hideSettingHeader: true,
	submitUrl: 'settings',
	AfterComponent: IntegrationPanels,
	modal: [
		{
			key: 'email-section-notifications',
			type: 'section',
			icon: 'mail',
			title: __( 'Email', 'vulocart' ),
			desc: __( 'The emails your store sends to buyers and to you, and the address they come from.', 'vulocart' ),
		},
		{
			key: 'send_order_confirmation_email',
			type: 'checkbox',
			look: 'toggle',
			label: __( 'Order confirmation email', 'vulocart' ),
			settingDescription: __( 'Email the buyer as soon as they place an order.', 'vulocart' ),
			options: [ { key: 'send_order_confirmation_email', label: '', value: 'send_order_confirmation_email' } ],
		},
		{
			key: 'send_status_update_email',
			type: 'checkbox',
			look: 'toggle',
			label: __( 'Order status update email', 'vulocart' ),
			settingDescription: __( 'Email the buyer whenever you change the status of their order.', 'vulocart' ),
			options: [ { key: 'send_status_update_email', label: '', value: 'send_status_update_email' } ],
		},
		{
			key: 'notification_from_email',
			type: 'email',
			label: __( 'From address', 'vulocart' ),
			placeholder: __( 'orders@yourstore.com', 'vulocart' ),
			settingDescription: __( 'Address order emails are sent from. Leave blank to use your site\'s default mail sender.', 'vulocart' ),
		},
		{
			key: 'store_emails',
			type: 'checkbox',
			label: __( 'Emails to you', 'vulocart' ),
			settingDescription: __( 'Low stock follows the threshold under Settings → General → Inventory.', 'vulocart' ),
			options: [
				{ key: 'new_order', label: __( 'New order', 'vulocart' ), value: 'new_order' },
				{ key: 'low_stock', label: __( 'Low stock', 'vulocart' ), value: 'low_stock' },
				{ key: 'out_of_stock', label: __( 'Out of stock', 'vulocart' ), value: 'out_of_stock' },
			],
		},
		{
			key: 'store_email_recipient',
			type: 'text',
			label: __( 'Send them to', 'vulocart' ),
			placeholder: __( 'you@yourstore.com, team@yourstore.com', 'vulocart' ),
			settingDescription: __( 'One or more addresses, separated by commas. Leave blank to use the site\'s admin email.', 'vulocart' ),
		},
		{
			key: 'mcp-section-server',
			type: 'section',
			icon: 'centralized-connections',
			title: __( 'MCP', 'vulocart' ),
			desc: __( 'The key an AI assistant uses to connect to your store. Switch on the MCP module under Modules first.', 'vulocart' ),
		},
		{
			key: 'mcp_api_key',
			type: 'password',
			label: __( 'MCP API key', 'vulocart' ),
			settingDescription: __( 'Choose a long random value and keep it secret. Anyone with it can use your store\'s MCP tools.', 'vulocart' ),
			moduleEnabled: 'mcp',
		},
	],
};
