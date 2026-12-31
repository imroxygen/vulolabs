/* eslint-disable no-unused-vars -- parameter names in types, not variables. */
export interface MediaFile {
	id: number;
	url: string;
	name: string;
	size: number;
}

interface Attachment {
	id: number;
	url: string;
	filename?: string;
	filesizeInBytes?: number;
}

interface MediaFrame {
	on: ( event: string, callback: () => void ) => void;
	open: () => void;
	state: () => { get: ( key: string ) => { toJSON: () => Attachment[] } };
}

type MediaOpener = ( options: Record< string, unknown > ) => MediaFrame;

const opener = () => ( window as unknown as { wp?: { media?: MediaOpener } } ).wp?.media;

/** True on pages that loaded the WordPress media library (`wp_enqueue_media()`). */
export const hasMediaLibrary = () => 'function' === typeof opener();

/** Opens the WordPress media library and hands over the files chosen there. */
export function openMediaLibrary( { title, button, multiple = false, type }: { title: string; button: string; multiple?: boolean; type?: string }, onPick: ( files: MediaFile[] ) => void ) {
	const media = opener();

	if ( ! media ) {
		return;
	}

	const frame = media( { title, button: { text: button }, multiple, library: type ? { type } : {} } );

	frame.on( 'select', () =>
		onPick(
			frame
				.state()
				.get( 'selection' )
				.toJSON()
				.map( ( file ) => ( { id: file.id, url: file.url, name: file.filename || file.url.split( '/' ).pop() || '', size: file.filesizeInBytes || 0 } ) )
		)
	);
	frame.open();
}
