import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { ButtonInput } from '@zyra/inputs';

export interface MediaItem {
	id: number;
	url: string;
}

interface ImagePickerProps {
	title: string;
	images: MediaItem[];
	current: number | null;
	/** "Also use for every Colour: Red variant" - shown checked when given. */
	extra?: ReactNode;
	upload: ( files: File[] ) => Promise< MediaItem[] >;
	onPick: ( id: number | null, all: boolean ) => void;
	onClose: () => void;
}

/**
 * Picks an image from the product gallery for a variant, several variants or an image swatch. The last tile uploads
 * new files into the gallery and selects the first. Double-click a picture to use it; Esc or the overlay closes.
 */
export function ImagePicker( { title, images, current, extra, upload, onPick, onClose }: ImagePickerProps ) {
	const [ chosen, setChosen ] = useState< number | null >( current );
	const [ all, setAll ] = useState( true );
	const [ uploading, setUploading ] = useState( false );
	const box = useRef< HTMLDivElement >( null );

	useEffect( () => {
		const onKey = ( event: KeyboardEvent ) => {
			if ( 'Escape' === event.key ) {
				onClose();
			}
		};

		window.addEventListener( 'keydown', onKey );
		box.current?.focus();

		return () => window.removeEventListener( 'keydown', onKey );
	}, [ onClose ] );

	const onFiles = ( files: FileList | null ) => {
		const list = Array.from( files ?? [] ).filter( ( file ) => file.type.startsWith( 'image/' ) );

		if ( ! list.length ) {
			return;
		}

		setUploading( true );
		upload( list )
			.then( ( added ) => {
				if ( added[ 0 ] ) {
					setChosen( added[ 0 ].id );
				}
			} )
			.finally( () => setUploading( false ) );
	};

	return (
		<div className="vx-modal open" onClick={ ( event ) => event.target === event.currentTarget && onClose() }>
			<div className="mbox" role="dialog" aria-modal="true" aria-label={ title } tabIndex={ -1 } ref={ box }>
				<div className="mhead">
					<b>{ title }</b>
					<button type="button" className="x" aria-label={ __( 'Close', 'vulocart' ) } onClick={ onClose }>
						×
					</button>
				</div>
				<div className="mbody">
					<div className="pick-grid">
						{ images.map( ( image ) => (
							<button
								key={ image.id }
								type="button"
								className={ `pick${ image.id === chosen ? ' on' : '' }` }
								aria-pressed={ image.id === chosen }
								onClick={ () => setChosen( image.id ) }
								onDoubleClick={ () => onPick( image.id, !! extra && all ) }
							>
								<img src={ image.url } alt="" />
							</button>
						) ) }
						<label className="pick up">
							{ uploading ? __( 'Uploading…', 'vulocart' ) : __( '+ Upload', 'vulocart' ) }
							<input type="file" accept="image/*" multiple hidden onChange={ ( event ) => onFiles( event.target.files ) } />
						</label>
					</div>
					{ 0 === images.length && <div className="hint">{ __( 'No images yet – upload one to get started.', 'vulocart' ) }</div> }
					{ extra && (
						<label className="chk">
							<input type="checkbox" checked={ all } onChange={ ( event ) => setAll( event.target.checked ) } /> <span>{ extra }</span>
						</label>
					) }
				</div>
				<div className="mfoot">
					{ null !== current && (
						<button type="button" className="admin-btn btn-purple is-small" style={ { marginRight: 'auto' } } onClick={ () => onPick( null, false ) }>
							{ __( 'Remove image', 'vulocart' ) }
						</button>
					) }
					<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Cancel', 'vulocart' ), color: 'purple', className: 'is-small', onClick: onClose } } />
					<ButtonInput wrapperClass="is-inline" buttons={ { text: __( 'Use image', 'vulocart' ), className: 'is-small', onClick: () => onPick( chosen, !! extra && all ), disabled: null === chosen } } />
				</div>
			</div>
		</div>
	);
}
