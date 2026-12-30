/** Currency position and separators from Settings → General; '' follows the browser's language. */
export type PriceFormat = { position: '' | 'left' | 'right' | 'left_space' | 'right_space'; thousand: string; decimal: string };

type FormatGlobals = {
	vulocartFrontendData?: { priceFormat?: PriceFormat };
	vulocartEditorData?: { priceFormat?: PriceFormat };
	vulocartLocalizer?: { price_format?: PriceFormat };
};

function priceFormat(): PriceFormat | undefined {
	const globals = window as unknown as FormatGlobals;

	return globals.vulocartFrontendData?.priceFormat ?? globals.vulocartEditorData?.priceFormat ?? globals.vulocartLocalizer?.price_format;
}

/**
 * Formats an amount for display with the browser's own currency rules ($1,234.50, €1.234,50, ¥1,235) - one
 * formatter for every storefront surface, so a price reads the same in the cart, the checkout and the receipt.
 * The store's currency position and separators replace the language's own when set. Falls back to "amount CODE"
 * for a currency code the browser doesn't know.
 */
export function formatMoney( amount: number, currency: string | null | undefined ): string {
	const value = Number( amount ) || 0;
	const format = priceFormat();

	try {
		const formatter = new Intl.NumberFormat( document.documentElement.lang || undefined, { style: 'currency', currency: currency || 'USD' } );

		if ( ! format || ( ! format.position && ! format.thousand && ! format.decimal ) ) {
			return formatter.format( value );
		}

		const parts = formatter.formatToParts( value );

		if ( ! format.position ) {
			return parts.map( ( part ) => ( 'group' === part.type && format.thousand ? format.thousand : 'decimal' === part.type && format.decimal ? format.decimal : part.value ) ).join( '' );
		}

		const symbol = parts.find( ( part ) => 'currency' === part.type )?.value.trim() ?? ( currency || '' );
		const sign = parts.some( ( part ) => 'minusSign' === part.type ) ? '-' : '';
		const number = parts
			.filter( ( part ) => [ 'integer', 'group', 'decimal', 'fraction' ].includes( part.type ) )
			.map( ( part ) => ( 'group' === part.type && format.thousand ? format.thousand : 'decimal' === part.type && format.decimal ? format.decimal : part.value ) )
			.join( '' );

		switch ( format.position ) {
			case 'right':
				return `${ sign }${ number }${ symbol }`;
			case 'right_space':
				return `${ sign }${ number } ${ symbol }`;
			case 'left_space':
				return `${ sign }${ symbol } ${ number }`;
			default:
				return `${ sign }${ symbol }${ number }`;
		}
	} catch {
		return `${ value } ${ currency ?? '' }`.trim();
	}
}
