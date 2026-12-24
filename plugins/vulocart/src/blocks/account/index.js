import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import { useBlockProps } from '@wordpress/block-editor';

registerBlockType( 'vulocart/account', {
	edit: () => {
		const blockProps = useBlockProps( {
			style: {
				border: '1px dashed #8c8f94',
				padding: '24px',
				textAlign: 'center',
				color: '#50575e',
			},
		} );

		return (
			<div { ...blockProps }>
				{ __( 'VuloCart Customer Account - orders, downloads and addresses for the signed-in customer.', 'vulocart' ) }
			</div>
		);
	},

	save: () => {
		const blockProps = useBlockProps.save();

		return (
			<div { ...blockProps }>
				<div className="vulocart-account-block"></div>
			</div>
		);
	},
} );
