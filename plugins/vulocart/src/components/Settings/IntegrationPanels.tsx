import VuloCloudAiPanel from './VuloCloudAiPanel';
import VuloMailPanel from './VuloMailPanel';

/** The sections of Settings → Integrations that are not lists of fields. */
const IntegrationPanels = () => (
	<>
		<VuloMailPanel />
		<VuloCloudAiPanel />
	</>
);

export default IntegrationPanels;
