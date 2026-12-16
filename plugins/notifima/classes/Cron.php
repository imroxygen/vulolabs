<?php
/**
 * Cron class file.
 *
 * @package Notifima
 */

namespace Notifima;

defined( 'ABSPATH' ) || exit;

/**
 * Notifima Cron class
 *
 * @class       Cron class
 * @version     3.1.10
 * @author      MultiVendorX
 */
class Cron {

    /**
     * Constructor.
     */
    public function __construct() {
        add_filter( 'cron_schedules', array( $this, 'notifima_register_custom_cron_schedules' ) );
        add_action( 'admin_init', array( $this, 'notifima_schedule_subscriber_report_cron' ) );
		add_action( 'notifima_send_subscriber_report', array( $this, 'notifima_send_subscriber_report' ) );
    }

    /**
     * Register custom cron schedules.
     *
     * @param array $schedules Available cron schedules.
     * @return array
     */
    public function notifima_register_custom_cron_schedules( $schedules ) {

        $schedules['biweekly'] = array(
            'interval' => 14 * DAY_IN_SECONDS,
            'display'  => __( 'Every 2 weeks', 'woocommerce-product-stock-alert' ),
        );

        $schedules['monthly'] = array(
            'interval' => 30 * DAY_IN_SECONDS,
            'display'  => __( 'Monthly', 'woocommerce-product-stock-alert' ),
        );

        $schedules['quarterly'] = array(
            'interval' => 90 * DAY_IN_SECONDS,
            'display'  => __( 'Quarterly', 'woocommerce-product-stock-alert' ),
        );

        return $schedules;
    }

    /**
     * Schedule subscriber report cron.
     *
     * @return void
     */
    public function notifima_schedule_subscriber_report_cron() {

        $hook      = 'notifima_send_subscriber_report';
        $frequency = Notifima()->setting->get_setting( 'subscriber_report_frequency', 'monthly' );

        if ( 'never' === $frequency ) {
            wp_clear_scheduled_hook( $hook );
            return;
        }

        if ( wp_get_schedule( $hook ) === $frequency ) {
            return;
        }

        wp_clear_scheduled_hook( $hook );
        wp_schedule_event( time() + MINUTE_IN_SECONDS, $frequency, $hook );
    }


    /**
     * Generate subscriber report based on selected frequency.
     *
     * @return void
     */
    public function notifima_send_subscriber_report() {

        $frequency = Notifima()->setting->get_setting( 'subscriber_report_frequency', 'monthly' );
        $now       = current_time( 'timestamp' );

        switch ( $frequency ) {
            case 'daily':
                $start_date = strtotime( 'yesterday', $now );
                break;

            case 'weekly':
                $start_date = strtotime( '-1 week', $now );
                break;

            case 'biweekly':
                $start_date = strtotime( '-2 weeks', $now );
                break;

            case 'monthly':
                $start_date = strtotime( '-1 month', $now );
                break;

            case 'quarterly':
                $start_date = strtotime( '-3 months', $now );
                break;

            default:
                return;
        }

        $subscribers = Utill::get_subscribers(
            array(
                'start_date' => $start_date,
                'end_date'   => $now,
            )
        );

        $subscriber_report = array();

        foreach ( $subscribers as $subscriber ) {

            $product_id = absint( $subscriber->product_id );

            $subscriber_report[ $product_id ] = array(
                'product_id'   => $product_id,
                'product_name' => get_the_title( $product_id ),
                'count'        => ( $subscriber_report[ $product_id ]['count'] ?? 0 ) + 1,
            );
        }

        $subscriber_rows = '';

        foreach ( $subscriber_report as $row ) {
            $subscriber_rows .= sprintf(
                '<tr><td>%s</td><td>%s</td></tr>',
                esc_html( $row['product_name'] ),
                esc_html( $row['count'] )
            );
        }

        Integrations\VuloMail\Integration::send(
            Integrations\VuloMail\Templates::SUBSCRIBER_REPORT,
            get_option( 'admin_email' ),
            array(
                '{start_date}'        => wp_date( 'Y-m-d H:i:s', $start_date ),
                '{end_date}'          => wp_date( 'Y-m-d H:i:s', $now ),
                '{subscriber_rows}'   => $subscriber_rows,
                '{total_subscribers}' => (string) array_sum( wp_list_pluck( $subscriber_report, 'count' ) ),
            )
        );
    }
}
