import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import Icon from './Icon';
import { request, StatusProps } from '../services/useStatus';

/** The WP Reset style reset: a fresh WordPress install. Nothing to do with restoring the demo. */
const SiteReset = ({ status }: StatusProps) => {
	const [word, setWord] = useState('');
	const [working, setWorking] = useState(false);
	const [error, setError] = useState('');

	const run = async () => {
		setWorking(true);
		setError('');

		try {
			await request('site-reset', { confirm: word });
			window.location.reload();
		} catch (e) {
			setError((e as Error).message);
			setWorking(false);
		}
	};

	return (
		<section className="vr-card vr-danger">
			<div className="vr-card-head">
				<h3>
					<Icon name="warning" />
					{__('Reset site', 'vuloreset')}
				</h3>
			</div>
			<div className="vr-card-body">
				<p>
					{__(
						'Make this a fresh WordPress site. All posts, pages, products, orders, other users and settings are deleted. The default theme is turned on and other plugins are turned off. Your admin login, the site title and all files are kept.',
						'vuloreset'
					)}
				</p>
				<p className="vr-muted">
					{status?.copy
						? __(
								'Your saved setup is kept, so Restore Setup can bring the demo back. Automatic restore is switched off.',
								'vuloreset'
							)
						: __(
								'You have no saved setup, so this cannot be undone.',
								'vuloreset'
							)}
				</p>
				<div className="vr-danger-row">
					<label htmlFor="vuloreset-word">
						{__('Type reset to confirm', 'vuloreset')}
						<input
							id="vuloreset-word"
							type="text"
							autoComplete="off"
							value={word}
							onChange={(e) => setWord(e.target.value)}
						/>
					</label>
					<button
						type="button"
						className="vr-button is-danger"
						disabled={
							'reset' !== word || working || Boolean(status?.job)
						}
						onClick={run}
					>
						{working
							? __('Resetting…', 'vuloreset')
							: __('Reset Site', 'vuloreset')}
					</button>
				</div>
				{error && (
					<div className="vr-alert is-error" role="alert">
						<Icon name="warning" />
						{error}
					</div>
				)}
			</div>
		</section>
	);
};

export default SiteReset;
