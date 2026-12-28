/* global vulocartLocalizer */
import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import { CardComponent } from '@zyra/components';
import ProSample, { proLocked } from '../../components/Popup/ProSample';
import { ProModuleHint } from './ProModuleHint';

const choices = ( labels: string[], selected: string ) => (
	<div className="vulocart-booking-choices">
		{ labels.map( ( label ) => (
			<span key={ label } className={ `vulocart-booking-choice${ label === selected ? ' is-selected' : '' }` }>
				{ label }
			</span>
		) ) }
	</div>
);

const answers = ( options: Array< [ string, string ] > ) => (
	<div className="vulocart-booking-cards">
		{ options.map( ( [ title, text ], index ) => (
			<div key={ title } className={ `vulocart-booking-card${ 0 === index ? ' is-selected' : '' }` }>
				<strong>{ title }</strong>
				<span>{ text }</span>
			</div>
		) ) }
	</div>
);

/** The questions with made-up answers: text only, nothing to fill in and nothing saved. */
function sampleSteps( subtype: string ): Array< { title: string; body: ReactNode } > {
	const first =
		'event' === subtype
			? [
					{ title: __( 'When and where is it?', 'vulocart' ), body: <p className="vulocart-booking-sample-line">{ __( 'Saturday at the Town Hall', 'vulocart' ) }</p> },
					{ title: __( 'How many tickets are there?', 'vulocart' ), body: choices( [ __( 'Unlimited', 'vulocart' ), __( 'A set number', 'vulocart' ) ], __( 'Unlimited', 'vulocart' ) ) },
			  ]
			: [
					{
						title: __( 'How long is each booking?', 'vulocart' ),
						body: choices( [ __( '30 minutes', 'vulocart' ), __( '45 minutes', 'vulocart' ), __( '1 hour', 'vulocart' ), __( '2 hours', 'vulocart' ) ], __( '1 hour', 'vulocart' ) ),
					},
					{ title: __( 'How far ahead can customers book?', 'vulocart' ), body: <p className="vulocart-booking-sample-line">{ __( 'At least 2 hours before it starts, and up to 2 months in advance', 'vulocart' ) }</p> },
			  ];

	return [
		...first,
		{
			title: __( 'Do you want to approve each booking?', 'vulocart' ),
			body: answers( [
				[ __( 'No, confirm automatically', 'vulocart' ), __( 'The booking is confirmed as soon as it is paid.', 'vulocart' ) ],
				[ __( 'Yes, I approve them', 'vulocart' ), __( 'Paid bookings wait until you confirm them.', 'vulocart' ) ],
			] ),
		},
	];
}

/**
 * What a Booking product shows where its Booking Details card goes, while the Bookings module (VuloCart Pro) is not
 * there to supply it (`vulocart_product_type_details`): a sample of the card that opens the Pro popup, or, with Pro
 * active, the switch that turns the module on.
 */
export function BookingDetailsSample( { subtype }: { subtype: string } ) {
	// The module is on; its script is about to supply the card.
	if ( vulocartLocalizer.active_modules.includes( 'bookings' ) ) {
		return null;
	}

	const title = __( 'Booking Details', 'vulocart' );
	const adds = __( 'It adds the date and time picker on the product page, your opening hours, and staff or rooms.', 'vulocart' );

	if ( ! proLocked() ) {
		return (
			<CardComponent titleIcon="calendar" title={ title }>
				<ProModuleHint module="bookings" title={ __( 'Turn on Bookings to take bookings', 'vulocart' ) } description={ adds } />
			</CardComponent>
		);
	}

	return (
		<CardComponent titleIcon="calendar" title={ title } desc={ 'event' === subtype ? __( 'The date and place, the number of tickets, and who approves a booking.', 'vulocart' ) : __( 'How long a booking is, how far ahead customers can book, and who approves it.', 'vulocart' ) }>
			<ProSample
				feature={ {
					title: __( 'Bookings', 'vulocart' ),
					description: __( 'Sell appointments, classes and event tickets. Customers pick a free time on the product page.', 'vulocart' ),
					icon: 'calendar',
				} }
				text={ __( 'Taking bookings is part of VuloCart Pro.', 'vulocart' ) }
				cta={ __( 'Unlock Bookings', 'vulocart' ) }
			>
				<div className="vulocart-booking-details is-sample">
					{ sampleSteps( subtype ).map( ( step, index ) => (
						<section key={ step.title } className="vulocart-booking-step">
							<div className="vulocart-booking-step__head">
								<span className="vulocart-booking-step__number">{ index + 1 }</span>
								<div>
									<h4>{ step.title }</h4>
								</div>
							</div>
							{ step.body }
						</section>
					) ) }
				</div>
			</ProSample>
		</CardComponent>
	);
}
