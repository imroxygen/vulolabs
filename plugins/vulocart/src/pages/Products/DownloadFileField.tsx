/* global vulocartLocalizer */
import { useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import { TextInput } from '@zyra/inputs';
import { errorMessageOf, showErrorToast, showToast } from '../../lib/rest-errors';

/** Scheme of a file stored in the private downloads folder (modules/Downloads/Application/PrivateFiles.php). */
const PRIVATE_SCHEME = 'vulocart-private://';

/**
 * A digital product's file: upload it (kept in a folder closed to direct requests, `POST /downloads/upload`) or paste
 * a link. Either way buyers only ever see their own download link, which counts downloads and expires.
 */
export function DownloadFileField( { value, onChange }: { value: string; onChange: ( value: string ) => void } ) {
	const input = useRef< HTMLInputElement >( null );
	const [ uploading, setUploading ] = useState( false );
	const isPrivate = value.startsWith( PRIVATE_SCHEME );
	const fileName = isPrivate ? value.split( '/' ).pop() ?? '' : '';

	const upload = ( file: File ) => {
		const body = new FormData();
		body.append( 'file', file );
		setUploading( true );

		axios
			.post< { ref: string; name: string } >( getApiLink( vulocartLocalizer, 'downloads/upload' ), body, { headers: { 'X-WP-Nonce': vulocartLocalizer.nonce } } )
			.then( ( response ) => {
				onChange( response.data.ref );
				/* translators: %s: file name. */
				showToast( 'success', sprintf( __( '%s uploaded. Save the product to keep it.', 'vulocart' ), response.data.name ) );
			} )
			.catch( ( error ) => showErrorToast( errorMessageOf( error ) ) )
			.finally( () => {
				setUploading( false );

				if ( input.current ) {
					input.current.value = '';
				}
			} );
	};

	return (
		<div className="vulocart-download-file">
			{ isPrivate ? (
				<p className="vulocart-download-file-current">
					<i className="adminfont-lock" aria-hidden="true" />
					<strong>{ fileName }</strong>
					<span>{ __( 'Stored privately', 'vulocart' ) }</span>
					<button type="button" className="admin-btn btn-red" onClick={ () => onChange( '' ) }>
						{ __( 'Remove', 'vulocart' ) }
					</button>
				</p>
			) : (
				<TextInput
					type="text"
					name="download_url"
					placeholder={ __( 'https://… or upload a file', 'vulocart' ) }
					value={ value }
					onChange={ ( next ) => onChange( String( next ) ) }
				/>
			) }
			<input
				ref={ input }
				type="file"
				hidden
				onChange={ ( event ) => {
					const file = event.target.files?.[ 0 ];

					if ( file ) {
						upload( file );
					}
				} }
			/>
			<button type="button" className="admin-btn btn-purple" disabled={ uploading } onClick={ () => input.current?.click() }>
				{ uploading ? __( 'Uploading…', 'vulocart' ) : isPrivate ? __( 'Replace file', 'vulocart' ) : __( 'Upload file', 'vulocart' ) }
			</button>
		</div>
	);
}
