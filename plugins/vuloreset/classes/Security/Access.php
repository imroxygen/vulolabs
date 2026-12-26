<?php
/**
 * Access class file.
 *
 * @package VuloReset
 */

namespace VuloReset\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Only the owner may manage VuloReset. Demo users are often administrators, so `manage_options`
 * alone is not enough. `define( 'VULORESET_OWNER_ID', 1 );` in wp-config.php overrides the owner.
 */
class Access {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'map_meta_cap', array( $this, 'protect_plugin' ), 10, 4 );
		add_filter( 'all_plugins', array( $this, 'hide_plugin' ) );
	}

	/**
	 * The owner's user ID; 0 when there is none yet.
	 *
	 * @return int
	 */
	public function owner() {
		return defined( 'VULORESET_OWNER_ID' ) ? (int) VULORESET_OWNER_ID : (int) ( VuloReset()->store->read()['owner'] ?? 0 );
	}

	/**
	 * Whether the current user may manage VuloReset.
	 *
	 * @return bool
	 */
	public function can_manage() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$owner = $this->owner();

		return 0 === $owner || get_current_user_id() === $owner;
	}

	/**
	 * Stops others deactivating or deleting VuloReset.
	 *
	 * @param string[] $caps    Required capabilities.
	 * @param string   $cap     Capability being checked.
	 * @param int      $user_id User.
	 * @param array    $args    Arguments.
	 * @return string[]
	 */
	public function protect_plugin( $caps, $cap, $user_id, $args ) {
		if (
			in_array( $cap, array( 'deactivate_plugin', 'delete_plugin' ), true )
			&& ( $args[0] ?? '' ) === VuloReset()->plugin_base
			&& $this->owner() && (int) $user_id !== $this->owner()
		) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}

	/**
	 * Leaves VuloReset out of other users' plugin list.
	 *
	 * @param array $plugins Plugins.
	 * @return array
	 */
	public function hide_plugin( $plugins ) {
		if ( is_user_logged_in() && $this->owner() && get_current_user_id() !== $this->owner() ) {
			unset( $plugins[ VuloReset()->plugin_base ] );
		}

		return $plugins;
	}
}
