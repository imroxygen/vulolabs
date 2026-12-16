/* global catalogxAppLocalizer */
import React, { useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { EmailPreview, useVuloMailTemplatePreview } from 'zyra';
import ShowProPopup from '../../Popup/Popup';
import '../../Popup/locked-preview.scss';

/** Sample values so the admin preview reads like a real wholesale email instead of raw `{tag}` placeholders. */
const demoTags = {
	'{user_name}': __('Jane Doe', 'woocommerce-catalog-enquiry'),
	'{site_title}': __('Your Store', 'woocommerce-catalog-enquiry'),
};

const substituteDemoTags = (text: string): string =>
	Object.entries(demoTags).reduce(
		(withTags, [tag, value]) => withTags.split(tag).join(value),
		text
	);

/** Settings → Email Customizer → Wholesale: a preview of the VuloMail-managed wholesale registration email. */
const WholesaleEmailPanel: React.FC = () => {
	const loadErrorMessage = __('The email could not be loaded.', 'woocommerce-catalog-enquiry');
	const wholesale = catalogxAppLocalizer.vulomail_wholesale_registration;

	// Hooks must run unconditionally -- call it with install flags false (a no-op fetch) when
	// there's nothing to preview yet (no license, or the field isn't localized for a free site).
	const { data, error } = useVuloMailTemplatePreview(
		catalogxAppLocalizer.apiUrl,
		catalogxAppLocalizer.nonce,
		wholesale?.template_name ?? '',
		Boolean(wholesale?.installed && wholesale?.available),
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

	if (!catalogxAppLocalizer.is_data_populated || !wholesale) {
		return (
			<ShowProPopup
				feature={{
					title: __('Wholesale email customizer', 'woocommerce-catalog-enquiry'),
					description: __(
						'Build and customize the wholesale registration email with VuloMail.',
						'woocommerce-catalog-enquiry'
					),
					icon: 'wholesale',
				}}
			/>
		);
	}

	if (!wholesale.installed) {
		const previewHtml = substituteDemoTags(wholesale.content);
		const previewDocument = `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>html,body{margin:0;padding:0;background:transparent;font-family:${
			window.getComputedStyle(window.document.body).fontFamily ||
			'sans-serif'
		}}body{padding:1rem}</style></head><body>${previewHtml}</body></html>`;

		return (
			<div className="cx-locked" style={{ minHeight: '20rem' }}>
				<div
					className="cx-locked-preview"
					style={{ maxHeight: '20rem' }}
					aria-hidden="true"
					{...({ inert: '' } as Record<string, unknown>)}
				>
					<iframe
						ref={previewFrame}
						title={__('Email preview', 'woocommerce-catalog-enquiry')}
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

				<div className="cx-locked-overlay">
					<div className="cx-locked-card">
						<span className="cx-locked-icon" aria-hidden="true">
							<i className="adminfont-form" />
						</span>
						<h2>{__('Enable VuloMail', 'woocommerce-catalog-enquiry')}</h2>
						<p>
							{__(
								'This email is built with VuloMail. Activate the plugin to show it and edit it here.',
								'woocommerce-catalog-enquiry'
							)}
						</p>
						<div className="cx-locked-actions">
							<a className="cx-locked-button" href={wholesale.plugin_url}>
								{__('Install VuloMail for free', 'woocommerce-catalog-enquiry')}
							</a>
							<a
								className="cx-locked-link"
								href="https://wordpress.org/plugins/vulomail/"
								target="_blank"
								rel="noopener noreferrer"
							>
								{__('Learn more', 'woocommerce-catalog-enquiry')}
							</a>
						</div>
					</div>
				</div>
			</div>
		);
	}

	return (
		<EmailPreview
			installed={wholesale.installed}
			pluginUrl={wholesale.plugin_url}
			available={wholesale.available}
			editUrl={wholesale.edit_url}
			subject={data?.subject}
			content={data?.content}
			error={error}
			companionTitle={__('Enable VuloMail', 'woocommerce-catalog-enquiry')}
			companionDesc={__(
				'This email is built with VuloMail. Activate the plugin to show it and edit it here.',
				'woocommerce-catalog-enquiry'
			)}
			activateLabel={__('Activate VuloMail', 'woocommerce-catalog-enquiry')}
			installLabel={__('Install VuloMail for free', 'woocommerce-catalog-enquiry')}
			editLabel={__('Edit in VuloMail', 'woocommerce-catalog-enquiry')}
			noticeText={__(
				'This email is editable in VuloMail. Use Edit in VuloMail to change its subject, text and layout. Changes show here after you save it there and reload this page.',
				'woocommerce-catalog-enquiry'
			)}
			subjectLabel={__('Subject:', 'woocommerce-catalog-enquiry')}
		/>
	);
};

export default WholesaleEmailPanel;
