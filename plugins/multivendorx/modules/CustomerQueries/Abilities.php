<?php
/**
 * MultiVendorX Customer Queries Abilities.
 *
 * @package MultiVendorX
 */

namespace MultiVendorX\CustomerQueries;

use MultiVendorX\Store\StoreUtil;
use MultiVendorX\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Customer Queries Abilities. Registered on the shared 'multivendorx' category, only while this module is active.
 *
 * @class       Abilities class
 * @version     5.0.22
 * @author      MultiVendorX
 */
class Abilities {

    /**
     * Abilities constructor.
     */
    public function __construct() {
        add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
    }

    /**
     * Register customer-question abilities.
     *
     * @return void
     */
    public function register_abilities() {
        // The Abilities API ships with WordPress 6.9.
        if ( ! function_exists( 'wp_register_ability' ) ) {
            return;
        }

        wp_register_ability(
            'multivendorx/get-customer-questions',
            array(
                'label'               => __( 'Get Customer Questions', 'dc-woocommerce-multi-vendor' ),
                'description'         => __( 'Customer questions for a specific store, or every store when store_id is omitted.', 'dc-woocommerce-multi-vendor' ),
                'category'            => 'multivendorx',
                'input_schema'        => array(
                    'type'       => 'object',
                    'properties' => array(
                        'store_id' => array(
                            'type'        => 'integer',
                            'description' => __( 'Store ID. Omit for every store (admin only).', 'dc-woocommerce-multi-vendor' ),
                        ),
                        'status'   => array(
                            'type'        => 'string',
                            'description' => __( 'Filter by answer status.', 'dc-woocommerce-multi-vendor' ),
                            'enum'        => array( 'has_answer', 'no_answer' ),
                        ),
                    ),
                ),
                'output_schema'       => array( 'type' => 'array' ),
                'execute_callback'    => array( $this, 'get_customer_questions' ),
                'permission_callback' => static function ( $input ) {
                    return Utill::store_permissions_check( $input, 'view_customer_questions' );
                },
                'meta'                => array( 'public' => true ),
            )
        );

        wp_register_ability(
            'multivendorx/answer-customer-question',
            array(
                'label'               => __( 'Answer Customer Question', 'dc-woocommerce-multi-vendor' ),
                'description'         => __( 'Answer a customer\'s product question.', 'dc-woocommerce-multi-vendor' ),
                'category'            => 'multivendorx',
                'input_schema'        => array(
                    'type'                 => 'object',
                    'properties'           => array(
                        'id'          => array(
                            'type'        => 'integer',
                            'description' => __( 'Question ID.', 'dc-woocommerce-multi-vendor' ),
                        ),
                        'answer_text' => array(
                            'type'        => 'string',
                            'description' => __( 'Answer text.', 'dc-woocommerce-multi-vendor' ),
                        ),
                    ),
                    'required'             => array( 'id', 'answer_text' ),
                    'additionalProperties' => false,
                ),
                'output_schema'       => array( 'type' => 'boolean' ),
                'execute_callback'    => array( $this, 'answer_customer_question' ),
                'permission_callback' => array( $this, 'question_permissions_check' ),
                'meta'                => array( 'public' => true ),
            )
        );
    }

    /**
     * Check whether the current user can manage the question's store.
     *
     * @param array $input Ability input.
     * @return bool
     */
    public function question_permissions_check( $input ) {
        $questions = Util::query_questions( array( 'id' => (int) ( $input['id'] ?? 0 ) ) );
        $question  = reset( $questions );

        if ( ! $question ) {
            return false;
        }

        return Utill::store_permissions_check(
            array( 'store_id' => $question['store_id'] ?? 0 ),
            'reply_customer_questions'
        );
    }

    /**
     * Retrieve customer questions - a specific store's, or every store's.
     *
     * @param array $input Ability input.
     * @return array|\WP_Error
     */
    public function get_customer_questions( $input ) {
        $input['store_id'] = Utill::resolve_ability_store_id( $input );

        $response = Module::init()->rest->prepare_get_items_response( (array) $input );

        return Utill::ability_response( $response );
    }

    /**
     * Answer a customer question.
     *
     * @param array $input Ability input.
     * @return bool|\WP_Error
     */
    public function answer_customer_question( $input ) {
        $id = (int) $input['id'];

        if ( ! Util::query_questions( array( 'id' => $id ) ) ) {
            return new \WP_Error( 'multivendorx_question_not_found', __( 'Question not found.', 'dc-woocommerce-multi-vendor' ) );
        }

        return (bool) Util::update_question(
            $id,
            array(
                'answer_text' => sanitize_textarea_field( (string) $input['answer_text'] ),
                'answer_by'   => get_current_user_id(),
            )
        );
    }
}
