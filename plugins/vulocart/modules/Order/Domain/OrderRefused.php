<?php
/**
 * OrderRefused class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Order\Domain;

use VuloCart\Cart\Domain\CartItemRejected;

defined( 'ABSPATH' ) || exit;

/**
 * An order refused after its payment was started. The message, safe to show the shopper, also says what happened to the
 * money.
 *
 * @class       OrderRefused class
 * @version     1.0.0
 * @author      VuloLabs
 */
class OrderRefused extends CartItemRejected {

    /**
     * Whether the payment can no longer be used, so the shopper has to pay again.
     *
     * @var bool
     */
    public $pay_again;

    /**
     * OrderRefused constructor.
     *
     * @param string     $message   HTML-escaped message.
     * @param bool       $pay_again Whether the payment can no longer be used.
     * @param \Throwable $previous  Why the order was refused.
     */
    public function __construct( string $message, bool $pay_again, \Throwable $previous ) {
        parent::__construct( $message, 0, $previous );
        $this->pay_again = $pay_again;
    }
}
