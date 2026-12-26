/* global vuloresetAppLocalizer */
import { HeaderComponent } from '@zyra/components';
import Brand from './assets/images/brand-logo.svg';
import Settings from './pages/Settings';
import { useStatus } from './services/useStatus';

const App = () => {
	const status = useStatus();

	return (
		<>
			<HeaderComponent
				brandImg={Brand}
				free={vuloresetAppLocalizer.version}
				onQueryUpdate={() => {}}
				onResultClick={() => {}}
			/>
			<Settings {...status} />
		</>
	);
};

export default App;
