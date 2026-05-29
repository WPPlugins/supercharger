<?php
/**
 * Log Repository class for Supercharger
 *
 * @package Supercharger\Core\Logging
 */

declare(strict_types=1);

namespace Supercharger\Core\Logging;

/**
 * Handles database operations for log entries.
 */
class Log_Repository {

	/**
	 * Store log entry in database.
	 *
	 * @param array $log_entry Log entry data.
	 * @return bool
	 */
	public function store_log( array $log_entry ): bool {
		$table_name = $this->get_logs_table_name();

		$result = supercharger_db()->wpdb()->insert(
			$table_name,
			$log_entry,
			array(
				'%s', // timestamp.
				'%s', // level.
				'%s', // component.
				'%s', // module.
				'%s', // operation.
				'%s', // message.
				'%s', // context.
				'%d', // user_id.
				'%s', // ip_address.
				'%s', // request_id.
			)
		);

		return false !== $result;
	}

	/**
	 * Get logs with filtering options.
	 *
	 * @param array $filters Filter options.
	 * @return array
	 */
	public function get_logs( array $filters = array() ): array {
		$table_name = $this->get_logs_table_name();

		// Default filters.
		$filters = wp_parse_args(
			$filters,
			array(
				'levels'    => array(),
				'component' => '',
				'module'    => '',
				'user_id'   => '',
				'date_from' => '',
				'date_to'   => '',
				'search'    => '',
				'limit'     => 50,
				'offset'    => 0,
				'order_by'  => 'timestamp',
				'order'     => 'DESC',
			)
		);

		// Build WHERE clause.
		$where_conditions = array( '1=1' );
		$where_values     = array();

		// Handle multiple levels.
		if ( ! empty( $filters['levels'] ) && is_array( $filters['levels'] ) ) {
			$level_placeholders = array_fill( 0, count( $filters['levels'] ), '%s' );
			$where_conditions[] = 'level IN (' . implode( ', ', $level_placeholders ) . ')';
			$where_values       = array_merge( $where_values, $filters['levels'] );
		}

		if ( ! empty( $filters['component'] ) ) {
			$where_conditions[] = 'component = %s';
			$where_values[]     = $filters['component'];
		}

		if ( ! empty( $filters['module'] ) ) {
			$where_conditions[] = 'module = %s';
			$where_values[]     = $filters['module'];
		}

		if ( ! empty( $filters['user_id'] ) ) {
			$where_conditions[] = 'user_id = %d';
			$where_values[]     = intval( $filters['user_id'] );
		}

		if ( ! empty( $filters['date_from'] ) ) {
			$where_conditions[] = 'timestamp >= %s';
			$where_values[]     = $filters['date_from'];
		}

		if ( ! empty( $filters['date_to'] ) ) {
			$where_conditions[] = 'timestamp <= %s';
			$where_values[]     = $filters['date_to'];
		}

		if ( ! empty( $filters['search'] ) ) {
			$where_conditions[] = '(message LIKE %s OR operation LIKE %s)';
			$search_term        = '%' . supercharger_db()->wpdb()->esc_like( $filters['search'] ) . '%';
			$where_values[]     = $search_term;
			$where_values[]     = $search_term;
		}

		$where_clause = implode( ' AND ', $where_conditions );

		// Get total count.
		$count_query = "SELECT COUNT(*) FROM `{$table_name}` WHERE {$where_clause}";
		if ( ! empty( $where_values ) ) {
			$count_query = supercharger_db()->wpdb()->prepare( $count_query, $where_values );
		}
		$total_count = (int) supercharger_db()->wpdb()->get_var( $count_query );

		// Build main query.
		$order_by = sanitize_sql_orderby( $filters['order_by'] );
		$order    = strtoupper( $filters['order'] ) === 'ASC' ? 'ASC' : 'DESC';
		$limit    = max( 1, min( 200, intval( $filters['limit'] ) ) );
		$offset   = max( 0, intval( $filters['offset'] ) );

		$query = "SELECT * FROM `{$table_name}` WHERE {$where_clause} ORDER BY {$order_by} {$order}, id DESC LIMIT {$limit} OFFSET {$offset}";

		if ( ! empty( $where_values ) ) {
			$query = supercharger_db()->wpdb()->prepare( $query, $where_values );
		}

		$logs = supercharger_db()->wpdb()->get_results( $query, ARRAY_A );

		// Process logs.
		foreach ( $logs as &$log ) {
			if ( ! empty( $log['context'] ) ) {
				$log['context'] = json_decode( $log['context'], true );
			}
			$log['id'] = intval( $log['id'] );
			if ( ! empty( $log['user_id'] ) ) {
				$log['user_id'] = intval( $log['user_id'] );
			}
		}

		return array(
			'logs'        => $logs,
			'total_count' => $total_count,
			'filters'     => $filters,
		);
	}

	/**
	 * Clear logs older than specified days.
	 *
	 * @param int $days Number of days to keep.
	 * @return int Number of deleted logs.
	 */
	public function clear_old_logs( int $days ): int {
		$table_name = $this->get_logs_table_name();
		$date_limit = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		$result = supercharger_db()->wpdb()->query(
			supercharger_db()->wpdb()->prepare(
				"DELETE FROM `{$table_name}` WHERE timestamp < %s",
				$date_limit
			)
		);

		return $result ? (int) $result : 0;
	}

	/**
	 * Clear all logs.
	 *
	 * @return int Number of deleted logs.
	 */
	public function clear_all_logs(): int {
		$table_name = $this->get_logs_table_name();

		// Get count before deletion.
		$count = supercharger_db()->wpdb()->get_var(
			"SELECT COUNT(*) FROM `{$table_name}`"
		);

		// Use TRUNCATE to free disk space and reset auto-increment.
		$result = supercharger_db()->wpdb()->query(
			"TRUNCATE TABLE `{$table_name}`"
		);

		// Update table statistics so information_schema shows correct size.
		supercharger_db()->wpdb()->query(
			"ANALYZE TABLE `{$table_name}`"
		);

		return $result !== false ? (int) $count : 0;
	}

	/**
	 * Get total count of log entries.
	 *
	 * @return int Total number of log entries.
	 */
	public function get_total_count(): int {
		$table_name = $this->get_logs_table_name();

		$count = supercharger_db()->wpdb()->get_var(
			"SELECT COUNT(*) FROM `{$table_name}`"
		);

		return $count ? (int) $count : 0;
	}

	/**
	 * Limit total number of log entries by removing oldest entries.
	 *
	 * @param int $max_entries Maximum number of entries to keep.
	 * @return int Number of deleted logs.
	 */
	public function limit_total_logs( int $max_entries ): int {
		$table_name = $this->get_logs_table_name();

		// First, count current entries.
		$current_count = supercharger_db()->wpdb()->get_var(
			"SELECT COUNT(*) FROM `{$table_name}`"
		);

		if ( ! $current_count || (int) $current_count <= $max_entries ) {
			return 0; // No cleanup needed.
		}

		// Calculate how many entries to delete.
		$entries_to_delete = (int) $current_count - $max_entries;

		// Delete oldest entries.
		$entries_to_delete = max( 0, $entries_to_delete ); // Ensure non-negative.
		$result            = supercharger_db()->wpdb()->query(
			"DELETE FROM `{$table_name}` ORDER BY timestamp ASC LIMIT {$entries_to_delete}"
		);

		return $result ? (int) $result : 0;
	}

	/**
	 * Get logging statistics.
	 *
	 * @return array
	 */
	public function get_stats(): array {
		$table_name = $this->get_logs_table_name();

		// Total logs.
		$total_logs = (int) supercharger_db()->wpdb()->get_var( "SELECT COUNT(*) FROM `{$table_name}`" );

		// Logs by level.
		$by_level_results = supercharger_db()->wpdb()->get_results(
			"SELECT level, COUNT(*) as count FROM `{$table_name}` GROUP BY level ORDER BY count DESC",
			ARRAY_A
		);

		$by_level = array();
		foreach ( $by_level_results as $row ) {
			$by_level[ $row['level'] ] = intval( $row['count'] );
		}

		// Logs by component.
		$by_component_results = supercharger_db()->wpdb()->get_results(
			"SELECT component, COUNT(*) as count FROM `{$table_name}` GROUP BY component ORDER BY count DESC LIMIT 10",
			ARRAY_A
		);

		$by_component = array();
		foreach ( $by_component_results as $row ) {
			$by_component[ $row['component'] ] = intval( $row['count'] );
		}

		// Recent activity (last 24 hours).
		$recent_activity = supercharger_db()->wpdb()->get_results(
			supercharger_db()->wpdb()->prepare(
				"SELECT level, component, module, message, timestamp FROM `{$table_name}` WHERE timestamp >= %s ORDER BY timestamp DESC LIMIT 20",
				gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS )
			),
			ARRAY_A
		);

		return array(
			'total_logs'      => $total_logs,
			'by_level'        => $by_level,
			'by_component'    => $by_component,
			'recent_activity' => $recent_activity,
		);
	}

	/**
	 * Get unique components from logs.
	 *
	 * @return array
	 */
	public function get_components(): array {
		$table_name = $this->get_logs_table_name();

		$results = supercharger_db()->wpdb()->get_col(
			"SELECT DISTINCT component FROM `{$table_name}` WHERE component IS NOT NULL AND component != '' ORDER BY component ASC"
		);

		return $results ? $results : array();
	}

	/**
	 * Get unique modules from logs.
	 *
	 * @return array
	 */
	public function get_modules(): array {
		$table_name = $this->get_logs_table_name();

		$results = supercharger_db()->wpdb()->get_col(
			"SELECT DISTINCT module FROM `{$table_name}` WHERE module IS NOT NULL AND module != '' ORDER BY module ASC"
		);

		return $results ? $results : array();
	}

	/**
	 * Get logs table name.
	 *
	 * @return string
	 */
	private function get_logs_table_name(): string {
		return supercharger_db()->wpdb()->prefix . 'supercharger_logs';
	}
}
