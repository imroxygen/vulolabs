<?php
/**
 * Rest class file.
 *
 * @package VuloReset
 */

namespace VuloReset;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes, all for the owner only.
 */
class Rest {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$routes = array(
			array( '/status', \WP_REST_Server::READABLE, 'status' ),
			array( '/settings', \WP_REST_Server::CREATABLE, 'save_settings' ),
			array( '/setup', \WP_REST_Server::CREATABLE, 'setup' ),
			array( '/reset', \WP_REST_Server::CREATABLE, 'reset' ),
			array( '/tick', \WP_REST_Server::CREATABLE, 'tick' ),
			array( '/site-reset', \WP_REST_Server::CREATABLE, 'site_reset' ),
		);

		foreach ( $routes as $route ) {
			register_rest_route(
				VuloReset()->rest_namespace,
				$route[0],
				array(
					'methods'             => $route[1],
					'callback'            => array( $this, $route[2] ),
					'permission_callback' => array( $this, 'check_permission' ),
				)
			);
		}
	}

	/**
	 * Permission check.
	 *
	 * @return bool|\WP_Error
	 */
	public function check_permission() {
		if ( ! VuloReset()->access->can_manage() ) {
			return new \WP_Error( 'rest_forbidden', __( 'Only the owner of VuloReset can do this.', 'vuloreset' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return true;
	}

	/**
	 * Everything the admin screen shows.
	 *
	 * @return \WP_REST_Response
	 */
	public function status() {
		$state    = VuloReset()->store->read();
		$snapshot = $state['snapshot'] ?? null;
		$job      = $state['job'] ?? null;
		$last     = $state['last'] ?? null;

		return rest_ensure_response(
			array(
				'settings' => VuloReset()->settings->all(),
				'copy'     => $snapshot ? array(
					'created' => self::date( $snapshot['created'] ),
					'tables'  => count( $snapshot['tables'] ),
					'files'   => $snapshot['files']['count'],
					'size'    => size_format( $snapshot['files']['bytes'], 1 ),
				) : null,
				'job'      => $job ? array(
					'type'    => $job['type'],
					'percent' => self::percent( $job, $snapshot ),
				) : null,
				'last'     => $last ? array_merge( $last, array( 'time' => self::date( $last['time'] ) ) ) : null,
				'reset'    => self::date( $state['reset_time'] ?? 0 ),
				'next'     => self::date( $state['next'] ?? 0 ),
				'next_in'  => ( $state['next'] ?? 0 ) > time() ? human_time_diff( time(), $state['next'] ) : '',
				'timezone' => wp_timezone_string(),
				'cron_off' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			)
		);
	}

	/**
	 * Saves settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_settings( $request ) {
		VuloReset()->settings->save( (array) $request->get_json_params() );

		return $this->status();
	}

	/**
	 * Saves the site as the copy to return to. Also makes the current user the owner.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function setup() {
		if ( ! VuloReset()->access->owner() ) {
			VuloReset()->store->update( array( 'owner' => get_current_user_id() ) );
		}

		return $this->start( 'setup' );
	}

	/**
	 * Resets now.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reset() {
		return $this->start( 'reset' );
	}

	/**
	 * Makes the site a fresh WordPress install.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function site_reset( $request ) {
		if ( 'reset' !== $request->get_param( 'confirm' ) ) {
			return new \WP_Error( 'vuloreset_confirm', __( 'Type reset to confirm.', 'vuloreset' ), array( 'status' => 400 ) );
		}

		$done = ( new Reset\Site() )->run();

		return is_wp_error( $done ) ? $done : rest_ensure_response( array( 'done' => true ) );
	}

	/**
	 * Moves the running job forward.
	 *
	 * @return \WP_REST_Response
	 */
	public function tick() {
		VuloReset()->runner->tick( 10 );

		return $this->status();
	}

	/**
	 * Starts a job; the screen then calls /tick.
	 *
	 * @param string $type setup or reset.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function start( $type ) {
		$started = VuloReset()->runner->start( $type );

		return is_wp_error( $started ) ? $started : $this->status();
	}

	/**
	 * A time in the site's format.
	 *
	 * @param int $time Unix time.
	 * @return string
	 */
	private static function date( $time ) {
		return $time ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $time ) : '';
	}

	/**
	 * Rough progress of a job.
	 *
	 * @param array      $job      Job.
	 * @param array|null $snapshot Saved copy.
	 * @return int
	 */
	private static function percent( array $job, $snapshot ) {
		$tables = count( $job['tables'] ?? ( $snapshot['tables'] ?? array() ) );

		$steps = array(
			'check'  => 0,
			'tables' => $tables ? (int) ( 70 * $job['index'] / $tables ) : 0,
			'files'  => 75,
			'commit' => 90,
			'finish' => 95,
		);

		return $steps[ $job['step'] ] ?? 0;
	}
}
