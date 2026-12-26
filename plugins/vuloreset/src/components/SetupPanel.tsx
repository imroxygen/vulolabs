import { useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import Icon from './Icon';
import type { StatusProps } from '../services/useStatus';

type Action = 'reset' | 'setup';

/** The banner: where the site stands, the main buttons, progress and the last and next times. */
const SetupPanel = ({ status, send }: StatusProps) => {
	const [confirm, setConfirm] = useState<Action | null>(null);

	if (!status) {
		return (
			<div className="vr-card vr-hero vr-loading">
				{__('Loading…', 'vuloreset')}
			</div>
		);
	}

	const { copy, job, settings } = status;

	const run = (action: Action) => {
		setConfirm(null);
		send(action, {});
	};

	const questions = {
		reset: {
			title: __('Restore the saved setup now?', 'vuloreset'),
			text: __(
				'Everything added or changed since the setup was saved will be removed, and other users will be logged out.',
				'vuloreset'
			),
			button: __('Yes, restore now', 'vuloreset'),
		},
		setup: {
			title: __('Replace the saved setup?', 'vuloreset'),
			text: __(
				'The site as it is now becomes the new setup, including anything demo users have added. To keep it clean: Restore Setup, make your change, then Update Setup.',
				'vuloreset'
			),
			button: __('Yes, update setup', 'vuloreset'),
		},
	};

	let state = {
		tone: 'new',
		icon: 'flag',
		badge: __('Not set up', 'vuloreset'),
		title: __('Finish your setup', 'vuloreset'),
		text: __(
			'Prepare the demo the way visitors should find it: content, settings, users and roles. Then click Setup Done.',
			'vuloreset'
		),
	};

	if (job) {
		state = {
			tone: 'busy',
			icon: 'update',
			badge: __('Working', 'vuloreset'),
			title:
				'setup' === job.type
					? __('Saving your setup…', 'vuloreset')
					: __('Restoring your setup…', 'vuloreset'),
			text: __('Keep this page open to finish sooner.', 'vuloreset'),
		};
	} else if (copy && settings.auto_reset) {
		state = {
			tone: 'on',
			icon: 'yes-alt',
			badge: __('Auto restore on', 'vuloreset'),
			title: status.next_in
				? sprintf(
						/* translators: %s: time span, e.g. "15 hours". */ __(
							'Next restore in %s',
							'vuloreset'
						),
						status.next_in
					)
				: __('Next restore is due', 'vuloreset'),
			text: __(
				'Your demo goes back to the moment you saved it, by itself.',
				'vuloreset'
			),
		};
	} else if (copy) {
		state = {
			tone: 'off',
			icon: 'controls-pause',
			badge: __('Auto restore off', 'vuloreset'),
			title: __('Your setup is saved', 'vuloreset'),
			text: __(
				'Turn on automatic restore below, or restore by hand whenever you like.',
				'vuloreset'
			),
		};
	}

	const steps = [
		__('Prepare your demo', 'vuloreset'),
		__('Click Setup Done', 'vuloreset'),
		__('Choose a schedule', 'vuloreset'),
	];

	const stats = copy && [
		{
			icon: 'database',
			label: __('Setup saved', 'vuloreset'),
			value: copy.created,
			hint: sprintf(
				/* translators: 1: tables, 2: files, 3: size. */ __(
					'%1$d tables · %2$d files · %3$s',
					'vuloreset'
				),
				copy.tables,
				copy.files,
				copy.size
			),
		},
		{
			icon: 'backup',
			label: __('Last restore', 'vuloreset'),
			value: status.reset || __('Not yet', 'vuloreset'),
			hint: '',
		},
		{
			icon: 'clock',
			label: __('Next restore', 'vuloreset'),
			value: status.next || __('Not scheduled', 'vuloreset'),
			hint: status.next ? status.timezone : '',
		},
	];

	return (
		<>
			<section className={`vr-card vr-hero is-${state.tone}`}>
				<div className="vr-hero-main">
					<span className="vr-hero-icon">
						<Icon name={state.icon} />
					</span>
					<div className="vr-hero-text">
						<span className="vr-badge">{state.badge}</span>
						<h2>{state.title}</h2>
						<p>{state.text}</p>
					</div>
					{!job && !confirm && (
						<div className="vr-actions">
							{copy ? (
								<>
									<button
										type="button"
										className="vr-button is-primary"
										onClick={() => setConfirm('reset')}
									>
										<Icon name="update" />
										{__('Restore Setup', 'vuloreset')}
									</button>
									<button
										type="button"
										className="vr-button"
										onClick={() => setConfirm('setup')}
									>
										<Icon name="upload" />
										{__('Update Setup', 'vuloreset')}
									</button>
								</>
							) : (
								<button
									type="button"
									className="vr-button is-primary is-large"
									onClick={() => run('setup')}
								>
									<Icon name="yes" />
									{__('Setup Done', 'vuloreset')}
								</button>
							)}
						</div>
					)}
				</div>
				{job && (
					<progress
						className="vr-progress"
						max={100}
						value={job.percent}
					/>
				)}
				{!job && !copy && (
					<ol className="vr-steps">
						{steps.map((step, index) => (
							<li
								key={step}
								className={index < 2 ? 'is-current' : ''}
							>
								<span>{index + 1}</span>
								{step}
							</li>
						))}
					</ol>
				)}
				{!job && confirm && (
					<div
						className="vr-confirm"
						role="alertdialog"
						aria-label={questions[confirm].title}
					>
						<div>
							<strong>{questions[confirm].title}</strong>
							<p>{questions[confirm].text}</p>
						</div>
						<div className="vr-actions">
							<button
								type="button"
								className="vr-button"
								onClick={() => setConfirm(null)}
							>
								{__('Cancel', 'vuloreset')}
							</button>
							<button
								type="button"
								className="vr-button is-primary"
								onClick={() => run(confirm)}
							>
								{questions[confirm].button}
							</button>
						</div>
					</div>
				)}
			</section>
			{stats && (
				<div className="vr-stats">
					{stats.map((stat) => (
						<div key={stat.label} className="vr-card vr-stat">
							<Icon name={stat.icon} />
							<div>
								<span className="vr-muted">{stat.label}</span>
								<strong>{stat.value}</strong>
								{stat.hint && (
									<span className="vr-muted">
										{stat.hint}
									</span>
								)}
							</div>
						</div>
					))}
				</div>
			)}
		</>
	);
};

export default SetupPanel;
