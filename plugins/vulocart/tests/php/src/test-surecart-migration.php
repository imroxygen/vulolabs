<?php
/**
 * Moving a SureCart store into VuloCart (classes/Migration/SureCartMigrator.php).
 *
 * Needs SureCart: run with VULOCART_TESTS_SURECART set to its main file (see tests/php/bootstrap.php and
 * docs/developer/TESTING.md). Skipped otherwise. SureCart's servers are played by `answer()`, with records in the shape
 * the plugin's own type definitions give; a real account was never used.
 *
 * @package VuloCart
 */

namespace VuloCart\Tests;

use VuloCart\Migration\MigrationManager;
use VuloCart\Migration\SureCartMigrator;

/**
 * A small SureCart store, migrated.
 */
class Test_SureCart_Migration extends TestCase {

	/**
	 * What SureCart's servers hold: endpoint => records.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $store = array();

	/**
	 * Contents of the files SureCart keeps, by address.
	 *
	 * @var array<string, string>
	 */
	private array $files = array();

	/**
	 * Uploads folder of one test.
	 *
	 * @var string
	 */
	private string $uploads = '';

	/**
	 * Every request made to SureCart: path, query, method.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>, 2: string}>
	 */
	private array $asked = array();

	/**
	 * Skips without SureCart; connects it to a made-up account and signs in as an administrator.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		if ( ! class_exists( '\SureCart' ) ) {
			$this->markTestSkipped( 'SureCart is not loaded; set VULOCART_TESTS_SURECART to run these tests.' );
		}

		// Tests share the uploads folder with the site they run in; keep out of it.
		$this->uploads = get_temp_dir() . 'vulocart-test-' . wp_generate_password( 12, false );
		wp_mkdir_p( $this->uploads );
		add_filter(
			'upload_dir',
			fn( $dirs ) => array_merge(
				$dirs,
				array(
					'basedir' => $this->uploads,
					'path'    => $this->uploads . $dirs['subdir'],
				)
			),
			1
		);

		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		\SureCart\Models\ApiToken::save( 'token-of-a-test' );
		$this->as_admin();
		$this->store();
	}

	/**
	 * Removes the files a test stored, in the folder of this test only: the site's own uploads are not touched.
	 *
	 * @return void
	 */
	public function tear_down() {
		if ( '' !== $this->uploads ) {
			$this->rmdir( $this->uploads );
			$this->delete_folders( $this->uploads );
		}

		parent::tear_down();
	}

	/**
	 * Plays SureCart's servers. Listens to `pre_http_request`, so no request leaves the machine.
	 *
	 * @param mixed                $answer Answer so far.
	 * @param array<string, mixed> $args   Request arguments.
	 * @param string               $url    Address.
	 * @return array<string, mixed>
	 */
	public function answer( $answer, $args, $url ) {
		unset( $answer );

		$parts = wp_parse_url( $url );

		if ( 'api.surecart.com' !== $parts['host'] ) {
			$found = isset( $this->files[ $url ] );

			if ( $found && ! empty( $args['filename'] ) ) {
				file_put_contents( $args['filename'], $this->files[ $url ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}

			return $this->http( $found ? 200 : 404, '' );
		}

		wp_parse_str( $parts['query'] ?? '', $query );
		$path          = trim( str_replace( '/v1/', '', $parts['path'] ), '/' );
		$this->asked[] = array( $path, $query, $args['method'] ?? 'GET' );

		if ( 'account' === $path ) {
			return $this->http(
				200,
				array(
					'id'           => 'account',
					'object'       => 'account',
					'currency'     => 'usd',
					'tax_protocol' => array(
						'tax_enabled'  => true,
						'tax_behavior' => 'exclusive',
					),
				)
			);
		}

		list( $endpoint, $id ) = explode( '/', $path . '/' );
		$rows                  = $this->store[ $endpoint ] ?? array();

		if ( '' !== $id ) {
			$found = array_values( array_filter( $rows, static fn( $row ) => $row['id'] === $id ) );

			return $found ? $this->http( 200, $found[0] ) : $this->http( 404, array( 'message' => 'Not found' ) );
		}

		foreach ( array( 'live_mode', 'archived' ) as $flag ) {
			if ( isset( $query[ $flag ] ) ) {
				$rows = array_values( array_filter( $rows, static fn( $row ) => ! isset( $row[ $flag ] ) || (bool) $row[ $flag ] === (bool) $query[ $flag ] ) );
			}
		}

		if ( isset( $query['status'] ) ) {
			$rows = array_values( array_filter( $rows, static fn( $row ) => in_array( $row['status'], $query['status'], true ) ) );
		}

		$limit = (int) ( $query['limit'] ?? 20 );
		$page  = (int) ( $query['page'] ?? 1 );

		return $this->http(
			200,
			array(
				'object'     => 'list',
				'pagination' => array(
					'count' => count( $rows ),
					'limit' => $limit,
					'page'  => $page,
				),
				'data'       => array_slice( $rows, ( $page - 1 ) * $limit, $limit ),
			)
		);
	}

	/**
	 * An HTTP answer.
	 *
	 * @param int   $code Status.
	 * @param mixed $body Body.
	 * @return array<string, mixed>
	 */
	private function http( int $code, $body ): array {
		return array(
			'headers'  => array(),
			'body'     => is_string( $body ) ? $body : wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => 200 === $code ? 'OK' : 'Not Found',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * A list inside a record.
	 *
	 * @param array<int, array<string, mixed>> $rows Records.
	 * @return array<string, mixed>
	 */
	private function rows( array $rows ): array {
		return array(
			'object' => 'list',
			'data'   => $rows,
		);
	}

	/**
	 * A price.
	 *
	 * @param string               $id     Id.
	 * @param int                  $amount Cents.
	 * @param array<string, mixed> $more   Other fields.
	 * @return array<string, mixed>
	 */
	private function price( string $id, int $amount, array $more = array() ): array {
		return $more + array(
			'id'       => $id,
			'name'     => '',
			'amount'   => $amount,
			'currency' => 'usd',
			'archived' => false,
			'position' => 0,
		);
	}

	/**
	 * A file of a product, which SureCart holds.
	 *
	 * @param string $id       Id.
	 * @param string $name     File name.
	 * @param string $contents Contents.
	 * @return array<string, mixed>
	 */
	private function file( string $id, string $name, string $contents ): array {
		$url                     = 'https://files.example.com/' . $id . '?signature=1';
		$this->files[ $url ]     = $contents;
		$this->store['medias'][] = array(
			'id'        => 'media-' . $id,
			'filename'  => $name,
			'byte_size' => strlen( $contents ),
			'url'       => $url,
		);

		return array(
			'id'       => $id,
			'object'   => 'download',
			'name'     => 'File | ' . $id,
			'archived' => false,
			'media'    => array(
				'id'       => 'media-' . $id,
				'filename' => $name,
				'url'      => null,
			),
		);
	}

	/**
	 * A product.
	 *
	 * @param string               $id     Id.
	 * @param string               $name   Name.
	 * @param array                $prices Prices.
	 * @param array<string, mixed> $more   Other fields.
	 * @return array<string, mixed>
	 */
	private function sc_product( string $id, string $name, array $prices, array $more = array() ): array {
		return $more + array(
			'id'               => $id,
			'object'           => 'product',
			'name'             => $name,
			'slug'             => sanitize_title( $name ),
			'description'      => '<p>About ' . $name . '</p>',
			'status'           => 'published',
			'archived'         => false,
			'tax_enabled'      => true,
			'shipping_enabled' => false,
			'prices'           => $this->rows( $prices ),
		);
	}

	/**
	 * An order.
	 *
	 * @param string               $id       Id.
	 * @param array                $lines    Lines.
	 * @param array<string, mixed> $checkout Checkout fields.
	 * @param array<string, mixed> $order    Order fields.
	 * @return array<string, mixed>
	 */
	private function sc_order( string $id, array $lines, array $checkout, array $order = array() ): array {
		return $order + array(
			'id'              => $id,
			'object'          => 'order',
			'number'          => strtoupper( $id ),
			'status'          => 'paid',
			'live_mode'       => true,
			'shipment_status' => 'unshippable',
			'created_at'      => strtotime( '2025-03-05 10:00:00 UTC' ),
			'updated_at'      => strtotime( '2025-03-06 10:00:00 UTC' ),
			'checkout'        => $checkout + array(
				'id'         => 'checkout-' . $id,
				'email'      => 'grace@example.com',
				'name'       => 'Grace Hopper',
				'customer'   => 'customer-1',
				'currency'   => 'usd',
				'line_items' => $this->rows( $lines ),
			),
		);
	}

	/**
	 * A line of an order.
	 *
	 * @param string               $product  Product id.
	 * @param string               $name     Its name.
	 * @param int                  $subtotal Cents.
	 * @param array<string, mixed> $more     Other fields.
	 * @return array<string, mixed>
	 */
	private function line( string $product, string $name, int $subtotal, array $more = array() ): array {
		return $more + array(
			'id'              => 'line-' . wp_generate_password( 6, false ),
			'object'          => 'line_item',
			'quantity'        => 1,
			'subtotal_amount' => $subtotal,
			'price'           => array(
				'id'      => 'price-' . $product,
				'product' => array(
					'id'     => $product,
					'object' => 'product',
					'name'   => $name,
				),
			),
		);
	}

	/**
	 * Fills SureCart: a bundle listed before what is in it, downloads, a physical product with variants, a digital one
	 * with variants, a subscription and a pay-what-you-want product; codes, a customer and orders.
	 *
	 * @return void
	 */
	private function store(): void {
		$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a one-pixel image.
		$this->files['https://media.example.com/one'] = $png;

		$this->store['product_collections'] = array(
			array(
				'id'   => 'collection-1',
				'name' => 'Guides &amp; more',
				'slug' => 'guides',
			),
		);

		$this->store['products'] = array(
			$this->sc_product(
				'bundle',
				'Everything',
				array( $this->price( 'price-bundle', 5000 ) ),
				array(
					'bundle'       => true,
					'bundle_items' => $this->rows(
						array(
							array(
								'id'                => 'item-1',
								'component_product' => 'guide',
								'quantity'          => 1,
							),
							array(
								'id'                => 'item-2',
								'component_product' => 'shirt',
								'quantity'          => 2,
							),
						)
					),
				)
			),
			$this->sc_product(
				'guide',
				'Guide',
				array(
					$this->price( 'price-guide', 1950, array( 'scratch_amount' => 2500 ) ),
					$this->price( 'price-old', 100, array( 'archived' => true ) ),
				),
				array(
					'sku'                 => 'GUIDE-1',
					'tax_enabled'         => false,
					'product_collections' => $this->rows( $this->store['product_collections'] ),
					'product_medias'      => $this->rows(
						array(
							array(
								'id'       => 'pm-1',
								'position' => 0,
								'media'    => array(
									'id'       => 'image-1',
									'filename' => 'cover.png',
									'alt'      => 'The cover',
									'url'      => 'https://media.example.com/one',
								),
							),
						)
					),
					'downloads'           => $this->rows( array( $this->file( 'pdf', 'guide.txt', 'GUIDE' ), $this->file( 'extra', 'work book.txt', 'WORKBOOK' ) ) ),
				)
			),
			$this->sc_product(
				'shirt',
				'Shirt',
				array( $this->price( 'price-shirt', 3000 ) ),
				array(
					'shipping_enabled' => true,
					'stock_enabled'    => true,
					'weight'           => 2,
					'weight_unit'      => 'lb',
					'variant_options'  => $this->rows(
						array(
							array(
								'id'       => 'vo-1',
								'name'     => 'Colour',
								'position' => 0,
							),
							array(
								'id'       => 'vo-2',
								'name'     => 'Size',
								'position' => 1,
							),
						)
					),
					'variants'         => $this->rows(
						array(
							array(
								'id'              => 'v-1',
								'option_1'        => 'Blue',
								'option_2'        => 'M',
								'amount'          => null,
								'available_stock' => 3,
								'sku'             => 'SHIRT-BM',
							),
							array(
								'id'              => 'v-2',
								'option_1'        => 'Red',
								'option_2'        => 'L',
								'amount'          => 3500,
								'available_stock' => 0,
							),
						)
					),
				)
			),
			$this->sc_product(
				'theme',
				'Theme',
				array( $this->price( 'price-theme', 4000 ) ),
				array(
					'downloads' => $this->rows( array( $this->file( 'theme', 'theme.txt', 'THEME' ) ) ),
					'variants'  => $this->rows(
						array(
							array(
								'id'       => 'v-one',
								'option_1' => 'One site',
							),
							array(
								'id'                => 'v-agency',
								'option_1'          => 'Agency',
								'amount'            => 9000,
								'downloads_enabled' => true,
								'downloads'         => $this->rows( array( $this->file( 'psd', 'sources.txt', 'SOURCES' ) ) ),
							),
						)
					),
				)
			),
			$this->sc_product(
				'club',
				'Club',
				array(
					$this->price(
						'price-club',
						900,
						array(
							'recurring_interval'       => 'month',
							'recurring_interval_count' => 3,
							'trial_duration_days'      => 14,
							'setup_fee_enabled'        => true,
							'setup_fee_amount'         => 500,
						)
					),
				)
			),
			$this->sc_product( 'tip', 'Tip jar', array( $this->price( 'price-tip', 0, array( 'ad_hoc' => true ) ) ) ),
			$this->sc_product( 'old', 'Old', array( $this->price( 'price-x', 100 ) ), array( 'archived' => true ) ),
		);

		$this->store['promotions'] = array(
			array(
				'id'              => 'promo-1',
				'code'            => 'SAVE10',
				'archived'        => false,
				'max_redemptions' => 100,
				'times_redeemed'  => 4,
				'coupon'          => array(
					'id'                  => 'coupon-1',
					'percent_off'         => 10,
					'redeem_by'           => strtotime( '2030-01-31 22:59:59 UTC' ),
					'max_redemptions'     => 50,
					'min_subtotal_amount' => 1500,
					'max_subtotal_amount' => 90000,
					'product_ids'         => array( 'guide' ),
				),
			),
			array(
				'id'       => 'promo-2',
				'code'     => 'ONLYYOU',
				'archived' => false,
				'customer' => 'customer-1',
				'coupon'   => array(
					'id'         => 'coupon-2',
					'amount_off' => 500,
					'currency'   => 'usd',
				),
			),
			array(
				'id'       => 'promo-3',
				'code'     => 'GONE',
				'archived' => true,
				'coupon'   => array(
					'id'         => 'coupon-2',
					'amount_off' => 500,
				),
			),
		);

		$this->store['customers'] = array(
			array(
				'id'                       => 'customer-1',
				'live_mode'                => true,
				'email'                    => 'grace@example.com',
				'first_name'               => 'Grace',
				'last_name'                => 'Hopper',
				'phone'                    => '555 1',
				'billing_matches_shipping' => true,
				'shipping_address'         => array(
					'line_1'      => '1 Main St',
					'city'        => 'Austin',
					'state'       => 'TX',
					'postal_code' => '78701',
					'country'     => 'US',
				),
			),
			array(
				'id'        => 'customer-2',
				'live_mode' => false,
				'email'     => 'test@example.com',
			),
		);

		$this->store['orders'] = array(
			$this->sc_order(
				'sale',
				array( $this->line( 'guide', 'Guide', 3900, array( 'quantity' => 2 ) ), $this->line( 'shirt', 'Shirt', 3000, array( 'variant_options' => array( 'Blue', 'M', null ) ) ) ),
				array(
					'total_amount'             => 7510,
					'tax_amount'               => 600,
					'shipping_amount'          => 500,
					'discount_amount'          => -690,
					'billing_matches_shipping' => true,
					'shipping_address'         => $this->store['customers'][0]['shipping_address'],
					'selected_shipping_choice' => array(
						'id'              => 'choice',
						'shipping_method' => array(
							'id'   => 'method',
							'name' => 'Post',
						),
					),
					'checkout_fees'            => $this->rows(
						array(
							array(
								'id'          => 'fee',
								'amount'      => 200,
								'description' => 'Handling',
							),
						)
					),
					'discount'                 => array(
						'id'        => 'discount',
						'promotion' => array(
							'id'   => 'promo-1',
							'code' => 'save10',
						),
					),
					'charge'                   => array(
						'id'                 => 'charge',
						'external_charge_id' => 'ch_123',
					),
					'payment_method'           => array(
						'id'             => 'pm',
						'processor_type' => 'stripe',
					),
				),
				array( 'shipment_status' => 'unshipped' )
			),
			$this->sc_order( 'set', array( $this->line( 'bundle', 'Everything', 5000, array( 'component_line_items' => $this->rows( array( $this->line( 'guide', 'Guide', 0 ), $this->line( 'shirt', 'Shirt', 0 ) ) ) ) ) ), array( 'total_amount' => 5000 ) ),
			$this->sc_order(
				'part',
				array( $this->line( 'guide', 'Guide', 1950 ), $this->line( 'theme', 'Theme', 9000, array( 'variant' => array( 'id' => 'v-agency' ) ) ) ),
				array(
					'total_amount'    => 10950,
					'refunded_amount' => 1950,
					'purchases'       => $this->rows(
						array(
							array(
								'id'      => 'purchase-1',
								'product' => 'guide',
								'revoked' => true,
							),
							array(
								'id'      => 'purchase-2',
								'product' => 'theme',
								'revoked' => false,
							),
						)
					),
				)
			),
			$this->sc_order(
				'back',
				array( $this->line( 'guide', 'Guide', 1950 ) ),
				array(
					'total_amount'    => 1950,
					'refunded_amount' => 1950,
				)
			),
			$this->sc_order( 'draft', array( $this->line( 'guide', 'Guide', 1950 ) ), array( 'total_amount' => 1950 ), array( 'status' => 'draft' ) ),
			$this->sc_order( 'test', array( $this->line( 'guide', 'Guide', 1950 ) ), array( 'total_amount' => 1950 ), array( 'live_mode' => false ) ),
		);

		$this->store['subscriptions'] = array(
			array(
				'id'        => 'sub-1',
				'live_mode' => true,
				'status'    => 'active',
			),
			array(
				'id'        => 'sub-2',
				'live_mode' => true,
				'status'    => 'canceled',
			),
		);
	}

	/**
	 * Runs every step to the end, as the migration screen does.
	 *
	 * @param bool $clean Whether nothing may go wrong.
	 * @return array{migrated: int, skipped: int, warnings: string[], errors: string[]}
	 */
	private function migrate( bool $clean = true ): array {
		$total = array(
			'migrated' => 0,
			'skipped'  => 0,
			'warnings' => array(),
			'errors'   => array(),
		);

		foreach ( array_keys( ( new SureCartMigrator() )->steps() ) as $step ) {
			$page = 1;

			while ( $page ) {
				$batch = ( new SureCartMigrator() )->migrate_batch( $step, $page );

				$total['migrated'] += $batch['migrated'];
				$total['skipped']  += $batch['skipped'];
				$total['warnings']  = array_merge( $total['warnings'], $batch['warnings'] );
				$total['errors']    = array_merge( $total['errors'], $batch['errors'] );
				$page               = $batch['done'] ? 0 : (int) $batch['next_page'];
			}
		}

		if ( $clean ) {
			$this->assertSame( array(), $total['errors'] );
		}

		return $total;
	}

	/**
	 * The VuloCart product a SureCart one became.
	 *
	 * @param string $id SureCart id.
	 * @return \VuloCart\Domain\Product\Product
	 */
	private function product_of( string $id ) {
		return VuloCart()->product_service->get_product( (int) SureCartMigrator::map_get( 'surecart', 'products', $id ) );
	}

	/**
	 * The VuloCart order a SureCart one became.
	 *
	 * @param string $id SureCart id.
	 * @return \VuloCart\Order\Domain\Order|null
	 */
	private function order_of( string $id ) {
		return VuloCart()->service_container->make( \VuloCart\Order\Domain\OrderRepositoryInterface::class )->find( (int) SureCartMigrator::map_get( 'surecart', 'orders', $id ) );
	}

	/**
	 * What a stored file contains.
	 *
	 * @param string $ref Reference.
	 * @return string
	 */
	private function contents( string $ref ): string {
		$file = \VuloCart\Downloads\Application\PrivateFiles::resolve( $ref );

		return $file ? (string) file_get_contents( $file['path'] ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Whether a warning says something about a record.
	 *
	 * @param string $pattern Regular expression.
	 * @param array  $result  What migrate() answered.
	 * @return void
	 */
	private function assertWarns( string $pattern, array $result ): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit's way of naming assertions.
		$this->assertNotEmpty( preg_grep( $pattern, $result['warnings'] ), $pattern . "\n" . implode( "\n", $result['warnings'] ) );
	}

	/**
	 * A digital product comes with its prices, category, image and files, and only reads SureCart.
	 */
	public function test_product_with_files() {
		$result  = $this->migrate();
		$guide   = $this->product_of( 'guide' );
		$details = $guide->meta['type_details'];

		$this->assertSame( array( 'digital', 'published', 'guide', 'GUIDE-1', 'About Guide' ), array( $guide->type, $guide->status, $guide->slug, $guide->sku, $guide->meta['full_description'] ) );
		$this->assertSame( array( 25.0, 19.5, 19.5 ), array( (float) $guide->prices()[0]['amount'], (float) $guide->prices()[0]['sale_amount'], (float) $guide->current_price() ) );
		$this->assertCount( 1, $guide->prices() );
		$this->assertSame( array( 'guides' ), $guide->meta['categories'] );
		$this->assertSame( 'none', $guide->meta['tax_status'] );
		$this->assertSame( 'The cover', get_post_meta( $guide->meta['featured_image']['id'], '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'GUIDE', $this->contents( $details['download_url'] ) );
		$this->assertMatchesRegularExpression( '#^sc-extra \| File extra \|  \| vulocart-private://#', $details['download_files'] );
		$this->assertSame( 'WORKBOOK', $this->contents( explode( ' | ', $details['download_files'] )[3] ) );
		$this->assertWarns( '/Guide.*has 2 files/', $result );

		$this->assertSame( array( 'GET' ), array_values( array_unique( array_column( $this->asked, 2 ) ) ) );
		$this->assertSame( 'draft', $this->product_of( 'old' )->status );
	}

	/**
	 * Variants: options of a physical product, prices of a digital one.
	 */
	public function test_variants() {
		$this->migrate();
		$shirt    = $this->product_of( 'shirt' );
		$variants = array_column( ( new \VuloCart\ProductVariants\Util() )->list_for_product( (int) $shirt->id ), null, 'sku' );

		$this->assertSame( array( 'physical', '0.9072' ), array( $shirt->type, $shirt->meta['weight'] ) );
		$this->assertEquals( array( 30, 3 ), array( $variants['SHIRT-BM']['price'], $variants['SHIRT-BM']['stock_quantity'] ) );
		$this->assertCount( 2, array_filter( ( new \VuloCart\ProductVariants\Util() )->list_for_product( (int) $shirt->id ), static fn( $row ) => ! empty( $row['enabled'] ) ) );

		$theme  = $this->product_of( 'theme' );
		$prices = $theme->prices();
		$this->assertSame( array( 'One site', 'Agency' ), array_column( $prices, 'label' ) );
		$this->assertEquals( array( 40, 90 ), array_column( $prices, 'amount' ) );
		$this->assertSame( 'THEME', $this->contents( $theme->meta['type_details']['download_url'] ) );
		$this->assertStringContainsString( '| ' . $prices[1]['id'] . ' |', $theme->meta['type_details']['download_files'] );
	}

	/**
	 * What cannot be sold as it was stays a draft.
	 */
	public function test_drafts() {
		$result = $this->migrate();
		$bundle = $this->product_of( 'bundle' );
		$club   = $this->product_of( 'club' )->prices()[0];

		$this->assertSame( array( 'bundle', 'draft' ), array( $bundle->type, $bundle->status ) );
		$this->assertSame( $this->product_of( 'guide' )->id . ', ' . $this->product_of( 'shirt' )->id . 'x2', $bundle->meta['type_details']['bundle_items'] );
		$this->assertWarns( '/Everything.*needs Bundles/', $result );

		$this->assertSame( array( 'subscription', 9.0, 'month', 3, 14 ), array( $club['type'], (float) $club['amount'], $club['interval'], $club['interval_count'], $club['trial_days'] ) );
		$this->assertWarns( '/Club.*needs Recurring Billing/', $result );
		$this->assertWarns( '/Club.*setup fee/', $result );

		$this->assertSame( 'draft', $this->product_of( 'tip' )->status );
		$this->assertWarns( '/Tip jar.*would be free/', $result );
	}

	/**
	 * Codes keep the strictest of their two limits; one for a single customer does not become one for everybody.
	 */
	public function test_discount_codes() {
		$result  = $this->migrate();
		$coupons = new \VuloCart\Coupons\CouponRepository();
		$save10  = $coupons->find_by_code( 'SAVE10' );

		$this->assertSame( array( 'percentage', 10.0, 15.0, 50, 4, 1, '2030-01-31 22:59:59' ), array( $save10['amount_type'], (float) $save10['amount'], (float) $save10['min_subtotal'], (int) $save10['usage_limit'], (int) $save10['times_used'], (int) $save10['is_active'], $save10['expires_at'] ) );
		$this->assertSame( array( (int) $this->product_of( 'guide' )->id ), array_map( 'intval', json_decode( $save10['product_ids'], true ) ) );
		$this->assertWarns( '/SAVE10.*maximum spend/', $result );

		$only = $coupons->find_by_code( 'ONLYYOU' );
		$this->assertSame( array( 'fixed', 5.0, 0 ), array( $only['amount_type'], (float) $only['amount'], (int) $only['is_active'] ) );
		$this->assertNull( $coupons->find_by_code( 'GONE' ) );
	}

	/**
	 * An order keeps its date, amounts, lines and payment, and its customer their address.
	 */
	public function test_order_and_customer() {
		$user = self::factory()->user->create( array( 'user_email' => 'other@example.com' ) );
		update_user_meta( $user, 'sc_customer_ids', array( 'live' => 'customer-1' ) );

		$this->migrate();
		$order = $this->order_of( 'sale' );

		$this->assertSame( array( 'paid', 'processing', 'stripe', 'ch_123', 'Post', $user ), array( $order->payment_status, $order->fulfillment_status, $order->payment_method, $order->gateway_transaction_id, $order->shipping_method, (int) $order->customer_user_id ) );
		$this->assertSame( '2025-03-05 10:00:00', $order->created_at );
		$this->assertSame( array( 71.0, 5.0, 6.0, 75.1 ), array( (float) $order->subtotal, (float) $order->shipping_cost, (float) $order->tax_amount, (float) $order->total ) );
		$this->assertSame( array( 'Guide', 'Shirt', 'Handling' ), wp_list_pluck( $order->items, 'title' ) );
		$this->assertSame( array( 2, 19.5 ), array( (int) $order->items[0]->quantity, (float) $order->items[0]->unit_price ) );
		$this->assertSame( 'Blue / M', $order->items[1]->meta['details'][0]['value'] );
		$this->assertSame( array( 'SAVE10', 6.9 ), array( $order->meta['coupons'][0]['code'], (float) $order->meta['coupons'][0]['discount'] ) );
		$this->assertSame( '1 Main St', $order->shipping_address['address_1'] );
		$this->assertSame( 'surecart', $this->rest( 'GET', '/orders/' . $order->id )[1]['migrated_from']['source'] );

		$customer  = VuloCart()->customer_service->get_by_email( 'grace@example.com' );
		$addresses = VuloCart()->customer_service->list_addresses( (int) $customer->id );
		$this->assertSame( array( 'Grace Hopper', 1, 'TX' ), array( $customer->name, count( $addresses ), $addresses[0]['state'] ) );
		$this->assertNull( VuloCart()->customer_service->get_by_email( 'test@example.com' ) );
	}

	/**
	 * Buyers get what they paid for, and nothing they gave back.
	 */
	public function test_downloads_of_orders() {
		$this->migrate();
		$links = fn( $id ) => array_column( VuloCart()->download_service->for_order( (int) $this->order_of( $id )->id ), 'revoked', 'title' );

		$this->assertSame( array( 'Guide' => '0' ), $links( 'sale' ) );
		$this->assertSame( array( 'Guide' => '0' ), $links( 'set' ) );
		$this->assertSame(
			array(
				'Guide' => '1',
				'Theme' => '0',
			),
			$links( 'part' )
		);
		$this->assertSame( array( 'paid', 19.5 ), array( $this->order_of( 'part' )->payment_status, (float) $this->order_of( 'part' )->refunded_amount ) );
		$this->assertSame( 'refunded', $this->order_of( 'back' )->payment_status );
		$this->assertSame( array(), $links( 'back' ) );
		$this->assertNull( SureCartMigrator::map_get( 'surecart', 'orders', 'draft' ) );
		$this->assertNull( SureCartMigrator::map_get( 'surecart', 'orders', 'test' ) );
	}

	/**
	 * A file that does not arrive whole is not kept: its orders wait, and the next run finishes both.
	 */
	public function test_a_file_that_fails_is_tried_again() {
		$url                 = 'https://files.example.com/extra?signature=1';
		$this->files[ $url ] = 'WORK';

		$first = $this->migrate( false );
		$this->assertNotEmpty( preg_grep( '/Guide.*work book.txt.*part of it arrived/', $first['errors'] ) );
		$this->assertNotEmpty( preg_grep( '/#SALE.*waits for a file/', $first['errors'] ) );
		$this->assertNull( SureCartMigrator::map_get( 'surecart', 'orders', 'sale' ) );

		$this->files[ $url ] = 'WORKBOOK';
		$own                 = $this->product_of( 'guide' )->meta['type_details']['download_url'];
		$this->migrate();

		$details = $this->product_of( 'guide' )->meta['type_details'];
		$this->assertSame( $own, $details['download_url'] );
		$this->assertStringContainsString( 'sc-extra', $details['download_files'] );
		$this->assertCount( 1, VuloCart()->download_service->for_order( (int) $this->order_of( 'sale' )->id ) );
	}

	/**
	 * Running it again creates nothing twice, nothing is left, and the card says what stays with SureCart.
	 */
	public function test_running_again_skips_everything() {
		$this->migrate();
		$this->assertSame( 0, $this->migrate()['migrated'] );

		$source = array_column( ( new MigrationManager() )->list_sources(), null, 'id' )['surecart'];
		$this->assertSame( 0, $source['count'] );
		$this->assertCount( 1, $source['keep'] );
		$this->assertStringContainsString( '1 subscription is', $source['keep'][0] );

		// The Dashboard asks SureCart's servers once in a while, not on every visit.
		$this->asked = array();
		( new MigrationManager() )->list_sources();
		$this->assertNotContains( 'products', array_column( $this->asked, 0 ) );
	}

	/**
	 * When SureCart does not answer, the run stops with a reason instead of leaving things out.
	 */
	public function test_unreachable() {
		remove_filter( 'pre_http_request', array( $this, 'answer' ) );
		add_filter( 'pre_http_request', static fn() => new \WP_Error( 'http', 'cURL error 28: Timeout' ) );

		$answer = $this->rest(
			'POST',
			'/migration/run',
			array(
				'source' => 'surecart',
				'step'   => 'products',
				'page'   => 1,
			)
		);

		$this->assertSame( 502, $answer[0] );
		$this->assertStringContainsString( 'Timeout', $answer[1]['message'] );
		$this->assertSame( 0, ( new SureCartMigrator() )->count( 'products' ) );
	}
}
