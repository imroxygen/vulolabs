<?php
/**
 * Hooks VuloCart's customer data into WordPress's personal data tools.
 *
 * @package VuloCart
 */

namespace VuloCart;

defined( 'ABSPATH' ) || exit;

/**
 * Personal data export, erasure and suggested privacy policy text.
 *
 * WordPress's Tools → Export Personal Data and Tools → Erase Personal Data look a person up by email address and ask
 * each registered exporter and eraser for what it holds. VuloCart keeps a customer's data in its own tables:
 * - `vulocart_customers`, `vulocart_customer_addresses` and `vulocart_customer_notes` (Customer module);
 * - `vulocart_orders` and `vulocart_order_items` (Order module);
 * - `vulocart_reviews`, `vulocart_checkout_sessions` (core) and `vulocart_download_grants` (Downloads module).
 * A table that does not exist (its module was never switched on) is skipped.
 *
 * Erasure removes the customer record, saved addresses, admin notes about the customer, unfinished checkouts, and the
 * name and email on reviews. **Orders are kept by default**, as WooCommerce does: a store usually has to keep its sales
 * records for tax. The `vulocart_privacy_erase_order_data` filter (default false) turns on anonymising orders: the
 * name, email, phone, account link and addresses of finished orders are removed, and the email on their download
 * links. Orders still in progress keep theirs either way, so they can be delivered.
 */
class Privacy {

	/**
	 * Orders exported per page of an export request.
	 */
	const ORDERS_PER_PAGE = 50;

	/**
	 * Tables already looked up, by name.
	 *
	 * @var array<string, bool>
	 */
	private $tables = array();

	/**
	 * Registers the exporter, the eraser and the policy text.
	 */
	public function __construct() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_erasers' ) );
		add_action( 'admin_init', array( $this, 'add_policy_content' ) );
	}

	/**
	 * Adds VuloCart's exporters.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public function register_exporters( $exporters ) {
		$exporters['vulocart-customer'] = array(
			'exporter_friendly_name' => __( 'VuloCart customer data', 'vulocart' ),
			'callback'               => array( $this, 'export_customer' ),
		);
		$exporters['vulocart-orders']   = array(
			'exporter_friendly_name' => __( 'VuloCart orders', 'vulocart' ),
			'callback'               => array( $this, 'export_orders' ),
		);

		return $exporters;
	}

	/**
	 * Adds VuloCart's eraser.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public function register_erasers( $erasers ) {
		$erasers['vulocart'] = array(
			'eraser_friendly_name' => __( 'VuloCart customer data', 'vulocart' ),
			'callback'             => array( $this, 'erase' ),
		);

		return $erasers;
	}

	/**
	 * Exports the customer record, saved addresses, reviews and download links (all in one page).
	 *
	 * @param string $email Email address of the request.
	 * @return array{data: array, done: bool}
	 */
	public function export_customer( $email ) {
		global $wpdb;

		$data  = array();
		$email = (string) $email;

		$customer = $this->customer( $email );

		if ( $customer ) {
			$data[] = array(
				'group_id'    => 'vulocart-customer',
				'group_label' => __( 'Store customer', 'vulocart' ),
				'item_id'     => 'vulocart-customer-' . $customer['id'],
				'data'        => $this->pairs(
					array(
						__( 'Email', 'vulocart' )          => $customer['email'],
						__( 'Name', 'vulocart' )           => $customer['name'],
						__( 'Phone', 'vulocart' )          => $customer['phone'],
						__( 'Orders', 'vulocart' )         => $customer['total_orders'],
						__( 'Total spent', 'vulocart' )    => $customer['total_spent'],
						__( 'Last order', 'vulocart' )     => $customer['last_order_at'],
						__( 'Customer since', 'vulocart' ) => $customer['created_at'],
					)
				),
			);

			if ( $this->has_table( Utill::TABLES['customer_addresses'] ) ) {
				$addresses = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request, rare.
					$wpdb->prepare( 'SELECT * FROM %i WHERE customer_id = %d ORDER BY id ASC', $wpdb->prefix . Utill::TABLES['customer_addresses'], (int) $customer['id'] ),
					ARRAY_A
				);

				foreach ( (array) $addresses as $address ) {
					$data[] = array(
						'group_id'    => 'vulocart-addresses',
						'group_label' => __( 'Store saved addresses', 'vulocart' ),
						'item_id'     => 'vulocart-address-' . $address['id'],
						'data'        => $this->pairs(
							array(
								__( 'Label', 'vulocart' ) => $address['label'],
								__( 'Name', 'vulocart' )  => $address['full_name'],
								__( 'Phone', 'vulocart' ) => $address['phone'],
								__( 'Address', 'vulocart' ) => $this->format_address( $address ),
							)
						),
					);
				}
			}
		}

		if ( $this->has_table( Utill::TABLES['reviews'] ) ) {
			$reviews = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request, rare.
				$wpdb->prepare( 'SELECT * FROM %i WHERE customer_email = %s ORDER BY id ASC', $wpdb->prefix . Utill::TABLES['reviews'], $email ),
				ARRAY_A
			);

			foreach ( (array) $reviews as $review ) {
				$data[] = array(
					'group_id'    => 'vulocart-reviews',
					'group_label' => __( 'Store product reviews', 'vulocart' ),
					'item_id'     => 'vulocart-review-' . $review['id'],
					'data'        => $this->pairs(
						array(
							__( 'Product ID', 'vulocart' ) => $review['product_id'],
							__( 'Name', 'vulocart' )       => $review['customer_name'],
							__( 'Rating', 'vulocart' )     => $review['rating'],
							__( 'Title', 'vulocart' )      => $review['title'],
							__( 'Review', 'vulocart' )     => $review['content'],
							__( 'Date', 'vulocart' )       => $review['created_at'],
						)
					),
				);
			}
		}

		if ( $this->has_table( Utill::TABLES['download_grants'] ) ) {
			$grants = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request, rare.
				$wpdb->prepare( 'SELECT id, order_id, title, download_count, last_download_at, expires_at FROM %i WHERE customer_email = %s ORDER BY id ASC', $wpdb->prefix . Utill::TABLES['download_grants'], $email ),
				ARRAY_A
			);

			foreach ( (array) $grants as $grant ) {
				$data[] = array(
					'group_id'    => 'vulocart-downloads',
					'group_label' => __( 'Store downloads', 'vulocart' ),
					'item_id'     => 'vulocart-download-' . $grant['id'],
					'data'        => $this->pairs(
						array(
							__( 'Order ID', 'vulocart' )  => $grant['order_id'],
							__( 'File', 'vulocart' )      => $grant['title'],
							__( 'Downloads', 'vulocart' ) => $grant['download_count'],
							__( 'Last download', 'vulocart' ) => $grant['last_download_at'],
							__( 'Expires', 'vulocart' )   => $grant['expires_at'],
						)
					),
				);
			}
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Exports the person's orders, a page at a time.
	 *
	 * @param string $email Email address of the request.
	 * @param int    $page  Page, from 1.
	 * @return array{data: array, done: bool}
	 */
	public function export_orders( $email, $page = 1 ) {
		global $wpdb;

		if ( ! $this->has_table( Utill::TABLES['orders'] ) ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		$page   = max( 1, (int) $page );
		$orders = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request, rare.
			$wpdb->prepare(
				'SELECT * FROM %i WHERE customer_email = %s ORDER BY id ASC LIMIT %d OFFSET %d',
				$wpdb->prefix . Utill::TABLES['orders'],
				(string) $email,
				self::ORDERS_PER_PAGE,
				( $page - 1 ) * self::ORDERS_PER_PAGE
			),
			ARRAY_A
		);
		$data   = array();

		foreach ( (array) $orders as $order ) {
			$items = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request, rare.
				$wpdb->prepare( 'SELECT title, quantity FROM %i WHERE order_id = %d ORDER BY id ASC', $wpdb->prefix . Utill::TABLES['order_items'], (int) $order['id'] ),
				ARRAY_A
			);
			$lines = array();

			foreach ( (array) $items as $item ) {
				$lines[] = sprintf( '%s × %d', $item['title'], (int) $item['quantity'] );
			}

			$data[] = array(
				'group_id'    => 'vulocart-orders',
				'group_label' => __( 'Store orders', 'vulocart' ),
				'item_id'     => 'vulocart-order-' . $order['id'],
				'data'        => $this->pairs(
					array(
						__( 'Order number', 'vulocart' )   => $order['order_number'],
						__( 'Date', 'vulocart' )           => $order['created_at'],
						__( 'Email', 'vulocart' )          => $order['customer_email'],
						__( 'Name', 'vulocart' )           => $order['customer_name'],
						__( 'Phone', 'vulocart' )          => $order['customer_phone'],
						__( 'Items', 'vulocart' )          => implode( ', ', $lines ),
						__( 'Total', 'vulocart' )          => trim( $order['total'] . ' ' . $order['currency'] ),
						__( 'Payment method', 'vulocart' ) => $order['payment_method'],
						__( 'Billing address', 'vulocart' ) => $this->format_address( json_decode( (string) $order['billing_address'], true ) ),
						__( 'Shipping address', 'vulocart' ) => $this->format_address( json_decode( (string) $order['shipping_address'], true ) ),
					)
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( (array) $orders ) < self::ORDERS_PER_PAGE,
		);
	}

	/**
	 * Erases or anonymises the person's data (see the class docblock for what is kept).
	 *
	 * @param string $email Email address of the request.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( $email ) {
		global $wpdb;

		$email    = (string) $email;
		$removed  = false;
		$retained = false;
		$messages = array();
		$customer = $this->customer( $email );

		if ( $customer ) {
			foreach ( array( Utill::TABLES['customer_addresses'], Utill::TABLES['customer_notes'] ) as $table ) {
				if ( $this->has_table( $table ) ) {
					$wpdb->delete( $wpdb->prefix . $table, array( 'customer_id' => (int) $customer['id'] ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request.
				}
			}

			$removed = (bool) $wpdb->delete( $wpdb->prefix . Utill::TABLES['customers'], array( 'id' => (int) $customer['id'] ), array( '%d' ) ) || $removed; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request.
		}

		if ( $this->has_table( Utill::TABLES['reviews'] ) ) {
			\VuloCart\Install::create_reviews_table();

			// Their photos and videos are personal data too: deleted, not kept on an anonymous review.
			$media = $wpdb->get_col( $wpdb->prepare( 'SELECT media FROM %i WHERE customer_email = %s AND media IS NOT NULL', $wpdb->prefix . Utill::TABLES['reviews'], $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request.

			foreach ( $media as $ids ) {
				\VuloCart\Catalog\ReviewMedia::delete( (array) json_decode( (string) $ids, true ) );
			}

			$changed = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request.
				$wpdb->prefix . Utill::TABLES['reviews'],
				array(
					'customer_name'  => __( 'Anonymous', 'vulocart' ),
					'customer_email' => null,
					'media'          => null,
					'user_id'        => null,
				),
				array( 'customer_email' => $email )
			);
			$removed = $removed || $changed > 0;
		}

		if ( $this->has_table( Utill::TABLES['checkout_sessions'] ) ) {
			$changed = $wpdb->delete( $wpdb->prefix . Utill::TABLES['checkout_sessions'], array( 'customer_email' => $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request.
			$removed = $removed || $changed > 0;
		}

		if ( $this->has_table( Utill::TABLES['orders'] ) ) {
			list( $anonymised, $kept ) = $this->erase_orders( $email );

			$removed  = $removed || $anonymised > 0;
			$retained = $kept > 0;

			if ( $kept > 0 ) {
				$messages[] = apply_filters( 'vulocart_privacy_erase_order_data', false )
					/* translators: %d: number of orders. */
					? sprintf( _n( '%d order is still in progress, so its personal data was kept.', '%d orders are still in progress, so their personal data was kept.', $kept, 'vulocart' ), $kept )
					/* translators: %d: number of orders. */
					: sprintf( _n( '%d order was kept for the store\'s sales records.', '%d orders were kept for the store\'s sales records.', $kept, 'vulocart' ), $kept );
			}
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => true,
		);
	}

	/**
	 * Anonymises the person's finished orders when the store allows it.
	 *
	 * @param string $email Email address of the request.
	 * @return int[] Orders anonymised and orders kept.
	 */
	private function erase_orders( $email ) {
		global $wpdb;

		$orders = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request, rare.
			$wpdb->prepare( 'SELECT id, fulfillment_status, payment_status FROM %i WHERE customer_email = %s', $wpdb->prefix . Utill::TABLES['orders'], $email ),
			ARRAY_A
		);

		if ( empty( $orders ) ) {
			return array( 0, 0 );
		}

		/**
		 * Whether a personal data erasure request also anonymises the person's finished orders.
		 *
		 * Off by default: a store usually has to keep its sales records. When on, the name, email, phone, account
		 * link and addresses are removed from orders that are completed, cancelled, refunded or failed.
		 *
		 * @param bool $erase False to keep orders as they are.
		 */
		if ( ! apply_filters( 'vulocart_privacy_erase_order_data', false ) ) {
			return array( 0, count( $orders ) );
		}

		$done = 0;
		$kept = 0;

		foreach ( $orders as $order ) {
			$finished = in_array( $order['fulfillment_status'], array( 'completed', 'cancelled' ), true )
				|| in_array( $order['payment_status'], array( 'refunded', 'failed' ), true );

			if ( ! $finished ) {
				++$kept;
				continue;
			}

			// Through the order service, so its cache of the order is refreshed too; the account link is not part of it.
			VuloCart()->order_service->anonymise( (int) $order['id'] );
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request.
				$wpdb->prepare( 'UPDATE %i SET customer_user_id = NULL WHERE id = %d', $wpdb->prefix . Utill::TABLES['orders'], (int) $order['id'] )
			);

			if ( $this->has_table( Utill::TABLES['download_grants'] ) ) {
				$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request.
					$wpdb->prepare( 'UPDATE %i SET customer_email = NULL, customer_user_id = NULL WHERE order_id = %d', $wpdb->prefix . Utill::TABLES['download_grants'], (int) $order['id'] )
				);
			}

			++$done;
		}

		return array( $done, $kept );
	}

	/**
	 * Suggests text for the site's privacy policy (Settings → Privacy).
	 *
	 * @return void
	 */
	public function add_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$paragraphs = array(
			__( 'When you buy from our store, we collect your name, email address, phone number and billing and shipping addresses, and what you ordered. We use them to take payment, deliver your order, send you emails about it, and keep our sales records.', 'vulocart' ),
			__( 'Card payments are handled by Stripe and PayPal payments by PayPal, when the store offers them. Your card details go straight to them and are not stored on this site. We send them the amount, the order number and your email address.', 'vulocart' ),
			__( 'If you leave a product review, we store the name, email address and review you enter. If you buy a digital product, we record when you download it.', 'vulocart' ),
			__( 'We keep orders for as long as we need them for tax and accounting. You can ask us for a copy of your data or to erase it; orders may be kept for our records.', 'vulocart' ),
		);

		$content = '';

		foreach ( $paragraphs as $paragraph ) {
			$content .= '<p class="privacy-policy-tutorial">' . esc_html( $paragraph ) . '</p>';
		}

		wp_add_privacy_policy_content( 'VuloCart', wp_kses_post( $content ) );
	}

	/**
	 * The customer record for an email address.
	 *
	 * @param string $email Email address.
	 * @return array|null
	 */
	private function customer( $email ) {
		global $wpdb;

		if ( '' === $email || ! $this->has_table( Utill::TABLES['customers'] ) ) {
			return null;
		}

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- privacy request, rare.
			$wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', $wpdb->prefix . Utill::TABLES['customers'], $email ),
			ARRAY_A
		);

		return $row ? $row : null;
	}

	/**
	 * Whether one of VuloCart's tables exists (a module that was never switched on has none).
	 *
	 * @param string $table Table name without the site prefix.
	 * @return bool
	 */
	private function has_table( $table ) {
		global $wpdb;

		if ( ! isset( $this->tables[ $table ] ) ) {
			$name                   = $wpdb->prefix . $table;
			$this->tables[ $table ] = $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- once per request.
		}

		return $this->tables[ $table ];
	}

	/**
	 * Turns label => value into WordPress's export format, leaving out empty values.
	 *
	 * @param array<string, mixed> $values Values by label.
	 * @return array<int, array{name: string, value: string}>
	 */
	private function pairs( array $values ) {
		$out = array();

		foreach ( $values as $name => $value ) {
			if ( null === $value || '' === (string) $value ) {
				continue;
			}

			$out[] = array(
				'name'  => (string) $name,
				'value' => (string) $value,
			);
		}

		return $out;
	}

	/**
	 * One line for an address, from an address row or an order's address JSON (AddressService::FIELDS).
	 *
	 * @param mixed $address Address fields.
	 * @return string
	 */
	private function format_address( $address ) {
		if ( ! is_array( $address ) ) {
			return '';
		}

		$parts = array();

		foreach ( array( 'full_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone', 'tax_id' ) as $key ) {
			if ( isset( $address[ $key ] ) && is_scalar( $address[ $key ] ) && '' !== trim( (string) $address[ $key ] ) ) {
				$parts[] = trim( (string) $address[ $key ] );
			}
		}

		return implode( ', ', $parts );
	}
}
