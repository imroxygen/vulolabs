<?php
/**
 * Rest class file.
 *
 * @package VuloCart
 */

namespace VuloCart\ProductVariants;

use VuloCart\RestAPI\Routes;

defined( 'ABSPATH' ) || exit;

/**
 * Variant routes, all admin-only:
 *
 * - `GET|PUT /products/{id}/variant-setup` - the whole setup of a Variable product as `variants_config`
 *   (swatch shape, default variant, options with their values, and one entry per variant). The product editor's
 *   Save sends it once the product itself is saved (`vulocart_product_after_save`).
 * - `GET /products/{id}/product-variants` - the stored variant rows.
 * - `PUT|DELETE /product-variants/{id}` - one variant's price, stock and SKU.
 *
 * @class       Rest class
 * @version     1.2.0
 * @author      VuloLabs
 */
class Rest extends \WP_REST_Controller {

    use Routes;

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'product-variants';

    /**
     * Owns the variant tables.
     *
     * @var Util
     */
    private $util;

    /**
     * Rest constructor.
     *
     * @param Util $util Owns the variant tables.
     */
    public function __construct( Util $util ) {
        $this->util = $util;

        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Registers the routes.
     *
     * @return void
     */
    public function register_routes(): void {
        $this->add_routes(
            array(
                array( \WP_REST_Server::READABLE, '/products/(?P<id>\d+)/variant-setup', 'get_setup', 'permissions_check' ),
                array( \WP_REST_Server::EDITABLE, '/products/(?P<id>\d+)/variant-setup', 'save_setup', 'permissions_check' ),
                array( \WP_REST_Server::READABLE, '/products/(?P<id>\d+)/product-variants', 'get_items', 'permissions_check' ),
                array( \WP_REST_Server::EDITABLE, '/product-variants/(?P<id>\d+)', 'update_item', 'permissions_check' ),
                array( \WP_REST_Server::DELETABLE, '/product-variants/(?P<id>\d+)', 'delete_item', 'permissions_check' ),
            )
        );
    }

    /**
     * Who can manage variants.
     *
     * @return bool
     */
    public function permissions_check() {
        return current_user_can( 'manage_options' );
    }

    /**
     * A stored row as returned by the per-variant routes.
     *
     * @param array<string, mixed> $row Raw row.
     * @return array<string, mixed>
     */
    private function prepare_for_response( array $row ): array {
        return array(
            'id'               => (int) $row['id'],
            'product_id'       => (int) $row['product_id'],
            'key'              => (string) $row['variant_key'],
            'attribute_values' => $row['attribute_values'] ? json_decode( $row['attribute_values'], true ) : new \stdClass(),
            'enabled'          => (bool) $row['enabled'],
            'sku'              => $row['sku'],
            'price'            => null === $row['price'] ? null : (float) $row['price'],
            'sale_price'       => null === $row['sale_price'] ? null : (float) $row['sale_price'],
            'stock_quantity'   => null === $row['stock_quantity'] ? null : (int) $row['stock_quantity'],
            'stock_status'     => $row['stock_status'],
        );
    }

    /**
     * The product, or a 404.
     *
     * @param int $product_id Product id.
     * @return \VuloCart\Product\Product|\WP_Error
     */
    private function product( int $product_id ) {
        $product = VuloCart()->product_service->get_product( $product_id );

        return $product ? $product : new \WP_Error( 'vulocart_product_not_found', esc_html__( 'No product exists with this id.', 'vulocart' ), array( 'status' => 404 ) );
    }

    /**
     * Stored variant rows of a product.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_items( $request ) {
        $product = $this->product( absint( $request->get_param( 'id' ) ) );

        return is_wp_error( $product ) ? $product : rest_ensure_response( array_map( array( $this, 'prepare_for_response' ), $this->util->list_for_product( (int) $product->id ) ) );
    }

    /**
     * A product's `variants_config`.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_setup( $request ) {
        $product = $this->product( absint( $request->get_param( 'id' ) ) );

        return is_wp_error( $product ) ? $product : rest_ensure_response( array( 'variants_config' => $this->config_response( (int) $product->id ) ) );
    }

    /**
     * Saves a Variable product's `variants_config`, then sets the product's own price to the lowest price of its
     * variants that are on (what listings and "From" prices show).
     *
     * @param \WP_REST_Request $request Request with `variants_config`.
     * @return \WP_REST_Response|\WP_Error
     */
    public function save_setup( $request ) {
        $product = $this->product( absint( $request->get_param( 'id' ) ) );

        if ( is_wp_error( $product ) ) {
            return $product;
        }

        if ( ! Checkout::is_variable( $product ) ) {
            return $this->invalid( __( 'Set the product type to Variable and save it before adding variants.', 'vulocart' ) );
        }

        $raw    = $request->get_param( 'variants_config' );
        $raw    = is_array( $raw ) ? $raw : array();
        $config = $this->clean_config( $raw );

        if ( is_wp_error( $config ) ) {
            return $config;
        }

        $keys = Util::variant_keys( $config['options'] );

        if ( ! $keys ) {
            return $this->invalid( __( 'Add at least one option with values', 'vulocart' ) );
        }

        if ( count( $keys ) > Util::MAX_VARIANTS ) {
            /* translators: 1: number of variants, 2: the limit. */
            return $this->invalid( sprintf( __( 'These options make %1$d variants; a product can have up to %2$d.', 'vulocart' ), count( $keys ), Util::MAX_VARIANTS ) );
        }

        $variants = $this->clean_variants( (array) ( $raw['variants'] ?? array() ), $keys, (int) $product->id );

        if ( is_wp_error( $variants ) ) {
            return $variants;
        }

        $config['default_variant'] = isset( $keys[ (string) ( $raw['default_variant'] ?? '' ) ] ) ? (string) $raw['default_variant'] : null;

        $this->util->sync_config( (int) $product->id, $config, $variants );

        $range = $this->util->price_range( (int) $product->id );

        if ( $range ) {
            VuloCart()->product_service->update_product( (int) $product->id, array( 'price' => $range['min'] ) );
        }

        return rest_ensure_response( array( 'variants_config' => $this->config_response( (int) $product->id ) ) );
    }

    /**
     * Validates swatch shape and options: up to 3 options with unique names, show-as, and values with unique labels,
     * valid hex colours and readable image attachments. Ids are kept as sent (client-generated, stable).
     *
     * @param array<string, mixed> $raw Posted `variants_config`.
     * @return array<string, mixed>|\WP_Error
     */
    private function clean_config( array $raw ) {
        $options = array();
        $names   = array();
        $ids     = array();

        foreach ( (array) ( $raw['options'] ?? array() ) as $option ) {
            $option = (array) $option;
            $id     = $this->clean_id( $option['id'] ?? '' );
            $name   = trim( sanitize_text_field( (string) ( $option['name'] ?? '' ) ) );

            if ( ! $id || isset( $ids[ $id ] ) ) {
                return $this->invalid( __( 'An option has a missing or repeated id. Reload the page and try again.', 'vulocart' ) );
            }

            if ( '' === $name ) {
                return $this->invalid( __( 'Give the option a name', 'vulocart' ) );
            }

            if ( isset( $names[ strtolower( $name ) ] ) ) {
                return $this->invalid( __( 'Another option already uses that name', 'vulocart' ) );
            }

            $ids[ $id ]                   = true;
            $names[ strtolower( $name ) ] = true;
            $show_as                      = in_array( $option['show_as'] ?? '', array( 'color', 'image', 'button', 'dropdown' ), true ) ? $option['show_as'] : 'button';
            $values                       = array();
            $labels                       = array();

            foreach ( (array) ( $option['values'] ?? array() ) as $value ) {
                $value    = (array) $value;
                $value_id = $this->clean_id( $value['id'] ?? '' );
                $label    = trim( sanitize_text_field( (string) ( $value['label'] ?? '' ) ) );

                if ( ! $value_id || isset( $ids[ $value_id ] ) ) {
                    return $this->invalid( __( 'A value has a missing or repeated id. Reload the page and try again.', 'vulocart' ) );
                }

                if ( '' === $label || isset( $labels[ strtolower( $label ) ] ) ) {
                    /* translators: %s: option name. */
                    return $this->invalid( sprintf( __( 'Every value of %s needs a different, non-empty name.', 'vulocart' ), $name ) );
                }

                $ids[ $value_id ]               = true;
                $labels[ strtolower( $label ) ] = true;
                $color                          = sanitize_hex_color( (string) ( $value['color'] ?? '' ) );

                $values[] = array(
                    'id'       => $value_id,
                    'label'    => $label,
                    'color'    => $color ? $color : null,
                    'image_id' => $this->clean_image( $value['image_id'] ?? null ),
                );
            }

            $options[] = array(
                'id'           => $id,
                'name'         => $name,
                'show_as'      => $show_as,
                'attribute_id' => ! empty( $option['attribute_id'] ) ? absint( $option['attribute_id'] ) : null,
                'values'       => $values,
            );
        }

        if ( count( $options ) > Util::MAX_OPTIONS ) {
            /* translators: %d: limit. */
            return $this->invalid( sprintf( __( 'Up to %d options per product.', 'vulocart' ), Util::MAX_OPTIONS ) );
        }

        return array(
            'swatch_shape'    => 'square' === ( $raw['swatch_shape'] ?? '' ) ? 'square' : 'round',
            'default_variant' => null,
            'options'         => $options,
        );
    }

    /**
     * Validates one entry per variant key. Variants that are on need a price; at least one must be on. A sale price
     * that is not lower than the price is dropped; empty strings become null (stock null = unlimited). SKUs must be
     * unique among the variants and not used by another product or its variants.
     *
     * @param array<int, mixed>    $raw        Posted variants.
     * @param array<string, mixed> $keys       Valid keys => labels.
     * @param int                  $product_id Product id.
     * @return array<string, array<string, mixed>>|\WP_Error
     */
    private function clean_variants( array $raw, array $keys, int $product_id ) {
        $posted = array();

        foreach ( $raw as $variant ) {
            if ( is_array( $variant ) && isset( $variant['key'] ) ) {
                $posted[ (string) $variant['key'] ] = $variant;
            }
        }

        $clean   = array();
        $skus    = array();
        $missing = 0;
        $on      = 0;

        foreach ( $keys as $key => $labels ) {
            $variant = $posted[ $key ] ?? array( 'enabled' => true );
            $label   = implode( ' / ', $labels );
            $enabled = ! array_key_exists( 'enabled', $variant ) || (bool) $variant['enabled'];
            $price   = $this->money( $variant['price'] ?? null );
            $sale    = $this->money( $variant['sale_price'] ?? null );

            if ( is_wp_error( $price ) || is_wp_error( $sale ) ) {
                /* translators: %s: variant, e.g. "Red / M". */
                return $this->invalid( sprintf( __( 'Prices of %s must be 0 or more.', 'vulocart' ), $label ) );
            }

            if ( $enabled ) {
                ++$on;
                $missing += null === $price ? 1 : 0;
            }

            $stock = $variant['stock'] ?? null;

            if ( null !== $stock && '' !== $stock && ! preg_match( '/^\d+$/', (string) $stock ) ) {
                /* translators: %s: variant. */
                return $this->invalid( sprintf( __( 'Stock of %s must be a whole number, 0 or more, or empty for unlimited.', 'vulocart' ), $label ) );
            }

            $sku = (string) $this->text( $variant['sku'] ?? null );

            if ( '' !== $sku ) {
                if ( isset( $skus[ strtolower( $sku ) ] ) || $this->sku_taken( $sku, $product_id ) ) {
                    /* translators: %s: SKU. */
                    return $this->invalid( sprintf( __( 'The SKU %s is already in use.', 'vulocart' ), $sku ) );
                }

                $skus[ strtolower( $sku ) ] = true;
            }

            $weight = $this->money( $variant['weight'] ?? null );

            $clean[ $key ] = array(
                'enabled'    => $enabled,
                'price'      => null === $price ? null : round( $price, 2 ),
                'sale_price' => null !== $sale && null !== $price && $sale < $price ? round( $sale, 2 ) : null,
                'stock'      => null === $stock || '' === $stock ? null : (int) $stock,
                'sku'        => '' === $sku ? null : $sku,
                'image_id'   => $this->clean_image( $variant['image_id'] ?? null ),
                'weight'     => is_wp_error( $weight ) ? null : $weight,
                'barcode'    => $this->text( $variant['barcode'] ?? null ),
                'note'       => $this->text( $variant['note'] ?? null ),
            );
        }

        if ( 0 === $on ) {
            return $this->invalid( __( 'Turn on at least one variant', 'vulocart' ) );
        }

        if ( $missing ) {
            /* translators: %d: number of variants. */
            return $this->invalid( sprintf( _n( '%d variant needs a price', '%d variants need a price', $missing, 'vulocart' ), $missing ) );
        }

        return $clean;
    }

    /**
     * A decimal 0 or more, null when empty, or a WP_Error.
     *
     * @param mixed $value Raw value.
     * @return float|null|\WP_Error
     */
    private function money( $value ) {
        if ( null === $value || '' === $value ) {
            return null;
        }

        return is_numeric( $value ) && (float) $value >= 0 ? round( (float) $value, 3 ) : new \WP_Error( 'vulocart_bad_number', '' );
    }

    /**
     * Trimmed text or null.
     *
     * @param mixed $value Raw value.
     * @return string|null
     */
    private function text( $value ): ?string {
        $value = trim( sanitize_text_field( (string) $value ) );

        return '' === $value ? null : $value;
    }

    /**
     * A client id like `o_col` or `v_red`.
     *
     * @param mixed $id Raw id.
     * @return string|null
     */
    private function clean_id( $id ): ?string {
        return is_string( $id ) && preg_match( '/^[A-Za-z0-9_-]{1,40}$/', $id ) ? $id : null;
    }

    /**
     * An image attachment the current user can read, or null.
     *
     * @param mixed $id Raw id.
     * @return int|null
     */
    private function clean_image( $id ): ?int {
        $id = absint( $id );

        return $id && wp_attachment_is_image( $id ) && current_user_can( 'read_post', $id ) ? $id : null;
    }

    /**
     * Whether another product (or another product's variant) already uses a SKU.
     *
     * @param string $sku        SKU.
     * @param int    $product_id This product.
     * @return bool
     */
    private function sku_taken( string $sku, int $product_id ): bool {
        global $wpdb;

        $products = $wpdb->prefix . \VuloCart\Utill::TABLES['products'];

        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$products} WHERE sku = %s AND id <> %d", $sku, $product_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
            || (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->util->get_table()} WHERE sku = %s AND product_id <> %d", $sku, $product_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
    }

    /**
     * The `variants_config` shape the editor hydrates from, plus `images` (`{id, url}`) for the ids it uses.
     *
     * @param int $product_id Product id.
     * @return array<string, mixed>
     */
    private function config_response( int $product_id ): array {
        $config   = $this->util->get_config( $product_id );
        $variants = array();
        $images   = array();

        foreach ( $config['options'] as $option ) {
            foreach ( $option['values'] as $value ) {
                if ( ! empty( $value['image_id'] ) ) {
                    $images[ (int) $value['image_id'] ] = true;
                }
            }
        }

        foreach ( $this->util->list_for_product( $product_id ) as $row ) {
            $variants[] = array(
                'key'        => (string) $row['variant_key'],
                'enabled'    => (bool) $row['enabled'],
                'price'      => null === $row['price'] ? null : number_format( (float) $row['price'], 2, '.', '' ),
                'sale_price' => null === $row['sale_price'] ? null : number_format( (float) $row['sale_price'], 2, '.', '' ),
                'stock'      => null === $row['stock_quantity'] ? null : (int) $row['stock_quantity'],
                'sku'        => $row['sku'],
                'image_id'   => $row['image_id'] ? (int) $row['image_id'] : null,
                'weight'     => null === $row['weight'] ? null : (float) $row['weight'],
                'barcode'    => $row['barcode'],
                'note'       => $row['note'],
            );

            if ( $row['image_id'] ) {
                $images[ (int) $row['image_id'] ] = true;
            }
        }

        $config['variants'] = $variants;
        $config['images']   = array();

        foreach ( array_keys( $images ) as $id ) {
            $url = wp_get_attachment_image_url( $id, 'medium' );

            if ( $url ) {
                $config['images'][] = array(
					'id'  => $id,
					'url' => $url,
				);
            }
        }

        return $config;
    }

    /**
     * Updates one variant's price, sale price, stock or SKU.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function update_item( $request ) {
        $data = array();

        foreach ( array( 'price', 'sale_price' ) as $field ) {
            if ( array_key_exists( $field, $request->get_params() ) ) {
                $value = $this->money( $request->get_param( $field ) );

                if ( is_wp_error( $value ) ) {
                    return $this->invalid( __( 'Prices must be 0 or more.', 'vulocart' ) );
                }

                $data[ $field ] = $value;
            }
        }

        if ( array_key_exists( 'stock_quantity', $request->get_params() ) ) {
            $stock                  = $request->get_param( 'stock_quantity' );
            $data['stock_quantity'] = ( '' === $stock || null === $stock ) ? null : max( 0, absint( $stock ) );
            $data['stock_status']   = null !== $data['stock_quantity'] && 0 === $data['stock_quantity'] ? 'out_of_stock' : 'in_stock';
        }

        $current = $this->util->find( absint( $request->get_param( 'id' ) ) );

        if ( ! $current ) {
            return new \WP_Error( 'vulocart_variant_not_found', esc_html__( 'No variant exists with this id.', 'vulocart' ), array( 'status' => 404 ) );
        }

        if ( null !== $request->get_param( 'sku' ) ) {
            $data['sku'] = $this->text( $request->get_param( 'sku' ) );

            if ( null !== $data['sku'] && ( $this->sku_taken( $data['sku'], (int) $current['product_id'] ) || $this->sku_on_sibling( $data['sku'], $current ) ) ) {
                /* translators: %s: SKU. */
                return $this->invalid( sprintf( __( 'The SKU %s is already in use.', 'vulocart' ), $data['sku'] ) );
            }
        }

        $row = $this->util->update( (int) $current['id'], $data );

        // Listings and "From" prices read the product's own price: the lowest of its variants that are on.
        $range = $row && ( array_key_exists( 'price', $data ) || array_key_exists( 'sale_price', $data ) ) ? $this->util->price_range( (int) $row['product_id'] ) : null;

        if ( $range ) {
            VuloCart()->product_service->update_product( (int) $row['product_id'], array( 'price' => $range['min'] ) );
        }

        return $row ? rest_ensure_response( $this->prepare_for_response( $row ) ) : new \WP_Error( 'vulocart_variant_not_found', esc_html__( 'No variant exists with this id.', 'vulocart' ), array( 'status' => 404 ) );
    }

    /**
     * Whether another variant of the same product has a SKU.
     *
     * @param string               $sku     SKU.
     * @param array<string, mixed> $variant The variant being changed.
     * @return bool
     */
    private function sku_on_sibling( string $sku, array $variant ): bool {
        global $wpdb;

        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->util->get_table()} WHERE sku = %s AND product_id = %d AND id <> %d", $sku, (int) $variant['product_id'], (int) $variant['id'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
    }

    /**
     * Deletes a variant.
     *
     * @param \WP_REST_Request $request Request.
     * @return \WP_REST_Response|\WP_Error
     */
    public function delete_item( $request ) {
        return $this->util->delete( absint( $request->get_param( 'id' ) ) )
            ? rest_ensure_response( array( 'deleted' => true ) )
            : new \WP_Error( 'vulocart_variant_not_found', esc_html__( 'No variant exists with this id.', 'vulocart' ), array( 'status' => 404 ) );
    }

    /**
     * A 400 with a message for the merchant.
     *
     * @param string $message Message.
     * @return \WP_Error
     */
    private function invalid( string $message ): \WP_Error {
        return new \WP_Error( 'vulocart_invalid_variants', $message, array( 'status' => 400 ) );
    }
}
