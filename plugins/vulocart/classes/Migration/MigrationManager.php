<?php
/**
 * MigrationManager class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Migration;

use VuloLabs\PluginLifecycle\Deactivation;

defined( 'ABSPATH' ) || exit;

/**
 * Registry of every "move a store from another plugin" migrator: lists the stores it finds with what each holds, and
 * runs one on demand. Same shape as VuloForm's `MigrationManager`, with deactivation of the old plugin through the
 * shared `vulolabs/plugin-lifecycle` package.
 *
 * `vulocart_migrator_classes` lets another plugin add a migrator (a class implementing `MigratorInterface`).
 *
 * @class       MigrationManager
 * @version     1.0.0
 * @author      VuloLabs
 */
class MigrationManager {

	/**
	 * Migrators Free ships.
	 *
	 * @var class-string<MigratorInterface>[]
	 */
	const MIGRATOR_CLASSES = array(
		WooCommerceMigrator::class,
		EddMigrator::class,
		SureCartMigrator::class,
	);

	/**
	 * Every migrator, keyed by its id.
	 *
	 * @return MigratorInterface[]
	 */
	public function get_migrators(): array {
		/**
		 * `vulocart_migrator_classes` - the store migrators the migration screen offers.
		 *
		 * @param string[] $classes Class names implementing `VuloCart\Migration\MigratorInterface`.
		 */
		$classes   = (array) apply_filters( 'vulocart_migrator_classes', self::MIGRATOR_CLASSES );
		$migrators = array();

		foreach ( $classes as $class ) {
			if ( ! is_string( $class ) || ! class_exists( $class ) || ! is_subclass_of( $class, MigratorInterface::class ) ) {
				continue;
			}

			$migrator                         = new $class();
			$migrators[ $migrator->get_id() ] = $migrator;
		}

		return $migrators;
	}

	/**
	 * One migrator.
	 *
	 * @param string $id One of `get_migrators()`'s keys.
	 * @return MigratorInterface|null
	 */
	public function get_migrator( string $id ): ?MigratorInterface {
		return $this->get_migrators()[ $id ] ?? null;
	}

	/**
	 * Every migrator whose plugin is active, with its steps and what is left: the migration screen's list.
	 *
	 * @return array<int, array{id: string, label: string, steps: array, count: int, migrated: int, notices: string[], keep: string[], plugin_file: string}>
	 */
	public function list_sources(): array {
		$sources = array();

		foreach ( $this->get_migrators() as $migrator ) {
			if ( ! $migrator->is_active() ) {
				continue;
			}

			$steps = $migrator instanceof AbstractMigrator ? $migrator->summary() : array();
			$left  = 0;
			$done  = 0;

			foreach ( $steps as $step ) {
				$left += max( 0, $step['total'] - $step['migrated'] );
				$done += $step['migrated'];
			}

			$sources[] = array(
				'id'          => $migrator->get_id(),
				'label'       => $migrator->get_label(),
				'steps'       => $steps,
				// Records not migrated yet, over every step.
				'count'       => $left,
				'migrated'    => $done,
				'notices'     => method_exists( $migrator, 'notices' ) ? $migrator->notices() : array(),
				// What stops working once the plugin is deactivated.
				'keep'        => method_exists( $migrator, 'reasons_to_keep' ) ? $migrator->reasons_to_keep() : array(),
				// '' when none of the migrator's basenames is an active plugin.
				'plugin_file' => Deactivation::first_active( $migrator->plugin_files() ),
			);
		}

		return $sources;
	}

	/**
	 * The source plugin's basename while it is active.
	 *
	 * @param string $id One of `get_migrators()`'s keys.
	 * @return string '' when it is not active.
	 */
	public function resolve_source_plugin_file( string $id ): string {
		$migrator = $this->get_migrator( $id );

		return $migrator ? Deactivation::first_active( $migrator->plugin_files() ) : '';
	}
}
