/**
 * Named views of a list, such as "Low stock", kept in the browser: a view is a bookmark of this admin's own tab, filters
 * and search, not something the store shares.
 *
 * @param key Where the list keeps its views in localStorage.
 */
export const viewStore = < View >( key: string ) => ( {
	load(): View[] {
		try {
			const raw = window.localStorage.getItem( key );

			return raw ? JSON.parse( raw ) : [];
		} catch {
			return [];
		}
	},
	save( views: View[] ) {
		try {
			window.localStorage.setItem( key, JSON.stringify( views ) );
		} catch {
			// Storage is off or full: the views are gone after a reload, which is not worth an error.
		}
	},
} );
