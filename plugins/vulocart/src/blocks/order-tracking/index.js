import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { Disabled } from '@wordpress/components';
import { TrackingPreview } from './TrackingForm';

registerBlockType( 'vulocart/order-tracking', {
	edit: () => {
		const blockProps = useBlockProps();

		return (
			<div { ...blockProps }>
				<Disabled>
					<TrackingPreview />
				</Disabled>
			</div>
		);
	},

	save: () => {
		const blockProps = useBlockProps.save();

		return (
			<div { ...blockProps }>
				<div className="vulocart-order-tracking-block"></div>
			</div>
		);
	},
} );
