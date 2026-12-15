/* global moowoodleAppLocalizer */
import React, { useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { EmailPreview, useVuloMailTemplatePreview } from 'zyra';
import '../../Popup/locked-preview.scss';

/** Sample values so the admin preview reads like a real enrollment instead of raw `{tag}` placeholders. */
const demoTags = {
	'{site_title}': __('Sample Academy', 'moowoodle'),
	'{first_name}': __('Jane', 'moowoodle'),
	'{site_url}': 'https://example.com',
	'{username}': 'jane.doe',
	'{password_reset_notice}': '',
	'{courses}': __('Introduction to WordPress', 'moowoodle'),
	'{my_courses_url}': 'https://example.com/my-courses',
	'{support_email}': 'support@example.com',
};

const substituteDemoTags = (text: string): string =>
	Object.entries(demoTags).reduce(
		(withTags, [tag, value]) => withTags.split(tag).join(value),
		text
	);

/** Settings → Email Customizer → Enrollment: a preview of the VuloMail-managed enrollment email. */
const EnrollmentEmailPanel: React.FC = () => {
	const loadErrorMessage = __('The email could not be loaded.', 'moowoodle');
	const { data, error } = useVuloMailTemplatePreview(
		moowoodleAppLocalizer.apiUrl,
		moowoodleAppLocalizer.nonce,
		moowoodleAppLocalizer.vulomail.template_name,
		moowoodleAppLocalizer.vulomail.installed && moowoodleAppLocalizer.vulomail.available,
		demoTags,
		loadErrorMessage
	);

	const [previewHeight, setPreviewHeight] = useState(240);
	const previewFrame = useRef<HTMLIFrameElement>(null);

	const fitPreviewHeight = () => {
		const doc = previewFrame.current?.contentDocument;

		if (doc?.body) {
			setPreviewHeight(doc.documentElement.scrollHeight + 8);
		}
	};

	if (!moowoodleAppLocalizer.vulomail.installed) {
		const previewHtml = substituteDemoTags(moowoodleAppLocalizer.vulomail.content);
		const previewDocument = `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>html,body{margin:0;padding:0;background:transparent;font-family:${
			window.getComputedStyle(window.document.body).fontFamily ||
			'sans-serif'
		}}body{padding:1rem}</style></head><body>${previewHtml}</body></html>`;

		return (
			<div className="mw-locked" style={{ minHeight: '20rem' }}>
				<div
					className="mw-locked-preview"
					style={{ maxHeight: '20rem' }}
					aria-hidden="true"
					{...({ inert: '' } as Record<string, unknown>)}
				>
					<iframe
						ref={previewFrame}
						title={__('Email preview', 'moowoodle')}
						sandbox="allow-same-origin"
						srcDoc={previewDocument}
						onLoad={fitPreviewHeight}
						style={{
							width: '100%',
							height: previewHeight,
							border: 0,
							display: 'block',
							pointerEvents: 'none',
							margin: '0 auto',
						}}
					/>
				</div>

				<div className="mw-locked-overlay">
					<div className="mw-locked-card">
						<span className="mw-locked-icon" aria-hidden="true">
							<i className="adminfont-mail" />
						</span>
						<h2>
							{__(
								'Personalize Your Enrollment Emails',
								'moowoodle'
							)}
						</h2>
						<p>
							{__(
								'Want to customize your student emails? Install VuloMail (Free) to add your logo, update email content, and rearrange sections to match your brand.',
								'moowoodle'
							)}
						</p>
						<div className="mw-locked-actions">
							<a
								className="mw-locked-button"
								href={moowoodleAppLocalizer.vulomail.plugin_url}
							>
								{__('Install VuloMail for free', 'moowoodle')}
							</a>
							<a
								className="mw-locked-link"
								href="https://wordpress.org/plugins/vulomail/"
								target="_blank"
								rel="noopener noreferrer"
							>
								{__('See what it adds', 'moowoodle')}
							</a>
						</div>
					</div>
				</div>
			</div>
		);
	}

	return (
		<EmailPreview
			installed={moowoodleAppLocalizer.vulomail.installed}
			pluginUrl={moowoodleAppLocalizer.vulomail.plugin_url}
			available={moowoodleAppLocalizer.vulomail.available}
			editUrl={moowoodleAppLocalizer.vulomail.edit_url}
			subject={data?.subject}
			content={data?.content}
			error={error}
			companionTitle={__('Enable VuloMail', 'moowoodle')}
			companionDesc={__(
				'This email is built with VuloMail. Activate the plugin to show it and edit it here.',
				'moowoodle'
			)}
			activateLabel={__('Activate VuloMail', 'moowoodle')}
			installLabel={__('Install VuloMail for free', 'moowoodle')}
			editLabel={__('Edit in VuloMail', 'moowoodle')}
			noticeText={__(
				'This email is editable in VuloMail. Use Edit in VuloMail to change its subject, text and layout. Changes show here after you save it there and reload this page.',
				'moowoodle'
			)}
			subjectLabel={__('Subject:', 'moowoodle')}
		/>
	);
};

export default EnrollmentEmailPanel;
