<?php
/**
 * MigratorInterface class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Contract for one "move a store from another plugin" migrator, registered in `MigrationManager`. Same shape as
 * VuloForm's and VuloPilot's migrators, except that a store is migrated in steps (categories, products, orders and so
 * on) and each step in batches, because a store can hold thousands of orders and one request would time out.
 *
 * @class       MigratorInterface
 * @version     1.0.0
 * @author      VuloLabs
 */
interface MigratorInterface {

	/**
	 * Stable id, e.g. 'woocommerce'.
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Name of the source plugin, e.g. 'WooCommerce'.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Whether the source plugin is active and can be read from right now.
	 *
	 * @return bool
	 */
	public function is_active(): bool;

	/**
	 * Candidate plugin basenames (`folder/file.php`) of the source plugin, so the screen can offer to deactivate it
	 * once everything is migrated.
	 *
	 * @return string[]
	 */
	public function plugin_files(): array;

	/**
	 * The steps, in the order they must run (a product's categories before the product, a coupon's products before
	 * the coupon, an order's customer and products before the order).
	 *
	 * @return array<string, string> Step id => label.
	 */
	public function steps(): array;

	/**
	 * How many records one step would read from the source, without writing anything.
	 *
	 * @param string $step One of `steps()`'s keys.
	 * @return int
	 */
	public function count( string $step ): int;

	/**
	 * Migrates one batch of one step. A record migrated before is skipped, so a batch can be run again safely.
	 *
	 * @param string $step One of `steps()`'s keys.
	 * @param int    $page Batch number, from 1.
	 * @return array{migrated: int, skipped: int, warnings: string[], errors: string[], done: bool, next_page: int|null}
	 */
	public function migrate_batch( string $step, int $page ): array;
}
