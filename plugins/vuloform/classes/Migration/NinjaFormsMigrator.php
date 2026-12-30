<?php
/**
 * NinjaFormsMigrator class file.
 *
 * @package VuloForm
 */

namespace VuloForm\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Imports forms from Ninja Forms, through its own extension API rather than querying its `nf3_*`
 * tables directly: `Ninja_Forms()->form( $id )->get()` gives the form's settings, and the factory's
 * `->get_fields()` and `->get_actions()` its fields and actions. Safe to re-run, like the other
 * migrators.
 */
class NinjaFormsMigrator extends AbstractMigrator {

	/**
	 * Ninja Forms field type => VuloForm field type. `submit`/`recaptcha`/`hcaptcha` are skipped
	 * outright - see migrate_field(). Unmapped types are reported, not guessed at.
	 *
	 * @var array<string, string>
	 */
	private const FIELD_TYPE_MAP = array(
		'textbox'      => 'text',
		'textarea'     => 'textarea',
		'email'        => 'email',
		'phone'        => 'phone',
		'url'          => 'url',
		'number'       => 'number',
		'hidden'       => 'hidden',
		'html'         => 'html',
		'date'         => 'date',
		'file_upload'  => 'file',
		'listselect'   => 'select',
		'listcheckbox' => 'checkboxes',
		'radio'        => 'radio',
		// A plain Ninja Forms checkbox is a single on/off control with its own label - the same
		// widget shape as VuloForm's 'consent' field, so it migrates there rather than being dropped.
		'checkbox'     => 'consent',
		'firstname'    => 'text',
		'lastname'     => 'text',
	);

	/**
	 * Field types that are never a migratable field (no error reported for these).
	 *
	 * @var string[]
	 */
	private const IGNORED_TYPES = array( 'submit', 'recaptcha', 'hcaptcha' );

	/**
	 * @inheritDoc
	 */
	public function get_id(): string {
		return 'ninja-forms';
	}

	/**
	 * @inheritDoc
	 */
	public function plugin_files(): array {
		return array( 'ninja-forms/ninja-forms.php' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return __( 'Ninja Forms', 'vuloform' );
	}

	/**
	 * @inheritDoc
	 */
	protected function is_active() {
		return function_exists( 'Ninja_Forms' );
	}

	/**
	 * @inheritDoc
	 */
	protected function shortcode_tags() {
		// `[ninja_form id=123]`, with the two aliases Ninja Forms also registers.
		return array( 'ninja_form', 'ninja_forms', 'ninja_forms_display_form' );
	}

	/**
	 * @inheritDoc
	 */
	protected function embed_blocks() {
		return array(
			'ninja-forms/form' => array( 'formID' ),
		);
	}

	/**
	 * @inheritDoc
	 */
	public function list_available(): array {
		if ( ! $this->is_active() ) {
			return array();
		}

		$available = array();

		foreach ( Ninja_Forms()->form()->get_forms() as $form ) {
			$form_id = $form->get_id();
			$title   = (string) $form->get_setting( 'title' );

			// get_forms() rows have no get_fields() of their own - fetch it from the full form.
			$available[] = array(
				'source_id'        => $form_id,
				'title'            => ! empty( $title ) ? $title : __( '(untitled form)', 'vuloform' ),
				'status'           => 'publish',
				'field_count'      => count( Ninja_Forms()->form( $form_id )->get_fields() ),
				'already_migrated' => null !== self::map_get( $this->get_id(), $form_id ),
			);
		}

		return $available;
	}

	/**
	 * @param int|string $form_id          Ninja Forms form id.
	 * @param int|null   $existing_form_id A VuloForm form already created for this source form, if any.
	 * @param string[]   $errors           Compatibility notes, by reference.
	 * @return int VuloForm form id, or 0 on failure.
	 */
	protected function migrate_one( $form_id, ?int $existing_form_id, array &$errors ) {
		$form_id = (int) $form_id;
		$factory = Ninja_Forms()->form( $form_id );
		$form    = $factory->get();

		if ( ! $form ) {
			$errors[] = sprintf(
				/* translators: %d: Ninja Forms form id. */
				__( 'Ninja Forms form #%d could not be read.', 'vuloform' ),
				$form_id
			);

			return 0;
		}

		$title  = (string) $form->get_setting( 'title' );
		$title  = ! empty( $title ) ? $title : __( 'Untitled form', 'vuloform' );
		$fields = array();

		foreach ( $factory->get_fields() as $raw_field ) {
			$field = $this->migrate_field( $raw_field, $errors, $title );

			if ( $field ) {
				$fields[] = $field;
			}
		}

		$placeholders = self::assign_keys( $fields );
		$schema       = array(
			'fields'   => $fields,
			'settings' => $this->migrate_settings( $factory->get_actions(), $placeholders, $title, $errors ),
		);

		if ( $existing_form_id ) {
			$updated = VuloForm()->forms->update(
				$existing_form_id,
				array(
					'title'  => $title,
					'schema' => $schema,
					'status' => 'published',
				)
			);

			return $updated ? $existing_form_id : 0;
		}

		return (int) VuloForm()->forms->create( $title, $schema, 'published' );
	}

	/**
	 * @param \NF_Database_Models_Field $raw    One Ninja Forms field.
	 * @param string[]                  $errors Compatibility notes, by reference.
	 * @param string                    $title  Source form title, for error messages.
	 * @return array|null A VuloForm field, or null when the type has no equivalent or isn't a field.
	 */
	private function migrate_field( $raw, array &$errors, string $title ): ?array {
		$nf_type = (string) $raw->get_setting( 'type' );

		if ( in_array( $nf_type, self::IGNORED_TYPES, true ) ) {
			return null;
		}

		$type  = self::FIELD_TYPE_MAP[ $nf_type ] ?? null;
		$label = (string) $raw->get_setting( 'label' );

		if ( null === $type ) {
			$errors[] = sprintf(
				/* translators: 1: form title, 2: Ninja Forms field type. */
				__( '"%1$s": the "%2$s" field type is not supported yet and was skipped.', 'vuloform' ),
				$title,
				$nf_type
			);

			return null;
		}

		$key = (string) $raw->get_setting( 'key' );

		$field = array(
			'id'          => 'f_nf' . sanitize_key( ! empty( $key ) ? $key : (string) $raw->get_id() ),
			'key'         => $key,
			'source_ref'  => $key,
			'type'        => $type,
			'label'       => $label,
			'description' => (string) $raw->get_setting( 'desc_text' ),
			'placeholder' => (string) $raw->get_setting( 'placeholder' ),
			'required'    => (bool) $raw->get_setting( 'required' ),
			'default'     => (string) $raw->get_setting( 'default' ),
		);

		if ( in_array( $type, array( 'select', 'radio', 'checkboxes' ), true ) ) {
			$field['options'] = array();

			foreach ( (array) $raw->get_setting( 'options' ) as $option ) {
				$option_label = (string) ( is_array( $option ) ? ( $option['label'] ?? '' ) : '' );
				$option_value = (string) ( is_array( $option ) ? ( $option['value'] ?? '' ) : '' );

				if ( ! empty( $option_label ) ) {
					$field['options'][] = array(
						'label' => $option_label,
						'value' => ! empty( $option_value ) ? $option_value : $option_label,
					);
				}
			}
		}

		if ( 'consent' === $type ) {
			$field['consent_text'] = ! empty( $label ) ? $label : __( 'I agree', 'vuloform' );
		}

		if ( 'html' === $type ) {
			$field['content'] = (string) $raw->get_setting( 'default_value' );
		}

		return $field;
	}

	/**
	 * @param array                 $actions      The form's actions, from `form( $id )->get_actions()`.
	 * @param array<string, string> $placeholders Field key => VuloForm placeholder.
	 * @param string                $title        Source form title, for compatibility notes.
	 * @param string[]              $errors       Compatibility notes, by reference.
	 * @return array A VuloForm `settings` object (Schema::sanitize() rebuilds/validates it on save).
	 */
	private function migrate_settings( array $actions, array $placeholders, string $title, array &$errors ): array {
		$out     = array();
		$unknown = array();
		$known   = array();

		foreach ( $placeholders as $key => $placeholder ) {
			$known[ 'field:' . $key ] = $placeholder;
		}

		$known += array(
			'system:admin_email' => '{admin_email}',
			'wp:admin_email'     => '{admin_email}',
			'wp:site_title'      => '{site_name}',
			'wp:site_url'        => '{site_url}',
			'form:title'         => '{form_title}',
			'all_fields_table'   => '{all_fields}',
			'all_fields'         => '{all_fields}',
			'fields_table'       => '{all_fields}',
		);

		$convert = self::converter( '/\{([a-z_]+(?::[a-z0-9_-]+)?)\}/i', $known, $unknown );

		foreach ( array_values( $actions ) as $index => $action ) {
			$action_type = (string) $action->get_setting( 'type' );
			$active      = $action->get_setting( 'active' );

			if ( 'email' === $action_type ) {
				$out['notifications'][] = self::email_notification(
					'nf_notification_' . $index,
					(string) $action->get_setting( 'label' ),
					null === $active || '' === $active || (bool) $active,
					array(
						'to'       => $convert( $action->get_setting( 'to' ) ),
						'subject'  => $convert( $action->get_setting( 'email_subject' ) ),
						'message'  => $convert( $action->get_setting( 'email_message' ) ),
						'reply_to' => $convert( $action->get_setting( 'reply_to' ) ),
					),
					$placeholders
				);
			} elseif ( 'redirect' === $action_type ) {
				$out['confirmation'] = array(
					'type'         => 'redirect',
					'message'      => '',
					'redirect_url' => (string) $action->get_setting( 'redirect_url' ),
				);
			} elseif ( 'successmessage' === $action_type && empty( $out['confirmation'] ) ) {
				$out['confirmation'] = array(
					'type'         => 'message',
					'message'      => $convert( $action->get_setting( 'success_msg' ) ),
					'redirect_url' => '',
				);
			} elseif ( 'save' !== $action_type && ! empty( $action_type ) ) {
				$errors[] = sprintf(
					/* translators: 1: form title, 2: Ninja Forms action type. */
					__( '"%1$s": the "%2$s" action is not supported yet and was skipped.', 'vuloform' ),
					$title,
					$action_type
				);
			}
		}

		self::report_placeholders( $title, $unknown, $errors );

		return $out;
	}
}
