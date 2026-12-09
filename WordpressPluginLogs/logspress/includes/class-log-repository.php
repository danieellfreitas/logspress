<?php
/**
 * Read/delete access to the logs table.
 *
 * @package LogsPress
 */

namespace LogsPress;

defined( 'ABSPATH' ) || exit;

class Log_Repository {

	/**
	 * Paginated, filtered query.
	 *
	 * @param array $args Filters: severity, event, object_type, object_id, user_id, date_from, date_to (Y-m-d, site timezone),
	 *                    search, orderby, order, per_page, page.
	 * @return array{items: object[], total: int}
	 */
	public static function query( array $args = array() ): array {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'severity'    => '',
				'event'       => '',
				'object_type' => '',
				'object_id'   => 0,
				'user_id'     => 0,
				'date_from'   => '',
				'date_to'     => '',
				'search'      => '',
				'orderby'     => 'created_at',
				'order'       => 'DESC',
				'per_page'    => 50,
				'page'        => 1,
			)
		);

		$table  = Installer::table();
		$where  = array( '1=1' );
		$params = array();

		foreach ( array( 'severity', 'event', 'object_type' ) as $column ) {
			if ( '' !== (string) $args[ $column ] ) {
				$where[]  = "{$column} = %s";
				$params[] = (string) $args[ $column ];
			}
		}
		if ( $args['object_id'] ) {
			$where[]  = 'object_id = %d';
			$params[] = (int) $args['object_id'];
		}
		if ( $args['user_id'] ) {
			$where[]  = 'user_id = %d';
			$params[] = (int) $args['user_id'];
		}
		if ( $args['date_from'] ) {
			$where[]  = 'created_at >= %s';
			$params[] = get_gmt_from_date( $args['date_from'] . ' 00:00:00' );
		}
		if ( $args['date_to'] ) {
			$where[]  = 'created_at <= %s';
			$params[] = get_gmt_from_date( $args['date_to'] . ' 23:59:59' );
		}
		if ( '' !== (string) $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(message LIKE %s OR object_name LIKE %s OR user_login LIKE %s OR ip LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total     = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count_sql, $params ) : $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		$order_columns = array(
			'created_at' => 'created_at',
			'event'      => 'event',
			'severity'   => "FIELD(severity, 'info', 'notice', 'warning', 'critical')",
		);
		$orderby  = $order_columns[ $args['orderby'] ] ?? 'created_at';
		$order    = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$per_page = max( 1, (int) $args['per_page'] );
		$offset   = max( 0, ( (int) $args['page'] - 1 ) * $per_page );

		$sql   = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order}, id {$order} LIMIT %d OFFSET %d";
		$items = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $params, array( $per_page, $offset ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return array(
			'items' => $items ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * @return object|null
	 */
	public static function find( int $id ) {
		global $wpdb;
		$table = Installer::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Distinct values of a filterable column (for dropdowns).
	 *
	 * @return string[]
	 */
	public static function distinct( string $column ): array {
		global $wpdb;
		if ( ! in_array( $column, array( 'event', 'object_type' ), true ) ) {
			return array();
		}
		$table = Installer::table();
		return (array) $wpdb->get_col( "SELECT DISTINCT {$column} FROM {$table} WHERE {$column} <> '' ORDER BY {$column} ASC LIMIT 300" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Number of entries of an event in the last N seconds.
	 */
	public static function count_since( string $event, int $seconds ): int {
		global $wpdb;
		$table = Installer::table();
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE event = %s AND created_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event,
				gmdate( 'Y-m-d H:i:s', time() - $seconds )
			)
		);
	}

	public static function count_all(): int {
		global $wpdb;
		$table = Installer::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Deletes entries older than N days, in batches. Returns the number of deleted rows.
	 */
	public static function purge( int $days ): int {
		global $wpdb;

		$table  = Installer::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 1, $days ) * DAY_IN_SECONDS );
		$total  = 0;

		do {
			$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s LIMIT 5000", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$total  += $deleted;
		} while ( $deleted >= 5000 );

		return $total;
	}

	/**
	 * Cron callback: applies the retention setting.
	 */
	public static function purge_expired(): void {
		$days    = (int) Settings::get( 'retention_days' );
		$deleted = self::purge( $days );

		if ( $deleted > 0 ) {
			Logger::log(
				'logs_purged',
				array(
					'object_type' => 'plugin',
					'object_name' => 'LogsPress',
					/* translators: 1: number of entries, 2: number of days. */
					'message'     => sprintf( __( '%1$d log entries older than %2$d days were removed', 'logspress' ), $deleted, $days ),
				)
			);
		}
	}
}
