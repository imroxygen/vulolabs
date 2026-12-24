<?php
/**
 * Dashboard class file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI\Controllers;

use VuloCart\Order\Infrastructure\HeldCharges;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Dashboard REST controller.
 *
 * One read-only summary for the VuloCart → Dashboard page (`src/pages/Dashboard/`): sales figures for a date range
 * (with the previous range for comparison), a daily series, what needs the merchant's attention, recent orders, top
 * products and low stock. One request instead of the page stitching six list endpoints together.
 *
 * Revenue counts paid orders less what was refunded, including part refunds; order counts leave drafts out. Dates are
 * grouped in the site's timezone.
 *
 * @class       Dashboard class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Dashboard extends \WP_REST_Controller {

    /**
     * REST base for this controller's routes.
     *
     * @var string
     */
    protected $rest_base = 'dashboard';

    /**
     * Date ranges the page offers, in days.
     *
     * @var int[]
     */
    const RANGES = array( 7, 30, 90 );

    /**
     * Registers this controller's REST routes.
     *
     * @return void
     */
    public function register_routes() {
        register_rest_route(
            VuloCart()->rest_namespace,
            '/' . $this->rest_base,
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_summary' ),
                'permission_callback' => array( $this, 'admin_permissions_check' ),
                'args'                => array(
                    'range' => array(
                        'type'    => 'integer',
                        'default' => 30,
                        'enum'    => self::RANGES,
                    ),
                ),
            )
        );
    }

    /**
     * Checks whether the current user can see the store dashboard.
     *
     * @return bool
     */
    public function admin_permissions_check() {
        return current_user_can( 'manage_options' );
    }

    /**
     * Whether a VuloCart table exists (the Order/Customer/Review tables come from modules and may be missing).
     *
     * @param string $table Full table name.
     * @return bool
     */
    private function table_exists( string $table ): bool {
        global $wpdb;

        return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    /**
     * Builds the dashboard summary.
     *
     * @param \WP_REST_Request $request Full request object.
     * @return \WP_REST_Response
     */
    public function get_summary( $request ) {
        global $wpdb;

        $range    = in_array( (int) $request->get_param( 'range' ), self::RANGES, true ) ? (int) $request->get_param( 'range' ) : 30;
        $settings = wp_parse_args( get_option( Utill::SETTINGS_KEY, array() ), Utill::SETTINGS_DEFAULTS );

        // Range boundaries: midnight in the site's timezone, converted to UTC for the stored timestamps.
        $timezone   = wp_timezone();
        $today      = new \DateTimeImmutable( 'today', $timezone );
        $start      = $today->modify( '-' . ( $range - 1 ) . ' days' );
        $prev_start = $start->modify( '-' . $range . ' days' );
        $utc        = new \DateTimeZone( 'UTC' );
        $start_utc  = $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
        $prev_utc   = $prev_start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
        $offset     = sprintf( '%+03d:%02d', intdiv( $timezone->getOffset( $today ), 3600 ), abs( $timezone->getOffset( $today ) % 3600 ) / 60 );

        $orders_table    = $wpdb->prefix . 'vulocart_orders';
        $items_table     = $wpdb->prefix . 'vulocart_order_items';
        $customers_table = $wpdb->prefix . 'vulocart_customers';
        $reviews_table   = $wpdb->prefix . 'vulocart_reviews';

        $has_orders    = $this->table_exists( $orders_table );
        $has_customers = $this->table_exists( $customers_table );
        $has_reviews   = $this->table_exists( $reviews_table );

        $empty_period = array(
            'revenue'       => 0.0,
            'orders'        => 0,
            'paid_orders'   => 0,
            'order_value'   => 0.0,
            'new_customers' => 0,
        );
        $current  = $empty_period;
        $previous = $empty_period;
        $series   = array();
        // Filled below when the orders table exists.
        $previous_series = array();
        $month           = array(
            'revenue'          => 0.0,
            'previous_to_date' => 0.0,
            'previous_total'   => 0.0,
            'days_left'        => (int) $today->format( 't' ) - (int) $today->format( 'j' ),
        );

        // What the store kept of an order. Any refund, even of part of it, makes the order "refunded"; one with no
        // amount recorded was refunded in full. Reports counts refunds the same way.
        // In the store's currency, at the rate each order was placed at.
        $kept = "CASE payment_status
            WHEN 'paid' THEN total - LEAST( COALESCE( refunded_amount, 0 ), total )
            WHEN 'refunded' THEN total - LEAST( COALESCE( refunded_amount, total ), total )
            ELSE 0 END / exchange_rate";

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names are fixed prefixes and $kept is a fixed string; values are prepared.
        if ( $has_orders ) {
            // Deposits that go back to the customer are no revenue; Reports leaves them out the same way.
            $last_month = $today->modify( 'first day of this month' )->modify( '-1 month' );
            $deposits   = array_filter(
                HeldCharges::between( min( $prev_start, $last_month )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) ),
                static fn( $row ) => 'draft' !== $row['status']
            );
            $held_value = static function ( string $from, string $to ) use ( $deposits ): float {
                $rows = array_filter( $deposits, static fn( $row ) => 'cancelled' !== $row['status'] && $row['created_at'] >= $from && $row['created_at'] < $to );

                return (float) array_sum( array_column( $rows, 'held' ) );
            };
            $held_paid  = static function ( string $from, string $to ) use ( $deposits ): float {
                $rows = array_filter( $deposits, static fn( $row ) => in_array( $row['payment_status'], array( 'paid', 'refunded' ), true ) && $row['created_at'] >= $from && $row['created_at'] < $to );

                return (float) array_sum( array_column( $rows, 'held' ) ) - (float) array_sum( array_column( $rows, 'refunded' ) );
            };

            $period_row = static function ( string $from, string $to ) use ( $wpdb, $orders_table, $kept ) {
                return $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT
                            COUNT(*) AS orders,
                            SUM( payment_status = 'paid' ) AS paid_orders,
                            COALESCE( SUM( CASE WHEN status <> 'cancelled' THEN total / exchange_rate ELSE 0 END ), 0 ) AS order_value,
                            COALESCE( SUM( {$kept} ), 0 ) AS revenue
                        FROM `{$orders_table}`
                        WHERE status <> 'draft' AND created_at >= %s AND created_at < %s",
                        $from,
                        $to
                    ),
                    ARRAY_A
                );
            };

            $read_period = static function ( array $period, $row, string $from, string $to ) use ( $held_value, $held_paid ) {
                $period['revenue']     = round( (float) ( $row['revenue'] ?? 0 ) - $held_paid( $from, $to ), 4 );
                $period['orders']      = (int) ( $row['orders'] ?? 0 );
                $period['paid_orders'] = (int) ( $row['paid_orders'] ?? 0 );
                $period['order_value'] = round( (float) ( $row['order_value'] ?? 0 ) - $held_value( $from, $to ), 4 );

                return $period;
            };

            $until    = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
            $current  = $read_period( $current, $period_row( $start_utc, $until ), $start_utc, $until );
            $previous = $read_period( $previous, $period_row( $prev_utc, $start_utc ), $prev_utc, $start_utc );

            // Daily series in the site's timezone. CONVERT_TZ with numeric offsets needs no timezone tables.
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT DATE( CONVERT_TZ( created_at, '+00:00', %s ) ) AS day,
                        COUNT(*) AS orders,
                        COALESCE( SUM( {$kept} ), 0 ) AS revenue
                    FROM `{$orders_table}`
                    WHERE status <> 'draft' AND created_at >= %s
                    GROUP BY day",
                    $offset,
                    $prev_utc
                ),
                ARRAY_A
            );

            $by_day = array();
            foreach ( $rows as $row ) {
                $by_day[ $row['day'] ] = $row;
            }

            foreach ( $deposits as $row ) {
                $key = gmdate( 'Y-m-d', (int) strtotime( $row['created_at'] . ' UTC' ) + $timezone->getOffset( $today ) );

                if ( isset( $by_day[ $key ] ) && in_array( $row['payment_status'], array( 'paid', 'refunded' ), true ) ) {
                    $by_day[ $key ]['revenue'] = round( (float) $by_day[ $key ]['revenue'] - $row['held'] + $row['refunded'], 4 );
                }
            }

            $day_point = static function ( \DateTimeImmutable $day ) use ( $by_day ) {
                $key = $day->format( 'Y-m-d' );

                return array(
                    'date'    => $key,
                    'revenue' => (float) ( $by_day[ $key ]['revenue'] ?? 0 ),
                    'orders'  => (int) ( $by_day[ $key ]['orders'] ?? 0 ),
                );
            };

            for ( $day = $start; $day <= $today; $day = $day->modify( '+1 day' ) ) {
                $series[] = $day_point( $day );
            }

            // The range before, day for day: the chart's dashed comparison line and "vs last Wednesday".
            for ( $day = $prev_start; $day < $start; $day = $day->modify( '+1 day' ) ) {
                $previous_series[] = $day_point( $day );
            }

            // This month so far against last month: the same days, and last month in full.
            $month_start      = $today->modify( 'first day of this month' );
            $last_month_start = $month_start->modify( '-1 month' );
            $last_month_same  = $last_month_start->modify( '+' . ( (int) $today->format( 'j' ) ) . ' days' );
            if ( $last_month_same > $month_start ) {
                $last_month_same = $month_start;
            }
            $paid_between = static function ( \DateTimeImmutable $from, \DateTimeImmutable $to ) use ( $wpdb, $orders_table, $utc, $kept, $held_paid ): float {
                $from = $from->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
                $to   = $to->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
                $sum  = (float) $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COALESCE( SUM( {$kept} ), 0 ) FROM `{$orders_table}`
                        WHERE status <> 'draft' AND created_at >= %s AND created_at < %s",
                        $from,
                        $to
                    )
                );

                return round( $sum - $held_paid( $from, $to ), 4 );
            };
            $month = array(
                'revenue'          => $paid_between( $month_start, $today->modify( '+1 day' ) ),
                'previous_to_date' => $paid_between( $last_month_start, $last_month_same ),
                'previous_total'   => $paid_between( $last_month_start, $month_start ),
                'days_left'        => (int) $today->format( 't' ) - (int) $today->format( 'j' ),
            );
        }

        if ( $has_customers ) {
            $new_customers = static function ( string $from, string $to ) use ( $wpdb, $customers_table ): int {
                return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$customers_table}` WHERE created_at >= %s AND created_at < %s", $from, $to ) );
            };

            $current['new_customers']  = $new_customers( $start_utc, gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) );
            $previous['new_customers'] = $new_customers( $prev_utc, $start_utc );
        }

        // What needs doing, regardless of the range.
        $attention = array(
            'to_fulfill'      => 0,
            'unpaid'          => 0,
            'pending_reviews' => 0,
            'low_stock'       => 0,
            'out_of_stock'    => 0,
        );

        $recent_orders = array();
        $top_products  = array();
        $queue         = array(
            'to_ship' => array(),
            'unpaid'  => array(),
        );
        $unpaid_value  = 0.0;
        $last_order_at = null;
        $customers     = array(
            'buyers'    => 0,
            'returning' => 0,
        );

        if ( $has_orders ) {
            // "To ship" is paid and not yet sent: an unpaid order isn't ready to fulfil, it's in the unpaid queue.
            $to_ship_where = "status NOT IN ( 'draft', 'cancelled' ) AND payment_status = 'paid' AND fulfillment_status IN ( 'pending', 'processing' )";
            $unpaid_where  = "status NOT IN ( 'draft', 'cancelled' ) AND payment_status IN ( 'pending', 'failed' )";

            $attention['to_fulfill'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$orders_table}` WHERE {$to_ship_where}" );
            $attention['unpaid']     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$orders_table}` WHERE {$unpaid_where}" );
            $unpaid_value            = (float) $wpdb->get_var( "SELECT COALESCE( SUM( total / exchange_rate ), 0 ) FROM `{$orders_table}` WHERE {$unpaid_where}" );
            $last_order_at           = $wpdb->get_var( "SELECT MAX( created_at ) FROM `{$orders_table}` WHERE status <> 'draft'" );

            // The work itself, oldest first: what has waited longest is what to do next.
            $queue['to_ship'] = array_map(
                array( $this, 'order_row' ),
                (array) $wpdb->get_results(
                    "SELECT id, order_number, customer_name, customer_email, total, currency, payment_status, fulfillment_status, created_at FROM `{$orders_table}`
                    WHERE status NOT IN ( 'draft', 'cancelled' ) AND payment_status = 'paid' AND fulfillment_status IN ( 'pending', 'processing' )
                    ORDER BY created_at ASC, id ASC LIMIT 5",
                    ARRAY_A
                )
            );
            $queue['unpaid']  = array_map(
                array( $this, 'order_row' ),
                (array) $wpdb->get_results(
                    "SELECT id, order_number, customer_name, customer_email, total, currency, payment_status, fulfillment_status, created_at FROM `{$orders_table}`
                    WHERE status NOT IN ( 'draft', 'cancelled' ) AND payment_status IN ( 'pending', 'failed' )
                    ORDER BY created_at ASC, id ASC LIMIT 5",
                    ARRAY_A
                )
            );

            // Of the people who bought in this range, how many had bought before it.
            $buyers = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT COUNT( DISTINCT o.customer_email ) AS buyers,
                        COUNT( DISTINCT CASE WHEN EXISTS (
                            SELECT 1 FROM `{$orders_table}` p
                            WHERE p.customer_email = o.customer_email AND p.status NOT IN ( 'draft', 'cancelled' ) AND p.created_at < %s
                        ) THEN o.customer_email END ) AS returning_buyers
                    FROM `{$orders_table}` o
                    WHERE o.status NOT IN ( 'draft', 'cancelled' ) AND o.customer_email <> '' AND o.created_at >= %s",
                    $start_utc,
                    $start_utc
                ),
                ARRAY_A
            );

            $customers['buyers']    = (int) ( $buyers['buyers'] ?? 0 );
            $customers['returning'] = (int) ( $buyers['returning_buyers'] ?? 0 );

            $recent_orders = array_map(
                array( $this, 'order_row' ),
                (array) $wpdb->get_results( "SELECT id, order_number, customer_name, customer_email, total, currency, payment_status, fulfillment_status, created_at FROM `{$orders_table}` WHERE status <> 'draft' ORDER BY created_at DESC, id DESC LIMIT 6", ARRAY_A )
            );

            if ( $this->table_exists( $items_table ) ) {
                $top_products = array_map(
                    static function ( $row ) {
                        return array(
                            'product_id' => (int) $row['product_id'],
                            'title'      => $row['title'],
                            'quantity'   => (int) $row['quantity'],
                            'revenue'    => (float) $row['revenue'],
                        );
                    },
                    (array) $wpdb->get_results(
                        $wpdb->prepare(
                            "SELECT i.product_id, MAX( i.title ) AS title, SUM( i.quantity ) AS quantity, COALESCE( SUM( i.quantity * i.unit_price / o.exchange_rate ), 0 ) AS revenue
                            FROM `{$items_table}` i
                            INNER JOIN `{$orders_table}` o ON o.id = i.order_id
                            WHERE o.status NOT IN ( 'draft', 'cancelled' ) AND o.created_at >= %s
                            GROUP BY i.product_id
                            ORDER BY quantity DESC, revenue DESC
                            LIMIT 5",
                            $start_utc
                        ),
                        ARRAY_A
                    )
                );
            }
        }

        if ( $has_reviews && VuloCart()->modules->is_active( 'product-reviews' ) ) {
            $attention['pending_reviews'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$reviews_table}` WHERE status = 'pending'" );
        }
        // phpcs:enable

        // Stock: same rules as the Inventory page (Controllers\Inventory).
        $threshold = (int) $settings['low_stock_threshold'];
        $low_stock = array();
        $products  = VuloCart()->product_service->list_products(
            array(
                'page'     => 1,
                'per_page' => 500,
            )
        );

        // Catalogue gaps that cost sales: unpublished products, and live ones a shopper can't buy or can't see.
        $catalog_gaps = array(
            'drafts'   => 0,
            'no_price' => 0,
            'no_image' => 0,
        );
        $stock_by_id  = array();

        foreach ( $products['data'] as $product ) {
            if ( 'draft' === $product->status ) {
                ++$catalog_gaps['drafts'];
            } elseif ( 'published' === $product->status ) {
                if ( null === $product->price || (float) $product->price <= 0 ) {
                    ++$catalog_gaps['no_price'];
                }
                if ( empty( $product->meta['featured_image'] ) ) {
                    ++$catalog_gaps['no_image'];
                }
            }

            if ( in_array( $product->type, Inventory::STOCK_TRACKED_TYPES, true ) && ! empty( $product->meta['stock_management'] ) && isset( $product->meta['stock_quantity'] ) ) {
                $stock_by_id[ (int) $product->id ] = (int) $product->meta['stock_quantity'];
            }

            if ( ! in_array( $product->type, Inventory::STOCK_TRACKED_TYPES, true ) || empty( $product->meta['stock_management'] ) ) {
                if ( 'out_of_stock' === ( $product->meta['stock_status'] ?? '' ) ) {
                    ++$attention['out_of_stock'];
                }
                continue;
            }

            $quantity = isset( $product->meta['stock_quantity'] ) ? (int) $product->meta['stock_quantity'] : null;

            if ( null === $quantity ) {
                continue;
            }

            if ( $quantity <= 0 ) {
                ++$attention['out_of_stock'];
            } elseif ( $quantity <= $threshold ) {
                ++$attention['low_stock'];
            } else {
                continue;
            }

            $low_stock[] = array(
                'id'       => $product->id,
                'title'    => $product->title,
                'sku'      => $product->sku,
                'quantity' => $quantity,
            );
        }

        usort(
            $low_stock,
            static function ( $a, $b ) {
                return $a['quantity'] <=> $b['quantity'];
            }
        );

        // Stock left for each best seller, so the page can say how long it lasts at the current pace.
        foreach ( $top_products as &$top_product ) {
            $top_product['stock'] = $stock_by_id[ $top_product['product_id'] ] ?? null;
        }
        unset( $top_product );

        // The Payment module registers the service; the container throws for a service nobody registered.
        try {
            $payment_methods = wp_list_pluck( VuloCart()->payment_service->get_available_methods(), 'id' );
            // A module's own offline method is for special carts (a pre-order paid on release); it does not sell the rest.
            $special         = array_diff( \VuloCart\Payment\Application\OrderPayments::offline_ids(), \VuloCart\Payment\Application\OrderPayments::OFFLINE );
            $payment_methods = array_values( array_diff( $payment_methods, $special ) );
        } catch ( \Exception $e ) {
            $payment_methods = array();
        }

        return rest_ensure_response(
            array(
                'range'         => $range,
                'currency'      => $settings['default_currency'],
                'current'       => $current,
                'previous'      => $previous,
                'series'        => $series,
                'prev_series'   => $previous_series,
                'month'         => $month,
                'attention'     => $attention,
                'recent_orders' => $recent_orders,
                'top_products'  => $top_products,
                'low_stock'     => array_slice( $low_stock, 0, 5 ),
                'catalog'       => array_merge(
                    array(
                        'products'  => (int) $products['total'],
                        'threshold' => $threshold,
                    ),
                    $catalog_gaps
                ),
                'queue'         => $queue,
                'unpaid_value'  => $unpaid_value,
                'last_order_at' => $last_order_at,
                'customers'     => $customers,
                'payments'      => array_values( $payment_methods ),
                'setup_done'    => \VuloCart\Setup::is_done(),
            )
        );
    }

    /**
     * One order as the dashboard lists it.
     *
     * @param array<string, mixed> $row Row from the orders table.
     * @return array<string, mixed>
     */
    public function order_row( $row ) {
        return array(
            'id'                 => (int) $row['id'],
            'order_number'       => $row['order_number'],
            'customer'           => $row['customer_name'] ? $row['customer_name'] : ( $row['customer_email'] ? $row['customer_email'] : '' ),
            'total'              => (float) $row['total'],
            'currency'           => $row['currency'],
            'payment_status'     => $row['payment_status'],
            'fulfillment_status' => $row['fulfillment_status'],
            'created_at'         => $row['created_at'],
        );
    }
}
