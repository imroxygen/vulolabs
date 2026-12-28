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
 * Copies are named `_vr{kind}{token}_{number}`: kind `s` saved, `n` being prepared, `o` replaced,
 * `b` kept while a site reset runs.
 */
class Database {

	/**
	 * The name of a copy.
	 *
	 * @param string $kind  s, n, o or b.
	 * @param string $token Token of the saved copy or job.
	 * @param int    $index Table number.
	 * @return string
	 */
	public static function name( $kind, $token, $index ) {
		return '_vr' . $kind . $token . '_' . (int) $index;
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

		// Another install, e.g. `wp_shop_` beside `wp_`: it has its own options and posts tables.
		$others = array();

		foreach ( $tables as $table ) {
			if ( 'options' === substr( $table, -7 ) ) {
				$other = substr( $table, 0, -7 );

				if ( $other !== $prefix && in_array( $other . 'posts', $tables, true ) ) {
					$others[] = $other;
				}
			}
		}

		return array_values(
			array_filter(
				$tables,
				function ( $table ) use ( $others ) {
					foreach ( $others as $other ) {
						if ( 0 === strpos( $table, $other ) ) {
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
	 * Puts prepared tables in place of the live ones, all in one statement.
	 *
	 * @param array  $tables Live name => prepared name.
	 * @param string $token  Token naming the replaced tables.
	 * @return void
	 * @throws \RuntimeException If the swap fails. Nothing has changed then.
	 */
	public static function swap( array $tables, $token ) {
		$live    = self::site_tables();
		$renames = array();
		$index   = 0;

		// Tables added since the copy was saved go too.
		foreach ( $live as $table ) {
			$renames[] = "`{$table}` TO `" . self::name( 'o', $token, $index++ ) . '`';
		}

		foreach ( $tables as $table => $prepared ) {
			$renames[] = "`{$prepared}` TO `{$table}`";
		}

		self::run( 'SET FOREIGN_KEY_CHECKS = 0' );

		try {
			self::run( 'RENAME TABLE ' . implode( ', ', $renames ) );
		} finally {
			self::run( 'SET FOREIGN_KEY_CHECKS = 1' );
		}
	}

	/**
	 * Drops every copy carrying a token.
	 *
	 * @param string $token Token.
	 * @param string $kinds Which kinds, from "snob".
	 * @return void
	 */
	public static function drop_by_token( $token, $kinds = 'snob' ) {
		global $wpdb;

		if ( ! preg_match( '/^[a-f0-9]{6,32}$/D', (string) $token ) ) {
			return;
		}

		$wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0' );

		foreach ( str_split( $kinds ) as $kind ) {
			$like = $wpdb->esc_like( '_vr' . $kind . $token . '_' ) . '%';

			foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ) as $table ) {
				$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
			}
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
