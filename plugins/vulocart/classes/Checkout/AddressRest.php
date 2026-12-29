<?php
/**
 * AddressRest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Checkout;

use VuloCart\RestAPI\Routes;

defined( 'ABSPATH' ) || exit;

/**
 * Address REST controller. Public like the other checkout routes.
 *
 * `POST /address/validate` only validates, so the Address step can tell the buyer about a missing field, or a postcode
 * that does not fit the country, before they reach Review. The address that is saved goes through
 * Order\Rest::create_item(), which uses the same AddressService when the order is created.
 *
 * @class       AddressRest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class AddressRest extends \WP_REST_Controller {

    use Routes;

    /**
     * @var string
     */
    protected $rest_base = 'address';

    /**
     * Rest constructor.
     */
    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Registers its REST routes.
     *
     * @return void
     */
    public function register_routes(): void {
        $this->add_routes(
            array(
                array( \WP_REST_Server::CREATABLE, '/address/validate', 'validate_address', '__return_true' ),
            )
        );
    }

    /**
     * Sanitizes and validates a posted address bag.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function validate_address( $request ) {
        $params  = $request->get_json_params();
        $address = VuloCart()->address_service->sanitize( is_array( $params ) ? $params : array() );
        $valid   = VuloCart()->address_service->validate( $address );

        $missing = array();
        $invalid = array();

        if ( ! $valid ) {
            foreach ( \VuloCart\Checkout\AddressService::required_fields( $address['country'] ) as $field ) {
                if ( empty( $address[ $field ] ) ) {
                    $missing[] = $field;
                }
            }

            if ( ! \VuloCart\Checkout\AddressService::is_valid_postcode( $address['postcode'], $address['country'] ) ) {
                $invalid[] = 'postcode';
            }
        }

        return rest_ensure_response(
            array(
                'valid'          => $valid,
                'missing_fields' => $missing,
                'invalid_fields' => $invalid,
                'address'        => $address,
            )
        );
    }
}
