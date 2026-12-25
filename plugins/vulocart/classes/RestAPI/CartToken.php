<?php
/**
 * CartToken class file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI;

defined( 'ABSPATH' ) || exit;

/**
 * The cart a storefront request is about. Free's and Pro's controllers use it.
 *
 * @class       CartToken class
 * @version     1.0.0
 * @author      VuloLabs
 */
class CartToken {

    /**
     * The cart's token, from the `X-Cart-Token` header or, without one, the `cart_token` parameter.
     *
     * @param \WP_REST_Request $request REST request.
     * @return string Letters, digits and dashes; '' when the request names no cart.
     */
    public static function of( $request ): string {
        $token = $request->get_header( 'X-Cart-Token' );
        $token = $token ? $token : $request->get_param( 'cart_token' );

        return is_scalar( $token ) ? substr( (string) preg_replace( '/[^a-zA-Z0-9-]/', '', (string) $token ), 0, 64 ) : '';
    }

    /**
     * The cart itself.
     *
     * @param \WP_REST_Request $request REST request.
     * @return \VuloCart\Cart\Domain\Cart|null
     */
    public static function cart( $request ) {
        $token = self::of( $request );

        return '' === $token ? null : VuloCart()->cart_service->find_cart( $token );
    }
}
