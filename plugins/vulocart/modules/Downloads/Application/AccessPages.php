<?php
/**
 * AccessPages class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Downloads\Application;

defined( 'ABSPATH' ) || exit;

/**
 * Locks the pages of this site that Online access products lead to.
 *
 * An Online access product holds the URL the buyer is sent to. When that URL is a page or post of this site, the page
 * shows its content only to someone who reached it through a working access link (or who can edit it): the buyer's
 * `?vulocart_download=` link sets a signed cookie for that page, and every view checks the cookie and that the
 * buyer's access was not revoked or expired. Anyone else, including someone given the page's address, sees a notice
 * instead of the content, in the theme, feeds, search excerpts and the REST API. Locked pages are not indexed and are
 * sent with no-cache headers, so a page cache never keeps an unlocked copy.
 *
 * A URL on another site cannot be locked from here: the buyer is redirected to it and can see it.
 */
class AccessPages {

	/**
	 * Transient caching the locked page ids.
	 */
	const CACHE_KEY = 'vulocart_access_pages';

	/**
	 * Cookie name prefix; the page id follows.
	 */
	const COOKIE = 'vulocart_access_';

	/**
	 * How long the cookie lasts. Each view still checks the access itself.
	 */
	const COOKIE_LIFETIME = 30 * DAY_IN_SECONDS;

	/**
	 * The grants service.
	 *
	 * @var DownloadService
	 */
	private $downloads;

	/**
	 * Hooks the lock in.
	 *
	 * @param DownloadService $downloads Grants.
	 */
	public function __construct( DownloadService $downloads ) {
		$this->downloads = $downloads;

		add_filter( 'the_content', array( $this, 'filter_content' ), 0 );
		add_filter( 'get_the_excerpt', array( $this, 'filter_excerpt' ), 0, 2 );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ) );
		add_action( 'template_redirect', array( $this, 'no_cache' ), 1 );

		foreach ( array( 'vulocart_product_created', 'vulocart_product_updated', 'vulocart_product_deleted' ) as $event ) {
			add_action( $event, array( $this, 'forget' ) );
		}

		add_action( 'save_post', array( $this, 'forget' ) );
		// Fires just before the buyer is redirected.
		add_action( 'vulocart_download_served', array( $this, 'remember' ) );
	}

	/**
	 * Page ids that Online access products lead to.
	 *
	 * @return array<int, true>
	 */
	public function locked_ids(): array {
		$cached = get_transient( self::CACHE_KEY );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;

		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- cached in a transient below.
			$wpdb->prepare(
				'SELECT meta FROM %i WHERE type = %s AND meta LIKE %s',
				$wpdb->prefix . \VuloCart\Utill::TABLES['products'],
				'digital',
				'%' . $wpdb->esc_like( '"access_url"' ) . '%'
			)
		);
		$ids  = array();

		foreach ( (array) $rows as $meta ) {
			$meta = json_decode( (string) $meta, true );

			if ( ! is_array( $meta ) || 'access' !== ( $meta['subtype'] ?? '' ) ) {
				continue;
			}

			$post_id = $this->post_for_url( (string) ( $meta['type_details']['access_url'] ?? '' ) );

			if ( $post_id ) {
				$ids[ $post_id ] = true;
			}
		}

		set_transient( self::CACHE_KEY, $ids, HOUR_IN_SECONDS );

		return $ids;
	}

	/**
	 * Clears the cached list (a product or a page changed).
	 *
	 * @return void
	 */
	public function forget(): void {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * The page or post of this site a URL points at.
	 *
	 * @param string $url URL.
	 * @return int 0 when it is another site's, or no page.
	 */
	public function post_for_url( string $url ): int {
		$url = trim( $url );

		if ( '' === $url || strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return 0;
		}

		return (int) url_to_postid( $url );
	}

	/**
	 * Called as a buyer's access link is answered: lets their browser open the locked page it leads to.
	 *
	 * @param array<string, mixed> $grant Grant row.
	 * @return void
	 */
	public function remember( array $grant ): void {
		$post_id = 'access' === ( $grant['kind'] ?? '' ) ? $this->post_for_url( (string) $grant['file_ref'] ) : 0;

		if ( ! $post_id ) {
			return;
		}

		$expires                            = time() + self::COOKIE_LIFETIME;
		$value                              = (int) $grant['id'] . '.' . $expires . '.' . $this->sign( $post_id, (int) $grant['id'], $expires );
		$_COOKIE[ self::COOKIE . $post_id ] = $value;

		if ( headers_sent() ) {
			return;
		}

		setcookie(
			self::COOKIE . $post_id,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Whether the current visitor may see a page's content.
	 *
	 * @param int $post_id Page id.
	 * @return bool
	 */
	public function can_view( int $post_id ): bool {
		if ( ! isset( $this->locked_ids()[ $post_id ] ) || current_user_can( 'edit_post', $post_id ) ) {
			return true;
		}

		$cookie = isset( $_COOKIE[ self::COOKIE . $post_id ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE . $post_id ] ) ) : '';
		$parts  = explode( '.', $cookie );

		if ( 3 !== count( $parts ) || (int) $parts[1] < time() || ! hash_equals( $this->sign( $post_id, (int) $parts[0], (int) $parts[1] ), $parts[2] ) ) {
			return false;
		}

		$grant = $this->downloads->find( (int) $parts[0] );

		return $grant
			&& 'access' === $grant['kind']
			&& $this->post_for_url( (string) $grant['file_ref'] ) === $post_id
			&& null === $this->downloads->unavailable_reason( $grant );
	}

	/**
	 * `the_content`: the notice in place of a locked page's content.
	 *
	 * @param string $content Content.
	 * @return string
	 */
	public function filter_content( $content ) {
		$post_id = (int) get_the_ID();

		return $post_id && ! $this->can_view( $post_id ) ? '<p class="vulocart-access-locked">' . esc_html( $this->notice() ) . '</p>' : $content;
	}

	/**
	 * `get_the_excerpt`: no excerpt of a locked page.
	 *
	 * @param string            $excerpt Excerpt.
	 * @param \WP_Post|int|null $post    Post.
	 * @return string
	 */
	public function filter_excerpt( $excerpt, $post = null ) {
		$post = get_post( $post );

		return $post && ! $this->can_view( (int) $post->ID ) ? $this->notice() : $excerpt;
	}

	/**
	 * `wp_robots`: keeps locked pages out of search engines.
	 *
	 * @param array<string, bool> $robots Directives.
	 * @return array<string, bool>
	 */
	public function filter_robots( $robots ) {
		if ( is_singular() && isset( $this->locked_ids()[ (int) get_queried_object_id() ] ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}

		return $robots;
	}

	/**
	 * Sends no-cache headers with a locked page, so no page cache stores the buyer's unlocked copy.
	 *
	 * @return void
	 */
	public function no_cache(): void {
		if ( is_singular() && isset( $this->locked_ids()[ (int) get_queried_object_id() ] ) ) {
			nocache_headers();

			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
		}
	}

	/**
	 * What a visitor without access sees.
	 *
	 * @return string
	 */
	private function notice(): string {
		return __( 'This page is for customers who bought access to it. Open it from the link in your order email or your account.', 'vulocart' );
	}

	/**
	 * The cookie's signature.
	 *
	 * @param int $post_id  Page id.
	 * @param int $grant_id Grant id.
	 * @param int $expires  Expiry timestamp.
	 * @return string
	 */
	private function sign( int $post_id, int $grant_id, int $expires ): string {
		return hash_hmac( 'sha256', $post_id . '|' . $grant_id . '|' . $expires, wp_salt( 'auth' ) );
	}
}
