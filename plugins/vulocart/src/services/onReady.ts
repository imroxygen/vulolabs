/**
 * Runs a block's mount function once the document is parsed - now, if it already is.
 *
 * A block's `viewScript` is a module, so the browser may run it after `DOMContentLoaded` has already fired: a bare
 * `addEventListener( 'DOMContentLoaded' )` then never runs and the block renders nothing at all. That is how the
 * checkout and the account page came up blank on a slow chunk, intermittently and on any theme.
 *
 * @param mount What to run.
 */
export function onReady( mount: () => void ): void {
	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', mount, { once: true } );

		return;
	}

	mount();
}
