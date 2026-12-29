/**
 * Client-side CSV export for a zyra `TableCard` - a real, working
 * reference implementation for `TableCard`'s
 * `onSelectCsvDownloadApply`/`buttonActions` props. Ported
 * rather than imported since it's plugin-local, not part of `zyra`'s own
 * exports.
 */
export function downloadCSV(
	headers: Record< string, { label?: string; csvDisplay?: boolean } >,
	rows: Array< Record< string, unknown > >,
	filename: string = 'export.csv'
) {
	if ( ! rows || rows.length === 0 ) {
		return;
	}

	const csvColumns = Object.entries( headers )
		.filter( ( [ , header ] ) => header.csvDisplay !== false )
		.map( ( [ key, header ] ) => ( { key, label: header.label } ) );

	const csvRows = [ csvColumns.map( ( column ) => `"${ column.label }"` ).join( ',' ) ];

	rows.forEach( ( row ) => {
		const rowData = csvColumns
			.map( ( column ) => {
				const value = row[ column.key ];
				return `"${ value != null ? value : '' }"`;
			} )
			.join( ',' );
		csvRows.push( rowData );
	} );

	const csvContent = csvRows.join( '\n' );
	const blob = new Blob( [ csvContent ], { type: 'text/csv;charset=utf-8;' } );
	const url = URL.createObjectURL( blob );
	const link = document.createElement( 'a' );
	link.href = url;
	link.setAttribute( 'download', filename );
	document.body.appendChild( link );
	link.click();
	document.body.removeChild( link );
	URL.revokeObjectURL( url );
}
