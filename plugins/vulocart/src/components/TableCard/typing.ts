/** True when a key press lands in a field, where a shortcut's key belongs to the field. */
export const typing = ( target: EventTarget | null ) => {
	const element = target as HTMLElement | null;

	return !! element && ( [ 'INPUT', 'TEXTAREA', 'SELECT' ].includes( element.tagName ) || element.isContentEditable );
};
