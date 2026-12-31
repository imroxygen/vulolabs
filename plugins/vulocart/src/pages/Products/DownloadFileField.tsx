/* global vulocartLocalizer */
import { useRef, useState } from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import { ButtonInput, TextInput } from '@zyra/inputs';
import { errorMessageOf, showErrorToast, showToast } from '../../services/rest-errors';
import { hasMediaLibrary, openMediaLibrary } from '../../services/mediaLibrary';

/**
 * A file stored in the private downloads folder (`vulocart-private://`, classes/Downloads/PrivateFiles.php)
 * or in a storage that a module added, not a pasted link.
 */
const STORED = /^vulocart-[a-z]+:\/\//;

const storedName = ( value: string ) => {
	const name = value.split( '/' ).pop() ?? '';

	try {
		return decodeURIComponent( name );
	} catch {
		return name;
	}
};

/**
 * A digital product's file: upload it (kept in a folder closed to direct requests, `POST /downloads/upload`) or paste
 * a link. Either way buyers only ever see their own download link, which counts downloads and expires.
 */
export function DownloadFileField( { value, onChange }: { value: string; onChange: ( value: string ) => void } ) {
	const input = useRef< HTMLInputElement >( null );
	const [ uploading, setUploading ] = useState( false );
	const isPrivate = STORED.test( value );
	const fileName = isPrivate ? storedName( value ) : '';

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
					<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Remove', 'vulocart' ), color: 'red', onClick: () => onChange( '' ) } } />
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
			<ButtonInput wrapperClass="is-inline" buttons={ { text: uploading ? __( 'Uploading…', 'vulocart' ) : isPrivate ? __( 'Replace file', 'vulocart' ) : __( 'Upload file', 'vulocart' ), color: 'purple', onClick: () => input.current?.click(), disabled: uploading } } />
			{ hasMediaLibrary() && (
				<ButtonInput
					wrapperClass="is-inline"
					buttons={ {
						text: __( 'Media Library', 'vulocart' ),
						color: 'purple',
						disabled: uploading,
						onClick: () => openMediaLibrary( { title: __( 'Choose the file buyers download', 'vulocart' ), button: __( 'Use this file', 'vulocart' ) }, ( [ file ] ) => file && onChange( file.url ) ),
					} }
				/>
			) }
			{ /* `vulocart_download_file_sources`: more places a file can come from (Pro's file storage). */ }
			{ applyFilters( 'vulocart_download_file_sources', null, { value, onChange } ) as ReactNode }
			{ ! isPrivate && '' !== value.trim() && <p className="vulocart-field-hint">{ __( 'Anyone who has this link can open the file. Upload it instead to keep it private.', 'vulocart' ) }</p> }
		</div>
	);
}
