<?php
/**
 * WpFormsMigrator class file.
 *
 * @package VuloForm
 */

namespace VuloForm\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Imports forms from WPForms (Lite or Pro). A form is a `wpforms` post; its definition is JSON in
 * `post_content` (`wpforms_decode()`), shaped `{fields, settings, meta}`. Only the form definition
 * migrates, never entries/submissions. Safe to re-run, like the other migrators.
 */
class WpFormsMigrator extends AbstractMigrator {

	const POST_TYPE = 'wpforms';

	/**
	 * WPForms field type => VuloForm field type, for every type WPForms Lite's own `includes/fields/`
	 * folder defines. Types with no VuloForm equivalent (currently none in Lite) are reported, not
	 * dropped - see migrate_field().
	 *
	 * @var array<string, string>
	 */
	private const FIELD_TYPE_MAP = array(
		'text'                 => 'text',
		'textarea'             => 'textarea',
		'email'                => 'email',
		'number'               => 'number',
		'number-slider'        => 'number',
		'select'               => 'select',
		'radio'                => 'radio',
		'checkbox'             => 'checkboxes',
		'gdpr-checkbox'        => 'consent',
		'name'                 => 'name',
		'internal-information' => 'html',
	);

	/**
	 * @inheritDoc
	 */
	public function get_id(): string {
		return 'wpforms';
	}

	/**
	 * @inheritDoc
	 */
	public function plugin_files(): array {
		return array( 'wpforms-lite/wpforms.php', 'wpforms/wpforms.php' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return __( 'WPForms', 'vuloform' );
	}

	/**
	 * @inheritDoc
	 */
	protected function is_active() {
		return post_type_exists( self::POST_TYPE );
	}

	/**
	 * @inheritDoc
	 */
	protected function shortcode_tags() {
		return array( 'wpforms' );
	}

	/**
	 * @inheritDoc
	 */
	protected function embed_blocks() {
		return array(
			'wpforms/form-selector' => array( 'formId' ),
		);
	}

	/**
	 * @inheritDoc
	 */
	public function list_available(): array {
		if ( ! $this->is_active() ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$available = array();

		foreach ( $posts as $post ) {
			$data = $this->decode( $post->post_content );

			$available[] = array(
				'source_id'        => $post->ID,
				'title'            => $post->post_title ? $post->post_title : __( '(untitled form)', 'vuloform' ),
				'status'           => $post->post_status,
				'field_count'      => $data ? count( (array) ( $data['fields'] ?? array() ) ) : 0,
				'already_migrated' => null !== self::map_get( $this->get_id(), $post->ID ),
			);
		}

		return $available;
	}

	/**
	 * @param int|string $post_id          WPForms form post id.
	 * @param int|null   $existing_form_id A VuloForm form already created for this source form, if any (re-migrating with $overwrite).
	 * @param string[]   $errors           Compatibility notes, by reference.
	 * @return int VuloForm form id, or 0 on failure.
	 */
	protected function migrate_one( $post_id, ?int $existing_form_id, array &$errors ) {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );
		$data    = $post ? $this->decode( $post->post_content ) : null;

		if ( ! $post || ! $data ) {
			$errors[] = sprintf(
				/* translators: %d: WPForms form id. */
				__( 'WPForms form #%d could not be read.', 'vuloform' ),
				$post_id
			);

			return 0;
		}

		$title    = $post->post_title ? $post->post_title : __( 'Untitled form', 'vuloform' );
		$settings = (array) ( $data['settings'] ?? array() );
		$fields   = array();

		foreach ( (array) ( $data['fields'] ?? array() ) as $raw_field ) {
			if ( ! is_array( $raw_field ) ) {
				continue;
			}

			$field = $this->migrate_field( $raw_field, $errors, (string) $title );

			if ( $field ) {
				$fields[] = $field;
			}
		}

		$placeholders = self::assign_keys( $fields );
		$schema       = array(
			'fields'   => $fields,
			'settings' => $this->migrate_settings( $settings, $placeholders, (string) $title, $errors ),
		);

		$status = 'publish' === $post->post_status ? 'published' : 'draft';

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
	 * @param array  $raw     One WPForms field.
	 * @param array  $errors  Compatibility notes, by reference.
	 * @param string $title   Source form title, for error messages.
	 * @return array|null A VuloForm field, or null when the type has no equivalent.
	 */
	private function migrate_field( array $raw, array &$errors, string $title ): ?array {
		$wpforms_type = (string) ( $raw['type'] ?? '' );
		$type         = self::FIELD_TYPE_MAP[ $wpforms_type ] ?? null;

		if ( null === $type ) {
			$errors[] = sprintf(
				/* translators: 1: form title, 2: WPForms field type. */
				__( '"%1$s": the "%2$s" field type is not supported yet and was skipped.', 'vuloform' ),
				$title,
				$wpforms_type
			);

			return null;
		}

		$field = array(
			'id'          => 'f_wpf' . absint( $raw['id'] ?? 0 ),
			'source_ref'  => (string) absint( $raw['id'] ?? 0 ),
			'type'        => $type,
			'label'       => (string) ( $raw['label'] ?? '' ),
			'description' => (string) ( $raw['description'] ?? '' ),
			'placeholder' => (string) ( $raw['placeholder'] ?? '' ),
			'required'    => ! empty( $raw['required'] ),
			'default'     => (string) ( $raw['default_value'] ?? '' ),
		);

		if ( in_array( $type, array( 'select', 'radio', 'checkboxes' ), true ) ) {
			$field['options'] = array();

			foreach ( (array) ( $raw['choices'] ?? array() ) as $choice ) {
				$label = (string) ( $choice['label'] ?? '' );

				if ( ! empty( $label ) ) {
					$field['options'][] = array(
						'label' => $label,
						'value' => $label,
					);
				}
			}
		}

		if ( 'number' === $type ) {
			if ( isset( $raw['min'] ) ) {
				$field['min'] = $raw['min'];
			}

			if ( isset( $raw['max'] ) ) {
				$field['max'] = $raw['max'];
			}

			if ( 'number-slider' === $wpforms_type && isset( $raw['step'] ) ) {
				$field['step'] = $raw['step'];

				$errors[] = sprintf(
					/* translators: 1: form title, 2: field label. */
					__( '"%1$s": the slider control on "%2$s" is not available in VuloForm; it migrated as a plain number field with the same min/max/step.', 'vuloform' ),
					$title,
					$field['label']
				);
			}
		}

		if ( 'text' === $type || 'textarea' === $type ) {
			if ( ! empty( $raw['limit_enabled'] ) && 'characters' === ( $raw['limit_mode'] ?? '' ) ) {
				$field['maxlength'] = absint( $raw['limit_count'] ?? 0 );
			} elseif ( ! empty( $raw['limit_enabled'] ) ) {
				$errors[] = sprintf(
					/* translators: 1: form title, 2: field label. */
					__( '"%1$s": the word limit on "%2$s" is not supported; only character limits migrate.', 'vuloform' ),
					$title,
					$field['label']
				);
			}
		}

		if ( 'consent' === $type ) {
			$field['consent_text'] = (string) ( $raw['description'] ?? $field['label'] );
		}

		if ( 'name' === $type ) {
			$format = (string) ( $raw['format'] ?? 'first-last' );

			$field['parts'] = 'simple' === $format ? array( 'first' ) : array( 'first', 'last' );

			if ( 'first-middle-last' === $format ) {
				$errors[] = sprintf(
					/* translators: 1: form title, 2: field label. */
					__( '"%1$s": the middle-name part of "%2$s" is not supported; the field migrated with first/last name only.', 'vuloform' ),
					$title,
					$field['label']
				);
			}
		}

		if ( 'html' === $type ) {
			$field['content'] = (string) ( $raw['content'] ?? '' );
		}

		return $field;
	}

	/**
	 * @param array                 $settings     WPForms `settings` object.
	 * @param array<string, string> $placeholders WPForms field id => VuloForm placeholder.
	 * @param string                $title        Source form title, for compatibility notes.
	 * @param string[]              $errors       Compatibility notes, by reference.
	 * @return array A VuloForm `settings` object (Schema::sanitize() rebuilds/validates it on save).
	 */
	private function migrate_settings( array $settings, array $placeholders, string $title, array &$errors ): array {
		$out = array();

		if ( ! empty( $settings['submit_text'] ) ) {
			$out['submit_label'] = (string) $settings['submit_text'];
		}

		$confirmations = (array) ( $settings['confirmations'] ?? array() );
		$confirmation  = reset( $confirmations );

		if ( is_array( $confirmation ) ) {
			$out['confirmation'] = array(
				'type'         => 'redirect' === ( $confirmation['type'] ?? '' ) ? 'redirect' : 'message',
				'message'      => (string) ( $confirmation['message'] ?? '' ),
				'redirect_url' => (string) ( $confirmation['redirect_url'] ?? '' ),
			);
		}

		$notifications = (array) ( $settings['notifications'] ?? array() );
		$unknown       = array();
		$convert       = static function ( $text ) use ( $placeholders, &$unknown ) {
			return self::convert_smart_tags( (string) $text, $placeholders, $unknown );
		};
		// Notifications are switched on for the whole form; older forms have no such setting.
		$enabled = ! isset( $settings['notification_enable'] ) || ! empty( $settings['notification_enable'] );

		foreach ( $notifications as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$out['notifications'][] = self::email_notification(
				'wpf_notification_' . $index,
				(string) ( $item['notification_name'] ?? '' ),
				$enabled,
				array(
					'to'       => $convert( $item['email'] ?? '' ),
					'subject'  => $convert( $item['subject'] ?? '' ),
					'message'  => $convert( $item['message'] ?? '' ),
					'reply_to' => $convert( $item['replyto'] ?? '' ),
				),
				$placeholders
			);
		}

		self::report_placeholders( $title, $unknown, $errors );

		return $out;
	}

	/**
	 * Converts WPForms' smart tags to VuloForm's placeholders: `{field_id="3"}` (and its
	 * `field_value_id`/`field_html_id` forms) to the migrated field's key, `{form_name}` to
	 * `{form_title}`. `{admin_email}`, `{all_fields}` and `{site_name}` read the same in both.
	 *
	 * @param string                $template     WPForms recipient, subject or message.
	 * @param array<string, string> $placeholders WPForms field id => VuloForm placeholder.
	 * @param string[]              $unknown      Smart tags with no equivalent, by reference.
	 * @return string
	 */
	private static function convert_smart_tags( string $template, array $placeholders, array &$unknown ): string {
		$template = self::convert_placeholders( $template, '/\{field_(?:value_|html_)?id="(\d+)"\}/', $placeholders, $unknown );

		return self::convert_placeholders(
			$template,
			'/\{([a-z_]+)\}/',
			array(
				'form_name'   => '{form_title}',
				'admin_email' => '{admin_email}',
				'all_fields'  => '{all_fields}',
				'site_name'   => '{site_name}',
			),
			$unknown
		);
	}

	/**
	 * @param string $post_content A `wpforms` post's content.
	 * @return array|null Decoded form data, or null when it is not valid JSON.
	 */
	private function decode( string $post_content ): ?array {
		$data = json_decode( $post_content, true );

		return is_array( $data ) ? $data : null;
	}
}
