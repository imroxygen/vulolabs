<?php
/**
 * Module class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Downloads;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads module: delivers digital products (File download and Online access) in the free plugin.
 *
 * A core module (always on, `Modules::CORE_MODULE_IDS`): once an order is paid, each digital line gets the buyer's
 * own link with the product's download limit and expiry (Application\DownloadService). The links appear in the order
 * emails, on the thank-you page, in order tracking and in the customer account, all through the
 * `vulocart_order_sections` filter, and the account's Downloads tab lists them all. Files uploaded from the product
 * editor are kept in a folder closed to direct requests (Application\PrivateFiles).
 *
 * License keys are not made here: Software & keys needs VuloCart Pro's Software Licensing module
 * (`ProductTypes::SUBTYPE_MODULES`), which has this one deliver the file.
 *
 * @class       Module class
 * @version     1.0.0
 * @author      VuloLabs
 */
class Module {

    /**
     * Creates the grants table now; the service is wired on `vulocart_loaded`, once the order service exists.
     */
    public function __construct() {
        new Install();

        add_action( 'vulocart_loaded', array( $this, 'wire_services' ) );
    }

    /**
     * Downloads come from orders, so the Order module must be on.
     *
     * @return bool
     */
    public static function is_compatible(): bool {
        return VuloCart()->modules->is_active( 'order' );
    }

    /**
     * Builds the service and hooks it in.
     *
     * @return void
     */
    public function wire_services() {
        $service = new Application\DownloadService();

        VuloCart()->download_service = $service;

        // Before the order emails (priority 10), so a paid order's confirmation email already has its links.
        add_action( 'vulocart_order_created', array( $service, 'sync_order' ), 5 );
        add_action( 'vulocart_order_payment_status_changed', array( $service, 'sync_order' ), 5 );
        add_action( 'vulocart_order_deleted', array( $service, 'delete_for_order' ) );
        add_filter( 'vulocart_order_sections', array( $service, 'order_section' ), 10, 3 );
        add_action( 'template_redirect', array( $service, 'maybe_serve' ), 0 );

        // Online access to a page of this site: only buyers with working access see its content.
        VuloCart()->access_pages = new Application\AccessPages( $service );

        new Rest();
    }
}
