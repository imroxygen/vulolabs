<?php
/**
 * Server-side render for the enquiry button block.
 *
 * @package CatalogX
 */

defined( 'ABSPATH' ) || exit;

use CatalogX\Enquiry\Module;

// Extract the product ID from attributes.
$catalogx_product_id = isset( $attributes['productId'] ) ? intval( $attributes['productId'] ) : null;

if ( CatalogX()->modules->is_active( 'enquiry' ) ) {
	CatalogX()->render_enquiry_btn_via = 'block';
	Module::init()->frontend->render_product_enquiry_button( $catalogx_product_id );
}
