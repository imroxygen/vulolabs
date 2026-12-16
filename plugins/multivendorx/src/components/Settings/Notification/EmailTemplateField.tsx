/* global multivendorxAppLocalizer */
/**
 * The `builderform-email` settings field (Settings → Notification → Email Template Customizer).
 *
 * zyra 1.0.65 stopped registering this field type, but still ships everything it is built from
 * (`EmailBuilder` and the legacy-block adapters). This registers the same field, with the same
 * saved shape `{ emailTemplates, activeEmailTemplateId }`, so existing saved templates load as-is.
 *
 * The builder itself now opens in a popup rather than sitting inline on the settings tab, and only
 * while VuloMail is installed/active -- otherwise the tab shows the real template rendered to HTML
 * (via `renderBlocksToHTML`, in a sandboxed iframe), dimmed, with an install/activate prompt
 * floating over it, same `mvx-locked*` pattern `RegistrationFormPanel.tsx` uses.
 *
 * This diverges from CatalogX's identical copy of this file (which has no such VuloMail gate) --
 * a MultiVendorX-specific change, not one to port back there.
 */
import { useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { FIELD_REGISTRY } from '@zyra/core';
import type { FieldComponent } from '@zyra/core';
import { PopupComponent } from '@zyra/components';
import { ButtonInput } from '@zyra/inputs';
import {
	EmailBuilder,
	emailBlocksToLegacyEmailBlocks,
	legacyEmailBlocksToEmailBlocks,
	renderBlocksToHTML,
} from '@zyra/builderform';
import type {
	EmailBlock,
	EmailTemplate,
	LegacyEmailBlock,
} from '@zyra/builderform';
import '../../Popup/locked-preview.scss';

interface SavedEmailTemplate {
	id: string;
	name: string;
	previewText?: string;
	blocks: LegacyEmailBlock[];
}

interface SavedEmailTemplates {
	emailTemplates?: SavedEmailTemplate[];
	activeEmailTemplateId?: string;
}

interface EmailTemplateFieldProps {
	field?: {
		emailTemplates?: SavedEmailTemplate[];
		defaultTemplateId?: string;
		/** Tags the "Insert a tag" menu offers, inserted as written, e.g. `{customer_name}`. */
		availablePlaceholder?: string[];
		/**
		 * Unit of the numbers in the saved block styles. EmailBuilder works in px; 'rem' is for a
		 * plugin whose email renderer writes numbers as rem (CatalogX Pro's EmailHTMLConverter).
		 */
		styleUnit?: 'px' | 'rem';
	};
	value?: SavedEmailTemplates;
	onChange: (value: SavedEmailTemplates) => void;
}

const PX_PER_REM = 16;

// Not lengths: a font weight, and a line height EmailBuilder reads as a multiplier.
const UNSCALED_STYLE_KEYS = ['fontWeight', 'lineHeight'];

/**
 * Rescales every numeric length in the blocks' styles, and their columns'.
 *
 * @param blocks Legacy email blocks.
 * @param factor Multiplier, e.g. 16 for rem → px.
 */
const scaleBlockStyles = (
	blocks: LegacyEmailBlock[],
	factor: number
): LegacyEmailBlock[] =>
	blocks.map((block) => ({
		...block,
		style: block.style
			? Object.fromEntries(
					Object.entries(block.style).map(([key, styleValue]) => [
						key,
						typeof styleValue === 'number' &&
						!UNSCALED_STYLE_KEYS.includes(key)
							? Math.round(styleValue * factor * 1000) / 1000
							: styleValue,
					])
				)
			: block.style,
		columns: block.columns?.map((column) =>
			scaleBlockStyles(column, factor)
		),
	}));

const EmailTemplateField = ({
	field,
	value,
	onChange,
}: EmailTemplateFieldProps) => {
	const saved = value || {};
	const toBuilderUnits = field?.styleUnit === 'rem' ? PX_PER_REM : 1;
	const toBuilderBlocks = (blocks: LegacyEmailBlock[] = []) =>
		legacyEmailBlocksToEmailBlocks(
			scaleBlockStyles(blocks, toBuilderUnits)
		);

	// The field's own templates are the base; anything saved overrides the template with its id.
	const [emailTemplates, setEmailTemplates] = useState<SavedEmailTemplate[]>(
		() => {
			if (field?.emailTemplates?.length) {
				return field.emailTemplates.map((template) => ({
					...template,
					...saved.emailTemplates?.find(
						(savedTemplate) => savedTemplate.id === template.id
					),
				}));
			}
			return saved.emailTemplates || [];
		}
	);

	const latestTemplates = useRef(emailTemplates);

	const [activeTemplateId, setActiveTemplateId] = useState(
		saved.activeEmailTemplateId ||
			field?.defaultTemplateId ||
			emailTemplates[0]?.id
	);

	const activeTemplate =
		emailTemplates.find((template) => template.id === activeTemplateId) ||
		emailTemplates[0];

	const [open, setOpen] = useState(false);
	const [previewHeight, setPreviewHeight] = useState(240);
	const previewFrame = useRef<HTMLIFrameElement>(null);

	if (!activeTemplate) {
		return null;
	}

	const fitPreviewHeight = () => {
		const doc = previewFrame.current?.contentDocument;

		if (doc?.body) {
			setPreviewHeight(doc.documentElement.scrollHeight + 8);
		}
	};

	// Without tags of its own, EmailBuilder offers its built-in ones.
	const mergeTags = field?.availablePlaceholder?.length
		? field.availablePlaceholder.map((token) => ({
				token,
				label: token.replace(/[{}[\]]/g, '').replace(/_/g, ' '),
			}))
		: undefined;

	const builderTemplates: EmailTemplate[] = emailTemplates.map(
		(template) => ({
			id: template.id,
			name: template.name,
			previewText: template.previewText,
			blocks: toBuilderBlocks(template.blocks),
		})
	);

	const saveActiveTemplateBlocks = (blocks: EmailBlock[]) => {
		// zyra 1.0.65's EmailBuilder calls onChange from inside its own state updater, i.e. while it renders;
		// updating this field (and the settings form) right there is "setState while rendering a different
		// component". Defer it until that render is done.
		queueMicrotask(() => {
			const legacyBlocks = scaleBlockStyles(
				emailBlocksToLegacyEmailBlocks(blocks),
				1 / toBuilderUnits
			);
			// Read from the ref: two changes in one tick each build on the one before.
			const updated = latestTemplates.current.map((template) =>
				template.id === activeTemplateId
					? { ...template, blocks: legacyBlocks }
					: template
			);
			latestTemplates.current = updated;
			setEmailTemplates(updated);
			onChange({
				emailTemplates: updated,
				activeEmailTemplateId: activeTemplateId,
			});
		});
	};

	const selectTemplate = (id: string) => {
		setActiveTemplateId(id);
		onChange({
			emailTemplates: latestTemplates.current,
			activeEmailTemplateId: id,
		});
	};

	const installed = multivendorxAppLocalizer.vulomail?.installed;

	// The real template, rendered to static HTML -- the same preview either way; only the wrapper
	// (dimmed + locked, or plain) and what sits below/over it differ.
	const previewHtml = renderBlocksToHTML(activeTemplate.blocks);
	const previewDocument = `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>html,body{margin:0;padding:0;background:transparent;font-family:${
		window.getComputedStyle(window.document.body).fontFamily ||
		'sans-serif'
	}}body{padding:1rem}</style></head><body>${previewHtml}</body></html>`;

	const previewFrameEl = (
		<iframe
			ref={previewFrame}
			title={__('Email template preview', 'dc-woocommerce-multi-vendor')}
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
	);

	if (!installed) {
		// No button/popup to click through -- the real template preview and the install prompt are
		// both shown directly on the tab, same `mvx-locked*` dimmed-preview-plus-floating-card
		// pattern `RegistrationFormPanel.tsx` uses.
		return (
			<div className="mvx-locked" style={{ minHeight: '20rem' }}>
				<div
					className="mvx-locked-preview"
					style={{ maxHeight: '20rem' }}
					aria-hidden="true"
					{...({ inert: '' } as Record<string, unknown>)}
				>
					{previewFrameEl}
				</div>

				<div className="mvx-locked-overlay">
					<div className="mvx-locked-card">
						<span className="mvx-locked-icon" aria-hidden="true">
							<i className="adminfont-form" />
						</span>
						<h2>
							{__(
								'Make this email sound like your marketplace',
								'dc-woocommerce-multi-vendor'
							)}
						</h2>
						<p>
							{__(
								'This is the stock wording every new vendor and buyer sees. Install VuloMail to drag in your logo, brand colors and own copy, block by block, instead of a generic notification.',
								'dc-woocommerce-multi-vendor'
							)}
						</p>
						<div className="mvx-locked-actions">
							<a
								className="mvx-locked-button"
								href={multivendorxAppLocalizer.vulomail?.plugin_url}
							>
								{multivendorxAppLocalizer.vulomail?.can_activate
									? __('Activate VuloMail', 'dc-woocommerce-multi-vendor')
									: __('Install VuloMail for free', 'dc-woocommerce-multi-vendor')}
							</a>
							<a
								className="mvx-locked-link"
								href="https://wordpress.org/plugins/vulomail/"
								target="_blank"
								rel="noopener noreferrer"
							>
								{__('See what it adds', 'dc-woocommerce-multi-vendor')}
							</a>
						</div>
					</div>
				</div>
			</div>
		);
	}

	return (
		<>
			<div className="mvx-email-preview-frame">{previewFrameEl}</div>

			<ButtonInput
				buttons={{
					text: __('Customize email template', 'dc-woocommerce-multi-vendor'),
					icon: 'edit',
					color: 'purple-bg',
					onClick: () => setOpen(true),
				}}
			/>

			{open && (
				<PopupComponent
					open={open}
					onClose={() => setOpen(false)}
					width="90%"
					height="90%"
					className="popup-drawer"
					header={{
						icon: 'email',
						title: __('Customize email template', 'dc-woocommerce-multi-vendor'),
					}}
				>
					<EmailBuilder
						key={activeTemplateId}
						value={toBuilderBlocks(activeTemplate.blocks)}
						onChange={saveActiveTemplateBlocks}
						templates={builderTemplates}
						activeTemplateId={activeTemplateId}
						onTemplateSelect={selectTemplate}
						mergeTags={mergeTags}
					/>
				</PopupComponent>
			)}
		</>
	);
};

const EmailTemplateFieldComponent: FieldComponent = {
	render: EmailTemplateField,
};

Object.assign(FIELD_REGISTRY, {
	'builderform-email': EmailTemplateFieldComponent,
});

export default EmailTemplateFieldComponent;
