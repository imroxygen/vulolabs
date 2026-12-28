<?php
/**
 * Database copy class file.
 *
 * @package VuloReset
 */

namespace VuloReset\Snapshot;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are sent as JSON and escaped by React.

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- table maintenance; every name comes from the server's own table list or is generated here.

/**
 * Copies tables inside the same database, and swaps the copies in with one RENAME TABLE.
 *
 * A copy carries the table's own name after `_vr{kind}_`, such as `_vrs_wp_posts`. Kinds: `s` saved,
 * `t` being saved, `n` being restored, `o` replaced, `b` kept while a site reset runs.
 */
class Database {

	/**
	 * The name of a copy. A name over MySQL's 64 characters is cut, with a hash to keep it unique.
	 *
	 * @param string $kind  s, t, n, o or b.
	 * @param string $table Table being copied.
	 * @return string
	 */
	public static function name( $kind, $table ) {
		$name = '_vr' . $kind . '_' . $table;

		return strlen( $name ) <= 64 ? $name : substr( $name, 0, 55 ) . '_' . substr( md5( $table ), 0, 8 );
	}

	/**
	 * The tables of this site. Tables of another WordPress sharing the database are left alone.
	 *
	 * @return string[]
	 * @throws \RuntimeException If they cannot be listed.
	 */
	public static function site_tables() {
		global $wpdb;

		$prefix = $wpdb->base_prefix;

		if ( '' === $prefix || 0 === strpos( $prefix, '_vr' ) ) {
			throw new \RuntimeException( __( 'VuloReset cannot work with this table prefix.', 'vuloreset' ) );
		}

		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW FULL TABLES WHERE Table_type = %s', 'BASE TABLE' ) );
		$tables = array_values(
			array_filter(
				$tables,
				function ( $table ) use ( $prefix ) {
					return 0 === strpos( $table, $prefix );
				}
			)
		);

		if ( ! $tables ) {
			throw new \RuntimeException( __( 'The database tables could not be listed.', 'vuloreset' ) );
		}

		return self::without_others( $tables, $tables );
	}

	/**
	 * Leaves out the tables of another install, e.g. `wp_shop_` beside `wp_`: it has its own options
	 * and posts tables.
	 *
	 * @param string[] $names Table names to filter, without any copy head.
	 * @param string[] $live  Live tables, to recognise other installs by.
	 * @return string[]
	 */
	private static function without_others( array $names, array $live ) {
		global $wpdb;

		$prefix = $wpdb->base_prefix;
		$others = array();

		foreach ( $live as $table ) {
			if ( 'options' === substr( $table, -7 ) ) {
				$other = substr( $table, 0, -7 );

				if ( $other !== $prefix && 0 === strpos( $other, $prefix ) && in_array( $other . 'posts', $live, true ) ) {
					$others[] = $other;
				}
			}
		}

		return array_values(
			array_filter(
				$names,
				function ( $name ) use ( $others ) {
					foreach ( $others as $other ) {
						if ( 0 === strpos( $name, $other ) ) {
							return false;
						}
					}

					return true;
				}
			)
		);
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table.
	 * @return bool
	 */
	public static function exists( $table ) {
		global $wpdb;

		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Copies a table's structure and rows.
	 *
	 * @param string $source Source table.
	 * @param string $target Target table, replaced if present.
	 * @return void
	 * @throws \RuntimeException If any statement fails.
	 */
	public static function copy( $source, $target ) {
		global $wpdb;

		// Keep an explicit 0 in an auto-increment column as 0.
		self::run( "SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@sql_mode, ''), 'NO_AUTO_VALUE_ON_ZERO')" );
		self::run( "DROP TABLE IF EXISTS `{$target}`" );
		self::run( "CREATE TABLE `{$target}` LIKE `{$source}`" );

		$columns = array();

		foreach ( $wpdb->get_results( "SHOW COLUMNS FROM `{$source}`" ) as $column ) {
			// Generated columns are filled by the database and cannot be inserted.
			if ( ! preg_match( '/\b(VIRTUAL|STORED) GENERATED\b/i', $column->Extra ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$columns[] = '`' . str_replace( '`', '``', $column->Field ) . '`'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}
		}

		$list = implode( ', ', $columns );

		self::run( "INSERT INTO `{$target}` ({$list}) SELECT {$list} FROM `{$source}`" );
	}

	/**
	 * A table's foreign keys, which CREATE TABLE ... LIKE does not copy.
	 *
	 * @param string $table Table.
	 * @return string[] Constraint definitions.
	 */
	public static function foreign_keys( $table ) {
		global $wpdb;

		$row = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );

		preg_match_all( '/^\s*(CONSTRAINT .+? FOREIGN KEY .+?),?$/m', (string) ( $row[1] ?? '' ), $matches );

		return $matches[1];
	}

	/**
	 * Renames tables, all in one statement: either every table moves or none does.
	 *
	 * @param array $moves Current name => new name, in the order to run them.
	 * @return void
	 * @throws \RuntimeException If it fails. Nothing has changed then.
	 */
	public static function rename( array $moves ) {
		$renames = array();

		foreach ( $moves as $from => $to ) {
			$renames[] = "`{$from}` TO `{$to}`";
		}

		self::run( 'SET FOREIGN_KEY_CHECKS = 0' );

		try {
			self::run( 'RENAME TABLE ' . implode( ', ', $renames ) );
		} finally {
			self::run( 'SET FOREIGN_KEY_CHECKS = 1' );
		}
	}

	/**
	 * This site's copies of one kind. Copies of another install in the database are left out.
	 *
	 * @param string $kind s, t, n, o or b.
	 * @return array<string, string> Name after the head => the copy's table.
	 */
	public static function copies( $kind ) {
		global $wpdb;

		$head  = '_vr' . $kind . '_';
		$list  = function ( $start ) use ( $wpdb ) {
			return $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $start ) . '%' ) );
		};
		$names = array();

		foreach ( $list( $head . $wpdb->base_prefix ) as $table ) {
			$names[] = substr( $table, strlen( $head ) );
		}

		$copies = array();

		foreach ( self::without_others( $names, $list( $wpdb->base_prefix ) ) as $name ) {
			$copies[ $name ] = $head . $name;
		}

		return $copies;
	}

	/**
	 * Drops this site's copies of one kind.
	 *
	 * @param string $kind s, t, n, o or b.
	 * @return void
	 */
	public static function drop( $kind ) {
		global $wpdb;

		$copies = self::copies( $kind );

		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' );

		foreach ( $copies as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}

		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1' );
	}

	/**
	 * Runs one statement and stops on failure.
	 *
	 * @param string $sql Statement.
	 * @return void
	 * @throws \RuntimeException On a database error.
	 */
	public static function run( $sql ) {
		global $wpdb;

		if ( false === $wpdb->query( $sql ) ) {
			/* translators: %s: database error message. */
			throw new \RuntimeException( sprintf( __( 'Database error: %s', 'vuloreset' ), $wpdb->last_error ) );
		}
	}
}
