<?php
/**
 * Modules REST API Quote controller
 *
 * @package catalogx
 */

namespace CatalogX\Quote;

use CatalogX\Utill;
use CatalogX\Integrations\VuloMail\Integration as VuloMailIntegration;
use CatalogX\Integrations\VuloMail\Templates as VuloMailTemplates;

defined( 'ABSPATH' ) || exit;

/**
 * CatalogX REST API Quote controller.
 *
 * @class       Module class
 * @version     PRODUCT_VERSION
 * @author      catalogx
 */
class Quotes extends \WP_REST_Controller {

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'quotes';

    /**
     * Register the routes for the objects of the controller.
     */
    public function register_routes() {
        register_rest_route(
            CatalogX()->rest_namespace,
            '/' . $this->rest_base,
            array(
                array(
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'create_item' ),
                    'permission_callback' => array( $this, 'catalogx_create_item_permissions_check' ),
                ),
            )
        );
    }

    /**
     * Get items permissions check.
     *
     * @param object $request The request object.
     */
    public function catalogx_create_item_permissions_check( $request ) {
        return Utill::current_user_has_capability( array( 'customer', 'wholesale_user', 'manage_options' ), '', 'quote_user_permission' );
    }


    /**
     * Create an item.
     *
     * @param object $request The request object.
     */
    public function create_item( $request ) {

        $nonce_validation = Utill::validate_nonce( $request );

        if ( is_wp_error( $nonce_validation ) ) {
            return $nonce_validation;
        }

        try {
            $rejection_response = apply_filters( 'catalogx_quote_rejection_response', null, $request );

            if ( null !== $rejection_response ) {
                return $rejection_response;
            }

            $form_data = $request->get_param( 'formData' ) ?? $request->get_param( 'enquiry' ) ?? array();

            if ( empty( $form_data ) ) {
                return new \WP_Error( 'invalid_data', __( 'Missing form data.', 'woocommerce-catalog-enquiry' ), array( 'status' => 400 ) );
            }

            // Sanitize input fields.
            $customer_name    = isset( $form_data['name'] ) ? sanitize_text_field( $form_data['name'] ) : '';
            $customer_email   = isset( $form_data['email'] ) ? sanitize_email( $form_data['email'] ) : '';
            $customer_phone   = isset( $form_data['phone'] ) ? sanitize_text_field( $form_data['phone'] ) : '';
            $customer_message = isset( $form_data['message'] ) ? sanitize_textarea_field( $form_data['message'] ) : '';

            $customer    = is_user_logged_in() ? wp_get_current_user() : null;
            $customer_id = $customer ? $customer->ID : 0;

            // catalogx_create_item_permissions_check() only checks the user's capability, not the
            // per-user/role and per-product exclusion rules - enforce those here too, so a direct
            // REST call can't bypass them (and no order is created for an excluded user/product).
            if ( ! Util::is_user_eligible_for_quote() ) {
                return new \WP_Error( 'catalogx_quote_not_available', __( 'Quotes are not available for your account.', 'woocommerce-catalog-enquiry' ), array( 'status' => 403 ) );
            }

            // Get product data.
            $product_data = $request->get_param( 'formData' ) ? CatalogX()->quotecart->get_cart_contents() : $form_data['product_info'];

            foreach ( $product_data as $item ) {
                $exclusion_product_id = isset( $item['product_id'] ) ? $item['product_id'] : ( isset( $item['id'] ) ? $item['id'] : null );

                if ( $exclusion_product_id && ! Util::is_product_eligible_for_quote( (int) $exclusion_product_id ) ) {
                    return new \WP_Error( 'catalogx_quote_not_available', __( 'Quotes are not available for one or more of these products.', 'woocommerce-catalog-enquiry' ), array( 'status' => 403 ) );
                }
            }

            // Order arguments.
            $args = array(
                'status'      => 'wc-quote-new',
                'customer_id' => $customer_id,
            );

            // Create order.
            $order = wc_create_order( $args );
            if ( ! $order ) {
                return new WP_Error( 'order_error', __( 'Failed to create order.', 'woocommerce-catalog-enquiry' ), array( 'status' => 500 ) );
            }

            // Add customer details.
            $order->set_customer_id( $customer_id );
            $order->set_billing_first_name( $customer_name ? $customer_name : ( $customer ? $customer->display_name : '' ) );
            $order->set_billing_email( empty( $customer_email ) && $customer ? $customer->user_email : $customer_email );
            $order->set_billing_phone( $customer_phone );

            $quote_line_items = array();
            $product_ids      = array();

            foreach ( $product_data as $item ) {
                $product_id = isset( $item['product_id'] ) ? $item['product_id'] : ( isset( $item['id'] ) ? $item['id'] : null );
                $quantity   = isset( $item['quantity'] ) ? intval( $item['quantity'] ) : 0;

                $quote_line_items[] = array(
                    'product_id' => $product_id,
                    'quantity'   => $quantity,
                );
                if ( $product_id && $quantity > 0 ) {
                    $product = wc_get_product( $product_id );
                    if ( $product ) {
                        $order->add_product( $product, $quantity );
                    }
                }
                $product_ids[] = $product_id;
            }

            // Add order notes and metadata.
            if ( ! empty( $customer_message ) ) {
                $order->add_order_note( $customer_message );
            }
            $order->calculate_totals();
            $order->add_meta_data( 'quote_req', 'yes' );
            $order->add_meta_data( 'quote_customer_name', $customer_name );
            $order->add_meta_data( 'quote_customer_email', $customer_email );
            $order->add_meta_data( 'quote_customer_msg', $customer_message );
            $order->save();

            // If this request comes from an enquiry and quote save as enquiry msg.
            do_action( 'catalogx_quote_save_as_enquiry_msg', $form_data['id'], $customer_id, $product_ids, $order->get_id() );

            // Send email.
            $quote_rows = '';

            foreach ( $quote_line_items as $item ) {
                $quote_product = $item['product_id'] ? wc_get_product( $item['product_id'] ) : null;

                $quote_rows .= sprintf(
                    '<tr><td>%s</td><td>%s</td></tr>',
                    esc_html( $quote_product ? $quote_product->get_name() : __( 'Unknown product', 'woocommerce-catalog-enquiry' ) ),
                    esc_html( $item['quantity'] )
                );
            }

            VuloMailIntegration::send(
                VuloMailTemplates::QUOTE_REQUEST,
                CatalogX()->setting->get_setting( 'additional_alert_email' ),
                array(
                    '{customer_name}'    => (string) $customer_name,
                    '{customer_email}'   => (string) $customer_email,
                    '{customer_phone}'   => (string) $customer_phone,
                    '{customer_details}' => $customer_message ? nl2br( esc_html( $customer_message ) ) : '',
                    '{quote_rows}'       => $quote_rows,
                )
            );

            do_action(
                'catalogx_webhooks_trigger',
                'quote.submitted',
                array(
                    'order_id'         => absint( $order->get_id() ),
                    'customer_name'    => sanitize_text_field( $customer_name ),
                    'customer_email'   => sanitize_email( $customer_email ),
                    'customer_phone'   => sanitize_text_field( $customer_phone ),
                    'customer_message' => sanitize_textarea_field( $customer_message ),
                    'products'         => $product_info,
                )
            );

            // Clear cart if applicable.
            if ( $request->get_param( 'formData' ) ) {
                CatalogX()->quotecart->clear_quote_cart();
            }

            return rest_ensure_response(
                array(
                    'order_id' => $order->get_id(),
                )
            );
        } catch ( \Exception $e ) {
			Utill::server_error( $e );
		}
    }
}
