<?php
/**
 * ZonesRest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Shipping;

use VuloCart\Shipping\Application\ZoneRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Admin routes for shipping zones and their rates (Settings → Shipping & Tax → Zones and Shipping rates). Every route
 * needs `manage_options`.
 *
 * - `GET|POST /shipping/zones`, `PATCH|DELETE /shipping/zones/{id}` (deleting a zone deletes its rates).
 * - `GET|POST /shipping/zones/{id}/rates`: one zone's rates.
 * - `GET|POST /shipping/rates`, `PATCH|DELETE /shipping/rates/{id}`: every rate; a new one names its `zone_id`.
 *
 * @class       ZonesRest class
 * @version     1.0.0
 * @author      VuloLabs
 */
class ZonesRest extends \WP_REST_Controller {

    /**
     * REST base for this controller's routes.
     *
     * @var string
     */
    protected $rest_base = 'shipping';

    /**
     * Zones and rates.
     *
     * @var ZoneRepository
     */
    private $zones;

    /**
     * ZonesRest constructor.
     *
     * @param ZoneRepository $zones Zones and rates.
     */
    public function __construct( ZoneRepository $zones ) {
        $this->zones = $zones;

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
            '/shipping/zones',
            array(
                array(
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_zones' ),
                    'permission_callback' => $admin,
                ),
                array(
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'add_zone' ),
                    'permission_callback' => $admin,
                ),
            )
        );

        register_rest_route(
            $namespace,
            '/shipping/zones/(?P<id>\d+)',
            array(
                array(
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update_zone' ),
                    'permission_callback' => $admin,
                ),
                array(
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'delete_zone' ),
                    'permission_callback' => $admin,
                ),
            )
        );

        register_rest_route(
            $namespace,
            '/shipping/zones/(?P<id>\d+)/rates',
            array(
                array(
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_zone_rates' ),
                    'permission_callback' => $admin,
                ),
                array(
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'add_rate' ),
                    'permission_callback' => $admin,
                ),
            )
        );

        register_rest_route(
            $namespace,
            '/shipping/rates',
            array(
                array(
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_rates' ),
                    'permission_callback' => $admin,
                ),
                array(
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'add_rate' ),
                    'permission_callback' => $admin,
                ),
            )
        );

        register_rest_route(
            $namespace,
            '/shipping/rates/(?P<id>\d+)',
            array(
                array(
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update_rate' ),
                    'permission_callback' => $admin,
                ),
                array(
                    'methods'             => \WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'delete_rate' ),
                    'permission_callback' => $admin,
                ),
            )
        );
    }

    /**
     * Whether the current user may manage shipping.
     *
     * @return bool
     */
    public function admin_permissions_check() {
        return current_user_can( 'manage_options' );
    }

    /**
     * Every zone.
     *
     * @return \WP_REST_Response
     */
    public function get_zones() {
        return rest_ensure_response( $this->zones->list_zones() );
    }

    /**
     * Creates a zone.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function add_zone( $request ) {
        $data = $this->zone_fields( $request );

        if ( empty( $data['name'] ) || empty( $data['countries'] ) ) {
            return new \WP_Error( 'vulocart_invalid_zone', esc_html__( 'A name and at least one country are required.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $data += array(
            'regions'  => array(),
            'priority' => 0,
        );

        $response = rest_ensure_response( $this->zones->insert_zone( $data ) );
        $response->set_status( 201 );

        return $response;
    }

    /**
     * Updates a zone.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function update_zone( $request ) {
        $data = $this->zone_fields( $request );

        if ( ( isset( $data['name'] ) && '' === $data['name'] ) || ( isset( $data['countries'] ) && ! $data['countries'] ) ) {
            return new \WP_Error( 'vulocart_invalid_zone', esc_html__( 'A name and at least one country are required.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $zone = $this->zones->update_zone( absint( $request['id'] ), $data );

        if ( ! $zone ) {
            return new \WP_Error( 'vulocart_zone_not_found', esc_html__( 'Zone not found.', 'vulocart' ), array( 'status' => 404 ) );
        }

        return rest_ensure_response( $zone );
    }

    /**
     * Deletes a zone and its rates.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function delete_zone( $request ) {
        return rest_ensure_response( array( 'deleted' => $this->zones->delete_zone( absint( $request['id'] ) ) ) );
    }

    /**
     * One zone's rates.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_zone_rates( $request ) {
        return rest_ensure_response( $this->zones->list_rates( absint( $request['id'] ) ) );
    }

    /**
     * Every rate.
     *
     * @return \WP_REST_Response
     */
    public function get_rates() {
        return rest_ensure_response( $this->zones->list_rates() );
    }

    /**
     * Creates a rate. The zone comes from the URL on `/zones/{id}/rates` and from `zone_id` on `/rates`.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function add_rate( $request ) {
        $zone_id = absint( isset( $request['id'] ) ? $request['id'] : $request->get_param( 'zone_id' ) );

        if ( ! $zone_id || ! $this->zones->find_zone( $zone_id ) ) {
            return new \WP_Error( 'vulocart_missing_rate_zone', esc_html__( 'Choose the zone this rate belongs to.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $data = $this->rate_fields( $request );

        if ( empty( $data['label'] ) ) {
            return new \WP_Error( 'vulocart_missing_rate_label', esc_html__( 'A label is required.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $error = $this->check_weights( $data );

        if ( $error ) {
            return $error;
        }

        $data = array_merge(
            array(
                'base_cost'               => 0.0,
                'min_weight'              => 0.0,
                'max_weight'              => null,
                'cost_per_weight_unit'    => 0.0,
                'free_shipping_threshold' => null,
            ),
            $data,
            array( 'zone_id' => $zone_id )
        );

        $response = rest_ensure_response( $this->zones->insert_rate( $data ) );
        $response->set_status( 201 );

        return $response;
    }

    /**
     * Updates a rate.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function update_rate( $request ) {
        $id   = absint( $request['id'] );
        $rate = $this->zones->find_rate( $id );

        if ( ! $rate ) {
            return new \WP_Error( 'vulocart_rate_not_found', esc_html__( 'Rate not found.', 'vulocart' ), array( 'status' => 404 ) );
        }

        $data = $this->rate_fields( $request );

        if ( isset( $data['label'] ) && '' === $data['label'] ) {
            return new \WP_Error( 'vulocart_missing_rate_label', esc_html__( 'A label is required.', 'vulocart' ), array( 'status' => 400 ) );
        }

        if ( null !== $request->get_param( 'zone_id' ) ) {
            $zone_id = absint( $request->get_param( 'zone_id' ) );

            if ( ! $this->zones->find_zone( $zone_id ) ) {
                return new \WP_Error( 'vulocart_missing_rate_zone', esc_html__( 'Choose the zone this rate belongs to.', 'vulocart' ), array( 'status' => 400 ) );
            }

            $data['zone_id'] = $zone_id;
        }

        $error = $this->check_weights( array_merge( $rate, $data ) );

        if ( $error ) {
            return $error;
        }

        return rest_ensure_response( $this->zones->update_rate( $id, $data ) );
    }

    /**
     * Deletes a rate.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function delete_rate( $request ) {
        return rest_ensure_response( array( 'deleted' => $this->zones->delete_rate( absint( $request['id'] ) ) ) );
    }

    /**
     * The zone fields the request sends, sanitized. Countries and regions are upper-cased codes (`US`, `US:NY`), sent as
     * arrays or comma-separated text.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return array<string, mixed>
     */
    private function zone_fields( $request ): array {
        $data = array();

        if ( null !== $request->get_param( 'name' ) ) {
            $data['name'] = sanitize_text_field( (string) $request->get_param( 'name' ) );
        }

        foreach ( array( 'countries', 'regions' ) as $key ) {
            if ( null !== $request->get_param( $key ) ) {
                $data[ $key ] = $this->codes( $request->get_param( $key ) );
            }
        }

        if ( null !== $request->get_param( 'priority' ) ) {
            $data['priority'] = (int) $request->get_param( 'priority' );
        }

        return $data;
    }

    /**
     * A list of codes from an array or comma-separated text: trimmed, upper case, no blanks or repeats.
     *
     * @param mixed $value Array or text.
     * @return string[]
     */
    private function codes( $value ): array {
        $parts = is_array( $value ) ? $value : explode( ',', (string) $value );
        $codes = array();

        foreach ( $parts as $part ) {
            $code = strtoupper( trim( sanitize_text_field( (string) $part ) ) );

            if ( '' !== $code && preg_match( '/^[A-Z0-9]{2,3}(:[A-Z0-9-]{1,10})?$/', $code ) ) {
                $codes[] = $code;
            }
        }

        return array_values( array_unique( $codes ) );
    }

    /**
     * The rate fields the request sends, sanitized. Empty `max_weight` and `free_shipping_threshold` mean "no limit"
     * and "never".
     *
     * @param \WP_REST_Request $request Full request object.
     * @return array<string, mixed>
     */
    private function rate_fields( $request ): array {
        $data = array();

        if ( null !== $request->get_param( 'label' ) ) {
            $data['label'] = sanitize_text_field( (string) $request->get_param( 'label' ) );
        }

        foreach ( array( 'base_cost', 'min_weight', 'cost_per_weight_unit' ) as $key ) {
            if ( null !== $request->get_param( $key ) ) {
                $data[ $key ] = max( 0.0, (float) $request->get_param( $key ) );
            }
        }

        foreach ( array( 'max_weight', 'free_shipping_threshold' ) as $key ) {
            if ( $request->has_param( $key ) ) {
                $value        = $request->get_param( $key );
                $data[ $key ] = is_numeric( $value ) ? max( 0.0, (float) $value ) : null;
            }
        }

        return $data;
    }

    /**
     * An error when a rate's weight band is upside down.
     *
     * @param array<string, mixed> $rate Rate fields.
     * @return \WP_Error|null
     */
    private function check_weights( array $rate ) {
        $min = isset( $rate['min_weight'] ) ? (float) $rate['min_weight'] : 0.0;

        if ( isset( $rate['max_weight'] ) && null !== $rate['max_weight'] && (float) $rate['max_weight'] < $min ) {
            return new \WP_Error( 'vulocart_invalid_rate_weight', esc_html__( 'The max weight must not be below the min weight.', 'vulocart' ), array( 'status' => 400 ) );
        }

        return null;
    }
}
