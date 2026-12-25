import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';

interface StepActionsProps {
	mode: string;
	isFirstStep: boolean;
	goBack: () => void;
	/** The step's own button. */
	children: ReactNode;
}

/** The buttons under a checkout step: Back, when the steps come one by one, and the step's own. */
export function StepActions( { mode, isFirstStep, goBack, children }: StepActionsProps ) {
	return (
		<div className="vulocart-checkout-step-actions">
			{ 'multi_step' === mode && ! isFirstStep && (
				<button type="button" className="is-secondary" onClick={ goBack }>
					{ __( 'Back', 'vulocart' ) }
				</button>
			) }
			{ children }
		</div>
	);
}

/** Goes on to the next step. */
export function ContinueButton( { onClick, disabled }: { onClick: () => void; disabled?: boolean } ) {
	return (
		<button type="button" className="is-primary wp-element-button" disabled={ disabled } onClick={ onClick }>
			{ __( 'Continue', 'vulocart' ) }
		</button>
	);
}
