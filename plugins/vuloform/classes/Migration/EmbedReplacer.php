<?php
/**
 * EmbedReplacer class file.
 *
 * @package VuloForm
 */

namespace VuloForm\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Points a source plugin's form embeds at the VuloForm forms they were migrated into, wherever a
 * site keeps them: post content (shortcodes and blocks, in every post type including reusable
 * blocks and block-theme templates), text/HTML/block widgets, and Elementor page data.
 *
 * A shortcode becomes `[vuloform id="M"]`, a block becomes VuloForm's own `vuloform/form` block.
 * An embed whose form was not migrated is left exactly as it is.
 */
class EmbedReplacer {

	/**
	 * Widget options and the instance key holding their content.
	 */
	const WIDGETS = array(
		'widget_text'        => 'text',
		'widget_custom_html' => 'content',
		'widget_block'       => 'content',
	);

	/**
	 * @var string[] Shortcode tags.
	 */
	private $tags;

	/**
	 * @var string[] Shortcode attributes that may name the form, in order of preference.
	 */
	private $id_attrs;

	/**
	 * @var array<string, string[]> Block name => block attributes that may name the form.
	 */
	private $blocks;

	/**
	 * @var array<string, int> Any reference to a source form (id, hash, key) => VuloForm form id.
	 */
	private $id_map;

	/**
	 * @var string Pattern matching the shortcodes, '' when there are none.
	 */
	private $shortcode_regex = '';

	/**
	 * @var array<string, string> Block name => pattern matching that block.
	 */
	private $block_regexes = array();

	/**
	 * @var array{posts_updated: int, references_updated: int} Places changed, embeds changed.
	 */
	private $totals = array(
		'posts_updated'      => 0,
		'references_updated' => 0,
	);

	/**
	 * @param string[]                $tags     Shortcode tags.
	 * @param string[]                $id_attrs Shortcode attributes that may name the form.
	 * @param array<string, string[]> $blocks   Block name => attributes that may name the form.
	 * @param array<string, int>      $id_map   Source reference => VuloForm form id.
	 */
	public function __construct( array $tags, array $id_attrs, array $blocks, array $id_map ) {
		$this->tags     = $tags;
		$this->id_attrs = $id_attrs;
		$this->blocks   = $blocks;
		$this->id_map   = $id_map;

		if ( $tags ) {
			$this->shortcode_regex = '/' . get_shortcode_regex( $tags ) . '/';
		}

		foreach ( array_keys( $blocks ) as $name ) {
			$quoted = preg_quote( $name, '/' );
			// The opening comment and attribute pattern are core's own (WP_Block_Parser); a block that
			// is not self-closing runs to its closing comment.
			$this->block_regexes[ $name ] = '/<!--\s+wp:' . $quoted . '\s+(\{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?}\s+)?(\/)?-->(?(2)|.*?<!--\s+\/wp:' . $quoted . '\s+-->)/s';
		}
	}

	/**
	 * Rewrites every place the site keeps embeds.
	 *
	 * @return array{posts_updated: int, references_updated: int} Places changed, embeds changed.
	 */
	public function run(): array {
		if ( $this->id_map && ( $this->tags || $this->blocks ) ) {
			$this->rewrite_posts();
			$this->rewrite_widgets();
			$this->rewrite_elementor();
		}

		return $this->totals;
	}

	/**
	 * @param int $count Embeds rewritten in one place.
	 * @return void
	 */
	private function counted( int $count ): void {
		++$this->totals['posts_updated'];
		$this->totals['references_updated'] += $count;
	}

	/**
	 * Rewrites the embeds in one piece of content.
	 *
	 * @param string $content Post content or widget text.
	 * @param int    $count   Incremented once per embed rewritten.
	 * @return string
	 */
	public function rewrite( string $content, int &$count ): string {
		// Blocks first: Contact Form 7's block wraps its own shortcode, which goes with it.
		foreach ( $this->blocks as $name => $attrs ) {
			if ( false !== strpos( $content, 'wp:' . $name ) ) {
				$content = $this->rewrite_block( $content, $name, $attrs, $count );
			}
		}

		if ( $this->shortcode_regex && false !== strpos( $content, '[' ) ) {
			$content = $this->rewrite_shortcodes( $content, $count );
		}

		return $content;
	}

	/**
	 * @param string   $content Content.
	 * @param string   $name    Block name, e.g. `wpforms/form-selector`.
	 * @param string[] $attrs   Attributes that may hold the form's id.
	 * @param int      $count   Incremented per block rewritten.
	 * @return string
	 */
	private function rewrite_block( string $content, string $name, array $attrs, int &$count ): string {
		$result = preg_replace_callback(
			$this->block_regexes[ $name ],
			function ( $found ) use ( $attrs, &$count ) {
				$atts    = isset( $found[1] ) ? json_decode( trim( $found[1] ), true ) : null;
				$atts    = is_array( $atts ) ? $atts : array();
				$form_id = $this->form_for( $atts, $attrs );

				if ( ! $form_id ) {
					return $found[0];
				}

				$new = array( 'formId' => $form_id );

				if ( isset( $atts['align'] ) && in_array( $atts['align'], array( 'wide', 'full' ), true ) ) {
					$new['align'] = $atts['align'];
				}

				if ( ! empty( $atts['className'] ) && is_string( $atts['className'] ) ) {
					$new['className'] = $atts['className'];
				}

				++$count;

				return get_comment_delimited_block_content( 'vuloform/form', $new, '' );
			},
			$content
		);

		return null === $result ? $content : $result;
	}

	/**
	 * @param string $content Content.
	 * @param int    $count   Incremented per shortcode rewritten.
	 * @return string
	 */
	private function rewrite_shortcodes( string $content, int &$count ): string {
		$result = preg_replace_callback(
			$this->shortcode_regex,
			function ( $found ) use ( &$count ) {
				// `[[tag]]` is how a page shows a shortcode as text instead of running it.
				if ( '[' === $found[1] && ']' === $found[6] ) {
					return $found[0];
				}

				$atts    = shortcode_parse_atts( $found[3] );
				$form_id = $this->form_for( is_array( $atts ) ? $atts : array(), $this->id_attrs );

				if ( ! $form_id ) {
					return $found[0];
				}

				++$count;

				return '[vuloform id="' . $form_id . '"]';
			},
			$content
		);

		return null === $result ? $content : $result;
	}

	/**
	 * @param array    $atts  An embed's attributes.
	 * @param string[] $names Which of them may name the form, in order of preference.
	 * @return int VuloForm form id, 0 when the embed's form was not migrated.
	 */
	private function form_for( array $atts, array $names ): int {
		foreach ( $names as $name ) {
			if ( isset( $atts[ $name ] ) && is_scalar( $atts[ $name ] ) ) {
				$reference = trim( (string) $atts[ $name ] );

				if ( isset( $this->id_map[ $reference ] ) ) {
					return (int) $this->id_map[ $reference ];
				}
			}
		}

		return 0;
	}

	/**
	 * Every post type and status except revisions and trash, so drafts, reusable blocks and
	 * block-theme templates are covered too.
	 *
	 * @return void
	 */
	private function rewrite_posts(): void {
		global $wpdb;

		$ids = array_map( 'intval', $this->ids_containing( $wpdb->posts, 'ID', 'post_content', "post_type <> 'revision' AND post_status NOT IN ( 'trash', 'auto-draft' )" ) );

		if ( ! $ids ) {
			return;
		}

		_prime_post_caches( $ids, false, false );

		// Only the embed changes, so the rest of the content must come back exactly as stored, even
		// for an administrator who may not post unfiltered HTML (multisite).
		$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );

		if ( $kses ) {
			kses_remove_filters();
		}

		foreach ( $ids as $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post ) {
				continue;
			}

			$count   = 0;
			$content = $this->rewrite( (string) $post->post_content, $count );

			if ( $count > 0 ) {
				// wp_update_post() unslashes what it is given; without this, block attributes lose
				// their backslashes.
				wp_update_post(
					array(
						'ID'           => $post->ID,
						'post_content' => wp_slash( $content ),
					)
				);

				$this->counted( $count );
			}
		}

		if ( $kses ) {
			kses_init_filters();
		}
	}

	/**
	 * @return void
	 */
	private function rewrite_widgets(): void {
		foreach ( self::WIDGETS as $option => $key ) {
			$instances = get_option( $option );

			if ( ! is_array( $instances ) ) {
				continue;
			}

			$changed = false;

			foreach ( $instances as $number => $instance ) {
				if ( ! is_array( $instance ) || ! isset( $instance[ $key ] ) || ! is_string( $instance[ $key ] ) ) {
					continue;
				}

				$count = 0;
				$text  = $this->rewrite( $instance[ $key ], $count );

				if ( $count > 0 ) {
					$instances[ $number ][ $key ] = $text;
					$changed                      = true;

					$this->counted( $count );
				}
			}

			if ( $changed ) {
				update_option( $option, $instances );
			}
		}
	}

	/**
	 * Elementor keeps a page's layout, shortcode widgets included, as JSON in `_elementor_data` and
	 * renders from that, not from the post content.
	 *
	 * @return void
	 */
	private function rewrite_elementor(): void {
		global $wpdb;

		$ids = array_map( 'intval', $this->ids_containing( $wpdb->postmeta, 'post_id', 'meta_value', "meta_key = '_elementor_data'", false ) );

		if ( ! $ids ) {
			return;
		}

		update_meta_cache( 'post', $ids );

		foreach ( $ids as $post_id ) {
			$data = json_decode( (string) get_post_meta( $post_id, '_elementor_data', true ), true );

			if ( ! is_array( $data ) ) {
				continue;
			}

			$count = 0;

			array_walk_recursive(
				$data,
				function ( &$value ) use ( &$count ) {
					if ( is_string( $value ) && false !== strpos( $value, '[' ) ) {
						$value = $this->rewrite_shortcodes( $value, $count );
					}
				}
			);

			if ( $count > 0 ) {
				// Slashed and encoded the way Elementor saves it.
				update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
				// Elementor's cached render of the page would keep showing the old form.
				delete_post_meta( $post_id, '_elementor_element_cache' );

				$this->counted( $count );
			}
		}
	}

	/**
	 * Ids of the rows whose column mentions one of the tags or blocks.
	 *
	 * @param string $table       Table name.
	 * @param string $id_column   Column to return.
	 * @param string $text_column Column to search.
	 * @param string $where       Fixed condition (no user input).
	 * @param bool   $blocks      Whether to look for blocks too.
	 * @return string[]
	 */
	private function ids_containing( string $table, string $id_column, string $text_column, string $where, bool $blocks = true ): array {
		global $wpdb;

		$likes = array();

		foreach ( $this->tags as $tag ) {
			$likes[] = '%[' . $wpdb->esc_like( $tag ) . '%';
		}

		foreach ( $blocks ? array_keys( $this->blocks ) : array() as $name ) {
			$likes[] = '%wp:' . $wpdb->esc_like( $name ) . '%';
		}

		if ( ! $likes ) {
			return array();
		}

		$matches = implode( ' OR ', array_fill( 0, count( $likes ), "{$text_column} LIKE %s" ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- table, columns and $where are fixed by this class; every LIKE value is a placeholder.
		return (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT {$id_column} FROM {$table} WHERE {$where} AND ( {$matches} )", $likes ) );
	}
}
