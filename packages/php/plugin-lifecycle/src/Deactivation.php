<?php
/**
 * Deactivation class file.
 *
 * @package VuloLabs\PluginLifecycle
 */

namespace VuloLabs\PluginLifecycle;

use VuloLabs\Engagement\Engagement;

defined( 'ABSPATH' ) || exit;

/**
 * Queues a "deactivate this plugin?" request for admin confirmation, scoped per consuming
 * plugin (its own option, admin-post action and notice ids). Also exposes stateless statics
 * for a caller with its own trigger that skips request()/confirm() entirely.
 */
class Deactivation {

	/** Option holding this plugin's pending deactivation requests, keyed by plugin basename. */
	private $option;

	/** Admin-post.php action name for this plugin's "Deactivate now" confirmation link. */
	private $action;

	/**
	 * @param string $prefix Consuming plugin's own slug, e.g. 'multivendorx'.
	 */
	public function __construct( $prefix ) {
		$prefix       = sanitize_key( $prefix );
		$this->option = $prefix . '_pending_plugin_deactivations';
		$this->action = $prefix . '_confirm_plugin_deactivation';

		add_action( 'admin_init', array( $this, 'maybe_register_notices' ) );
		add_action( 'admin_post_' . $this->action, array( $this, 'handle_confirm' ) );
	}

	/**
	 * Idempotent: a basename already pending keeps its first-registered copy.
	 *
	 * @param string $basename Plugin basename, e.g. 'dokan-lite/dokan.php'.
	 * @param array  $args     {
	 *     @type string $source             Caller's own slug, e.g. 'multivendorx'. Required.
	 *     @type string $title              Notice title, already translated by the caller. Required.
	 *     @type string $description       Notice description, already translated by the caller. Required.
	 *     @type string $deactivate_label   "Deactivate now" button label. Default 'Deactivate now'.
	 *     @type string $dismiss_label      "Not now" button label. Default 'Not now'.
	 *     @type string $forbidden_message  wp_die() message when the confirming user lacks permission.
	 * }
	 * @return bool Whether a new request was queued (false when one was already pending).
	 */
	public function request( $basename, array $args ) {
		$basename = sanitize_text_field( (string) $basename );

		if ( '' === $basename || empty( $args['source'] ) || empty( $args['title'] ) || empty( $args['description'] ) ) {
			return false;
		}

		$pending = $this->get_pending_raw();

		if ( isset( $pending[ $basename ] ) ) {
			return false;
		}

		$pending[ $basename ] = array(
			'source'            => sanitize_key( $args['source'] ),
			'title'             => sanitize_text_field( $args['title'] ),
			'description'       => wp_kses_post( $args['description'] ),
			'deactivate_label'  => sanitize_text_field( $args['deactivate_label'] ?? 'Deactivate now' ),
			'dismiss_label'     => sanitize_text_field( $args['dismiss_label'] ?? 'Not now' ),
			'forbidden_message' => sanitize_text_field( $args['forbidden_message'] ?? 'You do not have permission to do this.' ),
		);

		update_option( $this->option, $pending, false );

		return true;
	}

	/**
	 * @param string $basename Plugin basename.
	 * @return bool
	 */
	public function is_pending( $basename ) {
		return isset( $this->get_pending_raw()[ $basename ] );
	}

	/**
	 * @return string[] Every basename currently pending.
	 */
	public function get_pending() {
		return array_keys( $this->get_pending_raw() );
	}

	/**
	 * Drop a basename's pending request without deactivating it.
	 *
	 * @param string $basename Plugin basename.
	 */
	public function clear( $basename ) {
		$pending = $this->get_pending_raw();

		if ( ! isset( $pending[ $basename ] ) ) {
			return;
		}

		unset( $pending[ $basename ] );
		update_option( $this->option, $pending, false );
	}

	/**
	 * Confirm and deactivate a pending basename. Rejects a basename that wasn't requested, or a
	 * user without the right capability.
	 *
	 * @param string $basename Plugin basename.
	 * @return true|\WP_Error
	 */
	public function confirm( $basename ) {
		$pending = $this->get_pending_raw();

		if ( ! isset( $pending[ $basename ] ) ) {
			return new \WP_Error( 'vulolabs_plugin_lifecycle_not_pending', 'That plugin was not requested for deactivation.' );
		}

		if ( ! self::current_user_can_deactivate( $basename ) ) {
			return new \WP_Error( 'vulolabs_plugin_lifecycle_forbidden', $pending[ $basename ]['forbidden_message'] );
		}

		self::deactivate( $basename );

		$this->clear( $basename );

		return true;
	}

	/**
	 * Registers the confirmation notice for every basename still pending, clearing any that's
	 * already inactive or uninstalled.
	 */
	public function maybe_register_notices() {
		foreach ( $this->get_pending_raw() as $basename => $request ) {
			if ( ! self::is_active( $basename ) ) {
				$this->clear( $basename );
				continue;
			}

			if ( ! self::current_user_can_deactivate( $basename ) ) {
				continue;
			}

			$this->register_notice( $basename, $request );
		}
	}

	/**
	 * Admin-post.php handler for the "Deactivate now" link.
	 */
	public function handle_confirm() {
		$basename = sanitize_text_field( wp_unslash( $_GET['plugin'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		check_admin_referer( $this->action . '_' . $basename );

		$result = $this->confirm( $basename );

		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}

		wp_safe_redirect( wp_get_referer() ?: admin_url() ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found
		exit;
	}

	/**
	 * @param string $basename Plugin basename.
	 * @param array  $request  Its stored request() args.
	 */
	private function register_notice( $basename, array $request ) {
		if ( ! class_exists( Engagement::class ) ) {
			return;
		}

		Engagement::instance()->notices->request(
			array(
				'kind'     => 'notice',
				'id'       => $this->action . '_' . sanitize_key( $basename ),
				'type'     => 'system',
				'source'   => $request['source'],
				'priority' => 'immediate',
				'content'  => array(
					'title'       => $request['title'],
					'description' => $request['description'],
					'layout'      => 'card',
				),
				'actions'  => array(
					array(
						'id'    => 'deactivate',
						'label' => $request['deactivate_label'],
						'type'  => 'url',
						'url'   => wp_nonce_url(
							add_query_arg(
								array(
									'action' => $this->action,
									'plugin' => rawurlencode( $basename ),
								),
								admin_url( 'admin-post.php' )
							),
							$this->action . '_' . $basename
						),
					),
					array(
						'id'    => 'dismiss',
						'label' => $request['dismiss_label'],
						'type'  => 'dismiss',
					),
				),
			)
		);
	}

	/**
	 * `activate_plugins`, plus `manage_network_plugins` too when the basename is network-active.
	 *
	 * @param string $basename Plugin basename.
	 * @return bool
	 */
	public static function current_user_can_deactivate( $basename ) {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return false;
		}

		return ! self::is_network_active( $basename ) || current_user_can( 'manage_network_plugins' );
	}

	/**
	 * Deactivates now, network-wide if network-active. Caller must already have checked
	 * current_user_can_deactivate().
	 *
	 * @param string $basename Plugin basename, e.g. 'dokan-lite/dokan.php'.
	 * @return bool Whether the plugin was active (and so is now deactivated).
	 */
	public static function deactivate( $basename ) {
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( self::is_network_active( $basename ) ) {
			deactivate_plugins( $basename, false, true );
			return true;
		}

		if ( self::is_active( $basename ) ) {
			deactivate_plugins( $basename );
			return true;
		}

		return false;
	}

	/**
	 * @param string $basename Plugin basename.
	 * @return bool
	 */
	public static function is_active( $basename ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( $basename );
	}

	/**
	 * Always false outside multisite.
	 *
	 * @param string $basename Plugin basename.
	 * @return bool
	 */
	public static function is_network_active( $basename ) {
		if ( ! is_multisite() ) {
			return false;
		}

		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active_for_network( $basename );
	}

	/**
	 * @param string[] $candidates Plugin basenames that could be the one being looked for.
	 * @return string The first one that's currently active, or '' if none is.
	 */
	public static function first_active( array $candidates ) {
		foreach ( $candidates as $candidate ) {
			if ( self::is_active( $candidate ) ) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * @return array<string, array> Pending requests, keyed by basename.
	 */
	private function get_pending_raw() {
		return (array) get_option( $this->option, array() );
	}
}
