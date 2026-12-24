import { __ } from '@wordpress/i18n';
import { renderEngineView, type EngineView } from '../../components/EngineScreen/EngineScreen';

interface WorkflowsEngineProps {
	/**
	 * `list`|`edit`|`runs` (vulocart-pro's Workflow Builder module), `webhooks`|`webhook-deliveries` (its Webhooks
	 * module), `emails` (its Email Templates module) - anything else shows `list`.
	 */
	view: string | null;
}

const workflows: EngineView = {
	title: __( 'Workflows', 'vulocart' ),
	description: __(
		'Automate what happens after orders, payments and other store events.',
		'vulocart'
	),
	icon: 'automation',
	module: 'workflow-builder',
	pro: true,
};

// Edit and run history are detail pages: they draw their own breadcrumb header, like the product edit page.
const detail: EngineView = { ...workflows, bare: true };

const webhooks: EngineView = {
	title: __( 'Webhooks', 'vulocart' ),
	description: __( 'Tell other systems what happens in your store, the moment it happens.', 'vulocart' ),
	icon: 'link',
	module: 'webhooks',
	pro: true,
};

const emails: EngineView = {
	title: __( 'Emails', 'vulocart' ),
	description: __( 'Give the emails to your customers your own look and words.', 'vulocart' ),
	icon: 'mail',
	module: 'email-templates',
	pro: true,
};

const views: Record< string, EngineView > = {
	list: workflows,
	edit: detail,
	runs: detail,
	webhooks,
	'webhook-deliveries': { ...webhooks, bare: true },
	emails,
};

/** Free owns the frame; the Workflow Builder, Webhooks and Email Templates modules (vulocart-pro) register their views into `vulocart_workflows_view`. */
export function WorkflowsEngine( { view }: WorkflowsEngineProps ) {
	const resolvedView = view && views[ view ] ? view : 'list';
	const id = new URLSearchParams( window.location.search ).get( 'id' );

	return renderEngineView( 'vulocart_workflows_view', views, resolvedView, { id: id ? Number( id ) : null } );
}

export default WorkflowsEngine;
