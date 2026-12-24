<?php
/**
 * DownloadService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Downloads\Application;

use VuloCart\Order\Domain\PaymentStatus;
use VuloCart\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Delivers digital products: once an order is paid, each line of a digital product gets a grant, the buyer's own
 * link to the file (or to the access page) with the product's download limit and expiry. A refund or failed payment
 * revokes the grants; deleting the order deletes them.
 *
 * Which products: type `digital`, kind File download (`download`) or Online access (`access`). VuloCart Pro's Software
 * Licensing adds Software & keys (`software`) through `vulocart_delivered_digital_kinds`. The product's `meta.type_details` holds
 * `download_url` (a `vulocart-private://` file or a URL), `download_limit`, `download_expiry_days` and `access_url`.
 *
 * The grant keeps the file reference from the time of purchase, so a later change to the product does not change
 * what an earlier buyer receives, unless a module says otherwise (`vulocart_download_file_ref`).
 *
 * @class       DownloadService class
 * @version     1.0.0
 * @author      VuloLabs
 */
class DownloadService {

    /**
     * Query variable a download link carries its token in.
     *
     * @var string
     */
    const QUERY_VAR = 'vulocart_download';

    /**
     * Digital kinds Free delivers.
     *
     * @var string[]
     */
    const DELIVERED_KINDS = array( 'download', 'access' );

    /**
     * Grants table name.
     *
     * @return string
     */
    private function table(): string {
        global $wpdb;

        return $wpdb->prefix . 'vulocart_download_grants';
    }

    /**
     * Grants an order's digital lines once it is paid, and revokes them when it is refunded or its payment fails.
     * Listens to `vulocart_order_created` and `vulocart_order_payment_status_changed`, before the order emails go out.
     *
     * @param array{order?: object} $payload Event payload.
     * @return void
     */
    public function sync_order( $payload ): void {
        $order = is_array( $payload ) && isset( $payload['order'] ) ? $payload['order'] : null;

        if ( ! $order || empty( $order->id ) ) {
            return;
        }

        if ( PaymentStatus::PAID === $order->payment_status ) {
            $created = $this->grant_order( $order );

            // A buyer who paid later (bank transfer marked paid) gets their links by email even when status update
            // emails are off; when they are on, that email already lists the downloads.
            if ( $created && 'vulocart_order_payment_status_changed' === current_action() && ! $this->status_emails_on() ) {
                $this->email_links( $order );
            }

            return;
        }

        if ( in_array( $order->payment_status, array( PaymentStatus::REFUNDED, PaymentStatus::FAILED ), true ) ) {
            $this->set_revoked( (int) $order->id, true );
        }
    }

    /**
     * Removes a deleted order's grants. Listens to `vulocart_order_deleted`.
     *
     * @param array{order?: object} $payload Event payload.
     * @return void
     */
    public function delete_for_order( $payload ): void {
        global $wpdb;

        $order = is_array( $payload ) && isset( $payload['order'] ) ? $payload['order'] : null;

        if ( $order && ! empty( $order->id ) ) {
            $wpdb->delete( $this->table(), array( 'order_id' => (int) $order->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }
    }

    /**
     * Whether the store sends status update emails.
     *
     * @return bool
     */
    private function status_emails_on(): bool {
        $settings = wp_parse_args( get_option( Utill::SETTINGS_KEY, array() ), Utill::SETTINGS_DEFAULTS );

        return ! empty( $settings['send_status_update_email'] );
    }

    /**
     * The delivery a product line gets, or null when it is not a product Free delivers.
     *
     * @param object|null $product Domain\Product\Product.
     * @param object|null $item    The order line it was bought in; null for everything the product holds.
     * @return array{kind: string, ref: string, files: array<int, array{key: string, name: string, ref: string}>, limit: int|null, days: int|null}|null
     */
    public function delivery_for( $product, $item = null ) {
        if ( ! $product || 'digital' !== $product->type ) {
            return null;
        }

        $meta    = is_array( $product->meta ) ? $product->meta : array();
        $kind    = isset( $meta['subtype'] ) && '' !== $meta['subtype'] ? (string) $meta['subtype'] : 'download';
        $details = isset( $meta['type_details'] ) && is_array( $meta['type_details'] ) ? $meta['type_details'] : array();

        /**
         * `vulocart_delivered_digital_kinds` - which kinds of digital products are delivered as downloads. A kind added
         * here delivers the product's file, with its download limit and link expiry.
         *
         * @param string[] $kinds Product kinds (`meta.subtype`).
         */
        if ( ! in_array( $kind, (array) apply_filters( 'vulocart_delivered_digital_kinds', self::DELIVERED_KINDS ), true ) ) {
            return null;
        }

        $ref   = trim( 'access' === $kind ? (string) ( $details['access_url'] ?? '' ) : (string) ( $details['download_url'] ?? '' ) );
        $files = '' === $ref ? array() : array(
            array(
                'key'  => '',
                'name' => '',
                'ref'  => $ref,
            ),
        );

        /**
         * `vulocart_digital_files` - what a digital product delivers. Each file gets its own link for the buyer, with
         * the product's download limit and expiry.
         *
         * @param array<int, array{key: string, name: string, ref: string}> $files   Files. The product's own file has
         *                                                                           the key ''; a key (40 characters at
         *                                                                           most) stays the same for good.
         * @param object                                                    $product Domain\Product\Product.
         * @param string                                                    $kind    `download`, `access`, `software`...
         * @param object|null                                               $item    The order line, or null for every file.
         */
        $files = array_values( (array) apply_filters( 'vulocart_digital_files', $files, $product, $kind, $item ) );

        if ( ! $files ) {
            return null;
        }

        $limit = 'access' !== $kind ? absint( $details['download_limit'] ?? 0 ) : 0;
        $days  = absint( $details[ 'access' === $kind ? 'validity_days' : 'download_expiry_days' ] ?? 0 );

        return array(
            'kind'  => $kind,
            'ref'   => $files[0]['ref'],
            'files' => $files,
            'limit' => $limit > 0 ? $limit : null,
            'days'  => $days > 0 ? $days : null,
        );
    }

    /**
     * Every file in an order: those of the lines that are downloads, and of the downloads inside a line (a bundle's).
     * A line's `meta.delivers` names products whose files go with it: a migrated order keeps what its buyer got there.
     *
     * @param object $order Order\Domain\Order.
     * @return array<int, array{item: object, product_id: int, title: string, file: array{key: string, name: string, ref: string}, delivery: array<string, mixed>}>
     */
    private function digital_lines( $order ): array {
        $found = array();

        foreach ( (array) $order->items as $item ) {
            $inside      = is_array( $item->meta ) ? array_map( 'absint', (array) ( $item->meta['delivers'] ?? array() ) ) : array();
            $product_ids = array_merge( array_column( VuloCart()->order_service->stock_lines( $item, $order ), 'product_id' ), $inside );

            foreach ( array_unique( $product_ids ) as $product_id ) {
                $product  = VuloCart()->product_service->get_product( $product_id );
                $delivery = $this->delivery_for( $product, $item );

                if ( ! $delivery ) {
                    continue;
                }

                $title = (string) ( (int) $item->product_id === $product_id ? $item->title : $product->title );

                foreach ( $delivery['files'] as $file ) {
                    $found[] = array(
                        'item'       => $item,
                        'product_id' => $product_id,
                        'title'      => mb_substr( '' === $file['name'] ? $title : $title . ': ' . $file['name'], 0, 255 ),
                        'file'       => $file,
                        'delivery'   => $delivery,
                    );
                }
            }
        }

        return $found;
    }

    /**
     * Creates the missing grants for a paid order.
     *
     * @param object $order Order\Domain\Order.
     * @return int How many grants were created.
     */
    public function grant_order( $order ): int {
        // A refund that was reversed (refunded → paid) gives the links back.
        $this->set_revoked( (int) $order->id, false );

        return count( array_filter( array_map( fn( $line ) => $this->create_grant( $order, $line ), $this->digital_lines( $order ) ) ) );
    }

    /**
     * Gives an order line files that its product got after the purchase. The caller checks that the buyer may have them.
     *
     * @param object   $order         Order\Domain\Order.
     * @param int      $order_item_id Order line id.
     * @param int      $product_id    The line's product, or one inside it.
     * @param string[] $file_keys     Which of the product's files.
     * @return array<int, array<string, mixed>> The new grants.
     */
    public function grant_files( $order, int $order_item_id, int $product_id, array $file_keys ): array {
        $grants = array();

        foreach ( $this->digital_lines( $order ) as $line ) {
            if ( (int) $line['item']->id === $order_item_id && $line['product_id'] === $product_id && in_array( $line['file']['key'], $file_keys, true ) ) {
                $grants[] = $this->find( $this->create_grant( $order, $line ) );
            }
        }

        return array_values( array_filter( $grants ) );
    }

    /**
     * Creates the grant of one file, unless the order line has it.
     *
     * @param object               $order Order\Domain\Order.
     * @param array<string, mixed> $line  One entry from digital_lines().
     * @return int Id of the new grant; 0 when there is none.
     */
    private function create_grant( $order, array $line ): int {
        global $wpdb;

        $item     = $line['item'];
        $delivery = $line['delivery'];

        if ( $this->find_by_item( (int) $item->id, $line['product_id'], $line['file']['key'] ) ) {
            return 0;
        }

        $inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $this->table(),
            array(
                'order_id'         => (int) $order->id,
                'order_item_id'    => (int) $item->id,
                'product_id'       => $line['product_id'],
                'customer_email'   => $order->customer_email ? (string) $order->customer_email : null,
                'customer_user_id' => $order->customer_user_id ? (int) $order->customer_user_id : null,
                'token'            => strtolower( wp_generate_password( 40, false ) ),
                'kind'             => $delivery['kind'],
                'title'            => $line['title'],
                'file_key'         => $line['file']['key'],
                'file_ref'         => $line['file']['ref'],
                'download_limit'   => $delivery['limit'],
                'expires_at'       => $delivery['days'] ? gmdate( 'Y-m-d H:i:s', time() + $delivery['days'] * DAY_IN_SECONDS ) : null,
                'created_at'       => current_time( 'mysql', true ),
            )
        );

        return $inserted ? (int) $wpdb->insert_id : 0;
    }

    /**
     * Revokes or restores every grant of an order.
     *
     * @param int  $order_id Order id.
     * @param bool $revoked  Whether the links stop working.
     * @return void
     */
    private function set_revoked( int $order_id, bool $revoked ): void {
        global $wpdb;

        $wpdb->update( $this->table(), array( 'revoked' => $revoked ? 1 : 0 ), array( 'order_id' => $order_id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * Stops the links of single order lines, for one that was refunded while the rest of the order was not.
     *
     * @param int[] $order_item_ids Order line ids.
     * @return void
     */
    public function revoke_lines( array $order_item_ids ): void {
        global $wpdb;

        foreach ( $order_item_ids as $id ) {
            $wpdb->update( $this->table(), array( 'revoked' => 1 ), array( 'order_item_id' => (int) $id ), array( '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        }
    }

    /**
     * One grant by id.
     *
     * @param int $id Grant id.
     * @return array<string, mixed>|null
     */
    public function find( int $id ) {
        global $wpdb;

        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * The grant of one file of an order line.
     *
     * @param int    $order_item_id Order line id.
     * @param int    $product_id    The line's product, or one inside it.
     * @param string $file_key      Which of the product's files; '' for its own.
     * @return array<string, mixed>|null
     */
    private function find_by_item( int $order_item_id, int $product_id, string $file_key ) {
        global $wpdb;

        return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE order_item_id = %d AND product_id = %d AND file_key = %s", $order_item_id, $product_id, $file_key ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * Every grant of an order, oldest first.
     *
     * @param int $order_id Order id.
     * @return array<int, array<string, mixed>>
     */
    public function for_order( int $order_id ): array {
        global $wpdb;

        return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE order_id = %d ORDER BY id ASC", $order_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * Every live grant of a signed-in customer: theirs by account, or by the account's email for orders placed as a
     * guest before signing up.
     *
     * @param int    $user_id WordPress user id.
     * @param string $email   The user's email.
     * @return array<int, array<string, mixed>>
     */
    public function for_customer( int $user_id, string $email ): array {
        global $wpdb;

        return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT * FROM {$this->table()} WHERE revoked = 0 AND ( customer_user_id = %d OR ( customer_email = %s AND %s <> '' ) ) ORDER BY id DESC LIMIT 200", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $user_id,
                $email,
                $email
            ),
            ARRAY_A
        );
    }

    /**
     * The buyer's link for a grant.
     *
     * @param array<string, mixed> $grant Grant row.
     * @return string
     */
    public function link( array $grant ): string {
        return add_query_arg( self::QUERY_VAR, rawurlencode( (string) $grant['token'] ), home_url( '/' ) );
    }

    /**
     * The file a grant delivers: the one from the time of purchase.
     *
     * @param array<string, mixed> $grant Grant row.
     * @return string
     */
    private function file_ref( array $grant ): string {
        /**
         * `vulocart_download_file_ref` - the file, or URL, a buyer's download link delivers. Software Licensing answers
         * with the product's current file while the buyer's license is valid.
         *
         * @param string               $ref   The file from the time of purchase.
         * @param array<string, mixed> $grant Grant row.
         */
        return (string) apply_filters( 'vulocart_download_file_ref', (string) $grant['file_ref'], $grant );
    }

    /**
     * Why a grant's link does not work right now, or null when it does.
     *
     * @param array<string, mixed> $grant Grant row.
     * @return string|null
     */
    public function unavailable_reason( array $grant ) {
        if ( ! empty( $grant['revoked'] ) ) {
            return __( 'This download is no longer available.', 'vulocart' );
        }

        if ( ! empty( $grant['expires_at'] ) && strtotime( $grant['expires_at'] . ' UTC' ) < time() ) {
            return 'access' === $grant['kind'] ? __( 'Your access has ended.', 'vulocart' ) : __( 'This download link has expired.', 'vulocart' );
        }

        if ( null !== $grant['download_limit'] && (int) $grant['download_count'] >= (int) $grant['download_limit'] ) {
            return __( 'This download link has reached its download limit.', 'vulocart' );
        }

        return null;
    }

    /**
     * A grant as the storefront and the admin show it. The link is only included when `$with_link` is set, for the
     * buyer themselves.
     *
     * @param array<string, mixed> $grant     Grant row.
     * @param bool                 $with_link Whether to include the buyer's link.
     * @return array<string, mixed>
     */
    public function present( array $grant, bool $with_link ): array {
        $limit = null === $grant['download_limit'] ? null : (int) $grant['download_limit'];
        $out   = array(
            'id'             => (int) $grant['id'],
            'order_id'       => (int) $grant['order_id'],
            'product_id'     => (int) $grant['product_id'],
            'kind'           => (string) $grant['kind'],
            'title'          => (string) $grant['title'],
            'file_name'      => 'access' !== $grant['kind'] ? PrivateFiles::display_name( $this->file_ref( $grant ) ) : '',
            'download_count' => (int) $grant['download_count'],
            'download_limit' => $limit,
            'remaining'      => null === $limit ? null : max( 0, $limit - (int) $grant['download_count'] ),
            'expires_at'     => $grant['expires_at'] ? (string) $grant['expires_at'] : null,
            'last_download_at' => $grant['last_download_at'] ? (string) $grant['last_download_at'] : null,
            'available'      => null === $this->unavailable_reason( $grant ),
            'status_text'    => $this->status_text( $grant ),
        );

        if ( $with_link && $out['available'] ) {
            $out['url'] = $this->link( $grant );
        }

        return $out;
    }

    /**
     * One line saying what is left on a grant: "3 downloads left · expires 12 January 2027", or why it stopped.
     *
     * @param array<string, mixed> $grant Grant row.
     * @return string
     */
    public function status_text( array $grant ): string {
        $reason = $this->unavailable_reason( $grant );

        if ( null !== $reason ) {
            return $reason;
        }

        $parts = array();

        if ( null !== $grant['download_limit'] ) {
            $left    = max( 0, (int) $grant['download_limit'] - (int) $grant['download_count'] );
            /* translators: %d: downloads left. */
            $parts[] = sprintf( _n( '%d download left', '%d downloads left', $left, 'vulocart' ), $left );
        }

        if ( ! empty( $grant['expires_at'] ) ) {
            $date    = wp_date( get_option( 'date_format' ), strtotime( $grant['expires_at'] . ' UTC' ) );
            $parts[] = 'access' === $grant['kind']
                /* translators: %s: date the access ends. */
                ? sprintf( __( 'until %s', 'vulocart' ), $date )
                /* translators: %s: date the link expires. */
                : sprintf( __( 'expires %s', 'vulocart' ), $date );
        }

        return implode( ' · ', $parts );
    }

    /**
     * The "Your downloads" section of an order, for the emails, the thank-you page, order tracking and the account.
     * Listens to `vulocart_order_sections`.
     *
     * @param array  $sections Sections so far.
     * @param object $order    Order\Domain\Order.
     * @param string $context  Where they are shown.
     * @return array
     */
    public function order_section( $sections, $order, $context ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
        if ( ! $order || empty( $order->id ) ) {
            return $sections;
        }

        $items = array();

        foreach ( $this->for_order( (int) $order->id ) as $grant ) {
            $shown = $this->present( $grant, true );

            if ( ! empty( $grant['revoked'] ) ) {
                continue;
            }

            $label = 'access' === $shown['kind']
                /* translators: %s: product name. */
                ? sprintf( __( 'Open %s', 'vulocart' ), $shown['title'] )
                : ( '' !== $shown['file_name'] ? $shown['title'] . ' (' . $shown['file_name'] . ')' : $shown['title'] );

            $items[] = array(
                'label' => $label,
                'value' => $shown['status_text'],
                'url'   => $shown['url'] ?? '',
            );
        }

        // Paid by bank transfer or cash and not marked paid yet: say the downloads are on their way.
        if ( ! $items && PaymentStatus::PENDING === $order->payment_status ) {
            foreach ( $this->digital_lines( $order ) as $line ) {
                $items[] = array(
                    'label' => $line['title'],
                    'value' => __( 'Available once your payment is confirmed', 'vulocart' ),
                );
            }
        }

        if ( $items ) {
            $sections   = is_array( $sections ) ? $sections : array();
            $sections[] = array(
                'id'    => 'downloads',
                'title' => __( 'Your downloads', 'vulocart' ),
                'items' => $items,
            );
        }

        return $sections;
    }

    /**
     * Gives a grant its downloads back and, when it had an expiry, the same length of time again from now.
     *
     * @param int $id Grant id.
     * @return array<string, mixed>|null The grant afterwards.
     */
    public function reset( int $id ) {
        global $wpdb;

        $grant = $this->find( $id );

        if ( ! $grant ) {
            return null;
        }

        $fields = array( 'download_count' => 0 );

        if ( ! empty( $grant['expires_at'] ) ) {
            $length               = max( DAY_IN_SECONDS, strtotime( $grant['expires_at'] . ' UTC' ) - strtotime( $grant['created_at'] . ' UTC' ) );
            $fields['expires_at'] = gmdate( 'Y-m-d H:i:s', time() + $length );
        }

        $wpdb->update( $this->table(), $fields, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return $this->find( $id );
    }

    /**
     * Emails the buyer their download links.
     *
     * @param object $order Order\Domain\Order.
     * @return bool Whether the mail was handed over.
     */
    public function email_links( $order ): bool {
        if ( empty( $order->customer_email ) ) {
            return false;
        }

        $text = \VuloCart\Notifications\OrderSections::as_text( $order, 'downloads' );

        if ( '' === $text ) {
            return false;
        }

        $link = \VuloCart\Notifications\OrderEmails::account_link( $order );

        $body = sprintf(
            /* translators: 1: customer name or "there", 2: order number. */
            __( "Hi %1\$s,\n\nYour downloads for order %2\$s are ready.", 'vulocart' ),
            $order->customer_name ? $order->customer_name : __( 'there', 'vulocart' ),
            $order->order_number
        ) . $text;

        if ( '' !== $link ) {
            /* translators: %s: link to the order on the customer account page. */
            $body .= "\n\n" . sprintf( __( 'View your order: %s', 'vulocart' ), $link );
        }

        return \VuloCart\Notifications\Mailer::send(
            'downloads',
            (string) $order->customer_email,
            /* translators: %s: order number. */
            sprintf( __( 'Your downloads for order %s', 'vulocart' ), $order->order_number ),
            $body,
            array( 'order' => $order )
        );
    }

    /**
     * Answers a download link (`?vulocart_download={token}`): checks the grant, counts the download and sends the
     * file, or redirects to the URL the product holds. Hooked on `template_redirect`.
     *
     * @return void
     */
    public function maybe_serve(): void {
        $token = isset( $_GET[ self::QUERY_VAR ] ) ? strtolower( sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the token is the credential; a link in an email cannot carry a nonce.

        if ( '' === $token ) {
            return;
        }

        global $wpdb;

        $grant = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE token = %s", $token ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        if ( ! $grant ) {
            $this->refuse( __( 'This download link is not valid.', 'vulocart' ), 404 );
        }

        $reason = $this->unavailable_reason( $grant );

        if ( null !== $reason ) {
            $this->refuse( $reason, 403 );
        }

        $target = PrivateFiles::resolve( $this->file_ref( $grant ) );

        if ( ! $target ) {
            $this->refuse( __( 'This file is not available right now. Please contact the store.', 'vulocart' ), 404 );
        }

        // Counted only while under the limit, in one statement, so two clicks at once cannot both pass the last one.
        $counted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "UPDATE {$this->table()} SET download_count = download_count + 1, last_download_at = %s WHERE id = %d AND ( download_limit IS NULL OR download_count < download_limit )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                current_time( 'mysql', true ),
                (int) $grant['id']
            )
        );

        if ( ! $counted ) {
            $this->refuse( __( 'This download link has reached its download limit.', 'vulocart' ), 403 );
        }

        /**
         * `vulocart_download_served` - fires as a buyer's download starts (a download log, analytics).
         *
         * @param array<string, mixed> $grant  The grant, before this download was counted.
         * @param array<string, mixed> $target What is sent: `type` file (path) or url.
         */
        do_action( 'vulocart_download_served', $grant, $target );

        $this->send( $target );
    }

    /**
     * Sends a file, or redirects to the URL it is kept at. The caller has checked that the visitor may have it.
     *
     * @param array<string, string> $target What `PrivateFiles::resolve()` answered.
     * @return never
     */
    public function send( array $target ) {
        if ( 'url' === $target['type'] ) {
            wp_redirect( $target['url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the merchant's own file host, set on the product.
            exit;
        }

        $this->send_file( $target['path'], $target['name'] );
    }

    /**
     * Stops with a plain message page.
     *
     * @param string $message Buyer-facing message.
     * @param int    $status  HTTP status.
     * @return never
     */
    private function refuse( string $message, int $status ) {
        nocache_headers();
        wp_die( esc_html( $message ), esc_html__( 'Download', 'vulocart' ), array( 'response' => (int) $status ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an HTTP status code, not output.
        exit;
    }

    /**
     * Streams a file as an attachment, in chunks so a large file does not fill memory.
     *
     * @param string $path Absolute path.
     * @param string $name File name for the browser.
     * @return never
     */
    private function send_file( string $path, string $name ) {
        $type = wp_check_filetype( $name );
        $mime = $type['type'] ? $type['type'] : 'application/octet-stream';

        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }

        nocache_headers();
        header( 'X-Robots-Tag: noindex, nofollow', true );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Type: ' . $mime );
        header( 'Content-Disposition: attachment; filename="' . str_replace( '"', '', $name ) . '"; filename*=UTF-8\'\'' . rawurlencode( $name ) );
        header( 'Content-Length: ' . (string) filesize( $path ) );

        $handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming a download.

        if ( $handle ) {
            while ( ! feof( $handle ) ) {
                echo fread( $handle, 1048576 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions.file_system_operations_fread -- raw file bytes.
                flush();
            }

            fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        }

        exit;
    }
}
