import { registerBlockType } from '@wordpress/blocks';
import { __ } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { Disabled, PanelBody, SelectControl } from '@wordpress/components';
import { AccountPreview } from './Preview';

registerBlockType( 'vulocart/account', {
	edit: () => {
		const blockProps = useBlockProps();
		const [ shownTo, setShownTo ] = useState( 'customer' );

		return (
			<>
				<InspectorControls>
					<PanelBody title={ __( 'Preview', 'vulocart' ) } initialOpen>
						<SelectControl
							label={ __( 'Show the page as', 'vulocart' ) }
							help={ __( 'Only for looking around here. Each customer sees their own orders on the page.', 'vulocart' ) }
							value={ shownTo }
							options={ [
								{ label: __( 'A signed-in customer', 'vulocart' ), value: 'customer' },
								{ label: __( 'A visitor who is not signed in', 'vulocart' ), value: 'guest' },
							] }
							onChange={ setShownTo }
						/>
					</PanelBody>
				</InspectorControls>
				<div { ...blockProps }>
					<Disabled>
						<AccountPreview asGuest={ 'guest' === shownTo } />
					</Disabled>
				</div>
			</>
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
