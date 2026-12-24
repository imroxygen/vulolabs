<?php
/**
 * AbstractMigrator class file.
 *
 * @package VuloCart
 */

namespace VuloCart\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * What every store migrator does the same way: remember which source record became which VuloCart record, skip what
 * was migrated before, and report each record's problem without stopping the batch. A subclass supplies only what
 * differs: reading the source plugin, and writing one record into VuloCart.
 *
 * The mapping lives in its own table (`{prefix}vulocart_migration_map`), not an option as in VuloForm, because a store
 * can have tens of thousands of orders. A record the migrator leaves out on purpose (a product type VuloCart has no
 * equivalent for) is recorded with target 0, so it counts as handled and is not offered again.
 *
 * @class       AbstractMigrator
 * @version     1.0.0
 * @author      VuloLabs
 */
abstract class AbstractMigrator implements MigratorInterface {

	/**
	 * Schema version of the mapping table.
	 */
	const MAP_VERSION = '1.0.0';

	/**
	 * Option holding the mapping table's installed schema version.
	 */
	const MAP_VERSION_OPTION = 'vulocart_migration_map_version';

	/**
	 * Records one batch reads, unless a step says otherwise.
	 */
	const BATCH_SIZE = 25;

	/**
	 * Source ids of one batch of one step.
	 *
	 * @param string $step     One of `steps()`'s keys.
	 * @param int    $page     Batch number, from 1.
	 * @param int    $per_page Batch size.
	 * @return array<int, int|string>
	 */
	abstract protected function source_ids( string $step, int $page, int $per_page ): array;

	/**
	 * Writes one source record into VuloCart.
	 *
	 * @param string     $step      One of `steps()`'s keys.
	 * @param int|string $source_id The source plugin's own id.
	 * @param string[]   $warnings  What could not be carried over exactly, by reference.
	 * @return int|null The new VuloCart id; null when the record is left out on purpose (say why in `$warnings`).
	 * @throws \RuntimeException When the record could not be written; the message is reported.
	 */
	abstract protected function migrate_record( string $step, $source_id, array &$warnings ): ?int;

	/**
	 * Records one batch of a step reads.
	 *
	 * @param string $step One of `steps()`'s keys.
	 * @return int
	 */
	protected function batch_size( string $step ): int {
		unset( $step );

		return self::BATCH_SIZE;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $step One of `steps()`'s keys.
	 * @param int    $page Batch number, from 1.
	 * @return array{migrated: int, skipped: int, warnings: string[], errors: string[], done: bool, next_page: int|null}
	 */
	public function migrate_batch( string $step, int $page ): array {
		$result = array(
			'migrated'  => 0,
			'skipped'   => 0,
			'warnings'  => array(),
			'errors'    => array(),
			'done'      => true,
			'next_page' => null,
		);

		if ( ! $this->is_active() ) {
			/* translators: %s: source plugin name. */
			$result['errors'][] = sprintf( __( '%s is not active, so there is nothing to migrate.', 'vulocart' ), $this->get_label() );

			return $result;
		}

		if ( ! isset( $this->steps()[ $step ] ) ) {
			$result['errors'][] = __( 'Unknown migration step.', 'vulocart' );

			return $result;
		}

		// A big batch writes many rows; give it the time a slow host needs.
		if ( function_exists( 'wc_set_time_limit' ) ) {
			wc_set_time_limit( 120 );
		}

		$page     = max( 1, $page );
		$per_page = $this->batch_size( $step );
		$ids      = $this->source_ids( $step, $page, $per_page );

		foreach ( $ids as $source_id ) {
			if ( null !== self::map_get( $this->get_id(), $step, $source_id ) ) {
				++$result['skipped'];
				continue;
			}

			try {
				$target_id = $this->migrate_record( $step, $source_id, $result['warnings'] );

				self::map_record( $this->get_id(), $step, $source_id, (int) $target_id );

				if ( null === $target_id ) {
					++$result['skipped'];
				} else {
					++$result['migrated'];
				}
			} catch ( \Throwable $e ) {
				$result['errors'][] = $e->getMessage();
			}
		}

		if ( count( $ids ) >= $per_page ) {
			$result['done']      = false;
			$result['next_page'] = $page + 1;
		}

		return $result;
	}

	/**
	 * Every step with how many records the source has and how many are already handled: the migration screen's list.
	 *
	 * @return array<int, array{id: string, label: string, total: int, migrated: int}>
	 */
	public function summary(): array {
		$steps = array();

		foreach ( $this->steps() as $id => $label ) {
			$steps[] = array(
				'id'       => $id,
				'label'    => $label,
				'total'    => $this->is_active() ? $this->count( $id ) : 0,
				'migrated' => self::map_count( $this->get_id(), $id ),
			);
		}

		return $steps;
	}

	/**
	 * The VuloCart id a source record became.
	 *
	 * @param string     $source    Migrator id, e.g. 'woocommerce'.
	 * @param string     $entity    Step id, e.g. 'products'.
	 * @param int|string $source_id The source plugin's own id.
	 * @return int|null Null when not migrated yet; 0 when it was left out on purpose.
	 */
	public static function map_get( string $source, string $entity, $source_id ): ?int {
		global $wpdb;

		self::install_map();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$target = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT target_id FROM %i WHERE source = %s AND entity = %s AND source_id = %s',
				self::map_table(),
				$source,
				$entity,
				(string) $source_id
			)
		);

		return null === $target ? null : (int) $target;
	}

	/**
	 * Remembers which VuloCart record a source record became.
	 *
	 * @param string     $source    Migrator id.
	 * @param string     $entity    Step id.
	 * @param int|string $source_id The source plugin's own id.
	 * @param int        $target_id The VuloCart id, or 0 when the record was left out on purpose.
	 * @return void
	 */
	protected static function map_record( string $source, string $entity, $source_id, int $target_id ): void {
		global $wpdb;

		self::install_map();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin table, written once per record.
		$wpdb->replace(
			self::map_table(),
			array(
				'source'     => $source,
				'entity'     => $entity,
				'source_id'  => (string) $source_id,
				'target_id'  => $target_id,
				'created_at' => current_time( 'mysql', true ),
			)
		);
	}

	/**
	 * How many records of one step are handled.
	 *
	 * @param string $source Migrator id.
	 * @param string $entity Step id.
	 * @return int
	 */
	protected static function map_count( string $source, string $entity ): int {
		global $wpdb;

		self::install_map();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source = %s AND entity = %s', self::map_table(), $source, $entity ) );
	}

	/**
	 * The mapping table's name.
	 *
	 * @return string
	 */
	public static function map_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'vulocart_migration_map';
	}

	/**
	 * Creates or upgrades the mapping table, once per schema version. Only a store that migrates gets it.
	 *
	 * @return void
	 */
	public static function install_map(): void {
		static $checked = false;

		if ( $checked ) {
			return;
		}

		$checked = true;

		if ( get_option( self::MAP_VERSION_OPTION ) === self::MAP_VERSION ) {
			return;
		}

		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::map_table();
		$collate = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(32) NOT NULL,
			entity varchar(32) NOT NULL,
			source_id varchar(64) NOT NULL,
			target_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_record (source,entity,source_id),
			KEY target (source,entity,target_id)
			) {$collate};"
		);

		update_option( self::MAP_VERSION_OPTION, self::MAP_VERSION );
	}
}
