<?php
/**
 * OrderItem class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Order;

defined( 'ABSPATH' ) || exit;

/**
 * VuloCart Order OrderItem entity.
 *
 * Plain domain object, same shape/rules as VuloCart\Cart\CartItem -
 * but `title` is snapshotted here too (CartItem doesn't store one; its
 * Rest layer resolves it live from the Product on every read), because an
 * Order is a permanent historical record: if the Product's title changes or
 * the Product is later deleted, the order still needs to show what the
 * buyer actually bought.
 *
 * @class       OrderItem class
 * @version     1.0.0
 * @author      VuloLabs
 */
class OrderItem {

    /**
     * Order item id.
     *
     * @var int|null Null for an item not yet persisted.
     */
    public $id;

    /**
     * Owning order id.
     *
     * @var int
     */
    public $order_id;

    /**
     * The Product this line item represents.
     *
     * @var int VuloCart\Product\Product id, at the time the order was placed.
     */
    public $product_id;

    /**
     * Product title, snapshotted at order-creation time.
     *
     * @var string
     */
    public $title;

    /**
     * Quantity.
     *
     * @var int
     */
    public $quantity;

    /**
     * Unit price, snapshotted at order-creation time.
     *
     * @var float
     */
    public $unit_price;

    /**
     * Currency code, snapshotted at order-creation time.
     *
     * @var string|null ISO 4217 currency code.
     */
    public $currency;

    /**
     * Extensible, line-item-specific attributes.
     *
     * @var array<string, mixed>
     */
    public $meta;

    /**
     * Creation timestamp.
     *
     * @var string|null MySQL datetime string, once persisted.
     */
    public $created_at;

    /**
     * OrderItem constructor.
     *
     * @param int|null             $id         Null for an item not yet persisted.
     * @param int                  $order_id   Owning order id.
     * @param int                  $product_id   VuloCart\Product\Product id, at the time the order was placed.
     * @param string               $title      Product title, snapshotted at order-creation time.
     * @param int                  $quantity   Quantity.
     * @param float                $unit_price Unit price, snapshotted at order-creation time.
     * @param string|null          $currency   Currency code, snapshotted at order-creation time.
     * @param array<string, mixed> $meta       Extensible, line-item-specific attributes.
     * @param string|null          $created_at MySQL datetime string, once persisted.
     */
    public function __construct(
        $id,
        $order_id,
        $product_id,
        $title,
        $quantity,
        $unit_price,
        $currency = null,
        $meta = array(),
        $created_at = null
    ) {
        $this->id          = $id;
        $this->order_id    = $order_id;
        $this->product_id = $product_id;
        $this->title       = $title;
        $this->quantity    = $quantity;
        $this->unit_price  = $unit_price;
        $this->currency    = $currency;
        $this->meta        = $meta;
        $this->created_at  = $created_at;
    }
}
