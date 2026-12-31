<?php
/**
 * WPForms migration tests.
 *
 * @package VuloForm
 */

namespace VuloForm\Tests;

use Brain\Monkey\Functions;
use VuloForm\Forms\FormRepository;
use VuloForm\Forms\Schema;
use VuloForm\Migration\EmbedReplacer;
use VuloForm\Migration\FluentFormsMigrator;
use VuloForm\Migration\GravityFormsMigrator;
use VuloForm\Migration\MigrationManager;
use VuloForm\Migration\NinjaFormsMigrator;
use VuloForm\Migration\WpFormsMigrator;

/**
 * Keeps created/updated forms in memory, so a migration can be inspected without a real database.
 */
class FakeForms extends FormRepository {

	public $rows = array();

	public function get( $id ) {
		return $this->rows[ $id ] ?? null;
	}

	public function create( $title, $schema = array(), $status = 'draft' ) {
		$id                = count( $this->rows ) + 1;
		$this->rows[ $id ] = array(
			'id'     => $id,
			'title'  => $title,
			'status' => $status,
			'schema' => Schema::sanitize( $schema ),
		);

		return $id;
	}

	public function update( $id, array $changes ) {
		if ( ! isset( $this->rows[ $id ] ) ) {
			return false;
		}

		if ( array_key_exists( 'title', $changes ) ) {
			$this->rows[ $id ]['title'] = $changes['title'];
		}

		if ( array_key_exists( 'status', $changes ) ) {
			$this->rows[ $id ]['status'] = $changes['status'];
		}

		if ( array_key_exists( 'schema', $changes ) ) {
			$this->rows[ $id ]['schema'] = Schema::sanitize( $changes['schema'] );
		}

		return true;
	}
}

class TestMigration extends TestCase {

	/**
	 * @var FakeForms
	 */
	private $forms;

	protected function setUp(): void {
		parent::setUp();

		$this->forms                                 = new FakeForms();
		VuloForm()->forms                            = $this->forms;
		$GLOBALS['vuloform_test_wpforms_posts']      = array();
		\GFAPI::$forms                               = array();
		$GLOBALS['vuloform_test_ninja_forms']->rows  = array();
		$GLOBALS['vuloform_test_ninja_forms']->forms = array();
		$GLOBALS['vuloform_test_fluent']->tables     = array();

		Functions\when( 'post_type_exists' )->alias(
			static function ( $post_type ) {
				return 'wpforms' === $post_type;
			}
		);
		Functions\when( 'get_posts' )->alias(
			static function () {
				return array_values( $GLOBALS['vuloform_test_wpforms_posts'] );
			}
		);
		Functions\when( 'get_post' )->alias(
			static function ( $id ) {
				return $GLOBALS['vuloform_test_wpforms_posts'][ $id ] ?? null;
			}
		);
		Functions\when( 'wp_update_post' )->justReturn( 0 );
		Functions\when( 'get_shortcode_regex' )->justReturn( '(?!)' ); // Matches nothing - no post content to scan in these tests.

		global $wpdb;
		$wpdb = new class() { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase, Universal.Files.SeparateFunctionsFromOO.Mixed
			public $posts    = 'wp_posts';
			public $postmeta = 'wp_postmeta';

			public function get_col( $query ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				return array();
			}
			public function prepare( $query, ...$args ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				return $query;
			}
			public function esc_like( $text ) {
				return $text;
			}
		};
	}

	/**
	 * @param int    $id     WPForms post id.
	 * @param array  $fields Raw WPForms field definitions.
	 * @param array  $settings Raw WPForms settings.
	 * @param string $status  WPForms post status.
	 * @return void
	 */
	private function add_wpforms_post( int $id, array $fields, array $settings = array(), string $status = 'publish' ): void {
		$GLOBALS['vuloform_test_wpforms_posts'][ $id ] = (object) array(
			'ID'           => $id,
			'post_title'   => 'My WPForms form',
			'post_status'  => $status,
			'post_content' => wp_json_encode(
				array(
					'fields'   => $fields,
					'settings' => $settings,
				)
			),
		);
	}

	public function test_known_field_types_migrate_with_correct_shape() {
		$this->add_wpforms_post(
			1,
			array(
				array(
					'id'          => 1,
					'type'        => 'text',
					'label'       => 'Your name',
					'required'    => true,
					'placeholder' => 'Jane Doe',
				),
				array(
					'id'      => 2,
					'type'    => 'select',
					'label'   => 'Favorite color',
					'choices' => array(
						array( 'label' => 'Red' ),
						array( 'label' => 'Blue' ),
					),
				),
				array(
					'id'       => 3,
					'type'     => 'email',
					'label'    => 'Email',
					'required' => true,
				),
			)
		);

		$result = ( new WpFormsMigrator() )->migrate();

		$this->assertSame( 1, $result['migrated'] );
		$this->assertSame( 0, $result['skipped'] );
		$this->assertSame( array(), $result['errors'] );

		$schema = $this->forms->rows[1]['schema'];
		$this->assertCount( 3, $schema['fields'] );

		$this->assertSame( 'text', $schema['fields'][0]['type'] );
		$this->assertSame( 'Your name', $schema['fields'][0]['label'] );
		$this->assertTrue( $schema['fields'][0]['required'] );
		$this->assertSame( 'Jane Doe', $schema['fields'][0]['placeholder'] );
		$this->assertSame( 'your_name', $schema['fields'][0]['key'], 'Schema::sanitize() derives a real key even though the migrator never sets one.' );

		$this->assertSame( 'select', $schema['fields'][1]['type'] );
		$this->assertSame(
			array(
				array(
					'label' => 'Red',
					'value' => 'Red',
				),
				array(
					'label' => 'Blue',
					'value' => 'Blue',
				),
			),
			$schema['fields'][1]['options']
		);

		$this->assertSame( 'email', $schema['fields'][2]['type'] );
	}

	public function test_unsupported_field_type_is_reported_not_silently_dropped() {
		$this->add_wpforms_post(
			1,
			array(
				array(
					'id'    => 1,
					'type'  => 'text',
					'label' => 'Name',
				),
				array(
					'id'    => 2,
					'type'  => 'richtext',
					'label' => 'Bio',
				),
			)
		);

		$result = ( new WpFormsMigrator() )->migrate();

		$this->assertSame( 1, $result['migrated'] );
		$this->assertCount( 1, $this->forms->rows[1]['schema']['fields'], 'The unsupported field is skipped, not guessed at.' );
		$this->assertCount( 1, $result['errors'] );
		$this->assertStringContainsString( 'richtext', $result['errors'][0] );
	}

	public function test_number_slider_migrates_to_a_plain_number_field_with_a_note() {
		$this->add_wpforms_post(
			1,
			array(
				array(
					'id'    => 1,
					'type'  => 'number-slider',
					'label' => 'Budget',
					'min'   => 10,
					'max'   => 100,
					'step'  => 5,
				),
			)
		);

		$result = ( new WpFormsMigrator() )->migrate();
		$field  = $this->forms->rows[1]['schema']['fields'][0];

		$this->assertSame( 'number', $field['type'] );
		$this->assertSame( '10', $field['min'] );
		$this->assertSame( '100', $field['max'] );
		$this->assertCount( 1, $result['errors'], 'Dropping the slider control itself is a real compatibility note, not a silent change.' );
	}

	public function test_notification_smart_tags_convert_to_the_migrated_field_key() {
		$this->add_wpforms_post(
			1,
			array(
				array(
					'id'    => 5,
					'type'  => 'text',
					'label' => 'Order Number',
				),
			),
			array(
				'notification_enable' => true,
				'notifications'       => array(
					array(
						'email'   => 'admin@example.com',
						'subject' => 'Need Help - {field_id="5"}',
						'message' => 'Order: {field_id="5"}',
					),
				),
			)
		);

		( new WpFormsMigrator() )->migrate();

		$notification = $this->forms->rows[1]['schema']['settings']['notifications'][0];

		$this->assertSame( 'order_number', $this->forms->rows[1]['schema']['fields'][0]['key'] );
		$this->assertSame( 'Need Help - {order_number}', $notification['subject'], 'A smart tag left raw would show up unreplaced in the sent email.' );
		$this->assertSame( 'Order: {order_number}', $notification['message'] );
	}

	public function test_simple_name_format_keeps_only_the_first_name_part() {
		$this->add_wpforms_post(
			1,
			array(
				array(
					'id'     => 1,
					'type'   => 'name',
					'label'  => 'Name',
					'format' => 'simple',
				),
			)
		);

		( new WpFormsMigrator() )->migrate();

		$this->assertSame( array( 'first' ), $this->forms->rows[1]['schema']['fields'][0]['parts'] );
	}

	public function test_migrating_twice_without_overwrite_skips_the_second_time() {
		$this->add_wpforms_post(
            1,
            array(
				array(
					'id'    => 1,
					'type'  => 'text',
					'label' => 'Name',
				),
            )
        );

		$first  = ( new WpFormsMigrator() )->migrate();
		$second = ( new WpFormsMigrator() )->migrate();

		$this->assertSame( 1, $first['migrated'] );
		$this->assertSame( 0, $second['migrated'] );
		$this->assertSame( 1, $second['skipped'], 'Re-running without overwrite leaves the already-migrated form alone.' );
		$this->assertCount( 1, $this->forms->rows, 'No duplicate form was created.' );
	}

	public function test_overwrite_updates_the_same_form_instead_of_duplicating_it() {
		$this->add_wpforms_post(
            1,
            array(
				array(
					'id'    => 1,
					'type'  => 'text',
					'label' => 'Name',
				),
            )
        );
		( new WpFormsMigrator() )->migrate();

		$this->add_wpforms_post(
            1,
            array(
				array(
					'id'    => 1,
					'type'  => 'text',
					'label' => 'Full name',
				),
            )
        );
		$result = ( new WpFormsMigrator() )->migrate( array(), true );

		$this->assertSame( 1, $result['migrated'] );
		$this->assertCount( 1, $this->forms->rows );
		$this->assertSame( 'Full name', $this->forms->rows[1]['schema']['fields'][0]['label'] );
	}

	public function test_sources_count_excludes_already_migrated_forms() {
		$this->add_wpforms_post(
            1,
            array(
				array(
					'id'    => 1,
					'type'  => 'text',
					'label' => 'Name',
				),
            )
        );
		$this->add_wpforms_post(
            2,
            array(
				array(
					'id'    => 1,
					'type'  => 'text',
					'label' => 'Email',
				),
            )
        );

		$manager = new MigrationManager();

		$before = $manager->list_sources();
		$this->assertSame( 2, $before[0]['count'], 'Both forms are new.' );

		( new WpFormsMigrator() )->migrate( array( 1 ) );

		$after = $manager->list_sources();
		$this->assertSame( 1, $after[0]['count'], 'The migrated form no longer counts toward "forms found".' );
	}

	public function test_gravity_forms_known_field_types_migrate_with_correct_shape() {
		\GFAPI::$forms = array(
			1 => array(
				'id'        => 1,
				'title'     => 'Contact',
				'is_active' => true,
				'fields'    => array(
					array(
						'id'          => 1,
						'type'        => 'text',
						'label'       => 'Your name',
						'isRequired'  => true,
						'placeholder' => 'Jane Doe',
					),
					array(
						'id'      => 2,
						'type'    => 'select',
						'label'   => 'Favorite color',
						'choices' => array(
							array(
								'text'  => 'Red',
								'value' => 'red',
							),
							array(
								'text'  => 'Blue',
								'value' => 'blue',
							),
						),
					),
					array(
						'id'         => 3,
						'type'       => 'email',
						'label'      => 'Email',
						'isRequired' => true,
					),
				),
			),
		);

		$result = ( new GravityFormsMigrator() )->migrate();

		$this->assertSame( 1, $result['migrated'] );
		$this->assertSame( 0, $result['skipped'] );
		$this->assertSame( array(), $result['errors'] );

		$schema = $this->forms->rows[1]['schema'];
		$this->assertCount( 3, $schema['fields'] );

		$this->assertSame( 'text', $schema['fields'][0]['type'] );
		$this->assertTrue( $schema['fields'][0]['required'] );
		$this->assertSame( 'Jane Doe', $schema['fields'][0]['placeholder'] );

		$this->assertSame( 'select', $schema['fields'][1]['type'] );
		$this->assertSame(
			array(
				array(
					'label' => 'Red',
					'value' => 'red',
				),
				array(
					'label' => 'Blue',
					'value' => 'blue',
				),
			),
			$schema['fields'][1]['options']
		);

		$this->assertSame( 'email', $schema['fields'][2]['type'] );
	}

	public function test_gravity_forms_unsupported_field_type_is_reported_not_silently_dropped() {
		\GFAPI::$forms = array(
			1 => array(
				'id'        => 1,
				'title'     => 'Order',
				'is_active' => true,
				'fields'    => array(
					array(
						'id'    => 1,
						'type'  => 'text',
						'label' => 'Name',
					),
					// Post Fields and Pricing Fields have no VuloForm equivalent at all.
					array(
						'id'    => 2,
						'type'  => 'post_title',
						'label' => 'Title',
					),
					array(
						'id'    => 3,
						'type'  => 'product',
						'label' => 'Item',
					),
				),
			),
		);

		$result = ( new GravityFormsMigrator() )->migrate();

		$this->assertSame( 1, $result['migrated'] );
		$this->assertCount( 1, $this->forms->rows[1]['schema']['fields'] );
		$this->assertCount( 2, $result['errors'] );
	}

	public function test_gravity_forms_name_and_address_parts_follow_the_real_sub_input_numbering() {
		\GFAPI::$forms = array(
			1 => array(
				'id'        => 1,
				'title'     => 'Shipping',
				'is_active' => true,
				'fields'    => array(
					array(
						'id'     => 1,
						'type'   => 'name',
						'label'  => 'Name',
						'inputs' => array(
							array(
								'id'       => '1.2',
								'label'    => 'Prefix',
								'isHidden' => true,
							),
							array(
								'id'    => '1.3',
								'label' => 'First',
							),
							array(
								'id'    => '1.6',
								'label' => 'Last',
							),
						),
					),
					array(
						'id'     => 2,
						'type'   => 'address',
						'label'  => 'Address',
						'inputs' => array(
							array(
								'id'    => '2.1',
								'label' => 'Street',
							),
							array(
								'id'    => '2.3',
								'label' => 'City',
							),
							array(
								'id'    => '2.6',
								'label' => 'Country',
							),
						),
					),
				),
			),
		);

		( new GravityFormsMigrator() )->migrate();

		$fields = $this->forms->rows[1]['schema']['fields'];

		$this->assertSame( array( 'first', 'last' ), $fields[0]['parts'], 'The hidden prefix sub-input is dropped.' );
		$this->assertSame( array( 'line1', 'city', 'country' ), $fields[1]['parts'] );
	}

	public function test_gravity_forms_notifications_are_reported_not_guessed_at() {
		\GFAPI::$forms = array(
			1 => array(
				'id'            => 1,
				'title'         => 'Lead',
				'is_active'     => true,
				'fields'        => array(
					array(
						'id'    => 1,
						'type'  => 'email',
						'label' => 'Email',
					),
				),
				'notifications' => array(
					'abc123' => array(
						'name'    => 'Admin Notification',
						'to'      => '{admin_email}',
						'subject' => 'New lead',
					),
				),
			),
		);

		$result = ( new GravityFormsMigrator() )->migrate();

		$this->assertSame( 1, $result['migrated'] );
		$this->assertCount( 1, $result['errors'] );
		$this->assertStringContainsString( 'Lead', $result['errors'][0] );
		$this->assertSame( array(), $this->forms->rows[1]['schema']['settings']['notifications'], 'Reported as a compatibility note, not guessed at.' );
	}

	public function test_ninja_forms_list_available_reads_field_count_from_the_full_form_object() {
		// get_forms() returns the plain row, which has no get_fields() of its own - the fix this
		// test locks in reads the field count through form( $id ) instead. See AbstractMigrator's
		// VuloformTestNinjaForms stub for why this would fail again if that regressed.
		$row = new \VuloformTestNinjaFormsRow( 1, array( 'title' => 'Contact Me' ) );

		$GLOBALS['vuloform_test_ninja_forms']->rows[1]  = $row;
		$GLOBALS['vuloform_test_ninja_forms']->forms[1] = new \VuloformTestNinjaFormsForm(
			$row,
			array(
				new \VuloformTestNinjaFormsRow(
                    'f1',
                    array(
						'type'  => 'textbox',
						'label' => 'Name',
                    )
                ),
				new \VuloformTestNinjaFormsRow(
                    'f2',
                    array(
						'type'  => 'email',
						'label' => 'Email',
                    )
                ),
			)
		);

		$available = ( new NinjaFormsMigrator() )->list_available();

		$this->assertCount( 1, $available );
		$this->assertSame( 1, $available[0]['source_id'] );
		$this->assertSame( 'Contact Me', $available[0]['title'] );
		$this->assertSame( 2, $available[0]['field_count'] );
	}

	public function test_fluent_forms_list_available_reads_rows_out_of_the_query_builders_collection() {
		// wpFluent()->table(...)->get() returns a Collection object, not a plain array - the fix
		// this test locks in iterates it directly instead of `(array)`-casting it. See
		// VuloformTestFluentCollection's doc comment for why a plain-array stub would not catch
		// this regressing.
		$GLOBALS['vuloform_test_fluent']->tables['fluentform_forms'] = array(
			array(
				'id'          => 1,
				'title'       => 'Contact Form Demo',
				'status'      => 'published',
				'form_fields' => wp_json_encode( array( 'fields' => array( array( 'element' => 'input_email' ), array( 'element' => 'input_text' ) ) ) ),
			),
		);

		$available = ( new FluentFormsMigrator() )->list_available();

		$this->assertCount( 1, $available );
		$this->assertSame( 1, $available[0]['source_id'] );
		$this->assertSame( 'Contact Form Demo', $available[0]['title'] );
		$this->assertSame( 2, $available[0]['field_count'] );
	}

	public function test_ninja_forms_migrates_fields_actions_and_merge_tags() {
		$row = new \VuloformTestNinjaFormsRow( 1, array( 'title' => 'Contact Me' ) );

		$GLOBALS['vuloform_test_ninja_forms']->rows[1]  = $row;
		$GLOBALS['vuloform_test_ninja_forms']->forms[1] = new \VuloformTestNinjaFormsForm(
			$row,
			array(
				new \VuloformTestNinjaFormsRow(
					'f1',
					array(
						'type'      => 'email',
						'key'       => 'email',
						'label'     => 'Email',
						'required'  => 1,
						'desc_text' => 'We reply here.',
					)
				),
				new \VuloformTestNinjaFormsRow(
					'f2',
					array(
						'type'  => 'textarea',
						'key'   => 'message',
						'label' => 'Message',
					)
				),
			),
			array(
				new \VuloformTestNinjaFormsRow(
					'a1',
					array(
						'type'          => 'email',
						'label'         => 'Admin Email',
						'active'        => 1,
						'to'            => '{system:admin_email}',
						'reply_to'      => '{field:email}',
						'email_subject' => 'New message on {wp:site_title}',
						'email_message' => '{field:message} {fields_table} {user:ip}',
					)
				),
				new \VuloformTestNinjaFormsRow(
					'a2',
					array(
						'type'        => 'successmessage',
						'active'      => 1,
						'success_msg' => 'Thanks, {field:email}',
					)
				),
			)
		);

		$result = ( new NinjaFormsMigrator() )->migrate();
		$schema = $this->forms->rows[1]['schema'];

		$this->assertSame( 'published', $this->forms->rows[1]['status'] );
		$this->assertTrue( $schema['fields'][0]['required'] );
		$this->assertSame( 'We reply here.', $schema['fields'][0]['description'] );

		$notification = $schema['settings']['notifications'][0];

		$this->assertSame( '{admin_email}', $notification['to'] );
		$this->assertSame( 'email', $notification['reply_to'] );
		$this->assertSame( 'New message on {site_name}', $notification['subject'] );
		$this->assertSame( '{message} {all_fields} {user:ip}', $notification['message'] );
		$this->assertSame( 'Thanks, {email}', $schema['settings']['confirmation']['message'] );
		$this->assertStringContainsString( '{user:ip}', implode( ' ', $result['errors'] ), 'A placeholder with no VuloForm equivalent is reported.' );
	}

	public function test_fluent_forms_lifts_columns_and_maps_name_fields_and_notifications() {
		$GLOBALS['vuloform_test_fluent']->tables['fluentform_forms'] = array(
			array(
				'id'          => 1,
				'title'       => 'Subscription Form',
				'status'      => 'published',
				'form_fields' => wp_json_encode(
					array(
						'fields' => array(
							array(
								'element' => 'container',
								'columns' => array(
									array(
										'width'  => 50,
										'fields' => array(
											array(
												'element'    => 'input_name',
												'attributes' => array( 'name' => 'names' ),
												'fields'     => array(
													'first_name' => array(
														'element'  => 'input_text',
														'attributes' => array( 'name' => 'first_name' ),
														'settings' => array(
															'label'   => 'First Name',
															'visible' => true,
															'validation_rules' => array( 'required' => array( 'value' => true ) ),
														),
													),
													'last_name' => array(
														'element'  => 'input_text',
														'attributes' => array( 'name' => 'last_name' ),
														'settings' => array(
															'label'   => 'Last Name',
															'visible' => true,
														),
													),
												),
												'settings'   => array( 'admin_field_label' => 'Name' ),
											),
										),
									),
									array(
										'width'  => 50,
										'fields' => array(
											array(
												'element'    => 'input_email',
												'attributes' => array( 'name' => 'email' ),
												'settings'   => array( 'label' => 'Email' ),
											),
										),
									),
								),
							),
						),
					)
				),
			),
		);
		$GLOBALS['vuloform_test_fluent']->tables['fluentform_form_meta'] = array(
			array(
				'form_id'  => 1,
				'meta_key' => 'notifications', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'value'    => wp_json_encode(
					array(
						'name'    => 'Admin Notification',
						'enabled' => true,
						'sendTo'  => array(
							'type'  => 'email',
							'email' => '{wp.admin_email}',
						),
						'replyTo' => '{inputs.email}',
						'subject' => 'New from {inputs.names.first_name}',
						'message' => '<p>{all_data}</p>',
					)
				),
			),
		);

		( new FluentFormsMigrator() )->migrate();

		$row    = $this->forms->rows[1];
		$fields = $row['schema']['fields'];

		$this->assertSame( 'published', $row['status'] );
		$this->assertSame( array( 'name', 'email' ), array_column( $fields, 'type' ) );
		$this->assertTrue( $fields[0]['required'] );

		$notification = $row['schema']['settings']['notifications'][0];

		$this->assertSame( '{admin_email}', $notification['to'] );
		$this->assertSame( 'email', $notification['reply_to'] );
		$this->assertStringContainsString( '{all_fields}', $notification['message'] );
	}

	public function test_a_form_with_no_migratable_fields_is_saved_as_a_draft() {
		$this->add_wpforms_post(
			1,
			array(
				array(
					'id'    => 1,
					'type'  => 'some-addon-field',
					'label' => 'Mystery',
				),
			)
		);

		$result = ( new WpFormsMigrator() )->migrate();

		$this->assertSame( 'draft', $this->forms->rows[1]['status'], 'A published form with no fields would accept empty submissions.' );
		$this->assertStringContainsString( 'saved as a draft', implode( ' ', $result['errors'] ) );
	}

	public function test_source_blocks_become_vuloform_blocks_and_unmigrated_ones_stay() {
		Functions\when( 'get_comment_delimited_block_content' )->alias(
			static function ( $name, $attrs ) {
				return '<!-- wp:' . $name . ' ' . wp_json_encode( $attrs ) . ' /-->';
			}
		);

		$replacer = new EmbedReplacer(
			array(),
			array( 'id' ),
			array(
				'wpforms/form-selector'                => array( 'formId' ),
				'contact-form-7/contact-form-selector' => array( 'id', 'hash' ),
			),
			array(
				'12' => 7,
				'45' => 3,
			)
		);
		$count    = 0;
		$content  = $replacer->rewrite(
			"<!-- wp:wpforms/form-selector {\"formId\":\"12\",\"align\":\"wide\"} /-->\n"
			. "<!-- wp:wpforms/form-selector {\"formId\":\"99\"} /-->\n"
			. "<!-- wp:contact-form-7/contact-form-selector {\"id\":45,\"hash\":\"ab12cd3\"} -->\n<div>[contact-form-7 id=\"ab12cd3\"]</div>\n<!-- /wp:contact-form-7/contact-form-selector -->",
			$count
		);

		$this->assertSame( 2, $count );
		$this->assertSame(
			"<!-- wp:vuloform/form {\"formId\":7,\"align\":\"wide\"} /-->\n"
			. "<!-- wp:wpforms/form-selector {\"formId\":\"99\"} /-->\n"
			. '<!-- wp:vuloform/form {"formId":3} /-->',
			$content,
			'A form that was not migrated must keep its original block.'
		);
	}
}
