import { addFilter } from '@wordpress/hooks';
import type { ReactNode } from 'react';
import { CouponsPage } from './CouponsPage';

// Marketing → Coupons. src/index.tsx loads this file only while the Marketing module is on.
addFilter( 'vulocart_marketing_view', 'vulocart/coupons-page', ( previous: ReactNode, context: { view: string } ) =>
	'coupons' === context.view ? <CouponsPage /> : previous
);
