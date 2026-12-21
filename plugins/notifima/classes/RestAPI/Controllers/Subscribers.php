<?php
/**
 * Notifima REST API Settings controller.
 *
 * @package Notifima
 */

namespace Notifima\RestAPI\Controllers;

use Notifima\Subscriber;
use Notifima\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Subscribers REST API controller.
 *
 * @class       RESTAPI class
 * @version     PRODUCT_VERSION
 * @author      MultiVendorX
 */
class Subscribers extends \WP_REST_Controller {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'subscribers';

    /**
     * Register the routes for the objects of the controller.
     */
    public function register_routes() {
        register_rest_route(
            Notifima()->rest_namespace,
            '/' . $this->rest_base,
            array(
                array(
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_items' ),
                    'permission_callback' => array( $this, 'notifima_get_items_permissions_check' ),
                ),
            )
        );

        register_rest_route(
            Notifima()->rest_namespace,
            '/' . $this->rest_base . '/(?P<id>[\d]+)',
            array(
                array(
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update_item' ),
                    'permission_callback' => array( $this, 'notifima_update_item_permissions_check' ),
                    'args'                => array(
                        'id' => array( 'required' => true ),
                    ),
                ),
            )
        );
    }

    /**
     * Check if a given request has access to get items.
     *
     * @param \WP_REST_Request $request The REST request object.
     */
    public function notifima_get_items_permissions_check( $request ) {
        return Utill::current_user_has_capability( array( 'manage_options' ), 'get_subscribers' );
    }

    /**
     * Check if a given request has access to update items.
     *
     * @param \WP_REST_Request $request The REST request object.
     * @return bool|\WP_Error
     */
    public function notifima_update_item_permissions_check( $request ) {
        // Site admins/store managers can always manage any subscriber record.
        if ( true === Utill::current_user_has_capability( 'manage_options' ) ) {
            return true;
        }

        $user_id = Notifima()->current_user_id;

        // Logged-out visitor: only allowed when the store opts in to guest subscriptions.
        if ( 0 === $user_id ) {
            if ( 'everyone' !== Notifima()->setting->get_setting( 'is_guest_subscriptions_enable', '' ) ) {
                return new \WP_Error(
                    'notifima_forbidden_subscriber_action',
                    __( 'You must be logged in to manage stock alert subscriptions.', 'woocommerce-product-stock-alert' ),
                    array( 'status' => 401 )
                );
            }

            // `subscribe` just opts an email in - no existing record to protect.
            if ( 'unsubscribe' !== $request->get_param( 'action' ) ) {
                return true;
            }

            // `unsubscribe` mutates an existing record - a guest has no account to verify
            // ownership with, so guests must log in to unsubscribe.
            return new \WP_Error(
                'notifima_forbidden_subscriber_action',
                __( 'You must be logged in to unsubscribe from stock alerts.', 'woocommerce-product-stock-alert' ),
                array( 'status' => 401 )
            );
        }

        // Any logged-in user needs at least the base `read` capability.
        $has_read_capability = Utill::current_user_has_capability( 'read' );

        if ( is_wp_error( $has_read_capability ) ) {
            return $has_read_capability;
        }

        // `subscribe` opts an email into alerts - same trust level as the
        // guest flow above, not a mutation of someone else's existing data.
        if ( 'unsubscribe' !== $request->get_param( 'action' ) ) {
            return true;
        }

        // `unsubscribe` mutates an existing record - require the requester to
        // own the target email address.
        $customer_email = sanitize_email( (string) $request->get_param( 'customer_email' ) );

        // No email supplied - the handler falls back to the requester's own email.
        if ( empty( $customer_email ) ) {
            return true;
        }

        $current_user = Notifima()->current_user;

        if ( ! empty( $current_user->user_email ) && 0 === strcasecmp( $current_user->user_email, $customer_email ) ) {
            return true;
        }

        return new \WP_Error(
            'notifima_forbidden_subscriber_action',
            __( 'You are not allowed to modify this subscription.', 'woocommerce-product-stock-alert' ),
            array( 'status' => 403 )
        );
    }

    /**
     * Retrieve subscribers.
     *
     * @param \WP_REST_Request $request The request object.
     */
    public function get_items( $request ) {
        $nonce_check = Utill::validate_nonce( $request );

        if ( is_wp_error( $nonce_check ) ) {
            return $nonce_check;
        }

        try {
            /**
             * Allow Pro to modify product and subscriber arguments.
             */
            $args = apply_filters(
                'notifima_subscribers_args',
                array(),
                $request
            );

            $subscriber_data = Utill::get_subscriber_records( $args );

            $subscriber_items = $subscriber_data['items'];
            $product_ids      = $subscriber_data['product_ids'];

            $response = rest_ensure_response( $subscriber_items );

            $total_subscribers = 0;

            foreach ( array( 'subscribed', 'unsubscribed', 'notification_sent', 'notification_failed' ) as $status ) {
                $count = Utill::get_subscribers(
                    array(
                        'count'       => true,
                        'product_ids' => $product_ids,
                        'status'      => $status,
                    )
                );

                $total_subscribers += $count;
                $response->header( 'X-' . ucfirst( $status ), $count );
            }

            $response->header( 'X-Total', $total_subscribers );

            return $response;
        } catch ( \Exception $e ) {
            return new \WP_Error(
                'server_error',
                __( 'Unexpected server error', 'woocommerce-product-stock-alert' ),
                array( 'status' => 500 ),
            );
        }
    }

    /**
     * Update a subscriber.
     *
     * @param \WP_REST_Request $request The request object.
     */
    public function update_item( $request ) {
        $nonce_check = Utill::validate_nonce( $request );

        if ( is_wp_error( $nonce_check ) ) {
            return $nonce_check;
        }

        try {
            $action = $request->get_param( 'action' );

            if ( 'subscribe' === $action ) {
                return $this->subscribe_user( $request );
            } elseif ( 'unsubscribe' === $action ) {
                return $this->unsubscribe_user( $request );
            }

            return rest_ensure_response( false );
        } catch ( \Exception $e ) {
            return new \WP_Error(
                'server_error',
                __( 'Unexpected server error', 'woocommerce-product-stock-alert' ),
                array( 'status' => 500 )
            );
        }
    }

    /**
     * Subscribe a user through the REST API.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function subscribe_user( $request ) {
        $customer_email = $request->get_param( 'customer_email' );
        $product_id     = absint( $request->get_param( 'product_id' ) );
        $product_title  = sanitize_text_field( $request->get_param( 'product_title' ) );
        $variation_id   = absint( $request->get_param( 'variation_id' ) );
        $customer_phone = preg_replace( '/[^0-9+\-\s]/', '', (string) $request->get_param( 'phone' ) );
        $settings_array = Utill::get_form_settings_array();

        do_action( 'notifima_before_subscribe_product', $customer_email, $product_id, $variation_id );

        if ( ! is_email( $customer_email ) ) {
            return rest_ensure_response(
                array(
                    'status'  => false,
                    'message' => $settings_array['valid_email'],
                )
            );
        }

        if ( ! $product_id ) {
            return rest_ensure_response(
                array(
                    'status'  => false,
                    'message' => __( 'Invalid product.', 'woocommerce-product-stock-alert' ),
                )
            );
        }

        $product_id = $variation_id > 0 ? $variation_id : $product_id;

        if ( ! Utill::get_visible_product( $product_id ) ) {
            return rest_ensure_response(
                array(
                    'status'  => false,
                    'message' => __( 'Invalid product.', 'woocommerce-product-stock-alert' ),
                )
            );
        }

        // Per-IP: slow down a script hammering this endpoint at all.
        $ip_cooldown_key = 'notifima_subscribe_ip_' . md5( (string) filter_input( INPUT_SERVER, 'REMOTE_ADDR' ) );

        if ( false !== get_transient( $ip_cooldown_key ) ) {
            return rest_ensure_response(
                array(
                    'status'  => false,
                    'message' => __( 'Please wait a moment before trying again.', 'woocommerce-product-stock-alert' ),
                )
            );
        }

        set_transient( $ip_cooldown_key, 1, 10 );

        // Per email+product: stop a subscribe/unsubscribe loop from re-triggering the
        // confirmation/admin-notification/double-opt-in emails for the same pair over and over.
        $pair_cooldown_key = 'notifima_subscribe_pair_' . md5( strtolower( $customer_email ) . '|' . $product_id );

        if ( false !== get_transient( $pair_cooldown_key ) ) {
            return rest_ensure_response(
                array(
                    'status'  => false,
                    'message' => __( 'Please wait before requesting this again.', 'woocommerce-product-stock-alert' ),
                )
            );
        }

        if ( Subscriber::is_already_subscribed( $customer_email, $product_id ) ) {
            $message = str_replace(
                array( '%product_title%', '%customer_email%' ),
                array( $product_title, $customer_email ),
                $settings_array['alert_email_exist']
            );

            $response = array(
                'status'             => false,
                'message'            => $message,
                'already_subscribed' => true,
                'customer_email'     => $customer_email,
                'product_id'         => $product_id,
                'variation_id'       => $variation_id,
            );

            // Only a logged-in visitor who owns this email gets the unsubscribe token.
            $current_user = Notifima()->current_user;

            if ( ! empty( $current_user->ID ) && ! empty( $current_user->user_email ) && 0 === strcasecmp( $current_user->user_email, $customer_email ) ) {
                $response['unsubscribe_button'] = array(
                    'text' => $settings_array['unsubscribe_button_text'],
                );
                $response['unsubscribe_token']  = Utill::get_action_token( 'unsubscribe', $customer_email, $product_id );
            }

            return rest_ensure_response( $response );
        }

        set_transient( $pair_cooldown_key, 1, 10 * MINUTE_IN_SECONDS );

        $subscription_status = apply_filters(
            'notifima_eligible_to_subscribe',
            array(
                'status'  => true,
                'message' => '',
            ),
            $customer_email,
            $product_id,
            $customer_phone
        );

        if ( ! $subscription_status['status'] ) {
            return rest_ensure_response( $subscription_status );
        }

        $subscriber_id = Subscriber::insert_subscriber( $customer_email, $product_id );
        do_action(
            'notifima_webhooks_trigger',
            'subscriber.added',
            array(
                'subscriber_id' => $subscriber_id,
                'customer_email' => $customer_email,
                'product_id'     => $product_id,
                'variation_id'   => $variation_id,
                'phone'          => $customer_phone,
            )
        );

        Subscriber::insert_subscriber_email_trigger(
            wc_get_product( $product_id ),
            $customer_email
        );

        do_action( 'notifima_subscriber_added', $customer_email, $subscriber_id, $customer_phone );

        $message = str_replace(
            array( '%product_title%', '%customer_email%' ),
            array( $product_title, $customer_email ),
            $settings_array['alert_success']
        );

        return rest_ensure_response(
            array(
                'status'  => true,
                'message' => $message,
            )
        );
    }

    /**
     * Unsubscribe a user through the REST API.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function unsubscribe_user( $request ) {
        $customer_email = sanitize_email( (string) $request->get_param( 'customer_email' ) );
        $product_id     = absint( $request->get_param( 'product_id' ) );
        $variation_id   = absint( $request->get_param( 'variation_id' ) );

        $current_user = Notifima()->current_user;

        if ( ! empty( $current_user ) && empty( $customer_email ) ) {
            $customer_email = $current_user->user_email;
        }

        if ( empty( $customer_email ) ) {
            return rest_ensure_response(
                array(
                    'status'  => false,
                    'message' => __( 'Customer email is required.', 'woocommerce-product-stock-alert' ),
                )
            );
        }

        if ( ! $product_id ) {
            return rest_ensure_response(
                array(
                    'status'  => false,
                    'message' => __( 'Invalid product.', 'woocommerce-product-stock-alert' ),
                )
            );
        }

        $unsubscribe_token = (string) $request->get_param( 'unsubscribe_token' );

        if ( ! $unsubscribe_token || ! hash_equals( Utill::get_action_token( 'unsubscribe', $customer_email, $product_id ), $unsubscribe_token ) ) {
            return rest_ensure_response(
                array(
                    'status'  => false,
                    'message' => __( 'Something went wrong. Please try again.', 'woocommerce-product-stock-alert' ),
                )
            );
        }

        $product = wc_get_product( $product_id );

        if ( $product && $product->is_type( 'variable' ) && $variation_id > 0 ) {
            $success = Subscriber::remove_subscriber( $variation_id, $customer_email );
        } else {
            $success = Subscriber::remove_subscriber( $product_id, $customer_email );
        }

        if ( ! $success ) {
            return rest_ensure_response(
                array(
                    'status'  => false,
                    'message' => __( 'Something went wrong. Please try again.', 'woocommerce-product-stock-alert' ),
                )
            );
        }

        $settings_array = Utill::get_form_settings_array();

        $success_msg = str_replace(
            '%customer_email%',
            $customer_email,
            $settings_array['alert_unsubscribe_message']
        );

        return rest_ensure_response(
            array(
                'status'  => true,
                'message' => $success_msg,
            )
        );
    }
}
