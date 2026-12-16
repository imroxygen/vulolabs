<?php
/**
 * YoastSeoMigrator class file.
 *
 * @package VuloPilot
 */

namespace VuloPilot\Migration;

use VuloPilot\SeoVisibility\PostSeoMetaFields;
use VuloPilot\SeoVisibility\RobotsTxtManager;
use VuloPilot\Utill;

defined( 'ABSPATH' ) || exit;

/**
 * Imports everything VuloPilot can read from a free Yoast SEO install, in one migrator.
 *
 * @class       YoastSeoMigrator
 * @version     2.0.0
 * @author      VuloLabs
 */
class YoastSeoMigrator implements MigratorInterface {

	/**
	 * `_yoast_wpseo_*` postmeta key for each VuloPilot per-post field it has an equivalent for.
	 *
	 * @var array
	 */
	private const POST_META_MAP = array(
		'focus_keyword'      => '_yoast_wpseo_focuskw',
		'canonical_url'      => '_yoast_wpseo_canonical',
		'robots_noindex'     => '_yoast_wpseo_meta-robots-noindex',
		'robots_nofollow'    => '_yoast_wpseo_meta-robots-nofollow',
		'social_title'       => '_yoast_wpseo_opengraph-title',
		'social_description' => '_yoast_wpseo_opengraph-description',
		'social_image_id'    => '_yoast_wpseo_opengraph-image-id',
	);

	/**
	 * Yoast's own `wpseo_titles` separator codes (`class-wpseo-option-titles.php`'s own `get_separator_option_list()`) to the literal character `title_separator` expects.
	 *
	 * @var array
	 */
	private const SEPARATOR_MAP = array(
		'sc-dash'   => '-',
		'sc-ndash'  => '–',
		'sc-mdash'  => '—',
		'sc-colon'  => ':',
		'sc-middot' => '·',
		'sc-bull'   => '•',
		'sc-star'   => '*',
		'sc-smstar' => '⁕',
		'sc-pipe'   => '|',
		'sc-tilde'  => '~',
		'sc-laquo'  => '«',
		'sc-raquo'  => '»',
		'sc-lt'     => '>',
		'sc-gt'     => '<',
	);

	/**
	 * The five built-in contexts with their own fixed `wpseo_titles` key, keyed by VuloPilot field.
	 *
	 * @var array
	 */
	private const FIXED_TITLE_FIELD_MAP = array(
		'title_format_home'          => 'title-home-wpseo',
		'description_format_home'    => 'metadesc-home-wpseo',
		'title_format_archive'       => 'title-archive-wpseo',
		'description_format_archive' => 'metadesc-archive-wpseo',
		'title_format_search'        => 'title-search-wpseo',
		'title_format_author'        => 'title-author-wpseo',
		'description_format_author'  => 'metadesc-author-wpseo',
	);

	/** `wpseo_titles` keys that are NOT a dynamic post-type/taxonomy template. */
	private const FIXED_TITLE_KEYS = array(
		'title-home-wpseo',
		'title-author-wpseo',
		'title-archive-wpseo',
		'title-search-wpseo',
		'title-404-wpseo',
		'metadesc-home-wpseo',
		'metadesc-author-wpseo',
		'metadesc-archive-wpseo',
	);

	/**
	 * @inheritDoc
	 */
	public function get_id(): string {
		return 'yoast-seo';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label(): string {
		return __( 'Yoast SEO', 'vulopilot' );
	}

	/**
	 * @inheritDoc
	 */
	public function count_available(): int {
		return $this->count_posts()
			+ ( empty( $this->build_settings_values() ) ? 0 : 1 )
			+ ( '' !== $this->read_physical_robots_txt() ? 1 : 0 );
	}

	/**
	 * A cheap existence check for the "Setup Wizard?" redirect/Migration tab count - unlike
	 * find_post_ids() (needed in full for the real migrate_posts() run), this runs on every
	 * admin page load right after activation, so it can't afford find_post_ids()'s own
	 * get_posts()-with-an-OR'd-meta_query (one join per key, each with a non-indexable `!=`
	 * compare) - a single `meta_key IN (...)` query uses the real `meta_key` index instead.
	 *
	 * @return int
	 */
	private function count_posts(): int {
		global $wpdb;

		$keys         = array_unique( array_values( self::POST_META_MAP ) );
		$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $placeholders is a fixed count of %s tokens, not interpolated data.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ({$placeholders}) AND meta_value != ''", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$keys
			)
		);
	}

	/**
	 * @inheritDoc
	 */
	public function migrate( bool $overwrite = false ): array {
		$migrated = 0;
		$skipped  = 0;
		$errors   = array();

		$this->migrate_posts( $overwrite, $migrated, $skipped, $errors );
		$this->migrate_settings( $overwrite, $migrated, $skipped );
		$this->migrate_robots_txt( $overwrite, $migrated, $skipped, $errors );

		return array(
			'migrated' => $migrated,
			'skipped'  => $skipped,
			'errors'   => $errors,
		);
	}

	/**
	 * Yoast's File Editor tool.
	 *
	 * @param bool  $overwrite Passed through from migrate().
	 * @param int   $migrated  Running total, by reference.
	 * @param int   $skipped   Running total, by reference.
	 * @param array $errors    Running list, by reference.
	 * @return void
	 */
	private function migrate_robots_txt( bool $overwrite, int &$migrated, int &$skipped, array &$errors ): void {
		$content = $this->read_physical_robots_txt();

		if ( '' === $content ) {
			return;
		}

		$manager = new RobotsTxtManager();

		if ( '' !== $manager->get_custom_content() && ! $overwrite ) {
			++$skipped;
			return;
		}

		$manager->save_custom_content( $content );
		++$migrated;

		$errors[] = __(
			'robots.txt content was copied into VuloPilot, but a real robots.txt file still exists on your server - WordPress serves that file directly and ignores every plugin\'s own robots.txt output (VuloPilot\'s included) while it\'s there. Remove or rename the physical robots.txt file at your site\'s root for VuloPilot\'s version to take effect.',
			'vulopilot'
		);
	}

	/**
	 * @return string The real `robots.txt` file's content at the site root, or '' if none exists or it can't be read.
	 */
	private function read_physical_robots_txt(): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$path = get_home_path() . 'robots.txt';

		if ( ! file_exists( $path ) || ! is_readable( $path ) ) {
			return '';
		}

		return trim( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a real local file at a hardcoded, non-user-controllable path (the site's own robots.txt), not a remote URL.
	}

	// --------------------------------------------------------------------- Per-post SEO data.

	/**
	 * @param bool  $overwrite Passed through from migrate().
	 * @param int   $migrated  Running total, by reference.
	 * @param int   $skipped   Running total, by reference.
	 * @param array $errors    Running list, by reference.
	 * @return void
	 */
	private function migrate_posts( bool $overwrite, int &$migrated, int &$skipped, array &$errors ): void {
		foreach ( $this->find_post_ids() as $post_id ) {
			try {
				$existing = get_post_meta( $post_id, PostSeoMetaFields::META_KEYS['focus_keyword'], true );

				if ( ! $overwrite && '' !== (string) $existing ) {
					++$skipped;
					continue;
				}

				foreach ( self::POST_META_MAP as $field => $source_key ) {
					$raw = get_post_meta( $post_id, $source_key, true );

					if ( '' === $raw || null === $raw ) {
						continue;
					}

					$value = $this->normalize_post_value( $field, $raw );

					if ( '' === $value || null === $value ) {
						continue;
					}

					update_post_meta( $post_id, PostSeoMetaFields::META_KEYS[ $field ], $value );
				}

				$schema_type = (string) get_post_meta( $post_id, '_yoast_wpseo_schema_page_type', true );

				if ( 'Article' === $schema_type ) {
					$article_type = (string) get_post_meta( $post_id, '_yoast_wpseo_schema_article_type', true );
					$schema_type  = '' !== $article_type ? $article_type : $schema_type;
				}

				if ( '' !== $schema_type ) {
					update_post_meta( $post_id, PostSeoMetaFields::META_KEYS['schema_type'], $schema_type );
				}

				$this->migrate_content_score( $post_id, $overwrite, $migrated, $skipped );

				++$migrated;
			} catch ( \Throwable $e ) {
				$errors[] = sprintf( 'Post #%d: %s', $post_id, $e->getMessage() );
			}
		}
	}

	/**
	 * Yoast's own legacy `linkdex`/`content_score` postmeta into VuloPilot's `ContentScore` JSON shape, written directly as postmeta.
	 *
	 * @param int  $post_id   Post id.
	 * @param bool $overwrite Passed through from migrate().
	 * @param int  $migrated  Running total, by reference.
	 * @param int  $skipped   Running total, by reference.
	 * @return void
	 */
	private function migrate_content_score( int $post_id, bool $overwrite, int &$migrated, int &$skipped ): void {
		$seo_score = get_post_meta( $post_id, '_yoast_wpseo_linkdex', true );

		if ( '' === $seo_score || null === $seo_score ) {
			return;
		}

		$existing = get_post_meta( $post_id, '_vulopilot_content_score', true );

		if ( ! $overwrite && '' !== (string) $existing ) {
			++$skipped;
			return;
		}

		$readability = get_post_meta( $post_id, '_yoast_wpseo_content_score', true );
		$suggestions = array();

		if ( '' !== $readability && null !== $readability ) {
			$suggestions[] = sprintf(
				/* translators: %d: Yoast's own readability score, 0-100. */
				__( 'Readability score from Yoast: %d/100.', 'vulopilot' ),
				(int) $readability
			);
		}

		update_post_meta(
			$post_id,
			'_vulopilot_content_score',
			wp_json_encode(
				array(
					'post_id'             => $post_id,
					'deterministic_score' => null,
					'topic_authority'     => 0,
					'overall_score'       => (int) $seo_score,
					'suggestions'         => $suggestions,
					'generated_at'        => current_time( 'mysql', true ),
				)
			)
		);
		++$migrated;
	}

	/**
	 * @return int[]
	 */
	private function find_post_ids(): array {
		$keys       = array_unique( array_values( self::POST_META_MAP ) );
		$meta_query = array( 'relation' => 'OR' );

		foreach ( $keys as $key ) {
			$meta_query[] = array(
				'key'     => $key,
				'value'   => '',
				'compare' => '!=',
			);
		}

		return get_posts(
			array(
				'post_type'      => PostSeoMetaFields::POST_TYPES,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
	}

	/**
	 * @param string $field     The `PostSeoMetaFields::META_KEYS` field name.
	 * @param mixed  $raw_value The raw postmeta value.
	 * @return mixed
	 */
	private function normalize_post_value( string $field, $raw_value ) {
		// Yoast stores these as the string '1' for "on", '0'/absent for "off".
		if ( 'robots_noindex' === $field || 'robots_nofollow' === $field ) {
			return '1' === (string) $raw_value;
		}

		return $raw_value;
	}

	// --------------------------------------------------------------------- Sitewide settings.

	/**
	 * @param bool $overwrite Passed through from migrate().
	 * @param int  $migrated  Running total, by reference.
	 * @param int  $skipped   Running total, by reference.
	 * @return void
	 */
	private function migrate_settings( bool $overwrite, int &$migrated, int &$skipped ): void {
		$values = $this->build_settings_values();

		if ( empty( $values ) ) {
			return;
		}

		$settings = wp_parse_args( get_option( Utill::VULOPILOT_SETTINGS_KEY, array() ), Utill::VULOPILOT_SETTINGS_DEFAULTS );
		$changed  = false;

		foreach ( $values as $field => $value ) {
			$is_customized = isset( $settings[ $field ] )
				&& $settings[ $field ] !== ( Utill::VULOPILOT_SETTINGS_DEFAULTS[ $field ] ?? null );

			if ( $is_customized && ! $overwrite ) {
				++$skipped;
				continue;
			}

			$settings[ $field ] = $value;
			$changed            = true;
			++$migrated;
		}

		if ( $changed ) {
			update_option( Utill::VULOPILOT_SETTINGS_KEY, $settings );
		}
	}

	/**
	 * Every VuloPilot settings field Yoast has real, non-empty data for.
	 *
	 * @return array
	 */
	private function build_settings_values(): array {
		$wpseo  = get_option( 'wpseo', array() );
		$social = get_option( 'wpseo_social', array() );
		$titles = get_option( 'wpseo_titles', array() );

		if ( ! is_array( $wpseo ) || ! is_array( $social ) || ! is_array( $titles ) ) {
			return array();
		}

		$values = array();

		$this->maybe_set_string( $values, 'webmaster_google_verification', $wpseo['googleverify'] ?? '' );
		$this->maybe_set_string( $values, 'webmaster_bing_verification', $wpseo['msverify'] ?? '' );
		$this->maybe_set_string( $values, 'webmaster_baidu_verification', $wpseo['baiduverify'] ?? '' );
		$this->maybe_set_string( $values, 'webmaster_yandex_verification', $wpseo['yandexverify'] ?? '' );
		$this->maybe_set_string( $values, 'indexnow_api_key', $wpseo['index_now_key'] ?? '' );

		$this->maybe_set_string( $values, 'webmaster_pinterest_verification', $social['pinterestverify'] ?? '' );
		$this->maybe_set_string( $values, 'social_twitter_card_type', $social['twitter_card_type'] ?? '' );

		if ( ! empty( $social['og_default_image_id'] ) ) {
			$values['social_default_image_id'] = absint( $social['og_default_image_id'] );
		}

		$profile_urls = array_values(
			array_filter(
				array_merge(
					array(
						(string) ( $social['facebook_site'] ?? '' ),
						(string) ( $social['instagram_url'] ?? '' ),
						(string) ( $social['linkedin_url'] ?? '' ),
						(string) ( $social['pinterest_url'] ?? '' ),
						(string) ( $social['youtube_url'] ?? '' ),
						(string) ( $social['mastodon_url'] ?? '' ),
						(string) ( $social['wikipedia_url'] ?? '' ),
					),
					is_array( $social['other_social_urls'] ?? null ) ? array_map( 'strval', $social['other_social_urls'] ) : array()
				)
			)
		);

		if ( ! empty( $profile_urls ) ) {
			$values['social_profile_urls'] = implode( "\n", $profile_urls );
		}

		if ( isset( $titles['separator'] ) && isset( self::SEPARATOR_MAP[ $titles['separator'] ] ) ) {
			$values['title_separator'] = self::SEPARATOR_MAP[ $titles['separator'] ];
		}

		foreach ( self::FIXED_TITLE_FIELD_MAP as $vulopilot_field => $yoast_key ) {
			$raw = $titles[ $yoast_key ] ?? '';

			if ( is_string( $raw ) && '' !== trim( $raw ) ) {
				$context    = false !== strpos( $vulopilot_field, '_author' ) ? 'author' : 'default';
				$translated = $this->translate_yoast_template( $raw, $context );

				if ( '' !== $translated ) {
					$values[ $vulopilot_field ] = $translated;
				}
			}
		}

		if ( isset( $titles['noindex-author-wpseo'] ) ) {
			$values['robots_noindex_author'] = ! empty( $titles['noindex-author-wpseo'] )
				? array( 'robots_noindex_author' )
				: array();
		}

		if ( isset( $titles['noindex-author-noposts-wpseo'] ) ) {
			$values['robots_noindex_author_without_posts'] = ! empty( $titles['noindex-author-noposts-wpseo'] )
				? array( 'robots_noindex_author_without_posts' )
				: array();
		}

		$this->migrate_dynamic_templates( $values, $titles );
		$this->migrate_entity_identity( $values, $titles );

		return $values;
	}

	/**
	 * Every post type's/taxonomy's own dynamic `title-{slug}`/`metadesc-{slug}`/ `title-tax-{slug}`/`metadesc-tax-{slug}` key.
	 *
	 * @param array $values Field values being built, by reference.
	 * @param array $titles The raw `wpseo_titles` option.
	 * @return void
	 */
	private function migrate_dynamic_templates( array &$values, array $titles ): void {
		$flat_post_types = array(
			'post' => 'post',
			'page' => 'page',
		);
		$flat_taxonomies = array(
			'category' => 'category',
			'post_tag' => 'tag',
		);

		$post_type_titles       = array();
		$post_type_descriptions = array();
		$taxonomy_titles        = array();
		$taxonomy_descriptions  = array();

		foreach ( $titles as $key => $value ) {
			if ( ! is_string( $value ) || '' === trim( $value ) || in_array( $key, self::FIXED_TITLE_KEYS, true ) ) {
				continue;
			}

			$translated = $this->translate_yoast_template( $value );

			if ( preg_match( '/^title-tax-(.+)$/', $key, $matches ) ) {
				$slug = $matches[1];

				if ( isset( $flat_taxonomies[ $slug ] ) ) {
					$this->maybe_set_string( $values, "title_format_{$flat_taxonomies[ $slug ]}", $translated );
				} else {
					$taxonomy_titles[ $slug ] = $translated;
				}
			} elseif ( preg_match( '/^metadesc-tax-(.+)$/', $key, $matches ) ) {
				$slug = $matches[1];

				if ( isset( $flat_taxonomies[ $slug ] ) ) {
					$this->maybe_set_string( $values, "description_format_{$flat_taxonomies[ $slug ]}", $translated );
				} else {
					$taxonomy_descriptions[ $slug ] = $translated;
				}
			} elseif ( preg_match( '/^title-(?!tax-)([a-z0-9_-]+)$/i', $key, $matches ) ) {
				$slug = $matches[1];

				if ( isset( $flat_post_types[ $slug ] ) ) {
					$this->maybe_set_string( $values, "title_format_{$flat_post_types[ $slug ]}", $translated );
				} else {
					$post_type_titles[ $slug ] = $translated;
				}
			} elseif ( preg_match( '/^metadesc-(?!tax-)([a-z0-9_-]+)$/i', $key, $matches ) ) {
				$slug = $matches[1];

				if ( isset( $flat_post_types[ $slug ] ) ) {
					$this->maybe_set_string( $values, "description_format_{$flat_post_types[ $slug ]}", $translated );
				} else {
					$post_type_descriptions[ $slug ] = $translated;
				}
			}
		}

		if ( ! empty( $post_type_titles ) ) {
			$values['title_format_post_types'] = $post_type_titles;
		}

		if ( ! empty( $post_type_descriptions ) ) {
			$values['description_format_post_types'] = $post_type_descriptions;
		}

		if ( ! empty( $taxonomy_titles ) ) {
			$values['title_format_taxonomies'] = $taxonomy_titles;
		}

		if ( ! empty( $taxonomy_descriptions ) ) {
			$values['description_format_taxonomies'] = $taxonomy_descriptions;
		}
	}

	/**
	 * Yoast's Knowledge Graph identity.
	 *
	 * @param array $values Field values being built, by reference.
	 * @param array $titles The raw `wpseo_titles` option.
	 * @return void
	 */
	private function migrate_entity_identity( array &$values, array $titles ): void {
		if ( isset( $titles['company_or_person'] ) ) {
			$type_map = array(
				'person'  => 'Person',
				'company' => 'Organization',
			);

			if ( isset( $type_map[ $titles['company_or_person'] ] ) ) {
				$values['entity_business_type'] = $type_map[ $titles['company_or_person'] ];
			}
		}

		$is_person = 'person' === ( $titles['company_or_person'] ?? '' );
		$name      = $is_person ? ( $titles['person_name'] ?? '' ) : ( $titles['company_name'] ?? '' );
		$name      = '' !== trim( (string) $name ) ? $name : ( $titles['website_name'] ?? '' );

		$this->maybe_set_string( $values, 'entity_business_name', $name );

		if ( ! empty( $titles['company_logo_id'] ) ) {
			$values['entity_business_logo_id'] = absint( $titles['company_logo_id'] );
		}
	}

	/**
	 * Yoast's `%%variable%%` template syntax into VuloPilot's `%variable%` one.
	 *
	 * @param string $template Raw Yoast template.
	 * @param string $context  `'author'` for `title-author-wpseo`/`metadesc-author-wpseo`.
	 * @return string
	 */
	private function translate_yoast_template( string $template, string $context = 'default' ): string {
		$map = array(
			'%%sitename%%'     => '%site_title%',
			'%%sitedesc%%'     => '%site_description%',
			'%%sep%%'          => '%sep%',
			'%%searchphrase%%' => '%search_term%',
			// `%%title%%` means "this item's own title" everywhere.
			'%%title%%'        => '%post_title%',
			'%%name%%'         => 'author' === $context ? '%author_name%' : '%post_title%',
		);

		$translated = strtr( $template, $map );
		$translated = preg_replace( '/%%[a-z0-9_-]+%%/i', '', $translated );
		$translated = preg_replace( '/\s{2,}/', ' ', (string) $translated );

		return trim( (string) $translated );
	}

	/**
	 * Sets `$values[$field]` only when `$raw` is a real, non-empty string.
	 *
	 * @param array  $values Field values being built, by reference.
	 * @param string $field  VuloPilot settings field name.
	 * @param mixed  $raw    Raw Yoast value.
	 * @return void
	 */
	private function maybe_set_string( array &$values, string $field, $raw ): void {
		$value = trim( (string) $raw );

		if ( '' !== $value ) {
			$values[ $field ] = $value;
		}
	}
}
