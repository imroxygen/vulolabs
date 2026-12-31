<?php
/**
 * Reviews class file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI\Controllers;

use VuloCart\Catalog\Review as ReviewEntity;
use VuloCart\RestAPI\AdminOnly;
use VuloCart\RestAPI\Paged;
use VuloCart\RestAPI\Routes;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Reviews REST controller.
 *
 * Backs the Products menu's "Reviews" admin page
 * (`src/pages/Reviews/`). `POST /reviews` (submit) is open to any signed-in
 * shopper, with optional photos and videos (multipart `media[]`, Catalog\ReviewMedia); everything else is
 * `manage_options`-gated moderation, matching Order\Rest's own admin-only
 * listing/update posture.
 *
 * @class       Reviews class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Reviews extends \WP_REST_Controller {

    use AdminOnly;
    use Routes;

    /**
     * REST base for this controller's routes.
     *
     * @var string
     */
    protected $rest_base = 'reviews';

    /**
     * Registers this controller's REST routes.
     *
     * @return void
     */
    public function register_routes() {
        $this->add_routes(
            array(
                array( \WP_REST_Server::READABLE, '/' . $this->rest_base, 'get_items' ),
                array( \WP_REST_Server::CREATABLE, '/' . $this->rest_base, 'create_item', 'signed_in_check' ),
                array( \WP_REST_Server::EDITABLE, '/' . $this->rest_base . '/(?P<id>\d+)', 'update_item' ),
                array( \WP_REST_Server::DELETABLE, '/' . $this->rest_base . '/(?P<id>\d+)', 'delete_item' ),
            )
        );
    }

    /**
     * Only a signed-in shopper may write a review.
     *
     * @return true|\WP_Error
     */
    public function signed_in_check() {
        return is_user_logged_in() ? true : new \WP_Error( 'vulocart_review_sign_in', esc_html__( 'Log in to write a review.', 'vulocart' ), array( 'status' => 401 ) );
    }

    /**
     * Converts a domain Review into the REST response shape.
     *
     * @param ReviewEntity $review Review to convert to a REST response shape.
     * @return array<string, mixed>
     */
    private function prepare_review_for_response( ReviewEntity $review ): array {
        $product = VuloCart()->product_service->get_product( $review->product_id );

        return array(
            'id'             => $review->id,
            'product_id'    => $review->product_id,
            'product_title' => $product ? $product->title : null,
            'customer_name'  => $review->customer_name,
            'customer_email' => $review->customer_email,
            'rating'         => $review->rating,
            'title'          => $review->title,
            'content'        => $review->content,
            'status'         => $review->status,
            'user_id'        => $review->user_id,
            'media'          => \VuloCart\Catalog\ReviewMedia::of_review( $review ),
            'created_at'     => $review->created_at,
            'updated_at'     => $review->updated_at,
        );
    }

    /**
     * Lists reviews, paginated - admin only.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_items( $request ) {
        $per_page   = Paged::size( $request );
        $status     = sanitize_key( (string) $request->get_param( 'status' ) );
        $product_id = absint( $request->get_param( 'product_id' ) );

        $result = VuloCart()->review_service->list_reviews(
            array(
                'page'       => Paged::page( $request ),
                'per_page'   => $per_page,
                'status'     => $status,
                'product_id' => $product_id,
            )
        );

        $response = Paged::response( array_map( array( $this, 'prepare_review_for_response' ), $result['data'] ), (int) $result['total'], $per_page );

        foreach ( VuloCart()->review_service->count_reviews_by_status() as $status_value => $count ) {
            $response->header( 'X-WP-Count-' . $status_value, (string) $count );
        }

        return $response;
    }

    /**
     * Submits a new review as the signed-in shopper, under their account's name and email - see class docblock.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function create_item( $request ) {
        // A hidden field real shoppers never fill: a bot that does gets a believable answer and nothing is stored.
        if ( '' !== (string) $request->get_param( 'website' ) ) {
            return new \WP_REST_Response( array( 'id' => 0, 'status' => 'pending' ), 201 );
        }

        // At most five reviews an hour from one address.
        $address = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : false; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as an IP address. filter_input( INPUT_SERVER ) returns nothing on some FastCGI hosts, which would put every visitor in one bucket.
        $key     = 'vulocart_review_' . md5( $address ? $address : 'unknown' );
        $sent    = (int) get_transient( $key );

        if ( $sent >= 5 ) {
            return new \WP_Error( 'vulocart_review_throttled', esc_html__( 'You have sent several reviews already. Please try again later.', 'vulocart' ), array( 'status' => 429 ) );
        }

        set_transient( $key, $sent + 1, HOUR_IN_SECONDS );

        $user = wp_get_current_user();
        $data = array(
            'product_id'     => absint( $request->get_param( 'product_id' ) ),
            'rating'         => absint( $request->get_param( 'rating' ) ),
            'user_id'        => (int) $user->ID,
            'customer_name'  => $user->display_name ? $user->display_name : $user->user_login,
            'customer_email' => $user->user_email,
        );

        if ( $request->get_param( 'title' ) ) {
            $data['title'] = sanitize_text_field( (string) $request->get_param( 'title' ) );
        }

        if ( $request->get_param( 'content' ) ) {
            $data['content'] = sanitize_textarea_field( (string) $request->get_param( 'content' ) );
        }

        $files = $request->get_file_params();

        try {
            $data['media'] = \VuloCart\Catalog\ReviewMedia::upload( $files['media'] ?? null, (int) $user->ID );
        } catch ( \InvalidArgumentException $exception ) {
            return new \WP_Error( 'vulocart_invalid_review_media', esc_html( $exception->getMessage() ), array( 'status' => 400 ) );
        }

        try {
            $review = VuloCart()->review_service->submit_review( $data );
        } catch ( \InvalidArgumentException $exception ) {
            \VuloCart\Catalog\ReviewMedia::delete( $data['media'] );

            return new \WP_Error( 'vulocart_invalid_review', esc_html( $exception->getMessage() ), array( 'status' => 400 ) );
        }

        $response = rest_ensure_response( $this->prepare_review_for_response( $review ) );
        $response->set_status( 201 );

        return $response;
    }

    /**
     * Moderates a review (approve/reject) - admin only.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function update_item( $request ) {
        $status = sanitize_key( (string) $request->get_param( 'status' ) );

        try {
            $review = VuloCart()->review_service->moderate_review( absint( $request->get_param( 'id' ) ), $status );
        } catch ( \InvalidArgumentException $exception ) {
            return new \WP_Error( 'vulocart_invalid_status', esc_html( $exception->getMessage() ), array( 'status' => 400 ) );
        }

        if ( ! $review ) {
            return new \WP_Error( 'vulocart_review_not_found', esc_html__( 'Review not found.', 'vulocart' ), array( 'status' => 404 ) );
        }

        return rest_ensure_response( $this->prepare_review_for_response( $review ) );
    }

    /**
     * Deletes a review.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function delete_item( $request ) {
        $deleted = VuloCart()->review_service->delete_review( absint( $request->get_param( 'id' ) ) );

        return rest_ensure_response( array( 'deleted' => $deleted ) );
    }
}
