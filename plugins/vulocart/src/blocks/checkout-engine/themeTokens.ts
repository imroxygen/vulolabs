/**
 * Reads the active theme's own default button look and hands it to the checkout as CSS variables, so the primary
 * button and every control's corner radius follow the theme without the checkout knowing which theme it is.
 * Anything the theme doesn't define (a classic theme with no button styles reads as transparent) is left alone,
 * and checkout-engine.scss's own values stay in force.
 *
 * Probes a bare, classless <button> rather than a `.wp-element-button`-classed one: core ships its own
 * `:where(.wp-element-button)` default, which can outrank a theme's real (but unlayered) `button` rule once that
 * class is present, so a classed probe can read core's generic grey instead of the theme's actual button colour
 * (confirmed on Astra). A bare button has no such collision and reflects what the theme itself renders for an
 * unstyled button.
 */
type Channels = { r: number; g: number; b: number; a: number };

const channels = ( value: string ): Channels | null => {
	const match = String( value ).match( /^rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)\s*(?:[,/]\s*([\d.]+)\s*)?\)$/ );

	return match ? { r: +match[ 1 ], g: +match[ 2 ], b: +match[ 3 ], a: undefined === match[ 4 ] ? 1 : +match[ 4 ] } : null;
};

const luminance = ( colour: Channels ): number => {
	const parts = [ colour.r, colour.g, colour.b ].map( ( value ) => {
		const channel = value / 255;

		return channel <= 0.03928 ? channel / 12.92 : Math.pow( ( channel + 0.055 ) / 1.055, 2.4 );
	} );

	return 0.2126 * parts[ 0 ] + 0.7152 * parts[ 1 ] + 0.0722 * parts[ 2 ];
};

const ratio = ( one: Channels, two: Channels ): number => {
	const a = luminance( one );
	const b = luminance( two );

	return ( Math.max( a, b ) + 0.05 ) / ( Math.min( a, b ) + 0.05 );
};

/** What the block is painted on: the nearest opaque background above it, white when every one is transparent. */
const pageColour = ( element: HTMLElement ): Channels => {
	for ( let node: HTMLElement | null = element; node; node = node.parentElement ) {
		const colour = channels( window.getComputedStyle( node ).backgroundColor );

		if ( colour && 1 === colour.a ) {
			return colour;
		}
	}

	return { r: 255, g: 255, b: 255, a: 1 };
};

export function applyThemeTokens( root: HTMLElement | null ): void {
	if ( ! root ) {
		return;
	}

	const themeButtons = document.body.classList.contains( 'vulocart-theme-buttons' );
	const probe = document.createElement( 'button' );

	probe.setAttribute( 'aria-hidden', 'true' );
	probe.style.cssText = 'position:absolute;visibility:hidden;pointer-events:none;';
	/*
	 * A theme that declares its own button (`vulocart-theme-buttons`) paints it through `.wp-element-button`, so the
	 * probe wears that class there: a bare button would carry no theme rule at all and hand back the browser's own
	 * grey and square corner - which turned Twenty Twenty-Five's step badge into a pale circle and squared every
	 * control on Twenty Twenty-Four, whose buttons are rounded. Where the theme declares no button, the probe stays
	 * bare on purpose: core's own `:root :where(.wp-element-button)` default would then be the only rule matching
	 * the class, and its grey would read as "the theme's colour" on a theme like Astra that styles `button` instead.
	 */
	if ( themeButtons ) {
		probe.className = 'wp-element-button';
	}
	root.appendChild( probe );

	const styles = window.getComputedStyle( probe );
	const background = styles.backgroundColor;
	const color = styles.color;
	const radius = styles.borderTopLeftRadius;

	root.removeChild( probe );

	const fill = channels( background );
	const label = channels( color );

	/*
	 * A fill counts as the theme's button design only if it reads as one. Storefront, Botiga, Sinatra and OceanWP
	 * paint a bare button the same near-white as the page: as the "Place order" call to action that is no button at
	 * all, so those keep this stylesheet's own accent, which is what the shop beside them uses.
	 */
	if ( fill && label && 1 === fill.a && ratio( fill, label ) >= 3 && ratio( fill, pageColour( root ) ) >= 1.5 ) {
		root.style.setProperty( '--vc-accent', background );
		root.style.setProperty( '--vc-on-accent', color );
	}

	if ( radius && '' !== radius ) {
		root.style.setProperty( '--vc-ctl', radius );
	}
}
