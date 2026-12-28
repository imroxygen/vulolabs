<?php
/**
 * AdminOnly trait file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI;

defined( 'ABSPATH' ) || exit;

/**
 * The `permission_callback` of the REST routes only the store's administrators may use. Free's and Pro's controllers
 * use it.
 *
 * @version 1.0.0
 * @author  VuloLabs
 */
trait AdminOnly {

    /**
     * Only administrators (`manage_options`).
     *
     * @return bool
     */
    public function admin_permissions_check(): bool {
        return current_user_can( 'manage_options' );
    }
}
