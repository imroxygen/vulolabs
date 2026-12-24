<?php
/**
 * Stands in for the VuloMail plugin, which the test site does not have: the parts of its template registry and its
 * send function that VuloCart uses (`VuloMail\Templates\Registry`, `vulomail_send_email()`), with the same behaviour.
 *
 * @package VuloCart
 */

// phpcs:disable -- a copy of another plugin's names, for tests only.

namespace VuloMail\Templates {
	class Registry {
		public static function get( $name ) {
			return apply_filters( 'vulomail_email_templates', array() )[ $name ] ?? null;
		}

		public static function defaults( $name ) {
			$template = self::get( $name );

			return $template ? array( 'subject' => $template['subject'], 'content' => $template['content'] ) : null;
		}

		public static function load( $name ) {
			$saved = get_option( self::option( $name ) );

			return is_array( $saved ) && ! empty( $saved['content'] ) ? $saved : self::defaults( $name );
		}

		public static function save( $name, array $data ) {
			$template = self::get( $name );

			update_option(
				self::option( $name ),
				array(
					'subject' => sanitize_text_field( $data['subject'] ?? $template['subject'] ),
					'content' => wp_kses_post( $data['content'] ?? '' ),
				)
			);
		}

		public static function is_enabled( $name ) {
			$template = self::get( $name );

			if ( isset( $template['enabled_callback'] ) ) {
				return (bool) call_user_func( $template['enabled_callback'], $name, $template );
			}

			return ! in_array( $name, (array) get_option( 'vulomail_email_templates_off', array() ), true );
		}

		public static function set_enabled( $name, $enabled ) {
			$template = self::get( $name );

			if ( isset( $template['toggle_callback'] ) ) {
				return (bool) call_user_func( $template['toggle_callback'], $name, (bool) $enabled, $template );
			}

			$off = array_diff( (array) get_option( 'vulomail_email_templates_off', array() ), array( $name ) );

			update_option( 'vulomail_email_templates_off', $enabled ? $off : array_merge( $off, array( $name ) ) );

			return true;
		}

		private static function option( $name ) {
			return 'vulomail_email_template_' . str_replace( '/', '__', $name );
		}
	}
}

namespace {
	function vulomail_send_email( array $args ) {
		$GLOBALS['vulomail_sources'][] = $args['source'];

		return wp_mail( $args['to'], $args['subject'], $args['message'], $args['headers'], $args['attachments'] ) ? true : new WP_Error( 'vulomail_send_failed' );
	}

	function vulomail_substitute_tags( $text, array $tags, $strip_newlines = false ) {
		if ( $strip_newlines ) {
			$tags = array_map( static fn( $value ) => str_replace( array( "\r", "\n" ), ' ', (string) $value ), $tags );
		}

		return str_ireplace( array_keys( $tags ), array_values( $tags ), (string) $text );
	}
}
