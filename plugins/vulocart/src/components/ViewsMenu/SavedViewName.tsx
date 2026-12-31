/* eslint-disable no-unused-vars -- a parameter name in a type, not a variable. */
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { PopupComponent } from '@zyra/components';
import { ButtonInput } from '@zyra/inputs';

interface SavedViewNameProps {
	/** What the view keeps: the list's tab, filters, search. */
	description: string;
	onClose: () => void;
	onSave: ( name: string ) => void;
}

/** Asks for the name of a list's new saved view (services/savedViews keeps it). */
export function SavedViewName( { description, onClose, onSave }: SavedViewNameProps ) {
	const [ name, setName ] = useState( '' );
	const trimmed = name.trim();

	return (
		<PopupComponent
			open
			onClose={ onClose }
			width={ 26 }
			height="auto"
			position="lightbox"
			header={ { icon: 'plus', title: __( 'Save view', 'vulocart' ), description } }
			footer={
				<ButtonInput
					buttons={ [
						{ text: __( 'Cancel', 'vulocart' ), color: 'purple', onClick: onClose },
						{ text: __( 'Save view', 'vulocart' ), icon: 'check', onClick: () => onSave( trimmed ), disabled: ! trimmed },
					] }
				/>
			}
		>
			<div className="vulocart-qe">
				<label className="vulocart-qe-field">
					<span>{ __( 'View name', 'vulocart' ) }</span>
					<input
						type="text"
						autoFocus
						value={ name }
						onChange={ ( event ) => setName( event.target.value ) }
						onKeyDown={ ( event ) => {
							if ( 'Enter' === event.key && trimmed ) {
								onSave( trimmed );
							}
						} }
					/>
				</label>
			</div>
		</PopupComponent>
	);
}
