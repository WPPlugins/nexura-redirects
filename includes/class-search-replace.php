<?php
/**
 * Safe Search & Replace Class.
 * Handles database migration by safely replacing URLs inside serialized data.
 *
 * @package Nexura_Redirects
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Nexura_Redirects_Search_Replace {

	/**
	 * Rows read per query.
	 */
	const CHUNK_SIZE = 500;

	/**
	 * Run the Search and Replace operation.
	 *
	 * @param string $search    The old string (e.g., old domain).
	 * @param string $replace   The new string (e.g., new domain).
	 * @param array  $tables    Array of database tables to process.
	 * @param bool   $dry_run   If true, no database changes are made.
	 * @param bool   $skip_guid Leave post GUIDs untouched.
	 * @return array Results array containing changed rows and tables.
	 */
	public static function run( $search, $replace, $tables, $dry_run = true, $skip_guid = false ) {
		global $wpdb;

		wp_raise_memory_limit( 'admin' );
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged, WordPress.PHP.NoSilencedErrors.Discouraged
			@set_time_limit( 300 );
		}

		$report = array(
			'tables'       => 0,
			'rows_checked' => 0,
			'rows_changed' => 0,
			'rows_failed'  => 0,
			'skipped'      => array(),
			'dry_run'      => $dry_run,
		);

		if ( '' === (string) $search || $search === $replace || empty( $tables ) || ! is_array( $tables ) ) {
			return $report;
		}

		$pairs = array( $search => $replace );
		// Page builders such as Elementor store URLs as JSON, where slashes are escaped.
		if ( false !== strpos( $search, '/' ) ) {
			$pairs[ str_replace( '/', '\/', $search ) ] = str_replace( '/', '\/', $replace );
		}

		$existing_tables = $wpdb->get_col( 'SHOW TABLES' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		foreach ( $tables as $table ) {
			if ( ! in_array( $table, $existing_tables, true ) ) {
				continue;
			}

			// Skip our own logs tables to avoid polluting the migration.
			if ( false !== strpos( $table, 'nexura_redirect_logs' ) || false !== strpos( $table, 'nexura_404_logs' ) ) {
				continue;
			}

			// Get primary key and text columns.
			$table_sql    = '`' . str_replace( '`', '``', $table ) . '`';
			$primary_keys = array();
			$columns      = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$fields = $wpdb->get_results( "DESCRIBE {$table_sql}" );
			foreach ( $fields as $field ) {
				if ( 'PRI' === $field->Key ) {
					$primary_keys[] = $field->Field;
				} elseif ( preg_match( '/char|text|json|enum|set|blob|binary/i', $field->Type ) && ! ( $skip_guid && $table === $wpdb->posts && 'guid' === $field->Field ) ) {
					$columns[] = $field->Field;
				}
			}

			if ( empty( $primary_keys ) ) {
				$report['skipped'][] = $table; // Rows cannot be identified safely without a primary key.
				continue;
			}

			++$report['tables'];
			if ( empty( $columns ) ) {
				continue;
			}

			// Every primary key column is needed, both to page reliably and to update a single row.
			$order  = '`' . implode( '`, `', $primary_keys ) . '`';
			$offset = 0;

			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_sql} ORDER BY {$order} LIMIT %d OFFSET %d", self::CHUNK_SIZE, $offset ), ARRAY_A );

				foreach ( (array) $rows as $row ) {
					++$report['rows_checked'];
					$update_data = array();

					foreach ( $columns as $column ) {
						$current = $row[ $column ];
						if ( ! is_string( $current ) || '' === $current ) {
							continue;
						}
						$new = self::replace_value( $current, $pairs );
						if ( $new !== $current ) {
							$update_data[ $column ] = $new;
						}
					}

					if ( empty( $update_data ) ) {
						continue;
					}
					if ( ! $dry_run ) {
						$where = array_intersect_key( $row, array_flip( $primary_keys ) );
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						if ( false === $wpdb->update( $table, $update_data, $where ) ) {
							++$report['rows_failed'];
							continue;
						}
					}
					++$report['rows_changed'];
				}

				$offset += self::CHUNK_SIZE;
			} while ( is_array( $rows ) && count( $rows ) === self::CHUNK_SIZE );
		}

		if ( ! $dry_run ) {
			// The rows were changed behind WordPress' back.
			wp_cache_flush();
		}

		return $report;
	}

	/**
	 * Replace inside a value, keeping serialized data valid.
	 *
	 * @param string $value Value.
	 * @param array  $pairs Search => replace.
	 * @return string
	 */
	private static function replace_value( $value, $pairs ) {
		$found = false;
		foreach ( $pairs as $search => $replace ) {
			if ( false !== strpos( $value, (string) $search ) ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			return $value;
		}

		if ( is_serialized( $value ) ) {
			$data     = trim( $value );
			$position = 0;
			$result   = self::replace_serialized( $data, $position, $pairs );
			// Damaged serialized data is left exactly as it is.
			return ( null !== $result && strlen( $data ) === $position ) ? $result : $value;
		}

		return str_replace( array_keys( $pairs ), array_values( $pairs ), $value );
	}

	/**
	 * Rewrite one serialized value as text. Nothing is unserialized, so no PHP object is ever
	 * created from database content, and private properties and unknown classes are handled too.
	 *
	 * @param string $data     Serialized data.
	 * @param int    $position Read position, advanced past the value.
	 * @param array  $pairs    Search => replace.
	 * @param bool   $is_key   Whether the value is an array key or property name.
	 * @return string|null Null when the data is malformed.
	 */
	private static function replace_serialized( $data, &$position, $pairs, $is_key = false ) {
		$type = substr( $data, $position, 1 );

		switch ( $type ) {
			case 'N':
			case 'b':
			case 'i':
			case 'd':
			case 'r':
			case 'R':
				$end = strpos( $data, ';', $position );
				if ( false === $end ) {
					return null;
				}
				$token    = substr( $data, $position, $end - $position + 1 );
				$position = $end + 1;
				return $token;

			case 's':
			case 'E':
				$text = self::read_string( $data, $position, 2 );
				if ( null === $text || ';' !== substr( $data, $position, 1 ) ) {
					return null;
				}
				++$position;
				if ( 's' === $type && ! $is_key ) {
					$text = self::replace_value( $text, $pairs );
				}
				return $type . ':' . strlen( $text ) . ':"' . $text . '";';

			case 'a':
			case 'O':
				$head = 'a';
				if ( 'O' === $type ) {
					$class = self::read_string( $data, $position, 2 );
					if ( null === $class ) {
						return null;
					}
					$head = 'O:' . strlen( $class ) . ':"' . $class . '"';
				} else {
					++$position;
				}
				if ( ! preg_match( '/\G:(\d+):\{/', $data, $m, 0, $position ) ) {
					return null;
				}
				$position += strlen( $m[0] );
				$result    = $head . $m[0];
				for ( $i = 0; $i < 2 * (int) $m[1]; $i++ ) {
					$part = self::replace_serialized( $data, $position, $pairs, 0 === $i % 2 );
					if ( null === $part ) {
						return null;
					}
					$result .= $part;
				}
				if ( '}' !== substr( $data, $position, 1 ) ) {
					return null;
				}
				++$position;
				return $result . '}';

			case 'C':
				// Custom serialization is opaque; copy it unchanged.
				$start = $position;
				if ( null === self::read_string( $data, $position, 2 ) || ! preg_match( '/\G:(\d+):\{/', $data, $m, 0, $position ) ) {
					return null;
				}
				$position += strlen( $m[0] ) + (int) $m[1];
				if ( '}' !== substr( $data, $position, 1 ) ) {
					return null;
				}
				++$position;
				return substr( $data, $start, $position - $start );
		}
		return null;
	}

	/**
	 * Read a length-prefixed string such as 5:"hello".
	 *
	 * @param string $data     Serialized data.
	 * @param int    $position Read position, advanced past the closing quote.
	 * @param int    $skip     Characters before the length.
	 * @return string|null
	 */
	private static function read_string( $data, &$position, $skip ) {
		if ( ! preg_match( '/\G(\d+):"/', $data, $m, 0, $position + $skip ) ) {
			return null;
		}
		$start = $position + $skip + strlen( $m[0] );
		$end   = $start + (int) $m[1];
		if ( '"' !== substr( $data, $end, 1 ) ) {
			return null;
		}
		$position = $end + 1;
		return substr( $data, $start, (int) $m[1] );
	}
}
