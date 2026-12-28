import { __ } from '@wordpress/i18n';
import { PopupComponent } from '@zyra/components';
import { ButtonInput } from '@zyra/inputs';

interface ConfirmPopupProps {
	open: boolean;
	title: string;
	message: string;
	confirmText?: string;
	/** Icon of the confirm button; a bin by default. */
	confirmIcon?: string;
	/** Text of the other button, when "Cancel" could be misread. */
	cancelText?: string;
	onConfirm: () => void;
	onCancel: () => void;
}

/**
 * Lightbox confirmation, used instead of `window.confirm()`. It uses the shared popup markup and classes.
 */
export function ConfirmPopup( { open, title, message, confirmText, confirmIcon = 'delete', cancelText, onConfirm, onCancel }: ConfirmPopupProps ) {
	return (
		<PopupComponent position="lightbox" open={ open } onClose={ onCancel } width={ 31.25 } height="auto">
			<div className="popup-confirm">
				<i className="popup-icon adminfont-suspended admin-badge zyra-red"></i>
				<div className="title">{ title }</div>
				<div className="desc">{ message }</div>
				<ButtonInput
					position="center"
					buttons={ [
						{ icon: 'close', text: cancelText ?? __( 'Cancel', 'vulocart' ), color: 'red', onClick: onCancel },
						{ icon: confirmIcon, text: confirmText ?? __( 'Delete', 'vulocart' ), onClick: onConfirm },
					] }
				/>
			</div>
		</PopupComponent>
	);
}

export default ConfirmPopup;
