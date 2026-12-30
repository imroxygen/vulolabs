<?php
/**
 * FormidableMigrator class file.
 *
 * @package VuloForm
 */

namespace VuloForm\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Imports forms from Formidable Forms, via its public API (`FrmForm::getAll()`,
 * `FrmField::get_all_for_form()`) rather than querying its `frm_forms`/`frm_fields` tables directly.
 * Notifications come from `FrmFormAction` when present; otherwise they're reported, not guessed at.
 * Safe to re-run, like the other migrators.
 */
class FormidableMigrator extends AbstractMigrator {

	/**
	 * Formidable field type => VuloForm field type. `captcha` is skipped outright; unmapped types
	 * are reported, not guessed at - see migrate_field().
	 *
	 * @var array<string, string>
	 */
	private const FIELD_TYPE_MAP = array(
		'text'     => 'text',
		'textarea' => 'textarea',
		'email'    => 'email',
		'url'      => 'url',
		'phone'    => 'phone',
		'number'   => 'number',
		'select'   => 'select',
		'radio'    => 'radio',
		'checkbox' => 'checkboxes',
		'hidden'   => 'hidden',
		'date'     => 'date',
		'time'     => 'time',
		'file'     => 'file',
		'html'     => 'html',
		'divider'  => 'divider',
	);

	/**
	 * Field types that are never a migratable field (no error reported for these).
	 *
	 * @var string[]
	 */
	private const IGNORED_TYPES = array( 'captcha' );

	/**
	 * @inheritDoc
	 */
	public function get_id(): string {
		return 'formidable';
	}

	/**
	 * @inheritDoc
	 */
	public function plugin_files(): array {
		return array( 'formidable/formidable.php', 'formidable-pro/formidable-pro.php' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return __( 'Formidable Forms', 'vuloform' );
	}

	/**
	 * @inheritDoc
	 */
	protected function is_active() {
		return class_exists( 'FrmForm' ) && class_exists( 'FrmField' );
	}

	/**
	 * @inheritDoc
	 */
	protected function shortcode_tags() {
		// Formidable's embed shortcode is `[formidable id="123"]` (also aliased `[display-frm-data]`
		// for views, which isn't a form embed and is left untouched).
		return array( 'formidable' );
	}

	/**
	 * @inheritDoc
	 */
	protected function embed_blocks() {
		return array(
			'formidable/simple-form' => array( 'formId' ),
		);
	}

	/**
	 * `[formidable key="contact"]` is as valid as `[formidable id="2"]`.
	 *
	 * @inheritDoc
	 */
	protected function shortcode_id_attrs() {
		return array( 'id', 'key' );
	}

	/**
	 * A form's key, which the shortcode accepts in place of its id.
	 *
	 * @param int|string $source_id Source form id.
	 * @return string[]
	 */
	protected function reference_aliases( $source_id ) {
		if ( ! class_exists( 'FrmForm' ) ) {
			return array();
		}

		$form = \FrmForm::getOne( (int) $source_id );

		return is_object( $form ) && ! empty( $form->form_key ) ? array( (string) $form->form_key ) : array();
	}

	/**
	 * @inheritDoc
	 */
	public function list_available(): array {
		if ( ! $this->is_active() ) {
			return array();
		}

		$available = array();

		foreach ( \FrmForm::getAll() as $form ) {
			if ( ! empty( $form->is_template ) || 'trash' === ( $form->status ?? '' ) ) {
				continue;
			}

			$form_id = (int) $form->id;

			$available[] = array(
				'source_id'        => $form_id,
				'title'            => $form->name ? $form->name : __( '(untitled form)', 'vuloform' ),
				'status'           => 'draft' === ( $form->status ?? '' ) ? 'draft' : 'publish',
				'field_count'      => count( \FrmField::get_all_for_form( $form_id ) ),
				'already_migrated' => null !== self::map_get( $this->get_id(), $form_id ),
			);
		}

		return $available;
	}

	/**
	 * @param int|string $form_id          Formidable form id.
	 * @param int|null   $existing_form_id A VuloForm form already created for this source form, if any.
	 * @param string[]   $errors           Compatibility notes, by reference.
	 * @return int VuloForm form id, or 0 on failure.
	 */
	protected function migrate_one( $form_id, ?int $existing_form_id, array &$errors ) {
		$form_id = (int) $form_id;
		$form    = \FrmForm::getOne( $form_id );

		if ( ! $form ) {
			$errors[] = sprintf(
				/* translators: %d: Formidable form id. */
				__( 'Formidable form #%d could not be read.', 'vuloform' ),
				$form_id
			);

			return 0;
		}

		$title  = $form->name ? $form->name : __( 'Untitled form', 'vuloform' );
		$fields = array();

		foreach ( \FrmField::get_all_for_form( $form_id ) as $raw_field ) {
			$field = $this->migrate_field( $raw_field, $errors, (string) $title );

			if ( $field ) {
				$fields[] = $field;
			}
		}

		$placeholders = self::assign_keys( $fields );
		$schema       = array(
			'fields'   => $fields,
			'settings' => $this->migrate_settings( $form_id, (array) ( $form->options ?? array() ), $placeholders, (string) $title, $errors ),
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
	 * @param object   $raw    One Formidable field, as returned by FrmField::get_all_for_form().
	 * @param string[] $errors Compatibility notes, by reference.
	 * @param string   $title  Source form title, for error messages.
	 * @return array|null A VuloForm field, or null when the type has no equivalent or isn't a field.
	 */
	private function migrate_field( $raw, array &$errors, string $title ): ?array {
		$frm_type = (string) $raw->type;

		if ( in_array( $frm_type, self::IGNORED_TYPES, true ) ) {
			return null;
		}

		$type = self::FIELD_TYPE_MAP[ $frm_type ] ?? null;

		if ( null === $type ) {
			$errors[] = sprintf(
				/* translators: 1: form title, 2: Formidable field type. */
				__( '"%1$s": the "%2$s" field type is not supported yet and was skipped.', 'vuloform' ),
				$title,
				$frm_type
			);

			return null;
		}

		$options = (array) ( $raw->field_options ?? array() );
		$label   = (string) $raw->name;

		$field = array(
			'id'          => 'f_frd' . sanitize_key( (string) $raw->field_key ),
			'source_ref'  => array( (string) $raw->id, (string) $raw->field_key ),
			'type'        => $type,
			'label'       => $label,
			'description' => (string) $raw->description,
			'placeholder' => (string) ( $options['placeholder'] ?? '' ),
			// Formidable keeps these on the field itself, not in its field_options.
			'required'    => ! empty( $raw->required ),
			'default'     => (string) $raw->default_value,
		);

		if ( in_array( $type, array( 'select', 'radio', 'checkboxes' ), true ) ) {
			$field['options'] = array();

			foreach ( (array) ( $raw->options ?? ( $options['options'] ?? array() ) ) as $option ) {
				$option_label = (string) ( is_array( $option ) ? ( $option['label'] ?? '' ) : $option );
				$option_value = (string) ( is_array( $option ) ? ( $option['value'] ?? $option_label ) : $option_label );

				if ( ! empty( $option_label ) ) {
					$field['options'][] = array(
						'label' => $option_label,
						'value' => $option_value,
					);
				}
			}
		}

		if ( 'html' === $type ) {
			$field['content'] = (string) ( $options['custom_html'] ?? $raw->description );
		}

		return $field;
	}

	/**
	 * @param int                   $form_id Formidable form id.
	 * @param array                 $options      Form's `options` array.
	 * @param array<string, string> $placeholders Field id or key => VuloForm placeholder.
	 * @param string                $title        Source form title, for compatibility notes.
	 * @param string[]              $errors       Compatibility notes, by reference.
	 * @return array A VuloForm `settings` object (Schema::sanitize() rebuilds/validates it on save).
	 */
	private function migrate_settings( int $form_id, array $options, array $placeholders, string $title, array &$errors ): array {
		$out     = array();
		$unknown = array();
		// Formidable's shortcodes: `[25]` or `[field_key]` for a field, `[admin_email]` and the like.
		$known   = $placeholders + array(
			'admin_email'     => '{admin_email}',
			'sitename'        => '{site_name}',
			'siteurl'         => '{site_url}',
			'form_name'       => '{form_title}',
			'default-message' => '{all_fields}',
		);
		$convert = self::converter( '/\[([a-zA-Z0-9_-]+)\]/', $known, $unknown );

		$success_action = (string) ( $options['success_action'] ?? 'message' );

		if ( 'redirect' === $success_action && ! empty( $options['success_url'] ) ) {
			$out['confirmation'] = array(
				'type'         => 'redirect',
				'message'      => '',
				'redirect_url' => (string) $options['success_url'],
			);
		} elseif ( ! empty( $options['success_msg'] ) ) {
			$out['confirmation'] = array(
				'type'         => 'message',
				'message'      => $convert( $options['success_msg'] ),
				'redirect_url' => '',
			);
		}

		if ( class_exists( '\FrmFormAction' ) && method_exists( '\FrmFormAction', 'get_action_for_form' ) ) {
			$actions = \FrmFormAction::get_action_for_form( $form_id, 'email' );

			foreach ( (array) $actions as $index => $action ) {
				$settings = (array) ( $action->post_content ?? array() );

				$out['notifications'][] = self::email_notification(
					'frd_notification_' . $index,
					(string) ( $action->post_title ?? '' ),
					'publish' === ( $action->post_status ?? 'publish' ),
					array(
						'to'       => $convert( $settings['email_to'] ?? '' ),
						'subject'  => $convert( $settings['email_subject'] ?? '' ),
						'message'  => $convert( $settings['email_message'] ?? '' ),
						'reply_to' => $convert( $settings['reply_to'] ?? '' ),
					),
					$placeholders
				);
			}

			self::report_placeholders( $title, $unknown, $errors );
		} else {
			$errors[] = sprintf(
				/* translators: %s: form title. */
				__( '"%s": email notifications could not be read from this Formidable version and were not migrated; add them again under this form\'s Notifications tab.', 'vuloform' ),
				$title
			);
		}

		return $out;
	}
}
