<?php
/**
 * Reports class file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI\Controllers;

use VuloCart\Application\ProductStock;
use VuloCart\Order\Infrastructure\HeldCharges;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Reports REST controller: the sales report behind VuloCart → Reports (`src/pages/Reports/`).
 *
 * `GET /reports/sales?from=Y-m-d&to=Y-m-d&interval=day|week|month` returns, for the dates given (inclusive, in the
 * site's timezone):
 *
 * - `totals`: gross sales (item subtotals), discounts, shipping, tax, total sales, refunds, net sales, orders, items
 *   sold and the average order, with the same figures for the period just before (`previous`) to compare against.
 * - `series`: the same figures per day, week (starting on the site's "Week starts on" day) or month, each with
 *   `previous_net`: net sales of the same days in the period before.
 * - `products`: what sold, with the same product's sales in the period before and the units left in stock now.
 * - `slipping`: the products that lost the most sales against the period before, also those that no longer sold.
 * - `customers`: how many people bought, and how many of them had bought before these dates.
 * - `payment_methods`, `coupons`: how it was paid, which codes were used and what sold with them.
 * - `last_sale`: the day of the latest sale up to these dates, when nothing sold in them.
 *
 * A sale is an order that was paid (`payment_status` paid, or refunded since), not a draft or cancelled. Refunds are
 * counted in the period of the order they belong to. Discounts are what an order's total is below its subtotal plus
 * shipping and tax (coupons, and gift cards with Pro). Deposits that go back to the customer are left out of all figures
 * (`HeldCharges`).
 *
 * @class       Reports class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Reports extends \WP_REST_Controller {

    /**
     * REST base for this controller's routes.
     *
     * @var string
     */
    protected $rest_base = 'reports';

    /**
     * Longest range one request covers, in days.
     *
     * @var int
     */
    const MAX_DAYS = 731;

    /**
     * Most products the report lists.
     *
     * @var int
     */
    const MAX_PRODUCTS = 50;

    /**
     * Most slipping products the report lists.
     *
     * @var int
     */
    const MAX_SLIPPING = 5;

    /**
     * Registers this controller's REST routes.
     *
     * @return void
     */
    public function register_routes() {
        register_rest_route(
            VuloCart()->rest_namespace,
            '/' . $this->rest_base . '/sales',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_sales' ),
                'permission_callback' => array( $this, 'admin_permissions_check' ),
                'args'                => array(
                    'from'     => array(
                        'type'    => 'string',
                        'pattern' => '^\d{4}-\d{2}-\d{2}$',
                    ),
                    'to'       => array(
                        'type'    => 'string',
                        'pattern' => '^\d{4}-\d{2}-\d{2}$',
                    ),
                    'interval' => array(
                        'type' => 'string',
                        'enum' => array( 'day', 'week', 'month' ),
                    ),
                ),
            )
        );
    }

    /**
     * Checks whether the current user can see the store's reports.
     *
     * @return bool
     */
    public function admin_permissions_check() {
        return current_user_can( 'manage_options' );
    }

    /**
     * Builds the sales report.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_sales( $request ) {
        global $wpdb;

        $timezone = wp_timezone();
        $today    = new \DateTimeImmutable( 'today', $timezone );
        $to       = $this->parse_date( $request->get_param( 'to' ), $timezone ) ?? $today;
        $from     = $this->parse_date( $request->get_param( 'from' ), $timezone ) ?? $to->modify( '-29 days' );

        if ( $from > $to ) {
            return new \WP_Error( 'vulocart_invalid_report_range', esc_html__( 'The start date must not be after the end date.', 'vulocart' ), array( 'status' => 400 ) );
        }

        $days = (int) $from->diff( $to )->days + 1;

        if ( $days > self::MAX_DAYS ) {
            /* translators: %d: number of days. */
            return new \WP_Error( 'vulocart_invalid_report_range', esc_html( sprintf( __( 'A report covers at most %d days.', 'vulocart' ), self::MAX_DAYS ) ), array( 'status' => 400 ) );
        }

        $interval = (string) $request->get_param( 'interval' );

        if ( ! in_array( $interval, array( 'day', 'week', 'month' ), true ) ) {
            $interval = $days <= 62 ? 'day' : ( $days <= 182 ? 'week' : 'month' );
        }

        $settings    = wp_parse_args( get_option( Utill::SETTINGS_KEY, array() ), Utill::SETTINGS_DEFAULTS );
        $prev_to     = $from->modify( '-1 day' );
        $prev_from   = $prev_to->modify( '-' . ( $days - 1 ) . ' days' );
        $orders      = $wpdb->prefix . 'vulocart_orders';
        $has_orders  = $orders === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $orders ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $empty       = $this->empty_totals();
        $by_day      = $has_orders ? $this->daily( $from, $to, $timezone ) : array();
        $prev_by_day = $has_orders ? $this->daily( $prev_from, $prev_to, $timezone ) : array();

        $totals = $this->finish( array_reduce( $by_day, array( $this, 'add' ), $empty ) );

        return rest_ensure_response(
            array(
                'today'           => $today->format( 'Y-m-d' ),
                'from'            => $from->format( 'Y-m-d' ),
                'to'              => $to->format( 'Y-m-d' ),
                'interval'        => $interval,
                'currency'        => (string) $settings['default_currency'],
                'totals'          => $totals,
                'previous'        => array(
                    'from'   => $prev_from->format( 'Y-m-d' ),
                    'to'     => $prev_to->format( 'Y-m-d' ),
                    'totals' => $this->finish( array_reduce( $prev_by_day, array( $this, 'add' ), $empty ) ),
                ),
                'series'          => $this->series( $by_day, $prev_by_day, $from, $to, $interval ),
                'products'        => $has_orders ? $this->products( $prev_from, $from, $to ) : array(),
                'slipping'        => $has_orders ? $this->products( $prev_from, $from, $to, true ) : array(),
                'customers'       => $has_orders ? $this->customers( $from, $to ) : array(
                    'buyers'          => 0,
                    'returning'       => 0,
                    'returning_share' => 0,
                ),
                'last_sale'       => $has_orders && 0 === $totals['orders'] ? $this->last_sale( $to, $timezone ) : null,
                'payment_methods' => $has_orders ? $this->payment_methods( $from, $to ) : array(),
                'coupons'         => $has_orders ? $this->coupons( $from, $to ) : array(),
            )
        );
    }

    /**
     * A `Y-m-d` date at midnight in the site's timezone, or null.
     *
     * @param mixed         $value    Date text.
     * @param \DateTimeZone $timezone Site timezone.
     * @return \DateTimeImmutable|null
     */
    private function parse_date( $value, \DateTimeZone $timezone ): ?\DateTimeImmutable {
        if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
            return null;
        }

        $date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $timezone );

        return $date && $date->format( 'Y-m-d' ) === $value ? $date : null;
    }

    /**
     * The UTC bounds of a range of whole days in the site's timezone, as stored timestamps compare: [start, end).
     *
     * @param \DateTimeImmutable $from First day.
     * @param \DateTimeImmutable $to   Last day.
     * @return string[]
     */
    private function bounds( \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
        $utc = new \DateTimeZone( 'UTC' );

        return array(
            $from->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
            $to->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
        );
    }

    /**
     * The SQL condition for a sale (see the class docblock), on an orders table aliased `o`.
     *
     * @return string
     */
    private function sale_where(): string {
        return "o.status NOT IN ( 'draft', 'cancelled' ) AND o.payment_status IN ( 'paid', 'refunded' ) AND o.created_at >= %s AND o.created_at < %s";
    }

    /**
     * The figures of each day with sales, keyed `Y-m-d` in the site's timezone.
     *
     * @param \DateTimeImmutable $from     First day.
     * @param \DateTimeImmutable $to       Last day.
     * @param \DateTimeZone      $timezone Site timezone.
     * @return array<string, array<string, float|int>>
     */
    private function daily( \DateTimeImmutable $from, \DateTimeImmutable $to, \DateTimeZone $timezone ): array {
        global $wpdb;

        list( $start, $end ) = $this->bounds( $from, $to );

        $orders = $wpdb->prefix . 'vulocart_orders';
        $items  = $wpdb->prefix . 'vulocart_order_items';
        $where  = $this->sale_where();

        // The site's offset at the start of the range; CONVERT_TZ with a numeric offset needs no timezone tables.
        // A daylight-saving change inside the range moves sales made in that one hour to the neighbouring day.
        $seconds = $timezone->getOffset( $from );
        $offset  = sprintf( '%s%02d:%02d', $seconds < 0 ? '-' : '+', intdiv( abs( $seconds ), 3600 ), ( abs( $seconds ) % 3600 ) / 60 );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- table names are fixed prefixes; $where is a fixed string whose two placeholders are filled here; values are prepared.
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DATE( CONVERT_TZ( o.created_at, '+00:00', %s ) ) AS day,
                    COUNT(*) AS orders,
                    SUM( o.subtotal / o.exchange_rate ) AS gross,
                    SUM( GREATEST( o.subtotal + o.shipping_cost + o.tax_amount - o.total, 0 ) / o.exchange_rate ) AS discounts,
                    SUM( o.shipping_cost / o.exchange_rate ) AS shipping,
                    SUM( o.tax_amount / o.exchange_rate ) AS tax,
                    SUM( o.total / o.exchange_rate ) AS total,
                    SUM( LEAST( COALESCE( o.refunded_amount, CASE WHEN o.payment_status = 'refunded' THEN o.total ELSE 0 END ), o.total ) / o.exchange_rate ) AS refunds,
                    COALESCE( SUM( ( SELECT SUM( i.quantity ) FROM `{$items}` i WHERE i.order_id = o.id ) ), 0 ) AS items
                FROM `{$orders}` o
                WHERE {$where}
                GROUP BY day",
                $offset,
                $start,
                $end
            ),
            ARRAY_A
        );
        // phpcs:enable

        $days = array();

        foreach ( $rows as $row ) {
            $days[ (string) $row['day'] ] = array(
                'orders'    => (int) $row['orders'],
                'items'     => (int) $row['items'],
                'gross'     => (float) $row['gross'],
                'discounts' => (float) $row['discounts'],
                'shipping'  => (float) $row['shipping'],
                'tax'       => (float) $row['tax'],
                'total'     => (float) $row['total'],
                'refunds'   => (float) $row['refunds'],
            );
        }

        foreach ( $this->held( $start, $end ) as $row ) {
            $day = gmdate( 'Y-m-d', (int) strtotime( $row['created_at'] . ' UTC' ) + $seconds );

            if ( isset( $days[ $day ] ) ) {
                $days[ $day ]['total']     -= $row['held'];
                $days[ $day ]['refunds']   -= $row['refunded'];
                $days[ $day ]['discounts'] += $row['discount'];
            }
        }

        return $days;
    }

    /**
     * Deposits in the sales of a period (see sale_where()).
     *
     * @param string $start From this moment on, in UTC.
     * @param string $end   Up to this moment.
     * @return array<int, array<string, mixed>> See HeldCharges::between().
     */
    private function held( string $start, string $end ): array {
        return array_filter(
            HeldCharges::between( $start, $end ),
            static fn( $row ) => ! in_array( $row['status'], array( 'draft', 'cancelled' ), true ) && in_array( $row['payment_status'], array( 'paid', 'refunded' ), true )
        );
    }

    /**
     * Figures of a period with no sales.
     *
     * @return array<string, float|int>
     */
    private function empty_totals(): array {
        return array(
            'orders'    => 0,
            'items'     => 0,
            'gross'     => 0.0,
            'discounts' => 0.0,
            'shipping'  => 0.0,
            'tax'       => 0.0,
            'total'     => 0.0,
            'refunds'   => 0.0,
        );
    }

    /**
     * Adds one day's figures to a running total.
     *
     * @param array<string, float|int> $sum Running total.
     * @param array<string, float|int> $day One day.
     * @return array<string, float|int>
     */
    public function add( array $sum, array $day ): array {
        foreach ( $sum as $key => $value ) {
            $sum[ $key ] = $value + $day[ $key ];
        }

        return $sum;
    }

    /**
     * Rounds the figures and adds the ones worked out from them: net sales and the average order.
     *
     * @param array<string, float|int> $sum Figures.
     * @return array<string, float|int>
     */
    private function finish( array $sum ): array {
        foreach ( array( 'gross', 'discounts', 'shipping', 'tax', 'total', 'refunds' ) as $key ) {
            $sum[ $key ] = round( (float) $sum[ $key ], 2 );
        }

        $sum['net']           = round( $sum['total'] - $sum['refunds'], 2 );
        $sum['average_order'] = $sum['orders'] > 0 ? round( $sum['total'] / $sum['orders'], 2 ) : 0.0;

        return $sum;
    }

    /**
     * The figures per day, week or month across the whole range, periods without sales included.
     *
     * @param array<string, array<string, float|int>> $by_day      Figures of each day with sales.
     * @param array<string, array<string, float|int>> $prev_by_day The same for the period before.
     * @param \DateTimeImmutable                      $from        First day.
     * @param \DateTimeImmutable                      $to          Last day.
     * @param string                                  $interval    day, week or month.
     * @return array<int, array<string, mixed>>
     */
    private function series( array $by_day, array $prev_by_day, \DateTimeImmutable $from, \DateTimeImmutable $to, string $interval ): array {
        $week_starts = (int) get_option( 'start_of_week', 1 );
        $shift       = '-' . ( (int) $from->diff( $to )->days + 1 ) . ' days';
        $buckets     = array();
        $before      = array();

        for ( $day = $from; $day <= $to; $day = $day->modify( '+1 day' ) ) {
            if ( 'month' === $interval ) {
                $start = $day->modify( 'first day of this month' );
            } elseif ( 'week' === $interval ) {
                $start = $day->modify( '-' . ( ( (int) $day->format( 'w' ) - $week_starts + 7 ) % 7 ) . ' days' );
            } else {
                $start = $day;
            }

            // A period cut by the range starts at the range's first day.
            $key = max( $start, $from )->format( 'Y-m-d' );

            $buckets[ $key ] = $this->add( $buckets[ $key ] ?? $this->empty_totals(), $by_day[ $day->format( 'Y-m-d' ) ] ?? $this->empty_totals() );
            $before[ $key ]  = $this->add( $before[ $key ] ?? $this->empty_totals(), $prev_by_day[ $day->modify( $shift )->format( 'Y-m-d' ) ] ?? $this->empty_totals() );
        }

        $series = array();

        foreach ( $buckets as $date => $sum ) {
            $series[] = array(
                'date'         => (string) $date,
                'previous_net' => $this->finish( $before[ $date ] )['net'],
            ) + $this->finish( $sum );
        }

        return $series;
    }

    /**
     * What sold: units and sales (before order discounts) per product, next to the same in the period before. Best
     * sellers first; or, for `$slipping`, the products that lost the most sales, also when they no longer sold.
     *
     * @param \DateTimeImmutable $prev_from First day of the period before.
     * @param \DateTimeImmutable $from      First day.
     * @param \DateTimeImmutable $to        Last day.
     * @param bool               $slipping  Only products that sold less than before.
     * @return array<int, array<string, mixed>>
     */
    private function products( \DateTimeImmutable $prev_from, \DateTimeImmutable $from, \DateTimeImmutable $to, bool $slipping = false ): array {
        global $wpdb;

        list( $prev_start, $end ) = $this->bounds( $prev_from, $to );

        $start  = $this->bounds( $from, $to )[0];
        $orders = $wpdb->prefix . 'vulocart_orders';
        $items  = $wpdb->prefix . 'vulocart_order_items';
        $where  = $this->sale_where();
        $pick   = $slipping
            ? 'HAVING lost > 0 ORDER BY lost DESC, i.product_id'
            : 'HAVING units > 0 ORDER BY sales DESC, units DESC, i.product_id';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- see daily(); $pick is one of two fixed strings.
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT i.product_id, MAX( i.title ) AS title,
                    SUM( CASE WHEN o.created_at >= %s THEN i.quantity ELSE 0 END ) AS units,
                    SUM( CASE WHEN o.created_at < %s THEN i.quantity ELSE 0 END ) AS previous_units,
                    SUM( CASE WHEN o.created_at >= %s THEN i.quantity * COALESCE( i.unit_price, 0 ) / o.exchange_rate ELSE 0 END ) AS sales,
                    SUM( CASE WHEN o.created_at < %s THEN i.quantity * COALESCE( i.unit_price, 0 ) / o.exchange_rate ELSE 0 END ) AS previous_sales,
                    SUM( i.quantity * COALESCE( i.unit_price, 0 ) / o.exchange_rate * CASE WHEN o.created_at < %s THEN 1 ELSE -1 END ) AS lost,
                    COUNT( DISTINCT CASE WHEN o.created_at >= %s THEN o.id END ) AS orders
                FROM `{$items}` i
                INNER JOIN `{$orders}` o ON o.id = i.order_id
                WHERE {$where}
                GROUP BY i.product_id
                {$pick}
                LIMIT %d",
                $start,
                $start,
                $start,
                $start,
                $start,
                $start,
                $prev_start,
                $end,
                $slipping ? self::MAX_SLIPPING : self::MAX_PRODUCTS
            ),
            ARRAY_A
        );
        // phpcs:enable

        return array_map(
            static fn( $row ) => array(
                'product_id'        => (int) $row['product_id'],
                'title'             => (string) $row['title'],
                'quantity'          => (int) $row['units'],
                'orders'            => (int) $row['orders'],
                'sales'             => round( (float) $row['sales'], 2 ),
                'previous_quantity' => (int) $row['previous_units'],
                'previous_sales'    => round( (float) $row['previous_sales'], 2 ),
                'stock'             => ProductStock::units_left( VuloCart()->product_service->get_product( (int) $row['product_id'] ) ),
            ),
            $rows
        );
    }

    /**
     * Who bought: how many people, how many of them had bought before these dates, and the share of product sales
     * (in percent) those returning customers brought.
     *
     * @param \DateTimeImmutable $from First day.
     * @param \DateTimeImmutable $to   Last day.
     * @return array<string, int>
     */
    private function customers( \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
        global $wpdb;

        list( $start, $end ) = $this->bounds( $from, $to );

        $orders = $wpdb->prefix . 'vulocart_orders';
        $where  = $this->sale_where();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- see daily().
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT COUNT(*) AS buyers, SUM( b.known ) AS returning_buyers, SUM( b.sales ) AS sales, SUM( CASE WHEN b.known = 1 THEN b.sales ELSE 0 END ) AS returning_sales
                FROM (
                    SELECT o.customer_email, SUM( o.subtotal / o.exchange_rate ) AS sales,
                        EXISTS (
                            SELECT 1 FROM `{$orders}` p
                            WHERE p.customer_email = o.customer_email AND p.status NOT IN ( 'draft', 'cancelled' ) AND p.payment_status IN ( 'paid', 'refunded' ) AND p.created_at < %s
                        ) AS known
                    FROM `{$orders}` o
                    WHERE {$where} AND o.customer_email <> ''
                    GROUP BY o.customer_email
                ) b",
                $start,
                $start,
                $end
            ),
            ARRAY_A
        );
        // phpcs:enable

        $sales = (float) ( $row['sales'] ?? 0 );

        return array(
            'buyers'          => (int) ( $row['buyers'] ?? 0 ),
            'returning'       => (int) ( $row['returning_buyers'] ?? 0 ),
            'returning_share' => $sales > 0 ? (int) round( 100 * (float) $row['returning_sales'] / $sales ) : 0,
        );
    }

    /**
     * The day of the latest sale up to and including a day, or null when there is none.
     *
     * @param \DateTimeImmutable $to       Last day.
     * @param \DateTimeZone      $timezone Site timezone.
     * @return string|null `Y-m-d` in the site's timezone.
     */
    private function last_sale( \DateTimeImmutable $to, \DateTimeZone $timezone ): ?string {
        global $wpdb;

        $orders = $wpdb->prefix . 'vulocart_orders';
        $where  = $this->sale_where();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- see daily().
        $latest = $wpdb->get_var( $wpdb->prepare( "SELECT MAX( o.created_at ) FROM `{$orders}` o WHERE {$where}", '1970-01-02 00:00:00', $this->bounds( $to, $to )[1] ) );
        // phpcs:enable

        return $latest ? ( new \DateTimeImmutable( $latest, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $timezone )->format( 'Y-m-d' ) : null;
    }

    /**
     * How sales were paid: orders and total sales per payment method, the most used first.
     *
     * @param \DateTimeImmutable $from First day.
     * @param \DateTimeImmutable $to   Last day.
     * @return array<int, array<string, mixed>>
     */
    private function payment_methods( \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
        global $wpdb;

        list( $start, $end ) = $this->bounds( $from, $to );

        $orders = $wpdb->prefix . 'vulocart_orders';
        $where  = $this->sale_where();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- see daily().
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT COALESCE( o.payment_method, '' ) AS method, COUNT(*) AS orders, SUM( o.total / o.exchange_rate ) AS total
                FROM `{$orders}` o
                WHERE {$where}
                GROUP BY method
                ORDER BY total DESC",
                $start,
                $end
            ),
            ARRAY_A
        );
        // phpcs:enable

        $held = array();

        foreach ( $this->held( $start, $end ) as $row ) {
            $held[ $row['method'] ] = ( $held[ $row['method'] ] ?? 0.0 ) + $row['held'];
        }

        $methods = array_map(
            static fn( $row ) => array(
                'method' => (string) $row['method'],
                'orders' => (int) $row['orders'],
                'total'  => round( (float) $row['total'] - ( $held[ (string) $row['method'] ] ?? 0.0 ), 2 ),
            ),
            $rows
        );

        usort( $methods, static fn( $a, $b ) => $b['total'] <=> $a['total'] );

        return $methods;
    }

    /**
     * Which coupon codes were used: orders, the product sales in them and the discount given per code, the biggest first. Read from each
     * order's `meta.coupons` (Coupons module; `meta.coupon` on orders placed before 1.1). An order that used two codes counts
     * once for each.
     *
     * @param \DateTimeImmutable $from First day.
     * @param \DateTimeImmutable $to   Last day.
     * @return array<int, array<string, mixed>>
     */
    private function coupons( \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
        global $wpdb;

        list( $start, $end ) = $this->bounds( $from, $to );

        $orders = $wpdb->prefix . 'vulocart_orders';
        $where  = $this->sale_where();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- see daily().
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT o.meta, o.subtotal / o.exchange_rate AS sales FROM `{$orders}` o WHERE {$where} AND o.meta LIKE %s",
                $start,
                $end,
                '%' . $wpdb->esc_like( '"coupon' ) . '%'
            ),
            ARRAY_A
        );
        // phpcs:enable

        $codes = array();

        foreach ( $rows as $order ) {
            foreach ( \VuloCart\Coupons\Discounts::order_coupons( json_decode( (string) $order['meta'], true ) ) as $used ) {
                $code = $used['code'];

                $codes[ $code ] = $codes[ $code ] ?? array(
                    'code'     => $code,
                    'orders'   => 0,
                    'sales'    => 0.0,
                    'discount' => 0.0,
                );

                ++$codes[ $code ]['orders'];
                $codes[ $code ]['sales']    += (float) $order['sales'];
                $codes[ $code ]['discount'] += $used['discount'];
            }
        }

        $codes = array_values( $codes );

        foreach ( $codes as &$row ) {
            $row['sales']    = round( $row['sales'], 2 );
            $row['discount'] = round( $row['discount'], 2 );
        }
        unset( $row );

        usort(
            $codes,
            static function ( $a, $b ) {
                $by_discount = $b['discount'] <=> $a['discount'];

                return 0 !== $by_discount ? $by_discount : $b['orders'] <=> $a['orders'];
            }
        );

        return $codes;
    }
}
