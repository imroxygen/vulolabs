/* global vuloresetAppLocalizer */
import { HeaderComponent } from '@zyra/components';
import Brand from './assets/images/brand-logo.svg';
import Settings from './components/Settings';
import { useStatus } from './components/useStatus';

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
