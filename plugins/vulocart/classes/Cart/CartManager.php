<?php
/**
 * CartManager class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Cart;

use VuloCart\Currency;
use VuloCart\RestAPI\CartToken;
use VuloCart\Scheduled;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Cart, part of the store core (not a module): shopping carts for guests and signed-in customers.
 *
 * Registers the cart service (`VuloCart()->cart_service`) and the cart REST routes, and owns the cart's two background
 * concerns: the daily cleanup of abandoned carts, and the currency products are shown and sold in. It cannot be
 * switched off.
 *
 * @class       CartManager class
 * @version     1.0.0
 * @author      VuloLabs
 */
class CartManager {

    use Scheduled;

    /**
     * The cron hook that deletes expired carts.
     *
     * @var string
     */
    const HOOK = 'vulocart_cleanup_expired_carts';

    /** How often it runs, and the seconds until the first run (see Scheduled). */
    const EVERY        = 'daily';
    const FIRST_RUN_IN = 0;

    /**
     * Deletes expired carts once the cron fires.
     *
     * @var CartService
     */
    private $cart_service;

    /**
     * The currency scope before each REST request that is running; one request can start another.
     *
     * @var array<int, string|null>
     */
    private $before = array();

    /**
     * Creates the cart service (`VuloCart()->cart_service`) and the cart routes, and registers the cleanup cron and
     * the currency-scope hooks.
     */
    public function __construct() {
        VuloCart()->service_container->singleton(
            CartRepositoryInterface::class,
            function () {
                return new WPDBCartRepository();
            }
        );

        $service = new CartService(
            VuloCart()->service_container->make( CartRepositoryInterface::class ),
            VuloCart()->product_service,
            VuloCart()->event_dispatcher
        );

        VuloCart()->cart_service = $service;
        $this->cart_service      = $service;

        new Rest();

        add_action( 'init', array( $this, 'maybe_schedule' ) );
        add_action( self::HOOK, array( $this, 'run_cleanup' ) );

        add_action( 'template_redirect', array( $this, 'currency_for_page' ), -10 );
        add_filter( 'rest_request_before_callbacks', array( $this, 'currency_for_request' ), 10, 3 );
        add_filter( 'rest_request_after_callbacks', array( $this, 'end_request_currency' ) );
    }

    /**
     * Reads the current `cart_expiry_days` setting and deletes carts older than that.
     *
     * @return void
     */
    public function run_cleanup(): void {
        $settings = Utill::settings();
        $days     = max( 1, (int) $settings['cart_expiry_days'] );

        $this->cart_service->delete_expired_carts( $days );
    }

    /**
     * A storefront page shows the shopper's own currency (`Currency::scope()`). Admin screens never set a scope, so
     * they always work with a product's own prices.
     *
     * @return void
     */
    public function currency_for_page(): void {
        Currency::set_scope( Currency::of_shopper() );
    }

    /**
     * A request that names a cart uses the cart's currency; one for an empty or new cart the shopper's.
     *
     * @param mixed            $response Response so far; returned as it is.
     * @param mixed            $handler  Unused.
     * @param \WP_REST_Request $request  Request.
     * @return mixed
     */
    public function currency_for_request( $response, $handler, $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
        $this->before[] = Currency::scope();

        if ( 0 !== strpos( (string) $request->get_route(), '/' . VuloCart()->rest_namespace . '/' ) ) {
            return $response;
        }

        $token = CartToken::of( $request );

        if ( '' !== $token ) {
            $cart = VuloCart()->cart_service->find_cart( $token );

            Currency::set_scope( $cart && $cart->items ? $cart->currency : Currency::of_shopper() );
        }

        return $response;
    }

    /**
     * Ends what currency_for_request() began.
     *
     * @param mixed $response Response; returned as it is.
     * @return mixed
     */
    public function end_request_currency( $response ) {
        Currency::set_scope( array_pop( $this->before ) );

        return $response;
    }
}
