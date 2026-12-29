<?php
/**
 * JsonRequest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Payment\Gateways;

defined( 'ABSPATH' ) || exit;

/**
 * Sends a request to a payment provider that answers in JSON. Free's and Pro's gateways use it.
 *
 * @class       JsonRequest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class JsonRequest {

    /**
     * Sends a request.
     *
     * @param string               $url    Address.
     * @param array<string, mixed> $args   See wp_remote_request().
     * @param callable             $failed Turns the message of a request that did not arrive into the answer the
     *                                     provider would give, so that the gateway finds errors in one place.
     * @return array{success: bool, data: array<string, mixed>} `success` for an HTTP status of 200 to 299.
     */
    public static function send( string $url, array $args, callable $failed ): array {
        $response = wp_remote_request( $url, $args );

        if ( is_wp_error( $response ) ) {
            return array(
                'success' => false,
                'data'    => $failed( $response->get_error_message() ),
            );
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $data = json_decode( wp_remote_retrieve_body( $response ), true );

        return array(
            'success' => $code >= 200 && $code < 300,
            'data'    => is_array( $data ) ? $data : array(),
        );
    }
}
