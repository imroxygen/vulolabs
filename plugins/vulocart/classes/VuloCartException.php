<?php
/**
 * VuloCartException class file.
 *
 * @package VuloCart
 */

namespace VuloCart;

defined( 'ABSPATH' ) || exit;

/**
 * Everything VuloCart refuses on purpose, in free and in Pro: a line a listener turned down, an order that could not be
 * placed, a product the store's setup does not allow, an AI request the gateway would not run.
 *
 * The message is always translated and already escaped, so a REST controller can hand it straight back. Anything thrown
 * with a native exception instead (`\InvalidArgumentException`, `\RuntimeException`) is an internal fault whose message
 * is not meant for a shopper or a merchant.
 *
 * It extends `\RuntimeException` so the `catch ( \RuntimeException )` blocks in vulocart-pro's AI features keep working
 * without naming this class.
 *
 * @class       VuloCartException class
 * @version     1.0.0
 * @author      VuloLabs
 */
class VuloCartException extends \RuntimeException {
}
