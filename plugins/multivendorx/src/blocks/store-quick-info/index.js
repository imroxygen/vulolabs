import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import {
	useBlockProps,
	BlockControls,
	AlignmentToolbar,
} from '@wordpress/block-editor';

// Local placeholder avatar for the editor preview - no remote request.
const PLACEHOLDER_AVATAR =
	'data:image/svg+xml;utf8,' +
	encodeURIComponent(
		'<svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 80 80"><rect width="80" height="80" fill="#dcdcde"/><circle cx="40" cy="32" r="15" fill="#a7aaad"/><path d="M12 75c2-18 17-28 28-28s26 10 28 28" fill="#a7aaad"/></svg>'
	);

registerBlockType('multivendorx/store-quick-info', {
	edit: ({ attributes, setAttributes }) => {
		const blockProps = useBlockProps({
			className: 'multivendorx-store-quick-info-block',
			style: {
				display: 'flex',
				alignItems: 'center',
				gap: '0.5rem',
			},
		});

		return (
			<>
				<BlockControls>
					<AlignmentToolbar
						value={attributes.align}
						onChange={(nextAlign) => {
							setAttributes({ align: nextAlign });
						}}
					/>
				</BlockControls>

				<div {...blockProps}>
					<div className="store-card">
						<div className="store-header">
							<div className="store-avatar">
								<img
									src={PLACEHOLDER_AVATAR}
									alt="Vendor Avatar"
								/>
							</div>
							<div className="store-info">
								<h3 className="store-name">
									{__('Store1', 'dc-woocommerce-multi-vendor')}
								</h3>
								<p className="store-email">
									{__('store@test.com', 'dc-woocommerce-multi-vendor')}
								</p>
								<div className="store-rating">
									<span className="stars">
										{__('★★★★★', 'dc-woocommerce-multi-vendor')}
									</span>
									<span className="rating-number">4.8</span>
								</div>
							</div>

							<div className="store-stats">
								<div className="stat-item">
									<div className="stat-number">5</div>
									<div className="stat-label">
										{__('Products', 'dc-woocommerce-multi-vendor')}
									</div>
								</div>
								<div className="stat-item">
									<div className="stat-number">4.8</div>
									<div className="stat-label">
										{__('Rating', 'dc-woocommerce-multi-vendor')}
									</div>
								</div>
								<div className="stat-item">
									<div className="stat-number">127</div>
									<div className="stat-label">
										{__('Sales', 'dc-woocommerce-multi-vendor')}
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</>
		);
	},

	save: () => {
		return <div id="multivendorx-store-quick-info"></div>;
	},
});
