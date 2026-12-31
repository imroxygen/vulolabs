<?php
/**
 * FluentFormsMigrator class file.
 *
 * @package VuloForm
 */

namespace VuloForm\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Imports forms from Fluent Forms, through its own `wpFluent()` query builder rather than its
 * internal model classes. `fluentform_forms.form_fields` holds a JSON-encoded field list (keyed by
 * `element` type, column containers nesting more); `fluentform_form_meta` holds notifications and
 * formSettings. Shapes checked against Fluent Forms 7.0.1. A notification routed by the answers is
 * reported instead of guessed at. Safe to re-run.
 */
class FluentFormsMigrator extends AbstractMigrator {

	const TABLE_FORMS = 'fluentform_forms';
	const TABLE_META  = 'fluentform_form_meta';

	/**
	 * Fluent Forms `element` type => VuloForm field type. Unmapped types are reported, not guessed
	 * at - see migrate_field().
	 *
	 * @var array<string, string>
	 */
	private const FIELD_TYPE_MAP = array(
		'input_text'          => 'text',
		'textarea'            => 'textarea',
		'input_email'         => 'email',
		'phone'               => 'phone',
		'input_number'        => 'number',
		'select'              => 'select',
		'input_radio'         => 'radio',
		'input_checkbox'      => 'checkboxes',
		'input_hidden'        => 'hidden',
		'input_date'          => 'date',
		'date_time'           => 'date',
		'input_file'          => 'file',
		'custom_html'         => 'html',
		'gdpr_agreement'      => 'consent',
		'terms_and_condition' => 'consent',
		'input_url'           => 'url',
		'input_password'      => 'password',
		'rich_text_input'     => 'textarea',
		'rangeslider'         => 'number',
		'input_name'          => 'name',
		'address'             => 'address',
		'section_break'       => 'heading',
	);

	/**
	 * Sub-fields of Fluent Forms' compound fields => VuloForm parts.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const PARTS = array(
		'name'    => array(
			'first_name' => 'first',
			'last_name'  => 'last',
		),
		'address' => array(
			'address_line_1' => 'line1',
			'address_line_2' => 'line2',
			'city'           => 'city',
			'state'          => 'state',
			'zip'            => 'zip',
			'country'        => 'country',
		),
	);

	/**
	 * Fluent Forms elements that are layout-only or non-data (not fields, no error reported).
	 *
	 * @var string[]
	 */
	private const IGNORED_TYPES = array( 'form_step', 'recaptcha', 'hcaptcha', 'turnstile', 'custom_submit_button' );

	/**
	 * @inheritDoc
	 */
	public function get_id(): string {
		return 'fluentforms';
	}

	/**
	 * @inheritDoc
	 */
	public function plugin_files(): array {
		return array( 'fluentform/fluentform.php', 'fluentformpro/fluentformpro.php' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return __( 'Fluent Forms', 'vuloform' );
	}

	/**
	 * @inheritDoc
	 */
	protected function is_active() {
		return function_exists( 'wpFluent' );
	}

	/**
	 * @inheritDoc
	 */
	protected function shortcode_tags() {
		// Fluent Forms' embed shortcode is `[fluentform id="123"]`.
		return array( 'fluentform' );
	}

	/**
	 * @inheritDoc
	 */
	protected function embed_blocks() {
		return array(
			'fluentfom/guten-block' => array( 'formId' ),
		);
	}

	/**
	 * @inheritDoc
	 */
	public function list_available(): array {
		if ( ! $this->is_active() ) {
			return array();
		}

		// get() returns a Collection object, not a plain array - iterate it directly.
		$forms = wpFluent()->table( self::TABLE_FORMS )->get();

		$available = array();

		foreach ( $forms as $form ) {
			$form = (object) $form;

			if ( 'trashed' === ( $form->status ?? '' ) ) {
				continue;
			}

			$available[] = array(
				'source_id'        => (int) $form->id,
				'title'            => ! empty( ( $form->title ?? '' ) ) ? (string) $form->title : __( '(untitled form)', 'vuloform' ),
				'status'           => 'draft' === ( $form->status ?? '' ) ? 'draft' : 'publish',
				'field_count'      => count( $this->decode_fields( (string) ( $form->form_fields ?? '' ) ) ),
				'already_migrated' => null !== self::map_get( $this->get_id(), (int) $form->id ),
			);
		}

		return $available;
	}

	/**
	 * @param int|string $form_id          Fluent Forms form id.
	 * @param int|null   $existing_form_id A VuloForm form already created for this source form, if any.
	 * @param string[]   $errors           Compatibility notes, by reference.
	 * @return int VuloForm form id, or 0 on failure.
	 */
	protected function migrate_one( $form_id, ?int $existing_form_id, array &$errors ) {
		$form_id = (int) $form_id;
		$form    = wpFluent()->table( self::TABLE_FORMS )->find( $form_id );

		if ( ! $form ) {
			$errors[] = sprintf(
				/* translators: %d: Fluent Forms form id. */
				__( 'Fluent Forms form #%d could not be read.', 'vuloform' ),
				$form_id
			);

			return 0;
		}

		$title  = ! empty( ( $form->title ?? '' ) ) ? (string) $form->title : __( 'Untitled form', 'vuloform' );
		$fields = array();

		foreach ( $this->decode_fields( (string) ( $form->form_fields ?? '' ) ) as $raw_field ) {
			$field = $this->migrate_field( $raw_field, $errors, (string) $title );

			if ( $field ) {
				$fields[] = $field;
			}
		}

		$placeholders = self::assign_keys( $fields );
		$schema       = array(
			'fields'   => $fields,
			'settings' => $this->migrate_settings( $form_id, $placeholders, (string) $title, $errors ),
		);

		$status = 'draft' === ( $form->status ?? '' ) ? 'draft' : 'published';

		if ( $existing_form_id ) {
			$updated = VuloForm()->forms->update(
				$existing_form_id,
				array(
					'title'  => $title,
					'schema' => $schema,
					'status' => $status,
				)
			);

			return $updated ? $existing_form_id : 0;
		}

		return (int) VuloForm()->forms->create( $title, $schema, $status );
	}

	/**
	 * @param string $form_fields The `fluentform_forms.form_fields` JSON column.
	 * @return array<int, array> Every field object under the decoded `fields` key.
	 */
	private function decode_fields( string $form_fields ): array {
		$data = json_decode( $form_fields, true );

		return is_array( $data ) ? self::flatten( (array) ( $data['fields'] ?? array() ) ) : array();
	}

	/**
	 * Lifts the fields out of column containers, in reading order, each with the width of its column.
	 *
	 * @param array $raw_fields Top-level Fluent Forms field objects.
	 * @return array<int, array> Field objects, a field from a column carrying `_vf_width`.
	 */
	private static function flatten( array $raw_fields ): array {
		$flat = array();

		foreach ( $raw_fields as $raw ) {
			if ( ! is_array( $raw ) ) {
				continue;
			}

			if ( 'container' !== ( $raw['element'] ?? '' ) ) {
				$flat[] = $raw;
				continue;
			}

			$columns = array_values( (array) ( $raw['columns'] ?? array() ) );

			foreach ( $columns as $column ) {
				$width = (float) ( $column['width'] ?? 0 );
				$width = $width > 0 ? $width : 100 / max( 1, count( $columns ) );

				foreach ( self::flatten( (array) ( $column['fields'] ?? array() ) ) as $child ) {
					// The VuloForm width nearest the column's: 100, 66, 50 or 33.
					$child['_vf_width'] = $width >= 83 ? 100 : ( $width >= 58 ? 66 : ( $width >= 42 ? 50 : 33 ) );
					$flat[]             = $child;
				}
			}
		}

		return $flat;
	}

	/**
	 * @param array    $raw    One Fluent Forms field object (decoded from JSON).
	 * @param string[] $errors Compatibility notes, by reference.
	 * @param string   $title  Source form title, for error messages.
	 * @return array|null A VuloForm field, or null when the type has no equivalent or isn't a field.
	 */
	private function migrate_field( array $raw, array &$errors, string $title ): ?array {
		$element = (string) ( $raw['element'] ?? '' );

		if ( in_array( $element, self::IGNORED_TYPES, true ) ) {
			return null;
		}

		$type = self::FIELD_TYPE_MAP[ $element ] ?? null;

		$settings = (array) ( $raw['settings'] ?? array() );
		// A field can leave its public label empty and keep only the one the entries screen shows.
		$label = (string) ( ( $settings['label'] ?? '' ) ?: ( $settings['admin_field_label'] ?? '' ) ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found

		if ( null === $type ) {
			$errors[] = sprintf(
				/* translators: 1: form title, 2: Fluent Forms field type. */
				__( '"%1$s": the "%2$s" field type is not supported yet and was skipped.', 'vuloform' ),
				$title,
				! empty( $element ) ? $element : __( '(unknown)', 'vuloform' )
			);

			return null;
		}

		$attributes = (array) ( $raw['attributes'] ?? array() );
		$name       = (string) ( $attributes['name'] ?? $element );
		$required   = (bool) ( $settings['validation_rules']['required']['value'] ?? false );

		$field = array(
			'id'          => 'f_flf' . sanitize_key( $name ),
			'key'         => $name,
			'source_ref'  => array( $name ),
			'type'        => $type,
			'label'       => $label,
			'description' => (string) ( $settings['help_message'] ?? '' ),
			'placeholder' => (string) ( $attributes['placeholder'] ?? $settings['placeholder'] ?? '' ),
			'required'    => $required,
			'default'     => (string) ( $attributes['value'] ?? $settings['value'] ?? '' ),
			'width'       => (int) ( $raw['_vf_width'] ?? 100 ),
		);

		if ( isset( self::PARTS[ $type ] ) ) {
			$this->migrate_parts( $field, $raw, $errors, $title );
		}

		if ( 'heading' === $type ) {
			$field['description'] = wp_strip_all_tags( (string) ( $settings['description'] ?? '' ) );
		}

		if ( 'number' === $type && 'rangeslider' === $element ) {
			$errors[] = sprintf(
				/* translators: 1: form title, 2: field label. */
				__( '"%1$s": the slider control on "%2$s" is not available in VuloForm; it migrated as a plain number field.', 'vuloform' ),
				$title,
				$label
			);
		}

		if ( in_array( $type, array( 'select', 'radio', 'checkboxes' ), true ) ) {
			$field['options'] = array();

			// Fluent Forms has used both a flat `{value: label}` map and an `advancedOptions` list
			// of `{label, value}` across versions - both are read defensively here.
			$advanced = (array) ( $raw['advancedOptions'] ?? array() );

			if ( $advanced ) {
				foreach ( $advanced as $option ) {
					$option_label = (string) ( is_array( $option ) ? ( $option['label'] ?? '' ) : '' );
					$option_value = (string) ( is_array( $option ) ? ( $option['value'] ?? '' ) : '' );

					if ( ! empty( $option_label ) ) {
						$field['options'][] = array(
							'label' => $option_label,
							'value' => ! empty( $option_value ) ? $option_value : $option_label,
						);
					}
				}
			} else {
				foreach ( (array) ( $raw['options'] ?? array() ) as $value => $option_label ) {
					$option_label = (string) $option_label;

					if ( ! empty( $option_label ) ) {
						$field['options'][] = array(
							'label' => $option_label,
							'value' => (string) $value,
						);
					}
				}
			}
		}

		if ( 'consent' === $type ) {
			$text                  = (string) ( $settings['tnc_html'] ?? '' );
			$field['consent_text'] = ! empty( $text ) ? $text : ( ! empty( $label ) ? $label : __( 'I agree', 'vuloform' ) );
		}

		if ( 'html' === $type ) {
			$field['content'] = (string) ( $settings['html_codes'] ?? '' );
		}

		return $field;
	}

	/**
	 * A name or address field: the parts switched on in Fluent Forms, its label, and whether any
	 * part is required.
	 *
	 * @param array    $field  VuloForm field, updated in place.
	 * @param array    $raw    The Fluent Forms field object.
	 * @param string[] $errors Compatibility notes, by reference.
	 * @param string   $title  Source form title, for compatibility notes.
	 * @return void
	 */
	private function migrate_parts( array &$field, array $raw, array &$errors, string $title ): void {
		$settings = (array) ( $raw['settings'] ?? array() );
		$parts    = array();
		$required = false;
		$name     = (string) ( $raw['attributes']['name'] ?? '' );

		foreach ( (array) ( $raw['fields'] ?? array() ) as $sub_name => $sub ) {
			if ( ! is_array( $sub ) || empty( $sub['settings']['visible'] ) ) {
				continue;
			}

			$field['source_ref'][] = $name . '.' . $sub_name;

			if ( ! isset( self::PARTS[ $field['type'] ][ $sub_name ] ) ) {
				$errors[] = sprintf(
					/* translators: 1: form title, 2: sub-field label. */
					__( '"%1$s": VuloForm has no "%2$s" part, so it was left out of the migrated field.', 'vuloform' ),
					$title,
					(string) ( $sub['settings']['label'] ?? $sub_name )
				);
				continue;
			}

			$parts[]  = self::PARTS[ $field['type'] ][ $sub_name ];
			$required = $required || ! empty( $sub['settings']['validation_rules']['required']['value'] );
		}

		$field['parts']    = $parts;
		$field['required'] = $field['required'] || $required;
	}

	/**
	 * @param int                   $form_id      Fluent Forms form id.
	 * @param array<string, string> $placeholders Field name => VuloForm placeholder.
	 * @param string                $title        Source form title, for compatibility notes.
	 * @param string[]              $errors       Compatibility notes, by reference.
	 * @return array A VuloForm `settings` object (Schema::sanitize() rebuilds/validates it on save).
	 */
	private function migrate_settings( int $form_id, array $placeholders, string $title, array &$errors ): array {
		$out = array();

		$form_settings = $this->get_meta_value( $form_id, 'formSettings' );
		$confirmation  = (array) ( $form_settings['confirmation'] ?? array() );

		if ( $confirmation ) {
			$redirect_to = (string) ( $confirmation['redirectTo'] ?? '' );
			$is_redirect = in_array( $redirect_to, array( 'customUrl', 'customPage' ), true );

			$out['confirmation'] = array(
				'type'         => $is_redirect ? 'redirect' : 'message',
				'message'      => (string) ( $confirmation['messageToShow'] ?? '' ),
				'redirect_url' => (string) ( $confirmation['customUrl'] ?? '' ),
			);
		}

		$unknown = array();
		$known   = array(
			'wp.admin_email'                 => '{admin_email}',
			'admin_email'                    => '{admin_email}',
			'wp.site_title'                  => '{site_name}',
			'wp.site_url'                    => '{site_url}',
			'form_title'                     => '{form_title}',
			'all_data'                       => '{all_fields}',
			'all_data_without_hidden_fields' => '{all_fields}',
		);

		foreach ( $placeholders as $name => $placeholder ) {
			$known[ 'inputs.' . $name ] = $placeholder;
		}

		$convert = self::converter( '/\{([a-z_]+(?:\.[a-zA-Z0-9_.-]+)?)\}/', $known, $unknown );

		foreach ( $this->get_meta_values( $form_id, 'notifications' ) as $index => $notification ) {
			$send_to = (array) ( $notification['sendTo'] ?? array() );
			$name    = (string) ( $notification['name'] ?? '' );

			if ( 'email' === ( $send_to['type'] ?? 'email' ) ) {
				$to = $convert( $send_to['email'] ?? '' );
			} elseif ( 'field' === $send_to['type'] && isset( $placeholders[ (string) ( $send_to['field'] ?? '' ) ] ) ) {
				$to = $placeholders[ (string) $send_to['field'] ];
			} else {
				self::report_routed( $title, $name, $errors );
				continue;
			}

			$out['notifications'][] = self::email_notification(
				'flf_notification_' . $index,
				$name,
				! empty( $notification['enabled'] ),
				array(
					'to'       => $to,
					'subject'  => $convert( $notification['subject'] ?? '' ),
					'message'  => $convert( $notification['message'] ?? '' ),
					'reply_to' => $convert( $notification['replyTo'] ?? '' ),
				),
				$placeholders
			);
		}

		self::report_placeholders( $title, $unknown, $errors );

		return $out;
	}

	/**
	 * Every value stored under one meta key: Fluent Forms keeps one row per notification.
	 *
	 * @param int    $form_id  Fluent Forms form id.
	 * @param string $meta_key Meta key.
	 * @return array<int, array> Decoded values.
	 */
	private function get_meta_values( int $form_id, string $meta_key ): array {
		$values = array();
		$rows   = wpFluent()->table( self::TABLE_META )
			->where( 'form_id', $form_id )
			->where( 'meta_key', $meta_key )
			->get();

		foreach ( $rows as $row ) {
			$value = (string) ( $row->value ?? '' );
			$data  = json_decode( $value, true );
			$data  = is_array( $data ) ? $data : maybe_unserialize( $value );

			if ( is_array( $data ) ) {
				$values[] = $data;
			}
		}

		return $values;
	}

	/**
	 * @param int    $form_id  Fluent Forms form id.
	 * @param string $meta_key One of `fluentform_form_meta`'s own meta keys.
	 * @return array Decoded meta value, or an empty array when absent or not valid JSON.
	 */
	private function get_meta_value( int $form_id, string $meta_key ): array {
		return $this->get_meta_values( $form_id, $meta_key )[0] ?? array();
	}
}
