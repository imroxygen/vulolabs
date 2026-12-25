<?php
/**
 * Scheduled trait file.
 *
 * @package VuloCart
 */

namespace VuloCart;

defined( 'ABSPATH' ) || exit;

/**
 * A task WordPress runs again and again. Free's and Pro's modules use it.
 *
 * The class has the constants `HOOK` (the action that does the work), `EVERY` (`hourly`, `daily`…) and `FIRST_RUN_IN`
 * (seconds until the first run). It adds maybe_schedule() to `init` and unschedule() to the action of its module being
 * switched off.
 *
 * @version 1.0.0
 * @author  VuloLabs
 */
trait Scheduled {

    /**
     * Plans the task when it is not planned yet.
     *
     * @return void
     */
    public function maybe_schedule(): void {
        if ( ! wp_next_scheduled( self::HOOK ) ) {
            wp_schedule_event( time() + self::FIRST_RUN_IN, self::EVERY, self::HOOK );
        }
    }

    /**
     * Stops the task, and any extra run it planned for itself.
     *
     * @return void
     */
    public function unschedule(): void {
        wp_unschedule_hook( self::HOOK );
    }
}
