import { AccountBox, GuestCards } from '../account/parts';

interface TrackingFormProps {
	orderNumber: string;
	accessToken: string;
	isLoading?: boolean;
	error?: string | null;
	onOrderNumber?: ( value: string ) => void;
	onAccessToken?: ( value: string ) => void;
	onSubmit?: () => void;
}

/** The account page's "Find an order" card on its own. Nothing here asks the server, so the editor can show it too. */
export function TrackingForm( { orderNumber, accessToken, isLoading, error, onOrderNumber, onAccessToken, onSubmit }: TrackingFormProps ) {
	return (
		<div style={ { maxWidth: '32rem' } }>
			<GuestCards number={ orderNumber } token={ accessToken } busy={ isLoading } error={ error } onNumber={ onOrderNumber } onToken={ onAccessToken } onFind={ onSubmit } />
		</div>
	);
}

/** The empty form, for the block editor. */
export function TrackingPreview() {
	return (
		<AccountBox>
			<TrackingForm orderNumber="" accessToken="" />
		</AccountBox>
	);
}
