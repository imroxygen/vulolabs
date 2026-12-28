/* global vuloresetAppLocalizer */
import { useEffect, useRef, useState } from 'react';
import { __, sprintf } from '@wordpress/i18n';
import { NoticeManager } from '@zyra/components';
import Icon from './Icon';
import SetupPanel from './SetupPanel';
import SiteReset from './SiteReset';
import type { Settings as Values, StatusProps } from './useStatus';

const INTERVALS = [
	['hourly', __('Every hour', 'vuloreset')],
	['six_hours', __('Every 6 hours', 'vuloreset')],
	['daily', __('Daily', 'vuloreset')],
	['weekly', __('Weekly', 'vuloreset')],
	['custom', __('Custom', 'vuloreset')],
];

const WEEKDAYS = [
	__('Sunday', 'vuloreset'),
	__('Monday', 'vuloreset'),
	__('Tuesday', 'vuloreset'),
	__('Wednesday', 'vuloreset'),
	__('Thursday', 'vuloreset'),
	__('Friday', 'vuloreset'),
	__('Saturday', 'vuloreset'),
];

interface ToggleProps {
	id: string;
	label: string;
	desc: string;
	checked: boolean;
	// eslint-disable-next-line no-unused-vars
	onChange: (checked: boolean) => void;
}

/** An on/off setting: what it is on the left, the switch on the right. */
const Toggle = ({ id, label, desc, checked, onChange }: ToggleProps) => (
	<label className="vr-toggle" htmlFor={`vuloreset-${id}`}>
		<span>
			<strong>{label}</strong>
			<span className="vr-muted">{desc}</span>
		</span>
		<input
			id={`vuloreset-${id}`}
			type="checkbox"
			role="switch"
			checked={checked}
			onChange={(e) => onChange(e.target.checked)}
		/>
		<span className="vr-switch" aria-hidden="true" />
	</label>
);

/** The plugin's one screen: the saved setup, then when to reset and what. */
const Settings = (props: StatusProps) => {
	const { status, error, busy, send } = props;
	const [values, setValues] = useState<Values | null>(null);
	const pending = useRef<Partial<Values>>({});
	const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

	useEffect(() => {
		if (status && !values) {
			setValues(status.settings);
		}
	}, [status, values]);

	const save = async () => {
		const patch = pending.current;

		pending.current = {};

		const result = await send('settings', patch);

		NoticeManager.add({
			uniqueKey: 'vuloreset-settings',
			type: result ? 'success' : 'error',
			position: 'float',
			message: result
				? __('Settings saved.', 'vuloreset')
				: __('Settings could not be saved.', 'vuloreset'),
		});

		// Show what the server made of it, unless something else changed in the meantime.
		if (result && 0 === Object.keys(pending.current).length) {
			setValues(result.settings);
		}
	};

	// There is no Save button: a change is saved a moment after it is made, as in the other VuloLabs plugins.
	const set = (patch: Partial<Values>) => {
		setValues((current: Values | null) =>
			current ? { ...current, ...patch } : current
		);
		pending.current = { ...pending.current, ...patch };

		if (timer.current) {
			clearTimeout(timer.current);
		}

		timer.current = setTimeout(save, 600);
	};

	const timed = 'daily' === values?.interval || 'weekly' === values?.interval;

	const tips = [
		__(
			'To change the demo later: Restore Setup, make your change, then Update Setup.',
			'vuloreset'
		),
		__(
			'Plugins and themes are restored too: ones added later are removed, updates are undone.',
			'vuloreset'
		),
		__(
			'A restore runs when someone visits the site, so it can be a little late.',
			'vuloreset'
		),
		__('This is not a backup. Use it on demo sites only.', 'vuloreset'),
	];

	return (
		<div className="vr-page">
			<header className="vr-title">
				<h1>{__('Demo reset', 'vuloreset')}</h1>
				<p className="vr-muted">
					{__(
						'Save your finished demo once, then choose when VuloReset puts it back.',
						'vuloreset'
					)}
				</p>
			</header>

			{error && (
				<div className="vr-alert is-error" role="alert">
					<Icon name="warning" />
					{error}
				</div>
			)}
			{!busy && status?.last && !status.last.ok && (
				<div className="vr-alert is-error">
					<Icon name="warning" />
					{sprintf(
						/* translators: 1: date and time, 2: error message. */ __(
							'The last attempt failed on %1$s: %2$s',
							'vuloreset'
						),
						status.last.time,
						status.last.message
					)}
				</div>
			)}
			{status?.cron_off && (
				<div className="vr-alert">
					<Icon name="info" />
					{__(
						'WP-Cron is turned off on this site. Automatic resets only happen if your server runs wp-cron.php.',
						'vuloreset'
					)}
				</div>
			)}

			<SetupPanel {...props} />

			{values && (
				<div className="vr-columns">
					<section className="vr-card">
						<div className="vr-card-head">
							<h3>{__('Schedule', 'vuloreset')}</h3>
						</div>
						<div className="vr-card-body">
							<Toggle
								id="auto_reset"
								label={__('Restore automatically', 'vuloreset')}
								desc={__(
									'Put the saved setup back on a timer.',
									'vuloreset'
								)}
								checked={values.auto_reset}
								onChange={(auto_reset) => set({ auto_reset })}
							/>

							<fieldset
								className="vr-group"
								disabled={!values.auto_reset}
							>
								<legend>{__('How often', 'vuloreset')}</legend>
								<div className="vr-segments">
									{INTERVALS.map(([value, label]) => (
										<label
											key={value}
											className={
												values.interval === value
													? 'is-selected'
													: ''
											}
										>
											<input
												type="radio"
												name="vuloreset-interval"
												value={value}
												checked={
													values.interval === value
												}
												onChange={() =>
													set({ interval: value })
												}
											/>
											{label}
										</label>
									))}
								</div>
								<div className="vr-fields">
									{'custom' === values.interval && (
										<label htmlFor="vuloreset-hours">
											{__(
												'Hours between restores',
												'vuloreset'
											)}
											<input
												id="vuloreset-hours"
												type="number"
												min={1}
												max={720}
												value={values.custom_hours}
												onChange={(e) =>
													set({
														custom_hours: Number(
															e.target.value
														),
													})
												}
											/>
										</label>
									)}
									{'weekly' === values.interval && (
										<label htmlFor="vuloreset-weekday">
											{__('Day', 'vuloreset')}
											<select
												id="vuloreset-weekday"
												value={values.weekday}
												onChange={(e) =>
													set({
														weekday: Number(
															e.target.value
														),
													})
												}
											>
												{WEEKDAYS.map(
													(label, value) => (
														<option
															key={label}
															value={value}
														>
															{label}
														</option>
													)
												)}
											</select>
										</label>
									)}
									{timed && (
										<label htmlFor="vuloreset-time">
											{sprintf(
												/* translators: %s: timezone name. */ __(
													'Time (%s)',
													'vuloreset'
												),
												status?.timezone ?? ''
											)}
											<input
												id="vuloreset-time"
												type="time"
												value={values.time}
												onChange={(e) =>
													set({
														time: e.target.value,
													})
												}
											/>
										</label>
									)}
								</div>
							</fieldset>
						</div>
					</section>

					<aside className="vr-card">
						<div className="vr-card-head">
							<h3>{__('Good to know', 'vuloreset')}</h3>
						</div>
						<ul className="vr-card-body vr-tips">
							{tips.map((tip) => (
								<li key={tip}>
									<Icon name="yes" />
									{tip}
								</li>
							))}
						</ul>
					</aside>
				</div>
			)}

			<section className="vr-card">
				<div className="vr-card-head">
					<h3>{__('Download full site', 'vuloreset')}</h3>
				</div>
				<div className="vr-card-body">
					<p>
						{__(
							'One zip with WordPress, plugins, themes, uploads and the database, as the site is now. For a clean demo, click Restore Setup first.',
							'vuloreset'
						)}
					</p>
					<p className="vr-muted">
						{__(
							'To run it elsewhere: unzip into an empty folder on your server, open its address and enter an empty database and your admin login. Keep the zip private: it holds all users and data.',
							'vuloreset'
						)}
					</p>
					<a
						className="vr-button is-primary"
						href={vuloresetAppLocalizer.downloadUrl}
					>
						{__('Download zip', 'vuloreset')}
					</a>
				</div>
			</section>

			{status && <SiteReset {...props} />}
		</div>
	);
};

export default Settings;
