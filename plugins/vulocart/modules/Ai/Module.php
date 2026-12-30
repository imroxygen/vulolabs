<?php
/**
 * Module class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Ai;

use VuloCart\AI\AiClient;
use VuloCart\AI\VuloCloudConnection;

defined( 'ABSPATH' ) || exit;

/**
 * AI module: connects the store to VuloCloud AI and records AI usage.
 *
 * AI requests run on the VuloCloud account the site is connected to (Settings → Integrations); there is no provider or
 * API key to enter in the store. Turning the module on:
 *
 * 1. makes `VuloCart()->ai_client` available to the AI features of vulocart-pro (Catalog AI, Checkout AI, Support AI, Vector Search);
 * 2. registers the connection routes and the connect callback;
 * 3. creates the `vulocart_ai_usage_log` table (see Install.php).
 *
 * @class       Module class
 * @version     2.0.0
 * @author      VuloLabs
 */
class Module {

	/**
	 * Creates the usage log table, the VuloCloud connection (which registers the connect callback),
	 * `VuloCart()->ai_client` and the AI routes, which read the usage log off that client.
	 */
	public function __construct() {
		new Install();

		// Its constructor also registers the connect-broker callback endpoint.
		$connection = new VuloCloudConnection();

		VuloCart()->ai_client = new AiClient( $connection );

		new Rest( $connection, VuloCart()->ai_client );
	}
}
