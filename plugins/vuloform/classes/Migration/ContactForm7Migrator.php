<?php
/**
 * ContactForm7Migrator class file.
 *
 * @package VuloForm
 */

namespace VuloForm\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Imports forms from Contact Form 7. A form is a `wpcf7_contact_form` post; its fields live as
 * form-tags (`[text* your-name]`) in the `_form` postmeta, parsed with a tag scanner built from
 * CF7's own documented syntax. Mail settings come from `_mail` postmeta; CF7 has no redirect-on-
 * submit, so confirmations always migrate as a message. Safe to re-run, like the other migrators.
 */
class ContactForm7Migrator extends AbstractMigrator {

	const POST_TYPE     = 'wpcf7_contact_form';
	const META_FORM     = '_form';
	const META_MAIL     = '_mail';
	const META_MESSAGES = '_messages';

	/**
	 * CF7 form-tag type => VuloForm field type. `submit` is not a field and is skipped outright;
	 * `quiz` and the CAPTCHA tags (`captchac`/`captchar`, legacy `recaptcha`) have no VuloForm
	 * equivalent and are reported, not guessed at - see migrate_field().
	 *
	 * @var array<string, string>
	 */
	private const FIELD_TYPE_MAP = array(
		'text'       => 'text',
		'email'      => 'email',
		'url'        => 'url',
		'tel'        => 'phone',
		'number'     => 'number',
		'range'      => 'number',
		'date'       => 'date',
		'textarea'   => 'textarea',
		'select'     => 'select',
		'checkbox'   => 'checkboxes',
		'radio'      => 'radio',
		'acceptance' => 'consent',
		'file'       => 'file',
		'hidden'     => 'hidden',
	);

	/**
	 * Form-tag types that are never a migratable field (no error reported for these).
	 *
	 * @var string[]
	 */
	private const IGNORED_TYPES = array( 'submit' );

	/**
	 * @inheritDoc
	 */
	public function get_id(): string {
		return 'contact-form-7';
	}

	/**
	 * @inheritDoc
	 */
	public function plugin_files(): array {
		return array( 'contact-form-7/wp-contact-form-7.php' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return __( 'Contact Form 7', 'vuloform' );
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
		// CF7's embed shortcode is `[contact-form-7 id="123" title="..."]`.
		return array( 'contact-form-7' );
	}

	/**
	 * @inheritDoc
	 */
	protected function embed_blocks() {
		return array(
			'contact-form-7/contact-form-selector' => array( 'id', 'hash' ),
		);
	}

	/**
	 * Since Contact Form 7 5.8 its shortcode names a form by the start of its hash
	 * (`[contact-form-7 id="1a2b3c4"]`), not by its post id.
	 *
	 * @param int|string $source_id Source form id.
	 * @return string[]
	 */
	protected function reference_aliases( $source_id ) {
		$hash = (string) get_post_meta( (int) $source_id, '_hash', true );

		return '' === $hash ? array() : array( substr( $hash, 0, 7 ), $hash );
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
			$tags = $this->scan_tags( (string) get_post_meta( $post->ID, self::META_FORM, true ) );

			$field_count = 0;

			foreach ( $tags as $tag ) {
				if ( ! in_array( $tag['type'], self::IGNORED_TYPES, true ) ) {
					++$field_count;
				}
			}

			$available[] = array(
				'source_id'        => $post->ID,
				'title'            => $post->post_title ? $post->post_title : __( '(untitled form)', 'vuloform' ),
				'status'           => $post->post_status,
				'field_count'      => $field_count,
				'already_migrated' => null !== self::map_get( $this->get_id(), $post->ID ),
			);
		}

		return $available;
	}

	/**
	 * @param int|string $post_id          CF7 form post id.
	 * @param int|null   $existing_form_id A VuloForm form already created for this source form, if any.
	 * @param string[]   $errors           Compatibility notes, by reference.
	 * @return int VuloForm form id, or 0 on failure.
	 */
	protected function migrate_one( $post_id, ?int $existing_form_id, array &$errors ) {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );

		if ( ! $post ) {
			$errors[] = sprintf(
				/* translators: %d: Contact Form 7 form id. */
				__( 'Contact Form 7 form #%d could not be read.', 'vuloform' ),
				$post_id
			);

			return 0;
		}

		$title  = $post->post_title ? $post->post_title : __( 'Untitled form', 'vuloform' );
		$tags   = $this->scan_tags( (string) get_post_meta( $post_id, self::META_FORM, true ) );
		$fields = array();

		foreach ( $tags as $tag ) {
			if ( in_array( $tag['type'], self::IGNORED_TYPES, true ) ) {
				continue;
			}

			$field = $this->migrate_field( $tag, $errors, (string) $title );

			if ( $field ) {
				$fields[] = $field;
			}
		}

		$placeholders = self::assign_keys( $fields );
		$schema       = array(
			'fields'   => $fields,
			'settings' => $this->migrate_settings( $post_id, $placeholders, (string) $title, $errors ),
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
	 * @param array  $tag    One parsed form-tag, as returned by scan_tags().
	 * @param array  $errors Compatibility notes, by reference.
	 * @param string $title  Source form title, for error messages.
	 * @return array|null A VuloForm field, or null when the type has no equivalent.
	 */
	private function migrate_field( array $tag, array &$errors, string $title ): ?array {
		$cf7_type = $tag['type'];
		$type     = self::FIELD_TYPE_MAP[ $cf7_type ] ?? null;

		if ( null === $type ) {
			$errors[] = sprintf(
				/* translators: 1: form title, 2: CF7 form-tag type. */
				__( '"%1$s": the "%2$s" field type is not supported yet and was skipped.', 'vuloform' ),
				$title,
				$cf7_type
			);

			return null;
		}

		$values = $tag['values'];
		$atts   = $tag['atts'];
		$flags  = $tag['flags'];

		$field = array(
			'id'          => 'f_cf7' . sanitize_key( $tag['name'] ),
			'key'         => $tag['name'],
			'source_ref'  => array( $tag['name'], '_raw_' . $tag['name'] ),
			'type'        => $type,
			'label'       => (string) ( $atts['label'] ?? ( '' !== $tag['label'] ? $tag['label'] : self::humanize( $tag['name'] ) ) ),
			'description' => '',
			'placeholder' => (string) ( $atts['placeholder'] ?? ( in_array( $type, array( 'select', 'radio', 'checkboxes' ), true ) ? '' : ( $values[0] ?? '' ) ) ),
			'required'    => $tag['required'],
			'default'     => (string) ( $atts['default'] ?? '' ),
		);

		if ( in_array( $type, array( 'select', 'radio', 'checkboxes' ), true ) ) {
			$field['options'] = array();

			foreach ( $values as $value ) {
				if ( ! empty( $value ) ) {
					$field['options'][] = array(
						'label' => $value,
						'value' => $value,
					);
				}
			}

			if ( 'select' === $type && in_array( 'multiple', $flags, true ) ) {
				$errors[] = sprintf(
					/* translators: 1: form title, 2: field name. */
					__( '"%1$s": the "%2$s" dropdown allows multiple selections in Contact Form 7; it migrated as a single-choice dropdown.', 'vuloform' ),
					$title,
					$tag['name']
				);
			}
		}

		if ( 'consent' === $type ) {
			// Acceptance tags show their checkbox label as the HTML *between* the opening and
			// closing `[acceptance]...[/acceptance]` pair, not as a tag attribute.
			$field['consent_text'] = ! empty( $tag['content'] ) ? wp_strip_all_tags( $tag['content'] ) : $tag['name'];
		}

		if ( 'number' === $type ) {
			if ( isset( $atts['min'] ) ) {
				$field['min'] = $atts['min'];
			}

			if ( isset( $atts['max'] ) ) {
				$field['max'] = $atts['max'];
			}

			if ( 'range' === $cf7_type ) {
				$errors[] = sprintf(
					/* translators: 1: form title, 2: field name. */
					__( '"%1$s": the slider control on "%2$s" is not available in VuloForm; it migrated as a plain number field with the same min/max.', 'vuloform' ),
					$title,
					$tag['name']
				);
			}
		}

		return $field;
	}

	/**
	 * @param int                   $post_id      CF7 form post id.
	 * @param array<string, string> $placeholders Form-tag name => VuloForm placeholder.
	 * @param string                $title        Source form title, for compatibility notes.
	 * @param string[]              $errors       Compatibility notes, by reference.
	 * @return array A VuloForm `settings` object (Schema::sanitize() rebuilds/validates it on save).
	 */
	private function migrate_settings( int $post_id, array $placeholders, string $title, array &$errors ): array {
		$out     = array();
		$unknown = array();
		// CF7's mail-tags: `[your-name]` for a field, `[_site_admin_email]` and the like for the site.
		$known   = $placeholders + array(
			'_site_admin_email' => '{admin_email}',
			'_site_title'       => '{site_name}',
			'_site_url'         => '{site_url}',
			'_site_description' => (string) get_bloginfo( 'description' ),
		);
		$convert = self::converter( '/\[\s*([a-zA-Z_][0-9a-zA-Z:._-]*)\s*\]/', $known, $unknown );

		// Mail (2) is CF7's optional second email, usually a copy to the visitor.
		foreach ( array(
			1 => self::META_MAIL,
			2 => self::META_MAIL . '_2',
		) as $number => $meta_key ) {
			$mail = get_post_meta( $post_id, $meta_key, true );

			if ( ! is_array( $mail ) || ! $mail || ( 2 === $number && empty( $mail['active'] ) ) ) {
				continue;
			}

			$reply_to = preg_match( '/^\s*Reply-To:(.*)$/mi', (string) ( $mail['additional_headers'] ?? '' ), $m ) ? $m[1] : '';

			$out['notifications'][] = self::email_notification(
				'cf7_notification_' . $number,
				/* translators: %d: 1 or 2, CF7's mail number. */
				sprintf( __( 'Mail (%d)', 'vuloform' ), $number ),
				! isset( $mail['active'] ) || (bool) $mail['active'],
				array(
					'to'       => $convert( $mail['recipient'] ?? '' ),
					'subject'  => $convert( $mail['subject'] ?? '' ),
					'message'  => $convert( $mail['body'] ?? '' ),
					'reply_to' => $convert( $reply_to ),
				),
				$placeholders
			);
		}

		self::report_placeholders( $title, $unknown, $errors );

		$messages = (array) get_post_meta( $post_id, self::META_MESSAGES, true );
		$sent_ok  = (string) ( $messages['mail_sent_ok'] ?? '' );

		if ( ! empty( $sent_ok ) ) {
			// CF7 has no redirect-on-submit of its own, only an inline success message.
			$out['confirmation'] = array(
				'type'         => 'message',
				'message'      => $sent_ok,
				'redirect_url' => '',
			);
		}

		return $out;
	}

	/**
	 * Scans a CF7 form template for form-tags (`[type* name "value" key:value flag]`).
	 *
	 * @param string $form_template The `_form` postmeta value.
	 * @return array<int, array{type: string, required: bool, name: string, values: string[], atts: array<string, string>, flags: string[], content: string}>
	 */
	private function scan_tags( string $form_template ): array {
		$tags = array();

		if ( '' === trim( $form_template ) ) {
			return $tags;
		}

		preg_match_all(
			'/\[\s*([a-zA-Z][a-zA-Z0-9_-]*)(\*)?\s+([a-zA-Z0-9_-]+)((?:\s+(?:"[^"]*"|\'[^\']*\'|[^\s\]]+))*)\s*\](?:(.*?)\[\/\1\s*\])?/s',
			$form_template,
			$matches,
			PREG_SET_ORDER | PREG_OFFSET_CAPTURE
		);

		foreach ( $matches as $captured ) {
			$offset = $captured[0][1];
			$label  = self::label_around( $form_template, $offset, $offset + strlen( $captured[0][0] ) );
			$match  = array_map(
				static function ( $group ) {
					return $group[0];
				},
				$captured
			);
			$values = array();
			$atts   = array();
			$flags  = array();

			preg_match_all( '/"[^"]*"|\'[^\']*\'|\S+/', trim( $match[4] ), $tokens );

			foreach ( $tokens[0] as $token ) {
				if ( preg_match( '/^([a-zA-Z_][a-zA-Z0-9_-]*):(.*)$/s', $token, $kv ) ) {
					$atts[ $kv[1] ] = trim( $kv[2], "\"'" );
				} elseif ( preg_match( '/^(["\'])(.*)\1$/s', $token, $quoted ) ) {
					$values[] = $quoted[2];
				} else {
					$flags[] = $token;
				}
			}

			$tags[] = array(
				'type'     => strtolower( $match[1] ),
				'required' => '*' === $match[2],
				'name'     => $match[3],
				'values'   => $values,
				'atts'     => $atts,
				'flags'    => $flags,
				'content'  => isset( $match[5] ) ? trim( $match[5] ) : '',
				'label'    => $label,
			);
		}

		return $tags;
	}

	/**
	 * The text of the `<label>` a form-tag sits in (`<label> Your name [text* your-name] </label>`),
	 * which is how CF7 forms name their fields.
	 *
	 * @param string $template Form template.
	 * @param int    $start    Offset of the tag.
	 * @param int    $end      Offset just after it.
	 * @return string '' when the tag is not inside a label.
	 */
	private static function label_around( string $template, int $start, int $end ): string {
		$before = substr( $template, 0, $start );
		$open   = strripos( $before, '<label' );

		if ( false === $open || false !== stripos( substr( $before, $open ), '</label>' ) ) {
			return '';
		}

		$tag_end = strpos( $before, '>', $open );
		$close   = stripos( $template, '</label>', $end );
		$text    = false === $tag_end ? '' : substr( $before, $tag_end + 1 );

		// A label can also follow the tag: `<label>[checkbox x] I agree</label>`.
		if ( '' === trim( wp_strip_all_tags( $text ) ) && false !== $close ) {
			$text = substr( $template, $end, $close - $end );
		}

		// Any other form-tag in the same label is not part of its text.
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) preg_replace( '/\[[^\]]*\]/', '', $text ) ) ) );
	}

	/**
	 * `your-name` => `Your name`, for a form-tag with no label around it.
	 *
	 * @param string $name Form-tag name.
	 * @return string
	 */
	private static function humanize( string $name ): string {
		return ucfirst( trim( str_replace( array( '-', '_' ), ' ', $name ) ) );
	}
}
