/**
 * Webpack loader for third-party UI code that ships components which load
 * scripts, styles or images from other sites at runtime (Google Maps, Mapbox,
 * reCAPTCHA, TinyMCE Cloud). None of those components is used by our plugins,
 * and wordpress.org does not allow a plugin to pull code from other hosts, so
 * the host names are replaced before bundling. The components then have nowhere
 * to connect to instead of reaching out to a remote service.
 *
 * zyra's stylesheet also starts with an `@import` of the Figtree font from
 * Google Fonts. That import is removed: the admin then uses the next font in
 * zyra's own stack (`system-ui`, the font the WordPress admin uses), unless a
 * plugin bundles Figtree itself.
 */
const HOSTS = [
	'https://maps.googleapis.com',
	'https://maps.gstatic.com',
	'https://api.mapbox.com',
	'https://www.google.com/recaptcha',
	'https://cdn.tiny.cloud',
];

// `@import "https://fonts.googleapis.com/…";` (or `url( … )`), with the escaped
// newline after it when the CSS sits inside a JS string.
const REMOTE_FONT_IMPORT =
	/@import\s+(?:url\(\s*)?["']?https:\/\/fonts\.(?:googleapis|gstatic)\.com\/[^"')]*["']?\s*\)?\s*;(?:\\n)?/g;

module.exports = function disableRemoteHosts( source ) {
	let output = source.replace( REMOTE_FONT_IMPORT, '' );

	for ( const host of HOSTS ) {
		output = output.split( host ).join( 'about:blank#unused' );
	}

	return output;
};
