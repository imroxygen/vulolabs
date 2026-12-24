<?php
/**
 * OrderService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Order\Application;

use VuloCart\Application\ProductService;
use VuloCart\Cart\Application\CartService;
use VuloCart\Events\EventDispatcher;
use VuloCart\Infrastructure\Lock;
use VuloCart\Order\Domain\FulfillmentStatus;
use VuloCart\Order\Domain\Order;
use VuloCart\Order\Domain\OrderItem;
use VuloCart\Order\Domain\OrderRefused;
use VuloCart\Order\Domain\OrderRepositoryInterface;
use VuloCart\Order\Domain\PaymentStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Where order business logic lives; the REST controller calls only this class. It depends on the Cart module's
 * CartService (to read and clear the source cart) and on the core ProductService (to snapshot each line item's title
 * when the order is created).
 *
 * Order cannot work without Cart. Module::is_compatible() makes the module unavailable while Cart is off, and
 * Module's constructor builds this class on `vulocart_loaded`, after every module has been constructed, so the load
 * order of modules does not matter.
 *
 * @class       OrderService class
 * @version     1.0.0
 * @author      VuloLabs
 */
class OrderService {

    /**
     * The bound repository implementation.
     *
     * @var OrderRepositoryInterface Resolved via VuloCart's ServiceContainer, not `new`d directly.
     */
    private $repository;

    /**
     * Used to read a cart's current items and clear it once converted.
     *
     * @var CartService
     */
    private $cart_service;

    /**
     * Used to snapshot each line item's title at order-creation time.
     *
     * @var ProductService
     */
    private $product_service;

    /**
     * Broadcasts what happened after each mutation.
     *
     * @var EventDispatcher
     */
    private $events;

    /**
     * OrderService constructor.
     *
     * @param OrderRepositoryInterface $repository    Resolved via VuloCart's ServiceContainer, not `new`d directly.
     * @param CartService              $cart_service   Used to read a cart's current items and clear it once converted.
     * @param ProductService          $product_service  Used to snapshot each line item's title at order-creation time.
     * @param EventDispatcher          $events         Broadcasts what happened; never decides what should happen.
     */
    public function __construct(
        OrderRepositoryInterface $repository,
        CartService $cart_service,
        ProductService $product_service,
        EventDispatcher $events
    ) {
        $this->repository       = $repository;
        $this->cart_service     = $cart_service;
        $this->product_service = $product_service;
        $this->events           = $events;
    }

    /**
     * Fetches one order by id, with its items loaded.
     *
     * @param int $id Order id.
     * @return Order|null
     */
    public function get_order( $id ) {
        return $this->repository->find( $id );
    }

    /**
     * The guest order-tracking lookup - an order number alone isn't
     * enough (it's sequential and guessable), the access_token is the
     * actual authorization check.
     *
     * @param string $order_number Human-facing order identifier.
     * @param string $access_token Opaque buyer-held access token.
     * @return Order|null
     */
    public function track_order( $order_number, $access_token ) {
        return $this->repository->find_by_number_and_token( $order_number, $access_token );
    }

    /**
     * Finds the most recent order placed with a given customer email -
     * see OrderRepositoryInterface::find_latest_by_customer_email()'s own
     * docblock for what this backs.
     *
     * @param string $customer_email Customer email to match.
     * @return Order|null Null if no order has ever been placed with this email.
     */
    public function find_latest_order_for_email( $customer_email ) {
        return $this->repository->find_latest_by_customer_email( $customer_email );
    }

    /**
     * Returns a page of orders, optionally filtered.
     *
     * @param array{page?: int, per_page?: int, payment_status?: string, fulfillment_status?: string, search?: string, date_from?: string, date_to?: string, customer_user_id?: int, customer_email?: string} $args Pagination/filter args, already sanitized by the caller.
     * @return array{data: Order[], total: int}
     */
    public function list_orders( $args = array() ) {
        return $this->repository->paginate( $args );
    }

    /**
     * Counts orders in each FulfillmentStatus bucket - backs the admin
     * grid's "saved view" tabs (Rest::get_items()).
     *
     * @return array<string, int>
     */
    public function count_orders_by_fulfillment_status() {
        return $this->repository->count_by_fulfillment_status();
    }

    /**
     * Resolves an optional sibling module's own service off the main
     * plugin container, without hard-failing when that module isn't
     * active - `VuloCart()->$key`'s magic `__get()` throws for an unknown
     * container key (VuloCart.php's own docblock), so this is how
     * OrderService reaches for Shipping/Taxes/Payment the same
     * "gracefully absent" way every other toggleable-module dependency in
     * this codebase already works, without taking a hard constructor
     * dependency on three more optional modules the way it does on Cart.
     *
     * @param string $key Container key, e.g. 'shipping_service'.
     * @return mixed|null Null if no module registered that service.
     */
    private function resolve_optional_service( string $key ) {
        try {
            return VuloCart()->$key; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- magic __get(), not a real property.
        } catch ( \Exception $e ) {
            return null;
        }
    }

    /**
     * Converts a cart into a placed order: snapshots every line item
     * (title, price, currency), computes shipping/tax via the Shipping/
     * Taxes modules when active (0.0 either way when they're not -
     * checkout still works with just Cart+Order, same graceful-absence
     * rule every other optional module in this plugin follows), persists
     * the order, clears the source cart, and broadcasts `order_created`.
     *
     * @param string                     $cart_token       Opaque client-held cart identity.
     * @param string|null                $customer_email   Buyer's email, if given.
     * @param string|null                $customer_name    Buyer's display name, if given.
     * @param string|null                $customer_phone   Buyer's phone number, if given.
     * @param int|null                   $customer_user_id The WP user id placing this order, if logged in.
     * @param array<string, mixed>|null  $billing_address  Sanitized billing address, if given.
     * @param array<string, mixed>|null  $shipping_address Sanitized shipping address, if given (null = same as billing).
     * @param string|null                $shipping_method  Chosen shipping method id.
     * @param string|null                $payment_method   Chosen payment method id.
     * @param string|null                $payment_intent_id A payment intent id from `POST /payment/intent`, when the chosen gateway needed one (Payment\Application\PaymentService's own docblock explains the two charge paths).
     * @return Order
     * @throws \InvalidArgumentException If the cart doesn't exist or has no items.
     * @throws \VuloCart\Cart\Domain\CartItemRejected If a line can no longer be bought, the shipping method is missing or not offered, or the payment fails. The cart is kept and no order remains.
     */
    public function create_from_cart(
        $cart_token,
        $customer_email = null,
        $customer_name = null,
        $customer_phone = null,
        $customer_user_id = null,
        $billing_address = null,
        $shipping_address = null,
        $shipping_method = null,
        $payment_method = null,
        $payment_intent_id = null
    ) {
        $lock = 'checkout_' . $cart_token;

        // One order at a time per cart: a second click must neither pay twice nor return the first order's payment.
        if ( ! Lock::acquire( $lock ) ) {
            throw new \VuloCart\Cart\Domain\CartItemRejected( esc_html__( 'Your order is already being placed. Please wait a moment.', 'vulocart' ) );
        }

        try {
            return $this->write_order_from_cart( $cart_token, $customer_email, $customer_name, $customer_phone, $customer_user_id, $billing_address, $shipping_address, $shipping_method, $payment_method, $payment_intent_id );
        } catch ( \InvalidArgumentException $refusal ) {
            throw $this->with_payment_returned( $refusal, (string) $payment_intent_id, (string) $cart_token ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where it is built.
        } finally {
            Lock::release( $lock );
        }
    }

    /**
     * Gives the shopper's money back when their order was refused after they paid, and says so.
     *
     * @param \InvalidArgumentException $refusal    Why the order was refused.
     * @param string                    $payment_id The payment the order was to be placed with; empty for none.
     * @param string                    $cart_token The cart.
     * @return \InvalidArgumentException What to throw instead.
     */
    private function with_payment_returned( \InvalidArgumentException $refusal, string $payment_id, string $cart_token ): \InvalidArgumentException {
        $payment_service = '' !== $payment_id ? $this->resolve_optional_service( 'payment_service' ) : null;

        if ( ! $payment_service ) {
            return $refusal;
        }

        $outcome = $payment_service->return_unused_payment( $payment_id, $cart_token );
        $shown   = $refusal instanceof \VuloCart\Cart\Domain\CartItemRejected;

        if ( 'none' === $outcome ) {
            return $shown ? new OrderRefused( $refusal->getMessage(), true, $refusal ) : $refusal;
        }

        $messages = array(
            'refunded' => __( 'Your payment has been returned; it can take a few days to show in your account. Please check your order and pay again.', 'vulocart' ),
            'released' => __( 'Your payment was cancelled and you have not been charged. Please check your order and pay again.', 'vulocart' ),
            /* translators: %s: payment reference. */
            'pending'  => sprintf( __( 'Your payment is still being processed. If it goes through without an order, it will be returned to you. Payment reference: %s', 'vulocart' ), $payment_id ),
            /* translators: %s: payment reference. */
            'kept'     => sprintf( __( 'We could not return your payment automatically and have told the store. Payment reference: %s', 'vulocart' ), $payment_id ),
        );

        return new OrderRefused(
            ( $shown ? $refusal->getMessage() : esc_html__( 'Your cart is empty.', 'vulocart' ) ) . ' ' . esc_html( $messages[ $outcome ] ),
            in_array( $outcome, array( 'refunded', 'released' ), true ),
            $refusal
        );
    }

    /**
     * Prices the cart, writes the order and pays for it. See create_from_cart(), which has the same parameters.
     *
     * @param string                     $cart_token        The cart.
     * @param string|null                $customer_email    Customer email.
     * @param string|null                $customer_name     Customer name.
     * @param string|null                $customer_phone    Customer phone.
     * @param int|null                   $customer_user_id  WordPress user id.
     * @param array<string, string>|null $billing_address   Billing address.
     * @param array<string, string>|null $shipping_address  Shipping address.
     * @param string|null                $shipping_method   Shipping method id.
     * @param string|null                $payment_method    Payment method id.
     * @param string|null                $payment_intent_id Payment made before the order.
     * @return Order
     * @throws \InvalidArgumentException If the cart doesn't exist or has no items.
     * @throws \VuloCart\Cart\Domain\CartItemRejected If the order is refused.
     */
    private function write_order_from_cart(
        $cart_token,
        $customer_email = null,
        $customer_name = null,
        $customer_phone = null,
        $customer_user_id = null,
        $billing_address = null,
        $shipping_address = null,
        $shipping_method = null,
        $payment_method = null,
        $payment_intent_id = null
    ) {
        $cart = $this->cart_service->find_cart( $cart_token );

        if ( ! $cart || empty( $cart->items ) ) {
            throw new \InvalidArgumentException( 'Cart is empty or does not exist.' );
        }

        $blocked = $this->cart_service->blocked_line_reason( $cart );

        if ( null !== $blocked ) {
            throw new \VuloCart\Cart\Domain\CartItemRejected( esc_html( $blocked ) );
        }

        /**
         * `vulocart_validate_cart_for_order` - the last check before an order is written: return a WP_Error to
         * refuse checkout (a booking hold that expired and whose slot was taken, a plan the customer already has).
         * Its message is shown to the shopper. `stage` is 'order' here and 'payment' when the checkout asks for a
         * payment intent first; only at 'order' may a listener commit what it reserved.
         *
         * @param \WP_Error|null       $error   Null when nothing refused it yet.
         * @param \VuloCart\Cart\Domain\Cart $cart The cart being checked out.
         * @param array<string, mixed> $context `stage`, `customer_email`, `customer_user_id`.
         */
        $error = apply_filters(
            'vulocart_validate_cart_for_order',
            null,
            $cart,
            array(
                'stage'            => 'order',
                'customer_email'   => $customer_email,
                'customer_user_id' => $customer_user_id,
            )
        );

        if ( is_wp_error( $error ) ) {
            throw new \VuloCart\Cart\Domain\CartItemRejected( esc_html( $error->get_error_message() ) );
        }

        $totals = $this->cart_service->get_totals( $cart );

        // Nothing to ship (downloads, donations, gift cards sent by email): no shipping address, method or cost.
        if ( ! $this->cart_service->needs_shipping( $cart ) ) {
            $shipping_method  = null;
            $shipping_address = null;
        }

        $shipping_service = $this->resolve_optional_service( 'shipping_service' );
        $shipping_cost    = 0.0;
        $shipping_name    = '';

        if ( $shipping_service && $this->cart_service->needs_shipping( $cart ) ) {
            $shipping_context = $shipping_service->context_for_cart( $cart, $shipping_address ? $shipping_address : $billing_address, (float) $totals['subtotal'] );
            $shipping_problem = $shipping_service->selection_problem( $shipping_method, $shipping_context );

            if ( null !== $shipping_problem ) {
                throw new \VuloCart\Cart\Domain\CartItemRejected( esc_html( $shipping_problem ) );
            }

            $shipping_cost = $shipping_method ? $shipping_service->calculate_cost( $shipping_method, $shipping_context ) : 0.0;
            $shipping_name = $shipping_method ? $shipping_service->method_label( $shipping_method, $shipping_context ) : '';
        }

        $tax_service = $this->resolve_optional_service( 'tax_service' );
        $tax         = $tax_service
            ? $tax_service->calculate_cart(
                $cart,
                $shipping_address,
                $billing_address,
                (float) $shipping_cost,
                array(
                    'cart_token'     => $cart_token,
                    'customer_email' => $customer_email,
                )
            )
            : array( 'amount' => 0.0 );
        $tax_amount  = (float) $tax['amount'];

        $payment_service        = $this->resolve_optional_service( 'payment_service' );
        $initial_payment_status = $payment_service ? $payment_service->get_initial_payment_status() : PaymentStatus::PENDING;

        $charges = \VuloCart\Order\Domain\OrderCharges::for_cart( $cart );
        $total   = \VuloCart\Currency::round( $totals['subtotal'] + $shipping_cost + $tax_amount + \VuloCart\Order\Domain\OrderCharges::total( $charges ), $cart->currency );

        // Same `vulocart_order_total` filter, same $context shape, as
        // Review\Application\OrderReviewService::build_summary()'s own
        // preview computation - that method's own docblock explains why
        // this is filter-resolved from the checkout session rather than a
        // new parameter here.
        $total = (float) apply_filters(
            'vulocart_order_total',
            $total,
            array(
                'cart_token'    => $cart_token,
                'subtotal'      => $totals['subtotal'],
                'shipping_cost' => $shipping_cost,
                'tax_amount'    => $tax_amount,
                'charges'       => $charges,
            )
        );

        // Nothing to pay (a 100% coupon, a gift card covering it all): the order is paid as placed and no gateway is
        // asked to charge 0, which Stripe and PayPal refuse.
        $is_free = $total <= 0.0;
        $payment = null;

        if ( $payment_service && $payment_intent_id ) {
            $payment = $payment_service->check_intent_for_order( (string) $payment_intent_id, (string) $cart_token, max( 0.0, $total ), (string) $cart->currency );

            if ( is_wp_error( $payment ) ) {
                throw new \VuloCart\Cart\Domain\CartItemRejected( esc_html( $payment->get_error_message() ) );
            }

            // The gateway that took the payment is the one to refund it, and only that payment makes the order paid.
            $payment_method         = $payment['gateway'];
            $initial_payment_status = PaymentStatus::PENDING;

            // Made free after it was paid (a coupon added last): keep the payment on the order, so it can be refunded.
            if ( $is_free && $payment['settled'] ) {
                $is_free = false;
                $total   = 0.0;
            }
        }

        if ( $is_free ) {
            $total                  = 0.0;
            $initial_payment_status = PaymentStatus::PAID;
            $payment_method         = 'free';
            $payment_intent_id      = null;
        }

        $order = new Order(
            null,
            null,
            wp_generate_uuid4(),
            $cart_token,
            $customer_email,
            $customer_name,
            $initial_payment_status,
            FulfillmentStatus::PENDING,
            $cart->currency,
            $totals['subtotal'],
            $total,
            null,
            array(),
            array(),
            null,
            null,
            $customer_phone,
            $customer_user_id,
            $billing_address,
            $shipping_address,
            $shipping_method,
            $shipping_cost,
            $tax_amount,
            $payment_method
        );

        if ( $charges ) {
            $order->meta['charges'] = $charges;
        }

        $order->exchange_rate = self::exchange_rate( $cart->currency );

        if ( '' !== $shipping_name ) {
            $order->meta['shipping_label'] = $shipping_name;
        }

        // The rates can change later; reports and invoices need those of the day.
        if ( isset( $tax['country'] ) ) {
            $order->meta['tax'] = $this->tax_details( $tax, $cart->items );
        }

        $order = $this->repository->insert( $order );

        foreach ( $cart->items as $cart_item ) {
            $product = $this->product_service->get_product( $cart_item->product_id );

            $this->repository->insert_item(
                new OrderItem(
                    null,
                    $order->id,
                    $cart_item->product_id,
                    $product ? $product->title : '',
                    $cart_item->quantity,
                    $cart_item->unit_price,
                    $cart_item->currency,
                    $cart_item->meta
                )
            );
        }

        $order = $this->repository->find( $order->id );

        // Charge the gateway now that the order, its id and its total exist (see Payment\Application\PaymentService
        // for the inline versus intent-first flows this branches on). When the Payment module is not active, the
        // status stays at $initial_payment_status, the default from Settings → Payments.
        if ( ! $is_free && $payment_service && ( $payment_intent_id || $payment_method ) ) {
            $result = $payment_intent_id
                ? $payment_service->finalize_intent_for_order( $order->id, (string) $payment_intent_id )
                : $payment_service->authorize_for_order( (string) $payment_method, $order->id, $order->total, (string) $order->currency, array(
                    'customer_email' => $customer_email,
                    'customer_name'  => $customer_name,
                ) );

            $failed = $result
                ? ! in_array( $result->to_order_payment_status(), array( PaymentStatus::PAID, PaymentStatus::PENDING ), true )
                : (bool) $payment_intent_id;

            // As when a card is declined before the order: nothing was sold, so no order remains, and the shopper
            // still has the cart to try again. Nothing has been told about this order yet.
            if ( $failed ) {
                $this->repository->delete( (int) $order->id );

                throw new \VuloCart\Cart\Domain\CartItemRejected( esc_html( $result && $result->error_message ? $result->error_message : __( 'The payment was not completed. Please pay again.', 'vulocart' ) ) );
            }

            if ( $result ) {
                $order->payment_status         = $result->to_order_payment_status();
                $order->gateway_transaction_id = $result->gateway_transaction_id;
                $order->authorized_amount      = $result->authorized_amount;
                $order->captured_amount        = $result->captured_amount;
                $order                         = $this->repository->update( $order );
            }
        }

        $this->cart_service->clear_cart( $cart_token );
        $this->events->dispatch( 'order_created', array( 'order' => $order ) );

        return $order;
    }

    /**
     * The stock one order line uses: by default its own product and quantity. A bundle answers with the products
     * inside it, so whatever takes stock for an order (vulocart-pro's Inventory and Product Variants modules) takes
     * it from each of them rather than from the bundle.
     *
     * @param OrderItem $item  The line.
     * @param Order     $order The order it belongs to.
     * @return array<int, array{product_id: int, quantity: int, variant_id: int}>
     */
    public function stock_lines( OrderItem $item, Order $order ): array {
        $default = \VuloCart\Application\ProductStock::own_line( $item, (int) $item->quantity );

        /**
         * `vulocart_order_item_stock_lines` - which products' stock an order line uses, and how much of each.
         *
         * @param array<int, array{product_id: int, quantity: int, variant_id: int}> $lines Its own product, quantity and variant (0 for none).
         * @param OrderItem                                                          $item  The line.
         * @param Order                                                              $order The order.
         */
        return \VuloCart\Application\ProductStock::clean_lines( apply_filters( 'vulocart_order_item_stock_lines', $default, $item, $order ) );
    }

    /**
     * Claims the right to take an order's units off stock. True once per order, however many payment events arrive.
     *
     * @param int $id Order id.
     * @return bool
     */
    public function claim_stock( int $id ): bool {
        return $this->repository->claim_stock( $id );
    }

    /**
     * Persists an Order object whose payment-related fields
     * (`payment_status`/`gateway_transaction_id`/`authorized_amount`/
     * `captured_amount`) a caller has already mutated directly (an
     * admin-triggered capture/cancel, `Payment\Rest`'s own
     * `capture_order_payment()`/`cancel_order_payment()`) - and
     * broadcasts `order_payment_status_changed`. Kept generic (accepts
     * an already-mutated Order rather than a status string) since a
     * gateway capture can change `authorized_amount`/`captured_amount`
     * without necessarily changing `payment_status` itself (a partial
     * capture stays 'pending' until the full amount is settled).
     *
     * @param Order $order An order with already-mutated payment fields.
     * @return Order The same order, freshly re-read from storage.
     */
    public function apply_payment_result( Order $order ) {
        $order = $this->repository->update( $order );

        $this->events->dispatch( 'order_payment_status_changed', array( 'order' => $order ) );

        return $order;
    }

    /**
     * Issues a refund, going through the order's own linked payment
     * gateway first (when one exists) before recording the resulting
     * amount - the gateway-aware entrypoint `Order\Rest::refund_item()`
     * calls; refund_order() itself stays the plain "just record these
     * numbers" primitive for orders with no gateway to call (pre-Payment-
     * Framework orders, or a merchant recording an out-of-band
     * adjustment). When the gateway refuses, nothing on the order changes.
     *
     * @param int   $id     Order id.
     * @param float $amount Amount to refund.
     * @return Order|\WP_Error|null Null if no order with this id exists; WP_Error with the reason when no money was returned.
     */
    public function refund_order_via_gateway( $id, $amount ) {
        $lock = 'refund_' . (int) $id;

        // A second click must see what the first one refunded.
        if ( ! Lock::acquire( $lock ) ) {
            return new \WP_Error( 'vulocart_refund_in_progress', __( 'A refund for this order is already in progress. Please wait a moment.', 'vulocart' ), array( 'status' => 409 ) );
        }

        try {
            return $this->refund_through_gateway( (int) $id, (float) $amount );
        } finally {
            Lock::release( $lock );
        }
    }

    /**
     * What can still be refunded on an order: what its gateway took and still has or, when none did (paid by hand),
     * the total less earlier refunds. 0 for an order that was never paid.
     *
     * @param Order $order The order.
     * @return float
     */
    public function refundable_amount( Order $order ): float {
        if ( $order->captured_amount > 0 ) {
            $left = (float) $order->captured_amount;
        } elseif ( in_array( $order->payment_status, array( PaymentStatus::PAID, PaymentStatus::REFUNDED ), true ) ) {
            $left = (float) $order->total - (float) $order->refunded_amount;
        } else {
            $left = 0.0;
        }

        return max( 0.0, \VuloCart\Currency::round( $left, (string) $order->currency ) );
    }

    /**
     * Sends the refund to the gateway and records it. See refund_order_via_gateway().
     *
     * @param int   $id     Order id.
     * @param float $amount Amount to refund.
     * @return Order|\WP_Error|null
     */
    private function refund_through_gateway( int $id, float $amount ) {
        $order = $this->repository->find( $id );

        if ( ! $order ) {
            return null;
        }

        $amount = \VuloCart\Currency::round( $amount, (string) $order->currency );
        $left   = $this->refundable_amount( $order );

        if ( $amount <= 0 || $amount > $left + 0.0001 ) {
            return new \WP_Error(
                'vulocart_refund_too_large',
                $left > 0
                    /* translators: 1: amount, 2: currency code. */
                    ? sprintf( __( 'At most %1$s %2$s can still be refunded on this order.', 'vulocart' ), number_format_i18n( $left, 2 ), (string) $order->currency )
                    : __( 'Nothing is left to refund on this order.', 'vulocart' ),
                array( 'status' => 409 )
            );
        }

        $payment_service = $this->resolve_optional_service( 'payment_service' );

        if ( $payment_service && $order->payment_method ) {
            $result = $payment_service->refund_for_order( $order->payment_method, $order->gateway_transaction_id, $order->id, (float) $amount, (string) $order->currency );

            // Paid online, but whatever took the payment (a module that was switched off) is not here to return it.
            if ( ! $result && $order->gateway_transaction_id ) {
                return new \WP_Error(
                    'vulocart_refund_failed',
                    /* translators: %s: payment method id. */
                    sprintf( __( 'Nothing was refunded: the payment method that took this payment (%s) is switched off. Switch it on and try again.', 'vulocart' ), $order->payment_method ),
                    array( 'status' => 409 )
                );
            }

            if ( $result && ! $result->success ) {
                return new \WP_Error(
                    'vulocart_refund_failed',
                    /* translators: %s: the payment gateway's reason. */
                    sprintf( __( 'Nothing was refunded. The payment gateway answered: %s', 'vulocart' ), $result->error_message ? $result->error_message : __( 'no reason given', 'vulocart' ) ),
                    array( 'status' => 409 )
                );
            }

            if ( $result ) {
                $order->captured_amount = max( 0.0, $order->captured_amount - (float) $amount );
            }
        }

        $order->payment_status  = PaymentStatus::REFUNDED;
        $order->refunded_amount = ( $order->refunded_amount ? $order->refunded_amount : 0.0 ) + (float) $amount;
        $this->note_refund( $order, (float) $amount );
        $order = $this->repository->update( $order );

        $this->events->dispatch( 'order_payment_status_changed', array( 'order' => $order ) );
        $this->events->dispatch( 'order_refunded', array( 'order' => $order ) );

        return $order;
    }

    /**
     * Notes on an order when money went back (`meta.refunds`): a tax report counts it in the period of the refund.
     *
     * @param Order $order  The order; the caller saves it.
     * @param float $amount What was refunded now.
     * @return void
     */
    private function note_refund( Order $order, float $amount ): void {
        $amount = round( $amount, 4 );

        if ( $amount <= 0 ) {
            return;
        }

        $order->meta              = is_array( $order->meta ) ? $order->meta : array();
        $order->meta['refunds']   = array_values( (array) ( $order->meta['refunds'] ?? array() ) );
        $order->meta['refunds'][] = array(
            'amount' => $amount,
            'at'     => gmdate( 'Y-m-d H:i:s' ),
        );
    }

    /**
     * The rate an order placed now keeps, see Order::$exchange_rate.
     *
     * @param string|null $currency The order's currency.
     * @return float
     */
    private static function exchange_rate( $currency ): float {
        $rate = \VuloCart\Currency::rate( $currency );

        return $rate > 0 ? $rate : 1.0;
    }

    /**
     * What an order keeps about its tax (`meta.tax`): the country, and the net and tax of every line and of shipping.
     *
     * @param array<string, mixed> $tax   What TaxService::calculate_cart() answered.
     * @param array<int, object>   $items The lines, each with `product_id` and `meta`, in the same order.
     * @return array<string, mixed>
     */
    private function tax_details( array $tax, array $items ): array {
        $details = array_intersect_key( $tax, array_flip( array( 'country', 'state', 'inclusive', 'included', 'source', 'lines', 'items', 'shipping' ) ) );

        foreach ( array_values( $items ) as $at => $item ) {
            if ( isset( $details['items'][ $at ] ) ) {
                // Goods and services have different places in a tax return.
                $details['items'][ $at ]['ships'] = $this->cart_service->item_needs_shipping( $this->product_service->get_product( $item->product_id ), $item->meta );
            }
        }

        return $details;
    }

    /**
     * Creates a draft order directly from a merchant-picked list of
     * products - no cart involved. Backs the admin grid's "Add New" page
     * (OrderAdd.tsx) and the "Draft Orders" submenu
     * (`FulfillmentStatus::DRAFT`) - an admin building an order on a
     * customer's behalf (phone/email order) before it's actually placed.
     * Same item-snapshotting shape as create_from_cart(), just sourced
     * from a plain `{product_id, quantity}[]` array instead of a Cart.
     *
     * @param array{product_id: int, quantity: int, unit_price?: float, title?: string, meta?: array}[] $items Products and quantities to snapshot onto the order. `unit_price`, `title` and `meta` are for internal callers (a subscription renewal bills its own snapshotted amount, not today's product price); the admin REST route never passes them.
     * @param string|null                              $customer_email Buyer's email, if given.
     * @param string|null                              $customer_name  Buyer's display name, if given.
     * @param string|null                              $payment_method Chosen payment method id, if this order is already paid (a recurring-billing engine's own renewal order, for instance) - left null for a genuine draft with nothing charged yet.
     * @param array<string, mixed>                     $details        For internal callers that write a finished order rather than a draft (a subscription renewal): `fulfillment_status`, `customer_phone`, `customer_user_id`, `billing_address`, `shipping_address`, `shipping_method`, and `shipping_cost` and `tax_amount`, which are added to the total; `tax`, what TaxService::calculate_cart() answered; `currency`, what the amounts are in (the first product's by default); `charges`, amounts besides products, shipping and tax, see OrderCharges.
     * @return Order
     * @throws \InvalidArgumentException If $items is empty or references no valid product.
     */
    public function create_manual_order( array $items, $customer_email = null, $customer_name = null, $payment_method = null, array $details = array() ) {
        if ( empty( $items ) ) {
            throw new \InvalidArgumentException( 'At least one item is required.' );
        }

        $snapshots = array();
        $subtotal  = 0.0;
        $currency  = isset( $details['currency'] ) && '' !== $details['currency'] ? \VuloCart\Currency::code( (string) $details['currency'] ) : null;

        foreach ( $items as $item ) {
            $product = $this->product_service->get_product( absint( $item['product_id'] ) );

            if ( $product ) {
                // Never the currency of a shopper whose request happens to create this order.
                $product = null === $currency ? ( $product->original ? $product->original : $product ) : \VuloCart\Currency::localize( $product, $currency );
            }

            if ( ! $product ) {
                continue;
            }

            $quantity = max( 1, absint( $item['quantity'] ) );

            if ( isset( $item['unit_price'] ) ) {
                $unit_price = max( 0.0, (float) $item['unit_price'] );
            } else {
                /**
                 * `vulocart_manual_order_unit_price` - what a product costs on an order made by hand without a price
                 * given. A module that works the price out (vulocart-pro's Bundles) answers here.
                 *
                 * @param float                            $price   The product's own price.
                 * @param \VuloCart\Domain\Product\Product $product The product, in the order's currency.
                 */
                $unit_price = max( 0.0, (float) apply_filters( 'vulocart_manual_order_unit_price', null === $product->price ? 0.0 : (float) $product->price, $product ) );
            }

            $currency   = $currency ?? $product->currency;

            $snapshots[] = array(
                'product_id' => $product->id,
                'title'       => isset( $item['title'] ) && '' !== $item['title'] ? sanitize_text_field( (string) $item['title'] ) : $product->title,
                'quantity'    => $quantity,
                'unit_price'  => $unit_price,
                'currency'    => $currency,
                'meta'        => isset( $item['meta'] ) && is_array( $item['meta'] ) ? $item['meta'] : array(),
            );

            $subtotal += $unit_price * $quantity;
        }

        if ( empty( $snapshots ) ) {
            throw new \InvalidArgumentException( 'None of the given items reference a valid product.' );
        }

        $shipping_cost = (float) ( $details['shipping_cost'] ?? 0 );
        $tax_amount    = (float) ( $details['tax_amount'] ?? 0 );
        $charges       = \VuloCart\Order\Domain\OrderCharges::clean( $details['charges'] ?? array(), $currency );

        $order = new Order(
            null,
            null,
            wp_generate_uuid4(),
            null,
            $customer_email,
            $customer_name,
            PaymentStatus::PENDING,
            $details['fulfillment_status'] ?? FulfillmentStatus::DRAFT,
            $currency,
            $subtotal,
            $details ? \VuloCart\Currency::round( $subtotal + $shipping_cost + $tax_amount + \VuloCart\Order\Domain\OrderCharges::total( $charges ), $currency ) : $subtotal,
            null,
            array(),
            array(),
            null,
            null,
            $details['customer_phone'] ?? null,
            $details['customer_user_id'] ?? null,
            $details['billing_address'] ?? null,
            $details['shipping_address'] ?? null,
            $details['shipping_method'] ?? null,
            $shipping_cost,
            $tax_amount,
            $payment_method
        );

        $order->exchange_rate = self::exchange_rate( $currency );

        if ( isset( $details['tax'] ) && is_array( $details['tax'] ) ) {
            $order->meta['tax'] = $this->tax_details( $details['tax'], array_map( static fn( $snapshot ) => (object) $snapshot, $snapshots ) );
        }

        if ( $charges ) {
            $order->meta['charges'] = $charges;
        }

        $order = $this->repository->insert( $order );

        foreach ( $snapshots as $snapshot ) {
            $this->repository->insert_item(
                new OrderItem(
                    null,
                    $order->id,
                    $snapshot['product_id'],
                    $snapshot['title'],
                    $snapshot['quantity'],
                    $snapshot['unit_price'],
                    $snapshot['currency'],
                    $snapshot['meta']
                )
            );
        }

        $order = $this->repository->find( $order->id );

        $this->events->dispatch( 'order_created', array( 'order' => $order ) );

        return $order;
    }

    /**
     * Transitions an order's fulfillment status and broadcasts
     * `order_fulfillment_status_changed`.
     *
     * @param int    $id     Order id.
     * @param string $status One of FulfillmentStatus's constants.
     * @return Order|null Null if no order with this id exists.
     * @throws \InvalidArgumentException If $status isn't a known FulfillmentStatus.
     */
    public function update_fulfillment_status( $id, $status ) {
        if ( ! in_array( $status, FulfillmentStatus::all(), true ) ) {
            throw new \InvalidArgumentException( 'Unknown fulfillment status.' );
        }

        $order = $this->repository->find( $id );

        if ( ! $order ) {
            return null;
        }

        $order->fulfillment_status = $status;
        $order                     = $this->repository->update( $order );

        $this->events->dispatch( 'order_fulfillment_status_changed', array( 'order' => $order ) );

        return $order;
    }

    /**
     * Fills in or corrects the details an order was placed without - contact, addresses, shipping and payment
     * method. Only the keys present in $fields change; addresses are sanitised to the stable address shape.
     *
     * @param int                  $id     Order id.
     * @param array<string, mixed> $fields Any of customer_email, customer_name, customer_phone, shipping_method,
     *                                     payment_method, shipping_address, billing_address.
     * @return Order|null Null if no order with this id exists.
     * @throws \InvalidArgumentException If the email is not a valid address.
     */
    public function update_details( $id, array $fields ) {
        $order = $this->repository->find( $id );

        if ( ! $order ) {
            return null;
        }

        if ( array_key_exists( 'customer_email', $fields ) ) {
            $email = sanitize_email( (string) $fields['customer_email'] );

            if ( '' !== (string) $fields['customer_email'] && ! is_email( $email ) ) {
                throw new \InvalidArgumentException( 'That email address is not valid.' );
            }

            $order->customer_email = '' === $email ? null : $email;
        }

        foreach ( array( 'customer_name', 'customer_phone', 'shipping_method', 'payment_method' ) as $key ) {
            if ( array_key_exists( $key, $fields ) ) {
                $value        = sanitize_text_field( (string) $fields[ $key ] );
                $order->$key = '' === $value ? null : $value;
            }
        }

        // The name the shopper chose belongs to the method they chose.
        if ( array_key_exists( 'shipping_method', $fields ) && is_array( $order->meta ) ) {
            unset( $order->meta['shipping_label'] );
        }

        foreach ( array( 'shipping_address', 'billing_address' ) as $key ) {
            if ( array_key_exists( $key, $fields ) && is_array( $fields[ $key ] ) ) {
                $bag = array();

                foreach ( array( 'full_name', 'phone', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) as $field ) {
                    $bag[ $field ] = isset( $fields[ $key ][ $field ] ) ? sanitize_text_field( (string) $fields[ $key ][ $field ] ) : '';
                }

                $order->$key = $bag;
            }
        }

        return $this->repository->update( $order );
    }

    /**
     * Removes the buyer's personal data from an order (a personal data erasure request, Privacy): email, name, phone
     * and both addresses. The amounts, lines and statuses stay, as the store's sales record.
     *
     * @param int $id Order id.
     * @return Order|null Null when there is no such order.
     */
    public function anonymise( $id ) {
        $order = $this->repository->find( (int) $id );

        if ( ! $order ) {
            return null;
        }

        $order->customer_email   = null;
        $order->customer_name    = null;
        $order->customer_phone   = null;
        $order->billing_address  = null;
        $order->shipping_address = null;

        return $this->repository->update( $order );
    }

    /**
     * Emails the customer a payment request and remembers when (in the order's `meta`, newest last).
     *
     * @param int $id Order id.
     * @return Order|null Null if no order with this id exists.
     * @throws \InvalidArgumentException If the order has no customer email, or is already paid.
     * @throws \RuntimeException If the mail could not be sent.
     */
    public function request_payment( $id ) {
        $order = $this->repository->find( $id );

        if ( ! $order ) {
            return null;
        }

        if ( empty( $order->customer_email ) ) {
            throw new \InvalidArgumentException( 'Add the customer\'s email address first.' );
        }

        if ( in_array( $order->payment_status, array( PaymentStatus::PAID, PaymentStatus::REFUNDED ), true ) ) {
            throw new \InvalidArgumentException( 'This order is already paid.' );
        }

        if ( ! \VuloCart\Notifications\OrderEmails::send_payment_request( $order ) ) {
            throw new \RuntimeException( 'The email could not be sent.' );
        }

        $order->meta                     = is_array( $order->meta ) ? $order->meta : array();
        $order->meta['payment_requests'] = array_slice( array_merge( (array) ( $order->meta['payment_requests'] ?? array() ), array( current_time( 'mysql' ) ) ), -10 );

        return $this->repository->update( $order );
    }

    /**
     * Sets one key of an order's `meta` (a module's own record on the order, such as the coupon it used). A null
     * value removes the key.
     *
     * @param int    $id    Order id.
     * @param string $key   Meta key.
     * @param mixed  $value Any JSON-encodable value.
     * @return Order|null Null if no order with this id exists.
     */
    public function set_meta( $id, string $key, $value ) {
        $order = $this->repository->find( $id );

        if ( ! $order ) {
            return null;
        }

        $order->meta = is_array( $order->meta ) ? $order->meta : array();

        if ( null === $value ) {
            unset( $order->meta[ $key ] );
        } else {
            $order->meta[ $key ] = $value;
        }

        return $this->repository->update( $order );
    }

    /**
     * Replaces an order's free-form tags (kept in the order's `meta`).
     *
     * @param int      $id   Order id.
     * @param string[] $tags The tags, in order.
     * @return Order|null Null if no order with this id exists.
     */
    public function set_tags( $id, array $tags ) {
        $order = $this->repository->find( $id );

        if ( ! $order ) {
            return null;
        }

        $clean = array();

        foreach ( $tags as $tag ) {
            $tag = trim( (string) $tag );

            if ( '' !== $tag && ! in_array( $tag, $clean, true ) ) {
                $clean[] = mb_substr( $tag, 0, 40 );
            }
        }

        $order->meta         = is_array( $order->meta ) ? $order->meta : array();
        $order->meta['tags'] = array_slice( $clean, 0, 20 );

        return $this->repository->update( $order );
    }

    /**
     * Changes an order's payment status and broadcasts `order_payment_status_changed` (plus `order_refunded` when the
     * new status is 'refunded'). Prefer refund_order() when refunding a specific amount: this method alone does not
     * touch `refunded_amount`.
     *
     * @param int    $id     Order id.
     * @param string $status One of PaymentStatus's constants.
     * @return Order|null Null if no order with this id exists.
     * @throws \InvalidArgumentException If $status isn't a known PaymentStatus.
     */
    public function update_payment_status( $id, $status ) {
        if ( ! in_array( $status, PaymentStatus::all(), true ) ) {
            throw new \InvalidArgumentException( 'Unknown payment status.' );
        }

        $order = $this->repository->find( $id );

        if ( ! $order ) {
            return null;
        }

        // Marked as refunded by hand, without an amount: all of it.
        if ( PaymentStatus::REFUNDED === $status && PaymentStatus::REFUNDED !== $order->payment_status && null === $order->refunded_amount ) {
            $this->note_refund( $order, (float) $order->total );
        }

        $order->payment_status = $status;
        $order                 = $this->repository->update( $order );

        $this->events->dispatch( 'order_payment_status_changed', array( 'order' => $order ) );

        if ( PaymentStatus::REFUNDED === $status ) {
            $this->events->dispatch( 'order_refunded', array( 'order' => $order ) );
        }

        return $order;
    }

    /**
     * Issues a refund: sets payment_status to 'refunded' and records the
     * refunded amount (partial or full - not validated against $total
     * here, since a merchant may legitimately record a refund alongside a
     * restocking fee or other adjustment that changes the effective
     * amount).
     *
     * @param int   $id     Order id.
     * @param float $amount Amount refunded.
     * @return Order|null Null if no order with this id exists.
     */
    public function refund_order( $id, $amount ) {
        $order = $this->repository->find( $id );

        if ( ! $order ) {
            return null;
        }

        $this->note_refund( $order, (float) $amount - (float) $order->refunded_amount );

        $order->payment_status  = PaymentStatus::REFUNDED;
        $order->refunded_amount = (float) $amount;
        $order                  = $this->repository->update( $order );

        $this->events->dispatch( 'order_payment_status_changed', array( 'order' => $order ) );
        $this->events->dispatch( 'order_refunded', array( 'order' => $order ) );

        return $order;
    }

    /**
     * Transitions many orders to the same new fulfillment status in one
     * call - backs the admin grid's bulk-action dropdown (OrdersList.tsx).
     * Reuses update_fulfillment_status() per id, same reasoning
     * update_status() used to document: every transition goes through the
     * exact same single-order code path regardless of how it was
     * triggered.
     *
     * @param int[]  $ids    Order ids to transition.
     * @param string $status One of FulfillmentStatus's constants.
     * @return int Number of orders actually found and updated.
     * @throws \InvalidArgumentException If $status isn't a known FulfillmentStatus.
     */
    public function bulk_update_fulfillment_status( array $ids, string $status ): int {
        if ( ! in_array( $status, FulfillmentStatus::all(), true ) ) {
            throw new \InvalidArgumentException( 'Unknown fulfillment status.' );
        }

        $updated = 0;

        foreach ( $ids as $id ) {
            if ( $this->update_fulfillment_status( (int) $id, $status ) ) {
                ++$updated;
            }
        }

        return $updated;
    }

    /**
     * Transitions many orders to the same new payment status in one call -
     * same reasoning as bulk_update_fulfillment_status().
     *
     * @param int[]  $ids    Order ids to transition.
     * @param string $status One of PaymentStatus's constants.
     * @return int Number of orders actually found and updated.
     * @throws \InvalidArgumentException If $status isn't a known PaymentStatus.
     */
    public function bulk_update_payment_status( array $ids, string $status ): int {
        if ( ! in_array( $status, PaymentStatus::all(), true ) ) {
            throw new \InvalidArgumentException( 'Unknown payment status.' );
        }

        $updated = 0;

        foreach ( $ids as $id ) {
            if ( $this->update_payment_status( (int) $id, $status ) ) {
                ++$updated;
            }
        }

        return $updated;
    }

    /**
     * Permanently deletes an order and its line items. `order_deleted` is broadcast with the order as it was, so
     * the customer's totals are recounted and any module keeping its own rows for the order can tidy up.
     *
     * @param int $id Order id.
     * @return bool True if the order existed and was deleted.
     */
    public function delete_order( $id ): bool {
        $order = $this->repository->find( (int) $id );

        if ( ! $order || ! $this->repository->delete( (int) $id ) ) {
            return false;
        }

        $this->events->dispatch( 'order_deleted', array( 'order' => $order ) );

        return true;
    }

    /**
     * Deletes many orders through the same single-order path.
     *
     * @param int[] $ids Order ids.
     * @return int Number of orders actually deleted.
     */
    public function bulk_delete( array $ids ): int {
        $deleted = 0;

        foreach ( $ids as $id ) {
            if ( $this->delete_order( (int) $id ) ) {
                ++$deleted;
            }
        }

        return $deleted;
    }
}
