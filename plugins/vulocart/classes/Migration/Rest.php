<?php
/**
 * Migration REST controller file.
 *
 * @package VuloCart
 */

namespace VuloCart\Migration;

use VuloLabs\PluginLifecycle\Deactivation;

defined( 'ABSPATH' ) || exit;

/**
 * `vulocart/v1/migration`: find another store plugin's data and copy it into VuloCart. Same routes as VuloForm's and
 * VuloPilot's migration, except that `run` migrates one batch of one step; the screen calls it until `done`.
 *
 * - `GET /migration/sources`: the stores found, with their steps and counts.
 * - `POST /migration/run` `{source, step, page}`: one batch; returns `migrated`, `skipped`, `warnings`, `errors`,
 *   `done` and `next_page`.
 * - `POST /migration/deactivate-source` `{source}`: deactivates the old plugin, once the user asks.
 *
 * @class       Rest
 * @version     1.0.0
 * @author      VuloLabs
 */
class Rest extends \WP_REST_Controller {

	/**
	 * REST base.
	 *
	 * @var string
	 */
	protected $rest_base = 'migration';

	/**
	 * The migrators.
	 *
	 * @var MigrationManager
	 */
	private MigrationManager $manager;

	/**
	 * Rest constructor.
	 */
	public function __construct() {
		$this->manager = new MigrationManager();
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			VuloCart()->rest_namespace,
			'/' . $this->rest_base . '/sources',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_sources' ),
				'permission_callback' => array( $this, 'permissions_check' ),
			)
		);

		register_rest_route(
			VuloCart()->rest_namespace,
			'/' . $this->rest_base . '/run',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run_migration' ),
				'permission_callback' => array( $this, 'permissions_check' ),
				'args'                => array(
					'source' => array(
						'type'     => 'string',
						'required' => true,
					),
					'step'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'page'   => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
			)
		);

		register_rest_route(
			VuloCart()->rest_namespace,
			'/' . $this->rest_base . '/deactivate-source',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'deactivate_source' ),
				'permission_callback' => array( $this, 'permissions_check' ),
				'args'                => array(
					'source' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Store managers only.
	 *
	 * @return bool
	 */
	public function permissions_check() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * `GET /migration/sources`.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_sources() {
		return rest_ensure_response( array( 'data' => $this->manager->list_sources() ) );
	}

	/**
	 * `POST /migration/run`.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function run_migration( $request ) {
		$migrator = $this->manager->get_migrator( sanitize_key( (string) $request->get_param( 'source' ) ) );

		if ( ! $migrator ) {
			return new \WP_Error( 'vulocart_unknown_migration_source', esc_html__( 'Unknown migration source.', 'vulocart' ), array( 'status' => 400 ) );
		}

		$step = sanitize_key( (string) $request->get_param( 'step' ) );

		if ( ! isset( $migrator->steps()[ $step ] ) ) {
			return new \WP_Error( 'vulocart_unknown_migration_step', esc_html__( 'Unknown migration step.', 'vulocart' ), array( 'status' => 400 ) );
		}

		try {
			return rest_ensure_response( $migrator->migrate_batch( $step, max( 1, (int) $request->get_param( 'page' ) ) ) );
		} catch ( \RuntimeException $e ) {
			// The list itself could not be read: stop here, so the next steps do not miss what this one should have brought.
			return new \WP_Error( 'vulocart_migration_source_unreachable', $e->getMessage(), array( 'status' => 502 ) );
		}
	}

	/**
	 * `POST /migration/deactivate-source`: deactivates the source plugin once the user opts in. Needs
	 * `activate_plugins`, as on the Plugins screen.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function deactivate_source( $request ) {
		$source = sanitize_key( (string) $request->get_param( 'source' ) );

		if ( ! $this->manager->get_migrator( $source ) ) {
			return new \WP_Error( 'vulocart_unknown_migration_source', esc_html__( 'Unknown migration source.', 'vulocart' ), array( 'status' => 400 ) );
		}

		$plugin_file = $this->manager->resolve_source_plugin_file( $source );

		if ( '' === $plugin_file ) {
			return new \WP_Error( 'vulocart_plugin_already_inactive', esc_html__( 'That plugin is already inactive.', 'vulocart' ), array( 'status' => 400 ) );
		}

		if ( ! Deactivation::current_user_can_deactivate( $plugin_file ) ) {
			return new \WP_Error( 'vulocart_cannot_deactivate_plugin', esc_html__( 'You are not allowed to deactivate plugins.', 'vulocart' ), array( 'status' => 403 ) );
		}

		return rest_ensure_response( array( 'deactivated' => Deactivation::deactivate( $plugin_file ) ) );
	}
}
