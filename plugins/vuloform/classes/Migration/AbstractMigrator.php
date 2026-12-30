<?php
/**
 * AbstractMigrator class file.
 *
 * @package VuloForm
 */

namespace VuloForm\Migration;

use VuloForm\Forms\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * What every "import forms from another plugin" migrator does identically: skip-already-migrated
 * bookkeeping, per-form error reporting, and rewriting embeds (`EmbedReplacer`). A subclass supplies only what
 * differs - detecting the plugin, listing its forms, and turning one into a VuloForm schema.
 */
abstract class AbstractMigrator implements MigratorInterface {

	/**
	 * Option holding every source plugin's source-form -> VuloForm-form mapping, keyed
	 * `"{source}:{source_id}"` => VuloForm form id, so a migration can be retried without ever
	 * creating duplicate forms.
	 */
	const MAP_OPTION = 'vuloform_migration_map';

	/**
	 * @return bool Whether the source plugin is active and can be read from right now.
	 */
	abstract protected function is_active();

	/**
	 * @return string[] The source plugin's own embed shortcode tag(s) - more than one when it
	 *                   accepts an alias (Gravity Forms' `[gravityform]`/`[gravityforms]`).
	 */
	abstract protected function shortcode_tags();

	/**
	 * @param int|string $source_id        One source form, as `list_available()` identified it.
	 * @param int|null   $existing_form_id A VuloForm form already created for it, if any (re-migrating with `$overwrite`).
	 * @param string[]   $errors           Compatibility notes, by reference.
	 * @return int VuloForm form id, or 0 on failure.
	 */
	abstract protected function migrate_one( $source_id, ?int $existing_form_id, array &$errors );

	/**
	 * @inheritDoc
	 */
	public function migrate( array $source_ids = array(), bool $overwrite = false ): array {
		$migrated = 0;
		$skipped  = 0;
		$errors   = array();

		if ( ! $this->is_active() ) {
			return array(
				'migrated'           => 0,
				'skipped'            => 0,
				/* translators: %s: source plugin name. */
				'errors'             => array( sprintf( __( '%s is not installed, so there is nothing to migrate.', 'vuloform' ), $this->get_label() ) ),
				'posts_updated'      => 0,
				'references_updated' => 0,
			);
		}

		foreach ( $this->list_available() as $row ) {
			$source_id = $row['source_id'];

			if ( $source_ids && ! in_array( $source_id, $source_ids, true ) ) {
				continue;
			}

			$existing_form_id = self::map_get( $this->get_id(), $source_id );

			if ( $existing_form_id && ! $overwrite ) {
				++$skipped;
				continue;
			}

			try {
				$form_id = $this->migrate_one( $source_id, $existing_form_id, $errors );

				if ( $form_id ) {
					self::map_record( $this->get_id(), $source_id, $form_id );
					$this->draft_if_unpublishable( $form_id, $errors );
					++$migrated;
				} else {
					$errors[] = sprintf(
						/* translators: 1: source plugin name, 2: source form id. */
						__( '%1$s form #%2$s could not be created in VuloForm.', 'vuloform' ),
						$this->get_label(),
						$source_id
					);
				}
			} catch ( \Throwable $e ) {
				$errors[] = sprintf(
					/* translators: 1: source plugin name, 2: source form id, 3: error message. */
					__( '%1$s form #%2$s: %3$s', 'vuloform' ),
					$this->get_label(),
					$source_id,
					$e->getMessage()
				);
			}
		}

		$embeds = $this->update_embeds();

		return array(
			'migrated'           => $migrated,
			'skipped'            => $skipped,
			'errors'             => $errors,
			'posts_updated'      => $embeds['posts_updated'],
			'references_updated' => $embeds['references_updated'],
		);
	}

	/**
	 * A migrated form that the builder would refuse to publish (no field to fill in, a choice field
	 * with no choices, and so on) is kept as a draft, with the reasons as a note.
	 *
	 * @param int      $form_id VuloForm form id.
	 * @param string[] $errors  Compatibility notes, by reference.
	 * @return void
	 */
	private function draft_if_unpublishable( int $form_id, array &$errors ): void {
		$form = VuloForm()->forms->get( $form_id );

		if ( ! $form || 'published' !== $form['status'] ) {
			return;
		}

		$problems = Schema::problems( $form['schema'] );

		if ( ! $problems ) {
			return;
		}

		VuloForm()->forms->update( $form_id, array( 'status' => 'draft' ) );

		$errors[] = sprintf(
			/* translators: 1: form title, 2: what stops it from being published. */
			__( '"%1$s" was saved as a draft: %2$s', 'vuloform' ),
			$form['title'],
			implode( ' ', $problems )
		);
	}

	/**
	 * Gives every field the key VuloForm will store its answer under (Schema::claim_key()), so the
	 * source plugin's placeholders can be pointed at it. Each field's `source_ref` - the name or
	 * names the source plugin's placeholders use for it - is removed.
	 *
	 * @param array $fields VuloForm fields, updated in place.
	 * @return array<string, string> Source reference => `{key}` placeholder.
	 */
	protected static function assign_keys( array &$fields ): array {
		$keys = array();
		$map  = array();

		foreach ( $fields as $index => $field ) {
			$key = Schema::claim_key(
				(string) ( $field['key'] ?? '' ),
				sanitize_text_field( (string) ( $field['label'] ?? '' ) ),
				sanitize_key( (string) ( $field['type'] ?? '' ) ),
				$keys
			);

			$fields[ $index ]['key'] = $key;

			foreach ( (array) ( $field['source_ref'] ?? array() ) as $ref ) {
				$map[ (string) $ref ] = '{' . $key . '}';
			}

			unset( $fields[ $index ]['source_ref'] );
		}

		return $map;
	}

	/**
	 * Rewrites a source plugin's placeholders as VuloForm's own.
	 *
	 * @param string   $template A notification's recipient, subject or message.
	 * @param string   $regex    Matches one placeholder; group 1 is its name.
	 * @param array    $known    Placeholder name => what replaces it.
	 * @param string[] $unknown  Names with no VuloForm equivalent, by reference. They are left as written.
	 * @return string
	 */
	protected static function convert_placeholders( string $template, string $regex, array $known, array &$unknown ): string {
		$result = preg_replace_callback(
			$regex,
			static function ( $found ) use ( $known, &$unknown ) {
				if ( isset( $known[ $found[1] ] ) ) {
					return $known[ $found[1] ];
				}

				$unknown[ $found[0] ] = $found[0];

				return $found[0];
			},
			$template
		);

		return null === $result ? $template : $result;
	}

	/**
	 * A convert_placeholders() call with its regex and names bound.
	 *
	 * @param string   $regex   Matches one placeholder; group 1 is its name.
	 * @param array    $known   Placeholder name => what replaces it.
	 * @param string[] $unknown Names with no VuloForm equivalent, by reference.
	 * @return callable(mixed): string
	 */
	protected static function converter( string $regex, array $known, array &$unknown ): callable {
		return static function ( $text ) use ( $regex, $known, &$unknown ) {
			return self::convert_placeholders( (string) $text, $regex, $known, $unknown );
		};
	}

	/**
	 * One note listing the placeholders a form's notifications use that VuloForm has no equivalent for.
	 *
	 * @param string   $title   Source form title.
	 * @param string[] $unknown Placeholders as written.
	 * @param string[] $errors  Compatibility notes, by reference.
	 * @return void
	 */
	protected static function report_placeholders( string $title, array $unknown, array &$errors ): void {
		if ( $unknown ) {
			$errors[] = sprintf(
				/* translators: 1: form title, 2: comma-separated placeholders. */
				__( '"%1$s": these placeholders in its notifications or confirmation message have no VuloForm equivalent and were left as written: %2$s. Replace them in the form\'s settings.', 'vuloform' ),
				$title,
				implode( ', ', $unknown )
			);
		}
	}

	/**
	 * Notes a notification that picks its recipient from the answers, which VuloForm cannot do.
	 *
	 * @param string   $title  Source form title.
	 * @param string   $name   Notification name.
	 * @param string[] $errors Compatibility notes, by reference.
	 * @return void
	 */
	protected static function report_routed( string $title, string $name, array &$errors ): void {
		$errors[] = sprintf(
			/* translators: 1: form title, 2: notification name. */
			__( '"%1$s": the notification "%2$s" picks its recipient from the answers, which VuloForm does not do; it was not migrated. Add it again under this form\'s Notifications tab.', 'vuloform' ),
			$title,
			$name
		);
	}

	/**
	 * One email notification, from values already converted to VuloForm placeholders. An empty
	 * recipient becomes the site admin; a reply-to is kept only when it is one field's placeholder.
	 *
	 * @param string                $id           Notification id.
	 * @param string                $name         Notification name.
	 * @param bool                  $enabled      Whether it is sent.
	 * @param array<string, mixed>  $email        `to`, `subject`, `message`, `reply_to`.
	 * @param array<string, string> $placeholders Source reference => `{key}`, from assign_keys().
	 * @return array
	 */
	protected static function email_notification( string $id, string $name, bool $enabled, array $email, array $placeholders ): array {
		$to       = trim( (string) ( $email['to'] ?? '' ) );
		$reply_to = trim( (string) ( $email['reply_to'] ?? '' ) );

		return array(
			'id'       => $id,
			'name'     => $name,
			'enabled'  => $enabled,
			'channel'  => 'email',
			'to'       => '' !== $to ? $to : '{admin_email}',
			'subject'  => (string) ( $email['subject'] ?? '' ),
			'message'  => (string) ( $email['message'] ?? '' ),
			'reply_to' => in_array( $reply_to, $placeholders, true ) ? trim( $reply_to, '{}' ) : '',
		);
	}

	/**
	 * The source plugin's own blocks that embed a form, each with the attribute(s) holding the form's
	 * id. Pages built in the block editor embed forms this way, not with the shortcode.
	 *
	 * @return array<string, string[]> Block name => attribute names.
	 */
	protected function embed_blocks() {
		return array();
	}

	/**
	 * @return string[] Shortcode attributes that can name the form, in order of preference.
	 */
	protected function shortcode_id_attrs() {
		return array( 'id' );
	}

	/**
	 * Other values an embed can use to name one source form besides its id, such as Contact Form
	 * 7's hash.
	 *
	 * @param int|string $source_id Source form id.
	 * @return string[]
	 */
	protected function reference_aliases( $source_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- used by subclasses.
		return array();
	}

	/**
	 * Points every embed of a migrated form at its VuloForm form - every form ever migrated, not just
	 * this run's, so a retry also catches embeds added since. Read from the stored map rather than
	 * the source plugin, so it works whether or not that plugin is still active.
	 *
	 * @return array{posts_updated: int, references_updated: int}
	 */
	public function update_embeds(): array {
		$id_map = array();
		$prefix = $this->get_id() . ':';
		$map    = get_option( self::MAP_OPTION, array() );

		foreach ( is_array( $map ) ? $map : array() as $key => $form_id ) {
			// A VuloForm form deleted since must not take over the page.
			if ( 0 !== strpos( (string) $key, $prefix ) || ! VuloForm()->forms->get( (int) $form_id ) ) {
				continue;
			}

			$source_id = substr( (string) $key, strlen( $prefix ) );

			foreach ( array_merge( array( $source_id ), $this->reference_aliases( $source_id ) ) as $reference ) {
				if ( '' !== (string) $reference ) {
					$id_map[ (string) $reference ] = (int) $form_id;
				}
			}
		}

		$replacer = new EmbedReplacer( $this->shortcode_tags(), $this->shortcode_id_attrs(), $this->embed_blocks(), $id_map );

		return $replacer->run();
	}

	/**
	 * @param string     $source    Migrator id, e.g. 'wpforms'.
	 * @param int|string $source_id Source plugin's own form id.
	 * @return int|null VuloForm form id, or null when not migrated yet.
	 */
	protected static function map_get( string $source, $source_id ): ?int {
		$map = get_option( self::MAP_OPTION, array() );
		$key = $source . ':' . $source_id;

		return isset( $map[ $key ] ) ? (int) $map[ $key ] : null;
	}

	/**
	 * @param string     $source    Migrator id.
	 * @param int|string $source_id Source plugin's own form id.
	 * @param int        $form_id   The VuloForm form it was migrated into.
	 * @return void
	 */
	private static function map_record( string $source, $source_id, int $form_id ): void {
		$map                               = get_option( self::MAP_OPTION, array() );
		$map[ $source . ':' . $source_id ] = $form_id;

		update_option( self::MAP_OPTION, $map );
	}
}
