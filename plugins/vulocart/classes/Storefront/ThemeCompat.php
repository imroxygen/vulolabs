<?php
/**
 * Per-theme storefront fixes.
 *
 * @package VuloCart
 */

namespace VuloCart\Storefront;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the small fixes a particular theme needs, and nothing when any other theme is active. A fix is a
 * `templates/compat/{theme}.php` file (hooks and filters) and/or a `templates/compat/{theme}.css` file, both optional,
 * matched against the active theme's folder name, then its parent's, so a child theme inherits its parent's fixes.
 *
 * These only ever nudge layout - the design still comes from the theme itself.
 *
 * @class ThemeCompat
 */
class ThemeCompat {

	/**
	 * The stylesheets a theme's CSS is attached to. The storefront blocks carry one between them; the checkout and
	 * the account page each load their own and never the storefront's, so a fix that only reached the first handle
	 * would leave those two pages on the neutral fallback while the shop beside them used the theme's own colours.
	 */
	const STYLE_HANDLES = array( 'vulocart-storefront', 'vulocart-checkout-engine', 'vulocart-account' );

	/**
	 * Constructor.
	 */
	public function __construct() {
		// VuloCart builds its classes on `init`, after the theme is set up, so the theme is known by now.
		if ( did_action( 'after_setup_theme' ) ) {
			$this->load();
		} else {
			add_action( 'after_setup_theme', array( $this, 'load' ), 20 );
		}
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
	}

	/**
	 * The theme names a fix may exist for, most specific first: the active theme, then its parent - so a child theme
	 * with no file of its own still gets its parent's fixes, and one with its own file wins.
	 *
	 * @return string[]
	 */
	public static function slugs() {
		$slugs = array_unique( array_filter( array( get_stylesheet(), get_template() ) ) );

		/**
		 * Filters the theme names a compatibility file is looked up under.
		 *
		 * @param string[] $slugs Theme folder names, most specific first.
		 */
		return array_map( 'sanitize_key', (array) apply_filters( 'vulocart_theme_compat_slugs', $slugs ) );
	}

	/**
	 * The compat file of a given extension for the active theme, if there is one.
	 *
	 * @param string $extension `php` or `css`.
	 * @return string Absolute path, or '' when the active theme has no such file.
	 */
	public static function file( $extension ) {
		foreach ( self::slugs() as $slug ) {
			$file = Template::plugin_dir() . 'compat/' . $slug . '.' . $extension;

			if ( file_exists( $file ) ) {
				return $file;
			}
		}

		return '';
	}

	/**
	 * Loads the active theme's PHP fixes.
	 *
	 * @return void
	 */
	public function load() {
		$file = self::file( 'php' );

		if ( $file ) {
			require_once $file;
		}
	}

	/**
	 * Attaches the active theme's CSS fixes to each storefront stylesheet that is registered, so they print directly
	 * after it and only on the pages that load it. A separate enqueue would be too late: the blocks enqueue their
	 * stylesheet while they render, which under a classic theme is after `wp_enqueue_scripts` has run.
	 *
	 * @return void
	 */
	public function enqueue() {
		$file = self::file( 'css' );

		if ( ! $file ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a plugin file, not a remote one.
		$css = (string) file_get_contents( $file );

		if ( '' === $css ) {
			return;
		}

		foreach ( self::STYLE_HANDLES as $handle ) {
			if ( wp_style_is( $handle, 'registered' ) ) {
				wp_add_inline_style( $handle, $css );
			}
		}
	}
}
