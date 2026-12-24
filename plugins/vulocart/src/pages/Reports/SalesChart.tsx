import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { money, periodLabel, shortDate, type Interval, type Point } from './report';

/** A round number at or above the highest bar, so that the axis reads 0, half and full. */
function ceiling( value: number ): number {
	if ( value <= 0 ) {
		return 1;
	}

	const unit = 10 ** Math.floor( Math.log10( value ) );

	return ( [ 1, 2, 4, 5, 6, 8, 10 ].find( ( step ) => step * unit >= value ) ?? 10 ) * unit;
}

/** Net sales per period as bars, each in front of a wider grey one: the same days in the period before. */
export function SalesChart( { series, interval, currency, compared }: { series: Point[]; interval: Interval; currency: string; compared: boolean } ) {
	const [ hover, setHover ] = useState< number | null >( null );
	const top = ceiling( Math.max( ...series.map( ( point ) => Math.max( point.net, compared ? point.previous_net : 0 ) ), 0 ) );
	const ticks = [ ...new Set( [ 0, Math.floor( ( series.length - 1 ) / 2 ), series.length - 1 ] ) ];
	const center = ( index: number ) => ( ( index + 0.5 ) / series.length ) * 100;
	const point = null !== hover ? series[ hover ] : null;

	return (
		<figure className="vcr-chart">
			<div className="vcr-plot">
				{ [ 1, 0.5, 0 ].map( ( part ) => (
					<span key={ part } className="vcr-gridline" style={ { bottom: `${ part * 100 }%` } } aria-hidden="true">
						<span>{ money( top * part, currency, 'compact' ) }</span>
					</span>
				) ) }
				<div className="vcr-bars" role="img" aria-label={ __( 'Net sales per period. The same figures are under "All figures" below.', 'vulocart' ) } onMouseLeave={ () => setHover( null ) }>
					{ series.map( ( { date, net, previous_net: before }, index ) => (
						<div key={ date } className={ `vcr-bar${ hover === index ? ' is-hover' : '' }` } onMouseEnter={ () => setHover( index ) }>
							{ compared && before > 0 && <i style={ { height: `${ ( before / top ) * 100 }%` } } /> }
							{ net > 0 && <span style={ { height: `${ ( net / top ) * 100 }%` } } /> }
						</div>
					) ) }
					{ point && null !== hover && (
						<div className="vcr-tip" role="tooltip" style={ { left: `clamp(5rem, ${ center( hover ) }%, calc(100% - 5rem))` } }>
							<span>{ periodLabel( point.date, interval ) }</span>
							<strong>{ money( point.net, currency ) }</strong>
							<span>{ sprintf( /* translators: %d: number of orders. */ _n( '%d order', '%d orders', point.orders, 'vulocart' ), point.orders ) }</span>
							{ compared && <span>{ sprintf( /* translators: %s: amount. */ __( 'Before: %s', 'vulocart' ), money( point.previous_net, currency ) ) }</span> }
						</div>
					) }
				</div>
			</div>
			<div className="vcr-ticks" aria-hidden="true">
				{ ticks.map( ( index ) => (
					<span key={ index } style={ { left: `${ center( index ) }%` } }>
						{ 'month' === interval ? periodLabel( series[ index ].date, interval ) : shortDate( series[ index ].date ) }
					</span>
				) ) }
			</div>
		</figure>
	);
}

export default SalesChart;
