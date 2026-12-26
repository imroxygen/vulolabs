/** A WordPress dashicon, hidden from screen readers. */
const Icon = ({ name }: { name: string }) => (
	<span className={`dashicons dashicons-${name}`} aria-hidden="true" />
);

export default Icon;
