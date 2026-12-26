<?php
/**
 * Access class file.
 *
 * @package VuloReset
 */

namespace VuloReset;

defined( 'ABSPATH' ) || exit;

/**
 * Only the owner may manage VuloReset. Demo users are often administrators, so `manage_options`
 * alone is not enough, and they are also kept from changing what a restore relies on.
 * `define( 'VULORESET_OWNER_ID', 1 );` in wp-config.php overrides the owner.
 */
class Access {

	/**
	 * The oldest administrator, looked up once.
	 *
	 * @var int|null
	 */
	private $first_admin = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'map_meta_cap', array( $this, 'protect' ), 10, 4 );
		add_filter( 'all_plugins', array( $this, 'hide_plugin' ) );

		// Settings > General and wp-admin/options.php let any administrator change these.
		foreach ( array( 'siteurl', 'home', 'upload_path', 'upload_url_path' ) as $option ) {
			add_filter( 'pre_update_option_' . $option, array( $this, 'keep_option' ), 10, 2 );
		}

		add_filter( 'pre_update_option_active_plugins', array( $this, 'keep_active' ), 10, 2 );
	}

	/**
	 * The owner's user ID. With none recorded (activated from the command line), it is the oldest
	 * administrator, never whoever asks first.
	 *
	 * @return int
	 */
	public function owner() {
		if ( defined( 'VULORESET_OWNER_ID' ) ) {
			return (int) VULORESET_OWNER_ID;
		}

		$owner = (int) ( VuloReset()->store->read()['owner'] ?? 0 );

		if ( $owner ) {
			return $owner;
		}

		if ( null === $this->first_admin ) {
			$ids = get_users(
				array(
					'role'    => 'administrator',
					'orderby' => 'ID',
					'order'   => 'ASC',
					'number'  => 1,
					'fields'  => 'ID',
				)
			);

			$this->first_admin = (int) ( $ids[0] ?? 0 );
		}

		return $this->first_admin;
	}

	/**
	 * Whether the current user may manage VuloReset.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' ) && get_current_user_id() === $this->owner();
	}

	/**
	 * Stops others removing VuloReset, or taking over the owner's account.
	 *
	 * @param string[] $caps    Required capabilities.
	 * @param string   $cap     Capability being checked.
	 * @param int      $user_id User.
	 * @param array    $args    Arguments.
	 * @return string[]
	 */
	public function protect( $caps, $cap, $user_id, $args ) {
		$plugin  = in_array( $cap, array( 'deactivate_plugin', 'delete_plugin' ), true ) && ( $args[0] ?? '' ) === VuloReset()->plugin_base;
		$account = in_array( $cap, array( 'edit_user', 'delete_user', 'remove_user', 'promote_user' ), true ) && isset( $args[0] );

		if ( ! $plugin && ! $account ) {
			return $caps;
		}

		$owner = $this->owner();

		if ( (int) $user_id !== $owner && ( $plugin || (int) $args[0] === $owner ) ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}

	/**
	 * Ignores a change made by anyone but the owner.
	 *
	 * @param mixed $value New value.
	 * @param mixed $old   Current value.
	 * @return mixed
	 */
	public function keep_option( $value, $old ) {
		return $this->is_outsider() ? $old : $value;
	}

	/**
	 * Keeps VuloReset active when anyone but the owner rewrites the list of active plugins.
	 *
	 * @param mixed $value New list.
	 * @param mixed $old   Current list.
	 * @return mixed
	 */
	public function keep_active( $value, $old ) {
		$plugin = VuloReset()->plugin_base;

		if ( ! $this->is_outsider() || ! in_array( $plugin, (array) $old, true ) ) {
			return $value;
		}

		$value = is_array( $value ) ? $value : (array) $old;

		if ( ! in_array( $plugin, $value, true ) ) {
			$value[] = $plugin;
		}

		return $value;
	}

	/**
	 * Whether someone other than the owner is logged in. Cron and the command line have no user.
	 *
	 * @return bool
	 */
	private function is_outsider() {
		return is_user_logged_in() && get_current_user_id() !== $this->owner();
	}

	/**
	 * Leaves VuloReset out of other users' plugin list.
	 *
	 * @param array $plugins Plugins.
	 * @return array
	 */
	public function hide_plugin( $plugins ) {
		if ( $this->is_outsider() ) {
			unset( $plugins[ VuloReset()->plugin_base ] );
		}

		return $plugins;
	}
}
