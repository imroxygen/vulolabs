<?php
/**
 * Rest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Coupons;

defined( 'ABSPATH' ) || exit;

/**
 * Coupon routes.
 *
 * - `GET|POST /coupons`, `PATCH|DELETE /coupons/{id}`: the admin list (`manage_options`).
 * - `POST /coupons/apply` and `POST /coupons/remove`: the checkout's coupon field. Public, because a guest has no
 *   WordPress session; they only act on the cart whose token is sent, and only change which code that cart uses.
 *
 * @class       Rest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Rest extends \WP_REST_Controller {

    /**
     * Codes that don't work one address may try in 15 minutes (apply()).
     */
    const MAX_FAILED_ATTEMPTS = 10;

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'coupons';

    /**
     * Coupon storage and rules.
     *
     * @var CouponRepository
     */
    private $coupons;

    /**
     * Applies coupons to carts.
     *
     * @var Discounts
     */
    private $discounts;

    /**
     * Rest constructor.
     *
     * @param CouponRepository $coupons   Coupon storage and rules.
     * @param Discounts        $discounts Applies coupons to carts.
     */
    public function __construct( CouponRepository $coupons, Discounts $discounts ) {
        $this->coupons   = $coupons;
        $this->discounts = $discounts;

        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Registers the routes.
     *
     * @return void
     */
    public function register_routes(): void {
        $namespace = VuloCart()->rest_namespace;
        $admin     = array( $this, 'admin_permissions_check' );

        register_rest_route(
            $namespace,
            '/coupons',
            array(
                array(
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_items' ),
                    'permission_callback' => $admin,
                ),
                array(
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'create_item' ),
                    'permission_callback' => $admin,
                ),
            )
        );

        register_rest_route(
            $namespace,
            '/coupons/(?P<id>\d+)',
            array(
                array(
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update_item' ),
                    'permission_callback' => $admin,
                ),
                array(
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'delete_item' ),
                    'permission_callback' => $admin,
                ),
            )
        );

        register_rest_route(
            $namespace,
            '/coupons/apply',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'apply' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            $namespace,
            '/coupons/remove',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'remove' ),
                'permission_callback' => '__return_true',
            )
        );
    }

    /**
     * Whether the current user can manage coupons.
     *
     * @return bool
     */
    public function admin_permissions_check() {
        return current_user_can( 'manage_options' );
    }

    /**
     * A coupon row as the API returns it.
     *
     * @param array<string, mixed> $row Coupon row.
     * @return array<string, mixed>
     */
    private function to_response( array $row ): array {
        return array(
            'id'           => (int) $row['id'],
            'code'         => (string) $row['code'],
            'amount_type'  => (string) $row['amount_type'],
            'amount'       => (float) $row['amount'],
            'min_subtotal' => null === $row['min_subtotal'] ? null : (float) $row['min_subtotal'],
            'usage_limit'  => null === $row['usage_limit'] ? null : (int) $row['usage_limit'],
            'times_used'   => (int) $row['times_used'],
            'expires_at'   => $row['expires_at'],
            'is_active'    => (bool) $row['is_active'],
            'created_at'   => $row['created_at'],
            'updated_at'   => $row['updated_at'],
        );
    }

    /**
     * The fields a create or update request sets, sanitized. Only fields present in the request are returned.
     *
     * @param \WP_REST_Request $request Request.
     * @return array<string, mixed>|\WP_Error
     */
    private function fields( $request ) {
        $params = $request->get_params();
        $data   = array();

        if ( array_key_exists( 'code', $params ) ) {
            $code = CouponRepository::normalize( sanitize_text_field( (string) $params['code'] ) );

            if ( '' === $code || strlen( $code ) > 50 ) {
                return new \WP_Error( 'vulocart_invalid_coupon_code', esc_html__( 'Enter a code of up to 50 characters.', 'vulocart' ), array( 'status' => 400 ) );
            }

            $data['code'] = $code;
        }

        if ( array_key_exists( 'amount_type', $params ) ) {
            $type = sanitize_key( (string) $params['amount_type'] );

            if ( ! in_array( $type, array( 'percentage', 'fixed' ), true ) ) {
                return new \WP_Error( 'vulocart_invalid_coupon_type', esc_html__( 'The discount type must be a percentage or a fixed amount.', 'vulocart' ), array( 'status' => 400 ) );
            }

            $data['amount_type'] = $type;
        }

        if ( array_key_exists( 'amount', $params ) ) {
            $data['amount'] = round( max( 0.0, (float) $params['amount'] ), 2 );
        }

        foreach ( array( 'min_subtotal', 'usage_limit' ) as $key ) {
            if ( array_key_exists( $key, $params ) ) {
                $value        = $params[ $key ];
                $data[ $key ] = ( null === $value || '' === $value ) ? null : ( 'usage_limit' === $key ? absint( $value ) : round( max( 0.0, (float) $value ), 2 ) );
            }
        }

        if ( array_key_exists( 'expires_at', $params ) ) {
            $value = $params['expires_at'];

            if ( null === $value || '' === $value ) {
                $data['expires_at'] = null;
            } else {
                $time = strtotime( (string) $value );

                if ( false === $time ) {
                    return new \WP_Error( 'vulocart_invalid_coupon_expiry', esc_html__( 'The expiry date is not a valid date.', 'vulocart' ), array( 'status' => 400 ) );
                }

                $data['expires_at'] = gmdate( 'Y-m-d H:i:s', $time );
            }
        }

        if ( array_key_exists( 'is_active', $params ) ) {
            $data['is_active'] = rest_sanitize_boolean( $params['is_active'] ) ? 1 : 0;
        }

        $type   = $data['amount_type'] ?? null;
        $amount = $data['amount'] ?? null;

        if ( 'percentage' === $type && null !== $amount && $amount > 100 ) {
            return new \WP_Error( 'vulocart_invalid_coupon_amount', esc_html__( 'A percentage discount cannot be more than 100.', 'vulocart' ), array( 'status' => 400 ) );
        }

        return $data;
    }

    /**
     * `GET /coupons`.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response
     */
    public function get_items( $request ) {
        unset( $request );

        return rest_ensure_response( array_map( array( $this, 'to_response' ), $this->coupons->list_all() ) );
    }

    /**
     * `POST /coupons`.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function create_item( $request ) {
        $data = $this->fields( $request );

        if ( is_wp_error( $data ) ) {
            return $data;
        }

        if ( empty( $data['code'] ) ) {
            return new \WP_Error( 'vulocart_missing_coupon_code', esc_html__( 'A coupon code is required.', 'vulocart' ), array( 'status' => 400 ) );
        }

        if ( $this->coupons->find_by_code( $data['code'] ) ) {
            return new \WP_Error( 'vulocart_duplicate_coupon_code', esc_html__( 'A coupon with this code already exists.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $row = $this->coupons->insert(
            $data + array(
                'amount_type' => 'percentage',
                'amount'      => 0,
                'is_active'   => 1,
            )
        );

        if ( ! $row ) {
            return new \WP_Error( 'vulocart_coupon_not_saved', esc_html__( 'The coupon could not be saved.', 'vulocart' ), array( 'status' => 500 ) );
        }

        $response = rest_ensure_response( $this->to_response( $row ) );
        $response->set_status( 201 );

        return $response;
    }

    /**
     * `PATCH /coupons/{id}`.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function update_item( $request ) {
        $id   = absint( $request->get_param( 'id' ) );
        $data = $this->fields( $request );

        if ( is_wp_error( $data ) ) {
            return $data;
        }

        if ( isset( $data['code'] ) ) {
            $same = $this->coupons->find_by_code( $data['code'] );

            if ( $same && (int) $same['id'] !== $id ) {
                return new \WP_Error( 'vulocart_duplicate_coupon_code', esc_html__( 'A coupon with this code already exists.', 'vulocart' ), array( 'status' => 400 ) );
            }
        }

        $row = $this->coupons->update( $id, $data );

        if ( ! $row ) {
            return new \WP_Error( 'vulocart_coupon_not_found', esc_html__( 'No coupon exists with this id.', 'vulocart' ), array( 'status' => 404 ) );
        }

        if ( 'percentage' === $row['amount_type'] && (float) $row['amount'] > 100 ) {
            $row = $this->coupons->update( $id, array( 'amount' => 100 ) );
        }

        return rest_ensure_response( $this->to_response( $row ) );
    }

    /**
     * `DELETE /coupons/{id}`.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function delete_item( $request ) {
        if ( ! $this->coupons->delete( absint( $request->get_param( 'id' ) ) ) ) {
            return new \WP_Error( 'vulocart_coupon_not_found', esc_html__( 'No coupon exists with this id.', 'vulocart' ), array( 'status' => 404 ) );
        }

        return rest_ensure_response( array( 'deleted' => true ) );
    }

    /**
     * The cart a checkout request is about, or an error.
     *
     * @param \WP_REST_Request $request Request.
     * @return \VuloCart\Cart\Domain\Cart|\WP_Error
     */
    private function cart( $request ) {
        $token = $request->get_header( 'X-Cart-Token' );
        $token = $token ? $token : (string) $request->get_param( 'cart_token' );
        $token = substr( (string) preg_replace( '/[^a-zA-Z0-9-]/', '', (string) $token ), 0, 64 );
        $cart  = '' !== $token ? VuloCart()->cart_service->find_cart( $token ) : null;

        if ( ! $cart || empty( $cart->items ) ) {
            return new \WP_Error( 'vulocart_empty_cart', esc_html__( 'Your cart is empty.', 'vulocart' ), array( 'status' => 400 ) );
        }

        return $cart;
    }

    /**
     * `POST /coupons/apply`: checks a code against the cart and, when it can be used, applies it to the checkout.
     * Replaces any code applied before (one code per order). To stop codes being guessed, one address may try
     * MAX_FAILED_ATTEMPTS codes that don't work in 15 minutes; after that every try is refused with a 429.
     *
     * @param \WP_REST_Request $request Request with `code` and the cart token.
     * @return \WP_REST_Response|\WP_Error
     */
    public function apply( $request ) {
        $cart = $this->cart( $request );

        if ( is_wp_error( $cart ) ) {
            return $cart;
        }

        $code = CouponRepository::normalize( sanitize_text_field( (string) $request->get_param( 'code' ) ) );

        if ( '' === $code ) {
            return new \WP_Error( 'vulocart_missing_coupon_code', esc_html__( 'Enter a coupon code.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $address  = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : false; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as an IP address. filter_input( INPUT_SERVER ) returns nothing on some FastCGI hosts, which would put every visitor in one bucket.
        $limit    = 'vulocart_coupon_tries_' . md5( $address ? $address : 'unknown' );
        $failures = (int) get_transient( $limit );

        if ( $failures >= self::MAX_FAILED_ATTEMPTS ) {
            return new \WP_Error( 'vulocart_coupon_throttled', esc_html__( 'Too many codes were tried. Please wait a few minutes and try again.', 'vulocart' ), array( 'status' => 429 ) );
        }

        $subtotal = (float) VuloCart()->cart_service->get_totals( $cart )['subtotal'];
        $coupon   = $this->coupons->find_by_code( $code );
        $problem  = $coupon ? $this->coupons->problem( $coupon, $subtotal ) : __( 'This coupon code is not valid.', 'vulocart' );

        if ( null !== $problem ) {
            set_transient( $limit, $failures + 1, 15 * MINUTE_IN_SECONDS );

            return new \WP_Error( 'vulocart_invalid_coupon', esc_html( $problem ), array( 'status' => 400 ) );
        }

        VuloCart()->checkout_service->start_session( $cart->token, 'multi_step' );
        VuloCart()->checkout_service->update_progress( $cart->token, array( 'meta' => array( Discounts::SESSION_KEY => $coupon['code'] ) ) );

        return rest_ensure_response(
            array(
                'code'     => (string) $coupon['code'],
                'discount' => CouponRepository::discount( $coupon, $subtotal ),
            )
        );
    }

    /**
     * `POST /coupons/remove`: takes the applied code off the checkout.
     *
     * @param \WP_REST_Request $request Request with the cart token.
     * @return \WP_REST_Response|\WP_Error
     */
    public function remove( $request ) {
        $cart = $this->cart( $request );

        if ( is_wp_error( $cart ) ) {
            return $cart;
        }

        VuloCart()->checkout_service->update_progress( $cart->token, array( 'meta' => array( Discounts::SESSION_KEY => null ) ) );

        return rest_ensure_response( array( 'removed' => true ) );
    }
}
