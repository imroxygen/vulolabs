<?php
/**
 * Storefront template loader.
 *
 * @package VuloCart
 */

namespace VuloCart\Storefront;

defined( 'ABSPATH' ) || exit;

/**
 * Finds and renders the storefront's markup templates, so a theme can replace any of them by dropping a copy of the
 * file into its own `vulocart/` folder: child theme first, then parent theme, then the plugin's own `templates/`.
 *
 * Templates receive their data as plain variables and do their own escaping - the render callbacks hand over already
 * prepared values, never raw input.
 *
 * @class Template
 */
class Template {

	/**
	 * The folder a theme puts its overrides in, under the theme root.
	 *
	 * @return string
	 */
	public static function theme_dir() {
		return trailingslashit( (string) apply_filters( 'vulocart_template_path', VULOCART_PLUGIN_SLUG ) );
	}

	/**
	 * The plugin's own template folder.
	 *
	 * @return string
	 */
	public static function plugin_dir() {
		return \VuloCart()->plugin_path . 'templates/';
	}

	/**
	 * The file a template name resolves to.
	 *
	 * @param string $name Template name relative to the template folder, e.g. `shop/filters.php`.
	 * @return string Absolute path, or '' when no file exists.
	 */
	public static function locate( $name ) {
		$name = ltrim( str_replace( '..', '', (string) $name ), '/' );
		$file = locate_template( array( self::theme_dir() . $name ) );

		if ( ! $file ) {
			$plugin_file = self::plugin_dir() . $name;
			$file        = file_exists( $plugin_file ) ? $plugin_file : '';
		}

		/**
		 * Filters the file a storefront template resolves to.
		 *
		 * @param string $file The located file, or '' when none exists.
		 * @param string $name The template name.
		 */
		return (string) apply_filters( 'vulocart_locate_template', $file, $name );
	}

	/**
	 * Renders a template and returns its output.
	 *
	 * @param string               $name Template name, e.g. `shop/filters.php`.
	 * @param array<string, mixed> $vars Variables the template is given.
	 * @return string
	 */
	public static function render( $name, array $vars = array() ) {
		$file = self::locate( $name );

		if ( ! $file || ! is_readable( $file ) ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- the template's documented contract.
		extract( $vars, EXTR_SKIP );

		ob_start();
		require $file;

		return (string) ob_get_clean();
	}
}
