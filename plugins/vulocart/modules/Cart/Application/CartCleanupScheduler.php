<?php
/**
 * CartCleanupScheduler class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Cart\Application;

use VuloCart\Scheduled;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes expired carts. A daily `wp_cron` event removes carts nobody has touched for the number of days set in
 * Settings → Cart (`cart_expiry_days`). The hooks are registered in the constructor, which Module.php calls once.
 *
 * @class       CartCleanupScheduler class
 * @version     1.0.0
 * @author      VuloLabs
 */
class CartCleanupScheduler {

    use Scheduled;

    /**
     * The cron hook this class schedules and listens for.
     *
     * @var string
     */
    const HOOK = 'vulocart_cleanup_expired_carts';

    /** How often it runs, and the seconds until the first run (see Scheduled). */
    const EVERY        = 'daily';
    const FIRST_RUN_IN = 0;

    /**
     * Used to actually delete expired carts once the cron fires.
     *
     * @var CartService
     */
    private $cart_service;

    /**
     * CartCleanupScheduler constructor.
     *
     * @param CartService $cart_service Used to actually delete expired carts once the cron fires.
     */
    public function __construct( CartService $cart_service ) {
        $this->cart_service = $cart_service;

        add_action( 'init', array( $this, 'maybe_schedule' ) );
        add_action( self::HOOK, array( $this, 'run_cleanup' ) );
        add_action( 'vulocart_deactivated_module_cart', array( $this, 'unschedule' ) );
    }

    /**
     * Reads the current `cart_expiry_days` setting and deletes carts
     * older than that.
     *
     * @return void
     */
    public function run_cleanup(): void {
        $settings = Utill::settings();
        $days     = max( 1, (int) $settings['cart_expiry_days'] );

        $this->cart_service->delete_expired_carts( $days );
    }
}
