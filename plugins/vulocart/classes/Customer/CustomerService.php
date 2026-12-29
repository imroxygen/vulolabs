<?php
/**
 * CustomerService class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Customer;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Customer CustomerService.
 *
 * Where Customer business logic lives - Rest calls only this class. Now
 * backed by a real persistent `Customer` entity (Customer's own
 * docblock explains the shift from this class's previous snapshot-only
 * design) - `resolve_current()`/`sanitize()`/`remember_phone()` are
 * unchanged and still work exactly as before (existing callers, e.g.
 * `Order\Rest::create_item()`, need no changes); everything below them is
 * new.
 *
 * @class       CustomerService class
 * @version     1.0.0
 * @author      VuloLabs
 */
class CustomerService {

    /**
     * Usermeta key a logged-in buyer's phone number is remembered under,
     * once they've given it at checkout - read back by resolve_current()
     * so a repeat logged-in buyer doesn't have to retype it.
     *
     * @var string
     */
    const PHONE_USER_META_KEY = 'vulocart_phone';

    /**
     * User meta set once the account's address book was filled from its past orders (import_order_addresses()).
     *
     * @var string
     */
    const ADDRESSES_IMPORTED_USER_META_KEY = 'vulocart_addresses_imported';

    /**
     * Owns the customers table.
     *
     * @var WPDBCustomerRepository
     */
    private $customers;

    /**
     * Owns the customer addresses table.
     *
     * @var WPDBAddressRepository
     */
    private $addresses;

    /**
     * Owns the customer notes table.
     *
     * @var WPDBNoteRepository
     */
    private $notes;

    /**
     * CustomerService constructor.
     *
     * @param WPDBCustomerRepository $customers Owns the customers table.
     * @param WPDBAddressRepository  $addresses Owns the customer addresses table.
     * @param WPDBNoteRepository     $notes     Owns the customer notes table.
     */
    public function __construct( WPDBCustomerRepository $customers, WPDBAddressRepository $addresses, WPDBNoteRepository $notes ) {
        $this->customers = $customers;
        $this->addresses = $addresses;
        $this->notes     = $notes;
    }

    /**
     * Resolves the checkout wizard's Customer step starting values: a
     * logged-in buyer gets their WP account's name/email (and remembered
     * phone, if any) prefilled; a guest gets an empty shape to fill in
     * themselves. Never blocks checkout either way - this is prefill data,
     * not an authorization check (guest checkout's own gate is the
     * Checkout tab's `guest_checkout_enabled` setting, enforced elsewhere).
     *
     * @return array{is_logged_in: bool, user_id: int|null, email: string, name: string, phone: string}
     */
    public function resolve_current(): array {
        if ( ! is_user_logged_in() ) {
            return array(
                'is_logged_in' => false,
                'user_id'      => null,
                'email'        => '',
                'name'         => '',
                'phone'        => '',
            );
        }

        $user = wp_get_current_user();

        return array(
            'is_logged_in' => true,
            'user_id'      => (int) $user->ID,
            'email'        => (string) $user->user_email,
            'name'         => (string) $user->display_name,
            'phone'        => (string) get_user_meta( $user->ID, self::PHONE_USER_META_KEY, true ),
        );
    }

    /**
     * Sanitizes a raw `{email, name, phone}` bag posted from the checkout
     * wizard's Customer step.
     *
     * @param array<string, mixed> $data Raw posted customer fields.
     * @return array{email: string, name: string, phone: string}
     */
    public function sanitize( array $data ): array {
        return array(
            'email' => isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '',
            'name'  => isset( $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '',
            'phone' => isset( $data['phone'] ) ? sanitize_text_field( (string) $data['phone'] ) : '',
        );
    }

    /**
     * Remembers a logged-in buyer's phone number for next time.
     *
     * @param int    $user_id WP user id.
     * @param string $phone   Phone number to remember.
     * @return void
     */
    public function remember_phone( int $user_id, string $phone ): void {
        if ( '' === $phone ) {
            return;
        }

        update_user_meta( $user_id, self::PHONE_USER_META_KEY, sanitize_text_field( $phone ) );
    }

    /**
     * Fetches one customer by id.
     *
     * @param int $id Customer id.
     * @return Customer|null
     */
    public function get( int $id ): ?Customer {
        return $this->customers->find( $id );
    }

    /**
     * Fetches one customer by email.
     *
     * @param string $email A candidate email.
     * @return Customer|null
     */
    public function get_by_email( string $email ): ?Customer {
        return $this->customers->find_by_email( $email );
    }

    /**
     * A page of customers, optionally searched - backs the admin
     * Customers list screen.
     *
     * @param array{page?: int, per_page?: int, search?: string} $args Pagination/filter args.
     * @return array{data: Customer[], total: int}
     */
    public function list_customers( array $args = array() ): array {
        return $this->customers->paginate( $args );
    }

    /**
     * Finds the existing customer for an email, or creates a fresh one -
     * the entrypoint every write path (an order, a future storefront
     * registration) goes through, so an email only ever gets one
     * customer row no matter how many times it's seen.
     *
     * Fires `vulocart_customer_created` the first time an email gets a
     * customer row at all - vulocart-pro's WorkflowBuilder module's own
     * "Customer Registered" trigger listens for this rather than WP's own
     * `user_register` (checkout is guest-capable, `Checkout.php`'s own
     * cart-token-based session - a guest's first order genuinely is "a
     * new customer showed up" even with no WP account ever created).
     *
     * @param string      $email      An email - the durable identity key.
     * @param string|null $name       Display name, if known.
     * @param string|null $phone      Phone number, if known.
     * @param int|null    $wp_user_id WP user id, if the request is logged in.
     * @return Customer
     */
    public function find_or_create_by_email( string $email, $name = null, $phone = null, $wp_user_id = null ): Customer {
        $existing = $this->customers->find_by_email( $email );

        if ( $existing ) {
            // Most-recently-seen values win (Customer's own
            // docblock) - a buyer's name/phone/account can legitimately
            // change between orders.
            $existing->name       = $name ? $name : $existing->name;
            $existing->phone      = $phone ? $phone : $existing->phone;
            $existing->wp_user_id = $wp_user_id ? $wp_user_id : $existing->wp_user_id;

            return $this->customers->update( $existing );
        }

        $customer = $this->customers->insert( new Customer( null, $email, $wp_user_id, $name, $phone ) );

        do_action( 'vulocart_customer_created', array( 'customer' => $customer ) );

        return $customer;
    }

    /**
     * `vulocart_order_created`'s own listener (`CustomerManager::maybe_record_order()`)
     * - finds-or-creates the customer and advances their running totals.
     * Silently does nothing for an order with no email on file (same
     * "valid, real state" reasoning `Notifications\OrderEmails::
     * send_order_confirmation()`'s own docblock gives for the identical
     * check) - a customer record needs a durable identity to key on.
     *
     * @param object $order `Order\Order`.
     * @return void
     */
    public function record_order( $order ): void {
        if ( empty( $order->customer_email ) ) {
            return;
        }

        $customer = $this->find_or_create_by_email(
            $order->customer_email,
            $order->customer_name,
            $order->customer_phone,
            $order->customer_user_id
        );

        $this->customers->refresh_totals( (string) $customer->email );
    }

    /**
     * Brings a customer's totals back in line with their orders - called whenever an order's payment or fulfillment
     * status changes, since a payment, a refund or a cancellation all move the numbers.
     *
     * @param object $order `Order\Order`.
     * @return void
     */
    public function refresh_for_order( $order ): void {
        if ( ! empty( $order->customer_email ) ) {
            $this->customers->refresh_totals( (string) $order->customer_email );
        }
    }

    /**
     * Updates a customer's own editable profile fields.
     *
     * @param int                   $id   Customer id.
     * @param array<string, mixed> $data Already-sanitized partial update (`name`/`phone`/`wp_user_id`).
     * @return Customer|null Null if no customer with this id exists.
     */
    public function update_profile( int $id, array $data ): ?Customer {
        $customer = $this->customers->find( $id );

        if ( ! $customer ) {
            return null;
        }

        $customer->name       = array_key_exists( 'name', $data ) ? $data['name'] : $customer->name;
        $customer->phone      = array_key_exists( 'phone', $data ) ? $data['phone'] : $customer->phone;
        $customer->wp_user_id = array_key_exists( 'wp_user_id', $data ) ? $data['wp_user_id'] : $customer->wp_user_id;

        return $this->customers->update( $customer );
    }

    /**
     * Every address belonging to a customer.
     *
     * @param int $customer_id Owning customer's id.
     * @return array<int, array<string, mixed>>
     */
    public function list_addresses( int $customer_id ): array {
        return $this->addresses->list_for_customer( $customer_id );
    }

    /**
     * Adds an address to a customer's own address book.
     *
     * @param int                   $customer_id Owning customer's id.
     * @param array<string, mixed> $data        Already-sanitized address fields.
     * @return array<string, mixed>
     */
    public function add_address( int $customer_id, array $data ): array {
        if ( ! empty( $data['is_default_billing'] ) ) {
            $this->addresses->clear_default( $customer_id, 'is_default_billing' );
        }

        if ( ! empty( $data['is_default_shipping'] ) ) {
            $this->addresses->clear_default( $customer_id, 'is_default_shipping' );
        }

        $data['customer_id'] = $customer_id;

        return $this->addresses->insert( $data );
    }

    /**
     * Updates an address in a customer's own address book.
     *
     * @param int                   $id          Address id.
     * @param int                   $customer_id Owning customer's id.
     * @param array<string, mixed> $data        Already-sanitized partial update.
     * @return array<string, mixed>|null Null if no address with this id exists for this customer.
     */
    public function update_address( int $id, int $customer_id, array $data ): ?array {
        $address = $this->addresses->find( $id );

        if ( ! $address || (int) $address['customer_id'] !== $customer_id ) {
            return null;
        }

        if ( ! empty( $data['is_default_billing'] ) ) {
            $this->addresses->clear_default( $customer_id, 'is_default_billing' );
        }

        if ( ! empty( $data['is_default_shipping'] ) ) {
            $this->addresses->clear_default( $customer_id, 'is_default_shipping' );
        }

        return $this->addresses->update( $id, $data );
    }

    /**
     * Deletes an address from a customer's own address book.
     *
     * @param int $id          Address id.
     * @param int $customer_id Owning customer's id.
     * @return bool
     */
    public function delete_address( int $id, int $customer_id ): bool {
        return $this->addresses->delete( $id, $customer_id );
    }

    /**
     * Fills an empty address book, once per account, from the account's latest order with a full address: orders placed
     * before checkout addresses were saved left it empty. A shopper who empties it later is not refilled.
     *
     * @param \WP_User $user        The signed-in shopper.
     * @param int      $customer_id Their customer id.
     * @return void
     */
    public function import_order_addresses( $user, int $customer_id ): void {
        if ( get_user_meta( $user->ID, self::ADDRESSES_IMPORTED_USER_META_KEY, true ) ) {
            return;
        }

        update_user_meta( $user->ID, self::ADDRESSES_IMPORTED_USER_META_KEY, 1 );

        if ( $this->list_addresses( $customer_id ) || ! isset( VuloCart()->order_service ) ) {
            return;
        }

        $orders = VuloCart()->order_service->list_orders(
            array(
                'customer_user_id' => (int) $user->ID,
                'customer_email'   => (string) $user->user_email,
                'per_page'         => 10,
            )
        );

        foreach ( $orders['data'] as $order ) {
            // A guest order placed with the account's email is the shopper's too.
            $order                   = clone $order;
            $order->customer_user_id = (int) $user->ID;
            $this->remember_addresses( $order );

            if ( $this->list_addresses( $customer_id ) ) {
                return;
            }
        }
    }

    /**
     * Saves the addresses a signed-in shopper ordered with to the address book of their account, each place once. An
     * address becomes the default billing or shipping one only while the customer has none.
     *
     * @param object $order `Order\Order`, placed at the checkout.
     * @return void
     */
    public function remember_addresses( $order ): void {
        $user = $order->customer_user_id ? get_userdata( (int) $order->customer_user_id ) : false;

        if ( ! $user || '' === (string) $user->user_email ) {
            return;
        }

        // The account page's customer goes by the account's email, which need not be the one given at the checkout.
        $email    = (string) $user->user_email;
        $customer = $this->customers->find_by_email( $email ) ?? $this->find_or_create_by_email( $email, (string) $user->display_name, null, (int) $user->ID );
        $saved    = $this->addresses->list_for_customer( (int) $customer->id );
        $places   = array(
            'is_default_shipping' => $order->shipping_address ? $order->shipping_address : ( $order->shipping_method ? $order->billing_address : null ),
            'is_default_billing'  => $order->billing_address,
        );

        foreach ( $places as $default => $address ) {
            $entry = is_array( $address ) ? self::book_entry( $address, (string) $order->customer_phone ) : null;

            if ( null === $entry ) {
                continue;
            }

            $is_first = ! in_array( 1, array_map( 'intval', array_column( $saved, $default ) ), true );
            $match    = null;

            foreach ( $saved as $index => $row ) {
                if ( self::same_place( $row, $entry ) ) {
                    $match = $index;
                    break;
                }
            }

            if ( null === $match ) {
                $saved[] = $this->add_address( (int) $customer->id, $entry + array( $default => $is_first ? 1 : 0 ) );
            } elseif ( $is_first ) {
                $saved[ $match ] = $this->addresses->update( (int) $saved[ $match ]['id'], array( $default => 1 ) ) ?? $saved[ $match ];
            }
        }
    }

    /**
     * An order's address as an address book entry, or null when it is incomplete (the billing address of an order with
     * nothing to ship holds only the country, region and postcode).
     *
     * @param array<string, mixed> $address Order address.
     * @param string               $phone   The order's phone, for an address that has none.
     * @return array<string, string>|null
     */
    private static function book_entry( array $address, string $phone ): ?array {
        $entry = array();

        foreach ( array( 'full_name', 'phone', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) as $field ) {
            $entry[ $field ] = trim( (string) ( $address[ $field ] ?? '' ) );
        }

        foreach ( \VuloCart\Checkout\AddressService::required_fields( $entry['country'] ) as $field ) {
            if ( '' === $entry[ $field ] ) {
                return null;
            }
        }

        $entry['phone'] = '' !== $entry['phone'] ? $entry['phone'] : $phone;

        // The column holds 30 characters; a longer value would cost the whole address.
        if ( mb_strlen( $entry['phone'] ) > 30 ) {
            $entry['phone'] = '';
        }

        return $entry;
    }

    /**
     * Whether two addresses are the same place for the same person, whatever the case or the phone.
     *
     * @param array<string, mixed> $one   An address.
     * @param array<string, mixed> $other Another address.
     * @return bool
     */
    private static function same_place( array $one, array $other ): bool {
        foreach ( array( 'full_name', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) as $field ) {
            if ( 0 !== strcasecmp( trim( (string) ( $one[ $field ] ?? '' ) ), trim( (string) ( $other[ $field ] ?? '' ) ) ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every note belonging to a customer.
     *
     * @param int $customer_id Owning customer's id.
     * @return array<int, array<string, mixed>>
     */
    public function list_notes( int $customer_id ): array {
        return $this->notes->list_for_customer( $customer_id );
    }

    /**
     * Adds an internal note about a customer.
     *
     * @param int    $customer_id    Owning customer's id.
     * @param int    $author_user_id The WP user id who wrote it.
     * @param string $note           Note text.
     * @return array<string, mixed>
     */
    public function add_note( int $customer_id, int $author_user_id, string $note ): array {
        return $this->notes->add( $customer_id, $author_user_id, $note );
    }

    /**
     * Deletes a note.
     *
     * @param int $id          Note id.
     * @param int $customer_id Owning customer's id.
     * @return bool
     */
    public function delete_note( int $id, int $customer_id ): bool {
        return $this->notes->delete( $id, $customer_id );
    }

    /**
     * A customer's own order history, newest first, paginated. Empty while the Order module is off.
     *
     * @param string $email    Customer's own email.
     * @param int    $page     Page number.
     * @param int    $per_page Page size.
     * @return array{data: array<int, mixed>, total: int}
     */
    public function get_order_history( string $email, int $page = 1, int $per_page = 20 ): array {
        if ( '' === $email ) {
            return array(
                'data'  => array(),
                'total' => 0,
            );
        }

        try {
            // An exact match: the admin search matches parts of emails, names and order numbers, so it would mix in
            // other customers' orders (and their addresses, which the customer page shows).
            return VuloCart()->order_service->list_orders( // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- magic __get(), not a real property.
                array(
                    'page'           => $page,
                    'per_page'       => $per_page,
                    'customer_email' => $email,
                )
            );
        } catch ( \Exception $e ) {
            unset( $e );
            return array( 'data' => array(), 'total' => 0 );
        }
    }

    /**
     * Counts or fetches every customer matching a small set of AND-
     * combined criteria - see `WPDBCustomerRepository::find_matching()`'s
     * own docblock for the full contract; this is a plain pass-through,
     * kept here so Pro's own Segments feature depends on this service
     * (Free's own public API), not the repository/table directly.
     *
     * @param array<int, array{field: string, operator: string, value: mixed}> $criteria AND-combined criteria.
     * @param bool $only_count Whether to return just the count.
     * @return array{data: Customer[], total: int}
     */
    public function find_matching( array $criteria, bool $only_count = false ): array {
        return $this->customers->find_matching( $criteria, $only_count );
    }

    /**
     * Lifetime analytics for one customer - `total_orders`/`total_spent`/
     * `last_order_at` are already-maintained columns (`record_order()`),
     * `average_order_value` is the one value actually computed on read
     * (cheap - a single division, not worth its own maintained column).
     *
     * @param Customer $customer A customer entity.
     * @return array{total_orders: int, total_spent: float, average_order_value: float, last_order_at: string|null}
     */
    public function get_analytics( Customer $customer ): array {
        return array(
            'total_orders'        => $customer->total_orders,
            'total_spent'         => $customer->total_spent,
            'average_order_value' => $customer->total_orders > 0 ? round( $customer->total_spent / $customer->total_orders, 2 ) : 0.0,
            'last_order_at'       => $customer->last_order_at,
        );
    }

    /**
     * Permanently deletes a customer with their saved addresses and notes. Their orders are kept - they are the
     * store's sales records and carry the customer's name and email themselves. `vulocart_customer_deleted` lets a
     * module that keeps its own rows per customer (groups, wishlists, ...) remove them.
     *
     * @param int $id Customer id.
     * @return bool True if the customer existed and was deleted.
     */
    public function delete_customer( int $id ): bool {
        $customer = $this->customers->find( $id );

        if ( ! $customer ) {
            return false;
        }

        $this->addresses->delete_for_customer( $id );
        $this->notes->delete_for_customer( $id );

        if ( ! $this->customers->delete( $id ) ) {
            return false;
        }

        do_action( 'vulocart_customer_deleted', array( 'customer' => $customer ) );

        return true;
    }

    /**
     * Deletes several customers through the same single-customer path.
     *
     * @param int[] $ids Customer ids.
     * @return int Number of customers actually deleted.
     */
    public function bulk_delete( array $ids ): int {
        $deleted = 0;

        foreach ( $ids as $id ) {
            if ( $this->delete_customer( (int) $id ) ) {
                ++$deleted;
            }
        }

        return $deleted;
    }
}
