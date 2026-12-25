<?php
/**
 * Paged class file.
 *
 * @package VuloCart
 */

namespace VuloCart\RestAPI;

defined( 'ABSPATH' ) || exit;

/**
 * Lists that REST routes answer one page at a time. Free's and Pro's controllers use it.
 *
 * @class       Paged class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Paged {

    /**
     * How many rows a page holds, from the request's `per_page`.
     *
     * @param \WP_REST_Request $request  REST request.
     * @param int              $standard Used when the request does not say.
     * @param int              $most     The most a request may ask for; 0 for no limit.
     * @return int
     */
    public static function size( $request, int $standard = 20, int $most = 0 ): int {
        $size = absint( $request->get_param( 'per_page' ) );
        $size = $size ? $size : $standard;

        return $most ? min( $most, $size ) : $size;
    }

    /**
     * The page asked for, from the request's `page`. The first is 1.
     *
     * @param \WP_REST_Request $request REST request.
     * @return int
     */
    public static function page( $request ): int {
        return max( 1, absint( $request->get_param( 'page' ) ) );
    }

    /**
     * A page of items, with the headers that say how many there are in all.
     *
     * @param array<int, mixed> $items       The page's items.
     * @param int               $total       Items on all pages together.
     * @param int               $size        Items on a page.
     * @param int               $least_pages Pages to report when there are no items.
     * @return \WP_REST_Response
     */
    public static function response( array $items, int $total, int $size, int $least_pages = 0 ): \WP_REST_Response {
        $response = rest_ensure_response( $items );

        $response->header( 'X-WP-Total', (string) $total );
        $response->header( 'X-WP-TotalPages', (string) max( $least_pages, (int) ceil( $total / max( 1, $size ) ) ) );

        return $response;
    }

    /**
     * The page of a table that a request asks for: 100 rows unless it says otherwise, 500 at most.
     *
     * @param \WP_REST_Request $request REST request.
     * @param int              $total   Rows in the table.
     * @param callable         $rows    Gives the rows, from the page's size and its number.
     * @param callable         $prepare Turns a row into what the route answers.
     * @return \WP_REST_Response
     */
    public static function rows( $request, int $total, callable $rows, callable $prepare ): \WP_REST_Response {
        $size = self::size( $request, 100, 500 );

        return self::response( array_map( $prepare, $rows( $size, self::page( $request ) ) ), $total, $size );
    }
}
