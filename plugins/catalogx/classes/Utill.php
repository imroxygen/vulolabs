<?php
/**
 * CatalogX Utill class file.
 *
 * @package CatalogX
 */

namespace CatalogX;

defined( 'ABSPATH' ) || exit;

/**
 * CatalogX Utill class
 *
 * @class       Utill class
 * @version     6.0.0
 * @author      MultiVendorX
 */
class Utill {
    /**
     * Core custom database tables used by CatalogX.
     *
     * These tables store enquiry data, rules configuration,
     * and enquiry message history.
     *
     * @var array<string, string>
     */
    public const TABLES = array(
        'enquiry' => 'catalogx_enquiry',
        'rule'    => 'catalogx_rules',
        'message' => 'catalogx_messages',
        'webhooks' => 'catalogx_webhooks',
    );

    /**
     * Option keys used for storing CatalogX module settings
     * in the WordPress options table.
     *
     * Each key represents a settings section or module and maps
     * to its corresponding database option name.
     *
     * @var array<string, string>
     */
    public const CATALOGX_SETTINGS = array(
        'wholesale'                     => 'catalogx_wholesale_settings',
        'wholesale-registration'        => 'catalogx_wholesale_registration_settings',
        'enquiry-quote-exclusion'       => 'catalogx_enquiry_quote_exclusion_settings',
        'enquiry-email-template'        => 'catalogx_enquiry_email_template_settings',
        'tools'                         => 'catalogx_tools_settings',
        'enquiry-form-customization'    => 'catalogx_enquiry_form_customization_settings',
        'enquiry-catalog-customization' => 'catalogx_enquiry_catalog_customization_settings',
        'customer-engagement'           => 'catalogx_customer_engagement_settings',
        'pages-shortcodes'              => 'catalogx_pages_shortcodes_settings',
    );

    /**
     * Option keys used for storing internal plugin states,
     * installation flags, and metadata in the WordPress options table.
     *
     * These values are primarily used during plugin setup,
     * activation, onboarding, and version management.
     *
     * @var array<string, string>
     */
    public const CATALOGX_OTHER_SETTINGS = array(
        'run_installer'       => 'catalogx_run_installer',
        'installed'           => 'catalogx_installed',
        'plugin_activated'    => 'catalogx_plugin_activated',
        'plugin_page_install' => 'dc_product_vendor_plugin_page_install',
        'tour_completed'      => 'catalogx_tour_completed',
        'plugin_db_version'   => 'catalogx_version',
        'log_file'            => 'catalogx_log_file',
        'vulomail_notice_dismissal_time'     => 'catalogx_vulomail_notice_dismissed_at',
    );

    /**
     * Option key used to store the list of active CatalogX modules.
     *
     * The value typically contains an array of enabled module identifiers.
     *
     * @var string
     */
    public const ACTIVE_MODULES_DB_KEY = 'catalogx_all_active_module_list';

    /**
     * Check is Catalog Pro is active or not.
     *
     * @return bool
     */
    public static function catalogx_is_data_populated() {
        return apply_filters( 'catalogx_has_populated_data', false );
    }

    /**
     * Get other templates ( e.g. product attributes ) passing attributes and including the file.
     *
     * @access public
     * @param mixed $template_name The name of the template file to load.
     * @param array $args ( default: array() ) .
     * @return void
     */
    public static function get_template( $template_name, $args = array() ) {

        // Check if the template exists in the theme.
        $theme_template = get_stylesheet_directory() . '/woocommerce-catalog-enquiry/' . $template_name;

        // Use the theme template if it exists, otherwise use the plugin template.
        $located = file_exists( $theme_template ) ? $theme_template : CatalogX()->plugin_path . 'templates/' . $template_name;

        // load_template() doesn't extract $args like wc_get_template() does.
        if ( $args && is_array( $args ) ) {
            extract( $args ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
        }

        include $located;
    }


    /**
     * Create atachment from array of fiels.
     *
     * @param mixed  $uploaded_file Array representing the uploaded file.
     * @param string $post_status   Attachment post status. Default 'inherit' (public, as a normal
     *                              Media Library item). Pass 'private' to keep it out of public listing/URLs.
     * @return int|\WP_Error
     */
    public static function create_attachment_from_files_array( $uploaded_file, $post_status = 'inherit' ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        // Handle the file upload.
        $upload = wp_handle_upload( $uploaded_file, array( 'test_form' => false ) );

        if ( ! empty( $upload['error'] ) ) {
            return 0;
        }

        // Prepare the attachment.
        $file_path = $upload['file'];
        $file_name = basename( $file_path );
        $file_type = wp_check_filetype( $file_name, null );

        // Create attachment post.
        $attachment = array(
            'guid'           => $upload['url'],
            'post_mime_type' => $file_type['type'],
            'post_title'     => preg_replace( '/\.[^.]+$/', '', $file_name ),
            'post_content'   => '',
            'post_status'    => $post_status,
        );

        // Insert attachment into the media library.
        $attachment_id = wp_insert_attachment( $attachment, $file_path );

        if ( ! is_wp_error( $attachment_id ) ) {
            // Generate metadata for the attachment, and update the attachment.
            $attachment_data = wp_generate_attachment_metadata( $attachment_id, $file_path );
            wp_update_attachment_metadata( $attachment_id, $attachment_data );

            return $attachment_id; // Return the attachment ID.
        }

        return 0;
    }

    /**
     * Whether Settings → Access Rules excludes a product from one feature: the product itself, or one of its
     * categories, tags or brands, is on that feature's exclusion lists.
     *
     * @param int    $product_id Product id.
     * @param string $feature    Feature whose lists apply: 'catalog', 'enquiry' or 'quote'.
     * @return bool
     */
    public static function is_product_excluded( $product_id, $feature ) {
        $settings  = CatalogX()->setting->get_option( 'catalogx_enquiry_quote_exclusion_settings', array() );
        $exclusion = $settings['exclusion'] ?? array();

        $excluded_ids = static function ( $list ) use ( $exclusion, $feature ) {
            return array_map( 'intval', (array) ( $exclusion[ "{$feature}_exclusion_value_{$list}_list" ] ?? array() ) );
        };

        if ( in_array( (int) $product_id, $excluded_ids( 'product' ), true ) ) {
            return true;
        }

        $taxonomies = array(
            'category' => 'product_cat',
            'tag'      => 'product_tag',
            'brand'    => 'product_brand',
        );

        foreach ( $taxonomies as $list => $taxonomy ) {
            $excluded = $excluded_ids( $list );
            if ( empty( $excluded ) ) {
                continue;
            }

            // A store without the taxonomy (brands came with WooCommerce 9.6) has nothing to exclude by it.
            $terms = wp_get_post_terms( $product_id, $taxonomy, array( 'fields' => 'ids' ) );
            if ( ! is_wp_error( $terms ) && array_intersect( $excluded, $terms ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check the plugin is active or not
     *
     * @param string $name Optional. Plugin name to check. Supported: 'notifima', 'multivendorx'.
     * @return bool
     */
    public static function is_active_plugin( $name = '' ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        if ( 'notifima' === $name ) {
            return is_plugin_active( 'woocommerce-product-stock-alert/product_stock_alert.php' );
        }

        if ( 'multivendorx' === $name ) {
            return is_plugin_active( 'dc-woocommerce-multi-vendor/dc_product_vendor.php' );
        }

        return false;
    }

    /**
     * WPML support for language translation
     *
     * @param string $context The translation context (used by WPML).
     * @param string $name The name of the string to translate.
     * @param string $default_value The default string to return if no translation is found.
     * @return string The translated string.
     */
    public static function get_translated_string( $context, $name, $default_value ) {
        if ( function_exists( 'icl_t' ) ) {
            return icl_t( $context, $name, $default_value );
        }

        return $default_value;
    }
    /**
     * Validate REST nonce.
     *
     * @param \WP_REST_Request $request Request object.
     * @return true|\WP_Error
     */
    public static function validate_nonce( $request ) {
        $nonce = sanitize_text_field( $request->get_header( 'X-WP-Nonce' ) );

        if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
            $error = new \WP_Error(
                'invalid_nonce',
                esc_html__( 'Invalid nonce.', 'woocommerce-catalog-enquiry' ),
                array( 'status' => 403 )
            );

            CatalogX()->logger->log( $error );

            return $error;
        }

        return true;
    }

    /**
	 * Convert WordPress PHP date format to React date picker format
	 *
	 * @param string $date_format WordPress PHP date format.
	 * @return string React date picker format.
	 */
	public static function wp_to_react_date_format( $date_format ) {
		static $map = array(
			'Y' => 'YYYY',
			'y' => 'YY',
			'F' => 'MMMM',
			'M' => 'MMM',
			'm' => 'MM',
			'n' => 'M',
			'd' => 'DD',
			'j' => 'D',
			'l' => 'dddd',
			'D' => 'ddd',
			'H' => 'HH',
			'G' => 'H',
			'h' => 'hh',
			'g' => 'h',
			'i' => 'mm',
			's' => 'ss',
			'A' => 'A',
			'a' => 'a',
		);

		return strtr( $date_format, $map );
	}

    /**
     * Get the {field_label} replacement tags available in the enquiry form builder.
     *
     * @return array
     */
    public static function get_tags_enquiry_form() {
        $tags = array();

        $form_settings = CatalogX()->setting->get_setting( 'enquiry_form_tabs', array() );
        if ( empty( $form_settings['enquiry_form_builder']['formfieldlist'] ) ) {
            return $tags;
        }

        $excluded_types = array( 'button', 'title', 'richtext' );

        foreach ( $form_settings['enquiry_form_builder']['formfieldlist'] as $field ) {
            if ( empty( $field['type'] ) || in_array( $field['type'], $excluded_types, true ) ) {
                continue;
            }

            $name  = $field['name'] ?? '';
            $label = $field['label'] ?? '';

            $tag = sprintf(
                '{%s_%s}',
                sanitize_title_with_dashes( $name ),
                sanitize_title_with_dashes( $label )
            );

            // Convert dashes to underscores.
            $tag = str_replace( '-', '_', $tag );

            $tags[] = $tag;
        }

        return $tags;
    }

    /**
     * Handle server exception response.
     *
     * @param \Exception $exception Exception object.
     * @return \WP_Error
     */
    public static function server_error( \Exception $exception ) {

        CatalogX()->logger->log( $exception );

        return new \WP_Error(
            'server_error',
            esc_html__( 'Unexpected server error.', 'woocommerce-catalog-enquiry' ),
            array(
                'status' => 500,
            )
        );
    }

    /**
     * Generic REST API capability check, shared by CatalogX controllers/routes
     * through their `permission_callback`, instead of each controller
     * re-checking `current_user_can()` and building its own error response.
     *
     * Grants access when the current user has at least one of the given
     * capabilities; otherwise returns a `WP_Error` with the appropriate
     * 401 (not logged in) or 403 (logged in, but lacking the capability) status.
     *
     * @param string|array $capabilities One capability, or an array of
     *                                   capabilities. Access is granted if the
     *                                   current user has any one of them.
     * @param string       $context      Optional context used by the permissions
     *                                   filter.
     * @param string       $setting_key  Optional setting key for additional access check.
     * @return true|\WP_Error
     */
    public static function current_user_has_capability( $capabilities, $context = '', $setting_key = '' ) {
        $user_id = CatalogX()->current_user_id;

        // Allow non-logged-in users when permission is set to everyone.
        if ( 0 === $user_id && ! empty( $setting_key ) && 'everyone' === CatalogX()->setting->get_setting( $setting_key, 'everyone' ) ) {
            return true;
        }

        $capabilities = apply_filters( 'catalogx_permissions_check', $capabilities, $context );

        foreach ( (array) $capabilities as $capability ) {
            if ( current_user_can( $capability ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
                return true;
            }
        }

        return false;
    }
}
