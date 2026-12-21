<?php
/**
 * Token class file.
 *
 * @package VuloForm
 */

namespace VuloForm\Security;

use VuloForm\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Signed, time-stamped form tokens - used instead of a WordPress nonce, which breaks on cached
 * pages and embedded forms. The timestamp is what the time-based spam check reads.
 */
class Token {

	/**
	 * How long a token stays valid.
	 */
	const LIFETIME = DAY_IN_SECONDS;

	/**
	 * @param int      $form_id Form id.
	 * @param int|null $now     Issue time; defaults to now.
	 * @return string
	 */
	public static function issue( $form_id, $now = null ) {
		$time = null === $now ? time() : (int) $now;

		return $time . '.' . self::sign( $form_id, $time );
	}

	/**
	 * @param string $token   Token from the request.
	 * @param int    $form_id Form id it must belong to.
	 * @return int|false Seconds since the token was issued, or false when it is invalid or expired.
	 */
	public static function age( $token, $form_id ) {
		$parts = explode( '.', (string) $token, 2 );

		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! hash_equals( self::sign( $form_id, (int) $parts[0] ), $parts[1] ) ) {
			return false;
		}

		$age = time() - (int) $parts[0];

		return $age >= 0 && $age <= self::LIFETIME ? $age : false;
	}

	/**
	 * Whether a token was already marked used by mark_used() - so replaying it for a second
	 * submission can be refused before anything about this request is checked or stored.
	 *
	 * @param string $token Token from the request.
	 * @return bool
	 */
	public static function is_used( $token ) {
		return false !== get_transient( self::used_key( $token ) );
	}

	/**
	 * Marks a token used, once a submission using it is actually going to be accepted (not on a
	 * validation error or a filter's refusal, which the visitor can fix and resubmit with the same
	 * token/page load). A transient per token, for its remaining lifetime, is cheap because there is
	 * at most one per accepted submission.
	 *
	 * @param string $token   Token from the request.
	 * @param int    $form_id Form id it belongs to.
	 * @return void
	 */
	public static function mark_used( $token, $form_id ) {
		$age = self::age( $token, $form_id );

		if ( false !== $age ) {
			set_transient( self::used_key( $token ), 1, max( 1, self::LIFETIME - $age ) );
		}
	}

	/**
	 * @param string $token Token from the request.
	 * @return string
	 */
	private static function used_key( $token ) {
		return 'vuloform_tk_' . md5( (string) $token );
	}

	/**
	 * @param int $form_id Form id.
	 * @param int $time    Issue time.
	 * @return string
	 */
	private static function sign( $form_id, $time ) {
		return hash_hmac( 'sha256', (int) $form_id . '|' . (int) $time, Utill::secret() );
	}
}
