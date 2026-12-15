<?php
namespace VuloPilot\SeoVisibility;

use VuloPilot\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Serves this site's IndexNow key file at `/{key}.txt`.
 *
 * @class       IndexNowKeyFileServer class
 * @version     1.0.0
 * @author      VuloLabs
 */
class IndexNowKeyFileServer {

	private const QUERY_VAR = 'vulopilot_indexnow_key_file';

	/** IndexNowKeyFileServer constructor. */
	public function __construct() {
		add_action( 'init', array( $this, 'register_rewrite_rule' ) );
		add_filter( 'query_vars', array( $this, 'add_query_var' ) );
		// Priority 1 - must run before WordPress core's own redirect_canonical().
		add_action( 'template_redirect', array( $this, 'maybe_serve' ), 1 );
	}

	/**
	 * @return void
	 */
	public function register_rewrite_rule(): void {
		add_rewrite_rule( '^([a-f0-9]{32})\.txt$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
	}

	/**
	 * @param string[] $vars Existing public query vars.
	 * @return string[]
	 */
	public function add_query_var( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * @return void
	 */
	public function maybe_serve(): void {
		$requested_key = get_query_var( self::QUERY_VAR );

		if ( ! $requested_key ) {
			return;
		}

		$settings   = wp_parse_args( get_option( Utill::VULOPILOT_SETTINGS_KEY, array() ), Utill::VULOPILOT_SETTINGS_DEFAULTS );
		$stored_key = (string) ( $settings['indexnow_api_key'] ?? '' );

		// No stored key yet, or it doesn't match what was requested.
		if ( '' === $stored_key || ! hash_equals( $stored_key, $requested_key ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}

		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html( $stored_key );
		exit;
	}

	/**
	 * Generates a fresh 32-character lowercase hex key.
	 *
	 * @return string
	 */
	public static function generate_new_key(): string {
		return bin2hex( random_bytes( 16 ) );
	}
}
