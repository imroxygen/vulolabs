import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { Disabled } from '@wordpress/components';
import { TrackingForm } from './TrackingForm';

registerBlockType( 'vulocart/order-tracking', {
	edit: () => {
		const blockProps = useBlockProps();

		return (
			<div { ...blockProps }>
				<Disabled style={ { maxWidth: '480px' } }>
					<TrackingForm orderNumber="" accessToken="" isLoading={ false } onOrderNumber={ () => {} } onAccessToken={ () => {} } onSubmit={ () => {} } />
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
