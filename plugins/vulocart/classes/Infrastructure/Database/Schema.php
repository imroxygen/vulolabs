<?php
/**
 * Schema class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Infrastructure\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Whether a module's tables must be created or upgraded. Free's and Pro's modules ask it before they call dbDelta().
 *
 * @class       Schema class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Schema {

    /**
     * Compares the version of the tables in the database with the code's, and loads dbDelta() when they differ.
     *
     * The caller stores the new version when it is done.
     *
     * @param string $option  Option with the version of the tables in the database.
     * @param string $version The code's version.
     * @return bool
     */
    public static function is_behind( string $option, string $version ): bool {
        if ( get_option( $option ) === $version ) {
            return false;
        }

        if ( ! function_exists( 'dbDelta' ) ) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }

        return true;
    }
}
