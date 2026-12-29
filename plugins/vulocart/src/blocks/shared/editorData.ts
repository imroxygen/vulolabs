import { __ } from '@wordpress/i18n';

/** What Block::enqueue_editor_config() (PHP) tells the block editor, so the previews look like this store. */
export interface EditorData {
	/** The store's currency code. */
	currency: string;
	/** The site's own checkout choices (Settings → Checkout). */
	checkoutMode: string;
	checkoutSteps: string[];
	checkoutFields: string[];
	requirePhoneNumber: boolean;
	requireTermsAcceptance: boolean;
	couponsEnabled: boolean;
	/** The checkout's steps as the server lists them, a module's own included. */
	steps: Array< { id: string; label: string } >;
	paymentMethods: Array< { id: string; label: string } >;
	accountTabs: Array< { id: string; label: string; icon?: string } >;
	/** Whether the account page offers "Create an account". */
	canSignUp: boolean;
}

const FALLBACK: EditorData = {
	currency: 'USD',
	checkoutMode: 'multi_step',
	checkoutSteps: [ 'customer', 'address', 'shipping', 'payment', 'review' ],
	checkoutFields: [ 'name', 'phone', 'address_2' ],
	requirePhoneNumber: false,
	requireTermsAcceptance: false,
	couponsEnabled: false,
	steps: [],
	paymentMethods: [],
	accountTabs: [],
	canSignUp: false,
};

/** The store's data for a preview, with a sensible value for anything the server left out. */
export const editorData = (): EditorData => ( { ...FALLBACK, ...window.vulocartEditorData } );

/** The products every preview shows. Prices are in the store's currency. */
export const sampleItems = () => [
	{ title: __( 'Sample product', 'vulocart' ), price: 32 },
	{ title: __( 'Another product', 'vulocart' ), price: 18 },
];
