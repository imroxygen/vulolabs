import { __ } from '@wordpress/i18n';

/** The "Secure checkout" line above the steps. */
export function SecureNote() {
	return (
		<p className="vulocart-checkout-secure">
			<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
				<rect x="4" y="11" width="16" height="10" rx="2" />
				<path d="M8 11V7a4 4 0 0 1 8 0v4" />
			</svg>
			{ __( 'Secure checkout', 'vulocart' ) }
		</p>
	);
}
