<?php
/**
 * Statistics Store for Supercharger
 *
 * Handles aggregated statistics data for modules.
 *
 * @package Supercharger\Core\Database
 */

declare(strict_types=1);

namespace Supercharger\Core\Database;

use Supercharger\Core\Managers\Cache_Manager;

/**
 * Manages module statistics operations.
 */
class Statistics_Store {

	/**
	 * Cache manager instance.
	 *
	 * @var Cache_Manager|null
	 */
	private ?Cache_Manager $cache;

	/**
	 * Constructor.
	 *
	 * @param Cache_Manager|null $cache Cache manager instance.
	 */
	public function __construct( ?Cache_Manager $cache = null ) {
		$this->cache = $cache;
	}

	/**
	 * Set cache manager instance.
	 *
	 * @param Cache_Manager $cache Cache manager instance.
	 * @return void
	 */
	public function set_cache_manager( Cache_Manager $cache ): void {
		$this->cache = $cache;
	}

	/**
	 * Update or insert a statistic value.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $stat_type Type of statistic (e.g., 'usage', 'performance', 'conversion').
	 * @param string $stat_key Statistic key (e.g., 'clicks', 'impressions', 'ctr').
	 * @param int    $stat_value Statistic value.
	 * @param array  $additional_data Additional data as JSON.
	 * @param string $date Date for the statistic (Y-m-d format, defaults to today).
	 * @return bool True on success, false on failure.
	 */
	public function update_statistic(
		string $module_slug,
		string $stat_type,
		string $stat_key,
		int $stat_value,
		array $additional_data = array(),
		string $date = ''
	): bool {
		if ( empty( $date ) ) {
			$date = current_time( 'Y-m-d' );
		}

		$table_name = supercharger_schema()->get_statistics_table_name();
		$now        = current_time( 'mysql' );

		// Try to update existing record first.
		$result = supercharger_db()->wpdb()->update(
			$table_name,
			array(
				'stat_value'      => $stat_value,
				'additional_data' => wp_json_encode( $additional_data ),
				'last_updated'    => $now,
			),
			array(
				'module_slug'  => $module_slug,
				'stat_type'    => $stat_type,
				'stat_key'     => $stat_key,
				'date_created' => $date,
			),
			array( '%d', '%s', '%s' ),
			array( '%s', '%s', '%s', '%s' )
		);

		// If no rows were updated, insert new record.
		if ( 0 === $result ) {
			$result = supercharger_db()->wpdb()->insert(
				$table_name,
				array(
					'module_slug'     => $module_slug,
					'stat_type'       => $stat_type,
					'stat_key'        => $stat_key,
					'stat_value'      => $stat_value,
					'additional_data' => wp_json_encode( $additional_data ),
					'date_created'    => $date,
					'last_updated'    => $now,
				),
				array( '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
			);
		}

		return false !== $result;
	}

	/**
	 * Increment a statistic value.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $stat_type Type of statistic.
	 * @param string $stat_key Statistic key.
	 * @param int    $increment Increment value (default 1).
	 * @param string $date Date for the statistic (Y-m-d format, defaults to today).
	 * @return bool True on success, false on failure.
	 */
	public function increment_statistic(
		string $module_slug,
		string $stat_type,
		string $stat_key,
		int $increment = 1,
		string $date = ''
	): bool {
		// Validate input parameters.
		if ( empty( $module_slug ) || empty( $stat_type ) || empty( $stat_key ) ) {
			return false;
		}

		if ( empty( $date ) ) {
			$date = current_time( 'Y-m-d' );
		}

		// Validate date format.
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}

		$table_name = supercharger_schema()->get_statistics_table_name();

		// Use MySQL's INSERT ... ON DUPLICATE KEY UPDATE for atomic increment.
		$sql = supercharger_db()->wpdb()->prepare(
			"INSERT INTO `{$table_name}`
			(module_slug, stat_type, stat_key, stat_value, date_created, last_updated)
			VALUES (%s, %s, %s, %d, %s, %s)
			ON DUPLICATE KEY UPDATE
			stat_value = stat_value + %d,
			last_updated = %s",
			$module_slug,
			$stat_type,
			$stat_key,
			$increment,
			$date,
			current_time( 'mysql' ),
			$increment,
			current_time( 'mysql' )
		);

		$result = supercharger_db()->wpdb()->query( $sql );

		if ( false !== $result ) {
			// Invalidate related cache entries.
			if ( $this->cache ) {
				$cache_keys_to_invalidate = array(
					'stats_' . $module_slug . '_' . $stat_type . '_' . $stat_key . '_' . $date,
					'time_series_' . $module_slug . '_' . $stat_type . '_' . $stat_key,
					'module_stats_' . $module_slug,
				);
				foreach ( $cache_keys_to_invalidate as $cache_key ) {
					$this->cache->delete( $cache_key, 'statistics' );
				}
			}
		}

		return false !== $result;
	}

	/**
	 * Track unique visitor for a module.
	 *
	 * Uses a hash-based approach to count unique visitors without storing PII.
	 * Stores visitor hashes in additional_data JSON field.
	 *
	 * @param string $module_slug  Module slug.
	 * @param string $visitor_hash Unique visitor hash (UUID from client).
	 * @param string $date         Date (Y-m-d format, defaults to today).
	 * @return bool True if this is a new unique visitor for today.
	 */
	public function track_unique_visitor( string $module_slug, string $visitor_hash, string $date = '' ): bool {
		if ( empty( $module_slug ) || empty( $visitor_hash ) ) {
			return false;
		}

		// Validate visitor hash format (should be UUID-like).
		if ( strlen( $visitor_hash ) < 10 || strlen( $visitor_hash ) > 50 ) {
			return false;
		}

		if ( empty( $date ) ) {
			$date = current_time( 'Y-m-d' );
		}

		$table_name = supercharger_schema()->get_statistics_table_name();

		// Get current visitors for this module/date.
		$row = supercharger_db()->wpdb()->get_row(
			supercharger_db()->wpdb()->prepare(
				"SELECT id, stat_value, additional_data FROM `{$table_name}`
				WHERE module_slug = %s AND stat_type = 'engagement' AND stat_key = 'unique_visitors' AND date_created = %s",
				$module_slug,
				$date
			),
			ARRAY_A
		);

		// Short hash for storage (first 12 chars of UUID).
		$short_hash = substr( $visitor_hash, 0, 12 );

		if ( $row ) {
			// Record exists, check if visitor already counted.
			$visitors = array();
			if ( ! empty( $row['additional_data'] ) ) {
				$data     = json_decode( $row['additional_data'], true );
				$visitors = $data['visitors'] ?? array();
			}

			// Already tracked this visitor today.
			if ( in_array( $short_hash, $visitors, true ) ) {
				return false;
			}

			// Add new visitor and increment count.
			$visitors[] = $short_hash;

			// Limit stored hashes to prevent bloat (keep last 1000).
			if ( count( $visitors ) > 1000 ) {
				$visitors = array_slice( $visitors, -1000 );
			}

			supercharger_db()->wpdb()->update(
				$table_name,
				array(
					'stat_value'      => (int) $row['stat_value'] + 1,
					'additional_data' => wp_json_encode( array( 'visitors' => $visitors ) ),
					'last_updated'    => current_time( 'mysql' ),
				),
				array( 'id' => $row['id'] ),
				array( '%d', '%s', '%s' ),
				array( '%d' )
			);

			return true;
		}

		// No record exists, create new one.
		supercharger_db()->wpdb()->insert(
			$table_name,
			array(
				'module_slug'     => $module_slug,
				'stat_type'       => 'engagement',
				'stat_key'        => 'unique_visitors',
				'stat_value'      => 1,
				'additional_data' => wp_json_encode( array( 'visitors' => array( $short_hash ) ) ),
				'date_created'    => $date,
				'last_updated'    => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		return true;
	}

	/**
	 * Track read time for a module.
	 *
	 * Stores total read time in seconds and session count for calculating averages.
	 * Uses additional_data JSON field to store session count.
	 *
	 * @param string $module_slug Module slug.
	 * @param int    $duration    Read time duration in seconds.
	 * @param string $date        Date (Y-m-d format, defaults to today).
	 * @return bool True on success.
	 */
	public function track_read_time( string $module_slug, int $duration, string $date = '' ): bool {
		if ( empty( $module_slug ) || $duration < 1 ) {
			return false;
		}

		// Cap maximum duration to prevent abuse (10 minutes max per session).
		$duration = min( $duration, 600 );

		if ( empty( $date ) ) {
			$date = current_time( 'Y-m-d' );
		}

		$table_name = supercharger_schema()->get_statistics_table_name();

		// Get current read_time record for this module/date.
		$row = supercharger_db()->wpdb()->get_row(
			supercharger_db()->wpdb()->prepare(
				"SELECT id, stat_value, additional_data FROM `{$table_name}`
				WHERE module_slug = %s AND stat_type = 'engagement' AND stat_key = 'read_time' AND date_created = %s",
				$module_slug,
				$date
			),
			ARRAY_A
		);

		if ( $row ) {
			// Record exists, add duration and increment session count.
			$data     = ! empty( $row['additional_data'] ) ? json_decode( $row['additional_data'], true ) : array();
			$sessions = ( $data['sessions'] ?? 0 ) + 1;

			supercharger_db()->wpdb()->update(
				$table_name,
				array(
					'stat_value'      => (int) $row['stat_value'] + $duration,
					'additional_data' => wp_json_encode( array( 'sessions' => $sessions ) ),
					'last_updated'    => current_time( 'mysql' ),
				),
				array( 'id' => $row['id'] ),
				array( '%d', '%s', '%s' ),
				array( '%d' )
			);

			return true;
		}

		// No record exists, create new one.
		supercharger_db()->wpdb()->insert(
			$table_name,
			array(
				'module_slug'     => $module_slug,
				'stat_type'       => 'engagement',
				'stat_key'        => 'read_time',
				'stat_value'      => $duration,
				'additional_data' => wp_json_encode( array( 'sessions' => 1 ) ),
				'date_created'    => $date,
				'last_updated'    => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		return true;
	}

	/**
	 * Get read time statistics for a module.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $date_from   Start date (Y-m-d format).
	 * @param string $date_to     End date (Y-m-d format).
	 * @return array{total_seconds: int, sessions: int, avg_seconds: float}
	 */
	public function get_read_time_stats( string $module_slug, string $date_from = '', string $date_to = '' ): array {
		$table_name = supercharger_schema()->get_statistics_table_name();

		$where_conditions = array(
			'module_slug = %s',
			"stat_type = 'engagement'",
			"stat_key = 'read_time'",
		);
		$where_values = array( $module_slug );

		if ( ! empty( $date_from ) ) {
			$where_conditions[] = 'date_created >= %s';
			$where_values[]     = $date_from;
		}

		if ( ! empty( $date_to ) ) {
			$where_conditions[] = 'date_created <= %s';
			$where_values[]     = $date_to;
		}

		$where_clause = implode( ' AND ', $where_conditions );

		$rows = supercharger_db()->wpdb()->get_results(
			supercharger_db()->wpdb()->prepare(
				"SELECT stat_value, additional_data FROM `{$table_name}` WHERE {$where_clause}",
				$where_values
			),
			ARRAY_A
		);

		$total_seconds = 0;
		$total_sessions = 0;

		foreach ( $rows as $row ) {
			$total_seconds += (int) $row['stat_value'];
			$data = ! empty( $row['additional_data'] ) ? json_decode( $row['additional_data'], true ) : array();
			$total_sessions += (int) ( $data['sessions'] ?? 0 );
		}

		$avg_seconds = $total_sessions > 0 ? round( $total_seconds / $total_sessions, 1 ) : 0.0;

		return array(
			'total_seconds' => $total_seconds,
			'sessions'      => $total_sessions,
			'avg_seconds'   => $avg_seconds,
		);
	}

	/**
	 * Get statistic value.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $stat_type Type of statistic.
	 * @param string $stat_key Statistic key.
	 * @param string $date Date for the statistic (Y-m-d format, defaults to today).
	 * @return int|null Statistic value or null if not found.
	 */
	public function get_statistic(
		string $module_slug,
		string $stat_type,
		string $stat_key,
		string $date = ''
	): ?int {
		if ( empty( $date ) ) {
			$date = current_time( 'Y-m-d' );
		}

		$table_name = supercharger_schema()->get_statistics_table_name();

		$value = supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT stat_value FROM `{$table_name}`
				WHERE module_slug = %s AND stat_type = %s AND stat_key = %s AND date_created = %s",
				$module_slug,
				$stat_type,
				$stat_key,
				$date
			)
		);

		return null !== $value ? (int) $value : null;
	}

	/**
	 * Get all statistics for a module.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $stat_type Type of statistic (optional filter).
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to End date (Y-m-d format).
	 * @return array<int, array<string, mixed>> Statistics data.
	 */
	public function get_module_statistics(
		string $module_slug,
		string $stat_type = '',
		string $date_from = '',
		string $date_to = ''
	): array {
		$table_name = supercharger_schema()->get_statistics_table_name();

		$where_conditions = array( 'module_slug = %s' );
		$where_values     = array( $module_slug );

		if ( ! empty( $stat_type ) ) {
			$where_conditions[] = 'stat_type = %s';
			$where_values[]     = $stat_type;
		}

		if ( ! empty( $date_from ) ) {
			$where_conditions[] = 'date_created >= %s';
			$where_values[]     = $date_from;
		}

		if ( ! empty( $date_to ) ) {
			$where_conditions[] = 'date_created <= %s';
			$where_values[]     = $date_to;
		}

		$where_clause = implode( ' AND ', $where_conditions );

		$sql = supercharger_db()->wpdb()->prepare(
			"SELECT * FROM `{$table_name}` WHERE {$where_clause} ORDER BY date_created DESC, stat_type, stat_key",
			$where_values
		);

		$results = supercharger_db()->wpdb()->get_results( $sql, ARRAY_A );

		// Decode JSON additional data.
		foreach ( $results as &$result ) {
			$additional_data           = $result['additional_data'] ?? '';
			$result['additional_data'] = ! empty( $additional_data ) ? json_decode( $additional_data, true ) ?? array() : array();
		}

		return $results ?? array();
	}

	/**
	 * Get aggregated statistics for a module across date range.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $stat_type Type of statistic.
	 * @param string $stat_key Statistic key.
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to End date (Y-m-d format).
	 * @return array<string, mixed> Aggregated data (sum, avg, min, max, count).
	 */
	public function get_aggregated_statistics(
		string $module_slug,
		string $stat_type,
		string $stat_key,
		string $date_from = '',
		string $date_to = ''
	): array {
		// Generate cache key.
		$cache_key = 'aggregated_stats_' . md5( $module_slug . $stat_type . $stat_key . $date_from . $date_to );

		// Try to get from cache.
		if ( $this->cache ) {
			$cached = $this->cache->get( $cache_key, 'aggregated' );
			if ( null !== $cached ) {
				return $cached;
			}
		}

		$table_name = supercharger_schema()->get_statistics_table_name();

		$where_conditions = array( 'module_slug = %s', 'stat_type = %s', 'stat_key = %s' );
		$where_values     = array( $module_slug, $stat_type, $stat_key );

		if ( ! empty( $date_from ) ) {
			$where_conditions[] = 'date_created >= %s';
			$where_values[]     = $date_from;
		}

		if ( ! empty( $date_to ) ) {
			$where_conditions[] = 'date_created <= %s';
			$where_values[]     = $date_to;
		}

		$where_clause = implode( ' AND ', $where_conditions );

		$sql = supercharger_db()->wpdb()->prepare(
			"SELECT
				SUM(stat_value) as total,
				AVG(stat_value) as average,
				MIN(stat_value) as minimum,
				MAX(stat_value) as maximum,
				COUNT(*) as count
			FROM `{$table_name}` WHERE {$where_clause}",
			$where_values
		);

		$result = supercharger_db()->wpdb()->get_row( $sql, ARRAY_A );

		$aggregated_data = array();
		if ( $result ) {
			$aggregated_data = array(
				'total'   => (int) $result['total'],
				'average' => (float) $result['average'],
				'minimum' => (int) $result['minimum'],
				'maximum' => (int) $result['maximum'],
				'count'   => (int) $result['count'],
			);
		} else {
			$aggregated_data = array(
				'total'   => 0,
				'average' => 0.0,
				'minimum' => 0,
				'maximum' => 0,
				'count'   => 0,
			);
		}

		// Cache the results.
		if ( $this->cache ) {
			$this->cache->set( $cache_key, $aggregated_data, 'aggregated' );
		}

		return $aggregated_data;
	}

	/**
	 * Get statistics by date for charting.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $stat_type Type of statistic.
	 * @param string $stat_key Statistic key.
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to End date (Y-m-d format).
	 * @return array<string, int> Date-indexed statistics.
	 */
	public function get_statistics_by_date(
		string $module_slug,
		string $stat_type,
		string $stat_key,
		string $date_from = '',
		string $date_to = ''
	): array {
		$table_name = supercharger_schema()->get_statistics_table_name();

		$where_conditions = array( 'module_slug = %s', 'stat_type = %s', 'stat_key = %s' );
		$where_values     = array( $module_slug, $stat_type, $stat_key );

		if ( ! empty( $date_from ) ) {
			$where_conditions[] = 'date_created >= %s';
			$where_values[]     = $date_from;
		}

		if ( ! empty( $date_to ) ) {
			$where_conditions[] = 'date_created <= %s';
			$where_values[]     = $date_to;
		}

		$where_clause = implode( ' AND ', $where_conditions );

		$sql = supercharger_db()->wpdb()->prepare(
			"SELECT date_created, stat_value FROM `{$table_name}`
			WHERE {$where_clause} ORDER BY date_created ASC",
			$where_values
		);

		$results = supercharger_db()->wpdb()->get_results( $sql, ARRAY_A );
		$data    = array();

		foreach ( $results as $row ) {
			$data[ $row['date_created'] ] = (int) $row['stat_value'];
		}

		return $data;
	}

	/**
	 * Delete statistics for a module.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $stat_type Type of statistic (optional filter).
	 * @param string $date_from Start date (Y-m-d format) for deletion range.
	 * @param string $date_to End date (Y-m-d format) for deletion range.
	 * @return int Number of deleted records.
	 */
	public function delete_module_statistics(
		string $module_slug,
		string $stat_type = '',
		string $date_from = '',
		string $date_to = ''
	): int {
		$table_name = supercharger_schema()->get_statistics_table_name();

		$where_conditions = array( 'module_slug = %s' );
		$where_values     = array( $module_slug );

		if ( ! empty( $stat_type ) ) {
			$where_conditions[] = 'stat_type = %s';
			$where_values[]     = $stat_type;
		}

		if ( ! empty( $date_from ) ) {
			$where_conditions[] = 'date_created >= %s';
			$where_values[]     = $date_from;
		}

		if ( ! empty( $date_to ) ) {
			$where_conditions[] = 'date_created <= %s';
			$where_values[]     = $date_to;
		}

		$where_clause = implode( ' AND ', $where_conditions );

		$result = supercharger_db()->wpdb()->query(
			supercharger_db()->wpdb()->prepare(
				"DELETE FROM `{$table_name}` WHERE {$where_clause}",
				$where_values
			)
		);

		return $result ? (int) $result : 0;
	}

	/**
	 * Clean up old statistics data.
	 *
	 * @param int $days_old Remove statistics older than this many days.
	 * @return int Number of deleted records.
	 */
	public function cleanup_old_statistics( int $days_old = 365 ): int {
		$table_name  = supercharger_schema()->get_statistics_table_name();
		$cutoff_date = gmdate( 'Y-m-d', strtotime( "-{$days_old} days" ) );

		$result = supercharger_db()->wpdb()->query(
			supercharger_db()->wpdb()->prepare(
				"DELETE FROM `{$table_name}` WHERE date_created < %s",
				$cutoff_date
			)
		);

		return $result ? (int) $result : 0;
	}

	/**
	 * Get module statistics summary.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $date Date for summary (Y-m-d format, defaults to today).
	 * @return array<string, array<string, mixed>> Statistics summary by type.
	 */
	public function get_module_summary(
		string $module_slug,
		string $date = ''
	): array {
		if ( empty( $date ) ) {
			$date = current_time( 'Y-m-d' );
		}

		// Generate cache key.
		$cache_key = 'module_summary_' . $module_slug . '_' . $date;

		// Try to get from cache.
		if ( $this->cache ) {
			$cached = $this->cache->get( $cache_key, 'daily' );
			if ( null !== $cached ) {
				return $cached;
			}
		}

		$table_name = supercharger_schema()->get_statistics_table_name();

		$sql = supercharger_db()->wpdb()->prepare(
			"SELECT stat_type, stat_key, stat_value, additional_data
			FROM `{$table_name}`
			WHERE module_slug = %s AND date_created = %s
			ORDER BY stat_type, stat_key",
			$module_slug,
			$date
		);

		$results = supercharger_db()->wpdb()->get_results( $sql, ARRAY_A );
		$summary = array();

		foreach ( $results as $row ) {
			$stat_type = $row['stat_type'];
			$stat_key  = $row['stat_key'];

			if ( ! isset( $summary[ $stat_type ] ) ) {
				$summary[ $stat_type ] = array();
			}

			$additional_data = $row['additional_data'] ?? '';

			$summary[ $stat_type ][ $stat_key ] = array(
				'value'           => (int) $row['stat_value'],
				'additional_data' => ! empty( $additional_data ) ? ( json_decode( $additional_data, true ) ?? array() ) : array(),
			);
		}

		// Cache the results.
		if ( $this->cache ) {
			$this->cache->set( $cache_key, $summary, 'daily' );
		}

		return $summary;
	}

	/**
	 * Store baseline metric for comparison.
	 *
	 * @param string $metric_type Metric type (e.g., 'bounce_rate', 'pages_per_session').
	 * @param float  $value Baseline value.
	 * @param string $date Date for baseline (Y-m-d format, defaults to today).
	 * @return bool True on success, false on failure.
	 */
	public function store_baseline_metric( string $metric_type, float $value, string $date = '' ): bool {
		if ( empty( $date ) ) {
			$date = current_time( 'Y-m-d' );
		}

		return $this->update_statistic(
			'baseline',
			'performance',
			$metric_type,
			(int) round( $value * 100 ), // Store as integer percentage.
			array( 'original_value' => $value ),
			$date
		);
	}

	/**
	 * Get improvement percentage compared to baseline.
	 *
	 * @param string $metric_type Metric type.
	 * @param float  $current_value Current metric value.
	 * @param string $baseline_date Date to get baseline from (defaults to earliest available).
	 * @return array<string, mixed> Improvement data.
	 */
	public function get_improvement_percentage( string $metric_type, float $current_value, string $baseline_date = '' ): array {
		$baseline_value = $this->get_baseline_metric( $metric_type, $baseline_date );

		if ( null === $baseline_value ) {
			return array(
				'has_baseline'        => false,
				'improvement_percent' => 0.0,
				'current_value'       => $current_value,
				'baseline_value'      => null,
			);
		}

		// Calculate improvement percentage.
		$improvement_percent = 0.0;
		if ( $baseline_value > 0 ) {
			$improvement_percent = ( ( $current_value - $baseline_value ) / $baseline_value ) * 100;
		}

		return array(
			'has_baseline'        => true,
			'improvement_percent' => round( $improvement_percent, 1 ),
			'current_value'       => $current_value,
			'baseline_value'      => $baseline_value,
		);
	}

	/**
	 * Get baseline metric value.
	 *
	 * @param string $metric_type Metric type.
	 * @param string $date Specific date or empty for earliest.
	 * @return float|null Baseline value or null if not found.
	 */
	public function get_baseline_metric( string $metric_type, string $date = '' ): ?float {
		$table_name = supercharger_schema()->get_statistics_table_name();

		if ( ! empty( $date ) ) {
			// Get baseline for specific date.
			$sql = supercharger_db()->wpdb()->prepare(
				"SELECT stat_value FROM `{$table_name}`
				WHERE module_slug = 'baseline'
				AND stat_type = 'performance'
				AND stat_key = %s
				AND date_created = %s
				LIMIT 1",
				$metric_type,
				$date
			);
		} else {
			// Get earliest baseline.
			$sql = supercharger_db()->wpdb()->prepare(
				"SELECT stat_value FROM `{$table_name}`
				WHERE module_slug = 'baseline'
				AND stat_type = 'performance'
				AND stat_key = %s
				ORDER BY date_created ASC
				LIMIT 1",
				$metric_type
			);
		}

		$value = supercharger_db()->wpdb()->get_var( $sql );

		return null !== $value ? ( (int) $value ) / 100.0 : null; // Convert back from percentage.
	}

	/**
	 * Get all available baselines.
	 *
	 * @return array<string, float> Metric type => baseline value.
	 */
	public function get_all_baselines(): array {
		$table_name = supercharger_schema()->get_statistics_table_name();

		$sql = "SELECT stat_key, stat_value FROM `{$table_name}`
			WHERE module_slug = 'baseline'
			AND stat_type = 'performance'";

		$results   = supercharger_db()->wpdb()->get_results( $sql, ARRAY_A );
		$baselines = array();

		foreach ( $results as $row ) {
			$baselines[ $row['stat_key'] ] = ( (int) $row['stat_value'] ) / 100.0;
		}

		return $baselines;
	}

	/**
	 * Delete baseline metrics.
	 *
	 * @param string $metric_type Specific metric type or empty for all.
	 * @return int Number of deleted records.
	 */
	public function delete_baselines( string $metric_type = '' ): int {
		$table_name = supercharger_schema()->get_statistics_table_name();

		if ( ! empty( $metric_type ) ) {
			$result = supercharger_db()->wpdb()->delete(
				$table_name,
				array(
					'module_slug' => 'baseline',
					'stat_type'   => 'performance',
					'stat_key'    => $metric_type,
				),
				array( '%s', '%s', '%s' )
			);
		} else {
			$result = supercharger_db()->wpdb()->delete(
				$table_name,
				array(
					'module_slug' => 'baseline',
					'stat_type'   => 'performance',
				),
				array( '%s', '%s' )
			);
		}

		return $result ? (int) $result : 0;
	}

	/**
	 * Get aggregated value (SUM) for a specific stat across date range.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $stat_type   Type of statistic.
	 * @param string $stat_key    Statistic key.
	 * @param string $date_from   Start date (Y-m-d format).
	 * @param string $date_to     End date (Y-m-d format).
	 * @return int Total value.
	 */
	public function get_aggregated_value(
		string $module_slug,
		string $stat_type,
		string $stat_key,
		string $date_from = '',
		string $date_to = ''
	): int {
		$table_name = supercharger_schema()->get_statistics_table_name();

		$where_conditions = array( 'module_slug = %s', 'stat_type = %s', 'stat_key = %s' );
		$where_values     = array( $module_slug, $stat_type, $stat_key );

		if ( ! empty( $date_from ) ) {
			$where_conditions[] = 'date_created >= %s';
			$where_values[]     = $date_from;
		}

		if ( ! empty( $date_to ) ) {
			$where_conditions[] = 'date_created <= %s';
			$where_values[]     = $date_to;
		}

		$where_clause = implode( ' AND ', $where_conditions );

		$sql = supercharger_db()->wpdb()->prepare(
			"SELECT COALESCE(SUM(stat_value), 0) FROM `{$table_name}` WHERE {$where_clause}",
			$where_values
		);

		$result = supercharger_db()->wpdb()->get_var( $sql );

		return (int) $result;
	}

	/**
	 * Get overall totals across all modules.
	 *
	 * @param string $stat_type Type of statistic.
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return array<string, int> Key => total value.
	 */
	public function get_overall_totals( string $stat_type, string $date_from = '', string $date_to = '' ): array {
		$table_name = supercharger_schema()->get_statistics_table_name();

		$where_conditions = array( 'stat_type = %s' );
		$where_values     = array( $stat_type );

		if ( ! empty( $date_from ) ) {
			$where_conditions[] = 'date_created >= %s';
			$where_values[]     = $date_from;
		}

		if ( ! empty( $date_to ) ) {
			$where_conditions[] = 'date_created <= %s';
			$where_values[]     = $date_to;
		}

		$where_clause = implode( ' AND ', $where_conditions );

		$sql = supercharger_db()->wpdb()->prepare(
			"SELECT stat_key, SUM(stat_value) as total
			FROM `{$table_name}`
			WHERE {$where_clause}
			GROUP BY stat_key",
			$where_values
		);

		$results = supercharger_db()->wpdb()->get_results( $sql, ARRAY_A );
		$totals  = array();

		foreach ( $results as $row ) {
			$totals[ $row['stat_key'] ] = (int) $row['total'];
		}

		return $totals;
	}

	/**
	 * Get count of modules with stats in date range.
	 *
	 * @param string $stat_type Type of statistic.
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return int Number of active modules.
	 */
	public function get_active_modules_count( string $stat_type, string $date_from = '', string $date_to = '' ): int {
		$table_name = supercharger_schema()->get_statistics_table_name();

		$where_conditions = array( 'stat_type = %s' );
		$where_values     = array( $stat_type );

		if ( ! empty( $date_from ) ) {
			$where_conditions[] = 'date_created >= %s';
			$where_values[]     = $date_from;
		}

		if ( ! empty( $date_to ) ) {
			$where_conditions[] = 'date_created <= %s';
			$where_values[]     = $date_to;
		}

		$where_clause = implode( ' AND ', $where_conditions );

		$sql = supercharger_db()->wpdb()->prepare(
			"SELECT COUNT(DISTINCT module_slug) FROM `{$table_name}` WHERE {$where_clause}",
			$where_values
		);

		$result = supercharger_db()->wpdb()->get_var( $sql );

		return (int) $result;
	}

	/**
	 * Get stats breakdown by module.
	 *
	 * @param string $stat_type Type of statistic.
	 * @param string $date_from Start date (Y-m-d format).
	 * @param string $date_to   End date (Y-m-d format).
	 * @return array<string, array{impressions: int, clicks: int, ctr: float}>
	 */
	public function get_stats_by_module( string $stat_type, string $date_from = '', string $date_to = '' ): array {
		$table_name = supercharger_schema()->get_statistics_table_name();

		$where_conditions = array( 'stat_type = %s' );
		$where_values     = array( $stat_type );

		if ( ! empty( $date_from ) ) {
			$where_conditions[] = 'date_created >= %s';
			$where_values[]     = $date_from;
		}

		if ( ! empty( $date_to ) ) {
			$where_conditions[] = 'date_created <= %s';
			$where_values[]     = $date_to;
		}

		$where_clause = implode( ' AND ', $where_conditions );

		$sql = supercharger_db()->wpdb()->prepare(
			"SELECT module_slug, stat_key, SUM(stat_value) as total
			FROM `{$table_name}`
			WHERE {$where_clause}
			GROUP BY module_slug, stat_key",
			$where_values
		);

		$results = supercharger_db()->wpdb()->get_results( $sql, ARRAY_A );

		$modules = array();

		foreach ( $results as $row ) {
			$module_slug = $row['module_slug'];
			$stat_key    = $row['stat_key'];
			$total       = (int) $row['total'];

			if ( ! isset( $modules[ $module_slug ] ) ) {
				$modules[ $module_slug ] = array(
					'impressions' => 0,
					'clicks'      => 0,
					'ctr'         => 0.0,
				);
			}

			if ( 'impression' === $stat_key ) {
				$modules[ $module_slug ]['impressions'] = $total;
			} elseif ( 'click' === $stat_key ) {
				$modules[ $module_slug ]['clicks'] = $total;
			}
		}

		// Calculate CTR for each module.
		foreach ( $modules as $slug => &$stats ) {
			if ( $stats['impressions'] > 0 ) {
				$stats['ctr'] = round( ( $stats['clicks'] / $stats['impressions'] ) * 100, 2 );
			}
		}

		// Sort by impressions descending.
		uasort(
			$modules,
			function ( $a, $b ) {
				return $b['impressions'] <=> $a['impressions'];
			}
		);

		return $modules;
	}

	/**
	 * Get time series data for charting.
	 *
	 * @param string $module_slug Module slug or empty for all modules.
	 * @param string $stat_type   Type of statistic.
	 * @param string $date_from   Start date (Y-m-d format).
	 * @param string $date_to     End date (Y-m-d format).
	 * @return array<string, array{impressions: int, clicks: int, read_time: int}>
	 */
	public function get_time_series( string $module_slug, string $stat_type, string $date_from = '', string $date_to = '' ): array {
		$table_name = supercharger_schema()->get_statistics_table_name();

		$where_conditions = array( 'stat_type = %s' );
		$where_values     = array( $stat_type );

		if ( ! empty( $module_slug ) ) {
			$where_conditions[] = 'module_slug = %s';
			$where_values[]     = $module_slug;
		}

		if ( ! empty( $date_from ) ) {
			$where_conditions[] = 'date_created >= %s';
			$where_values[]     = $date_from;
		}

		if ( ! empty( $date_to ) ) {
			$where_conditions[] = 'date_created <= %s';
			$where_values[]     = $date_to;
		}

		$where_clause = implode( ' AND ', $where_conditions );

		$sql = supercharger_db()->wpdb()->prepare(
			"SELECT date_created, stat_key, SUM(stat_value) as total, SUM(JSON_EXTRACT(additional_data, '$.sessions')) as sessions
			FROM `{$table_name}`
			WHERE {$where_clause}
			GROUP BY date_created, stat_key
			ORDER BY date_created ASC",
			$where_values
		);

		$results = supercharger_db()->wpdb()->get_results( $sql, ARRAY_A );

		$series = array();

		foreach ( $results as $row ) {
			$date     = $row['date_created'];
			$stat_key = $row['stat_key'];
			$total    = (int) $row['total'];

			if ( ! isset( $series[ $date ] ) ) {
				$series[ $date ] = array(
					'impressions' => 0,
					'clicks'      => 0,
					'read_time'   => 0,
				);
			}

			if ( 'impression' === $stat_key ) {
				$series[ $date ]['impressions'] = $total;
			} elseif ( 'click' === $stat_key ) {
				$series[ $date ]['clicks'] = $total;
			} elseif ( 'read_time' === $stat_key ) {
				// For read_time, show average seconds per session.
				$sessions                     = (int) ( $row['sessions'] ?? 1 );
				$series[ $date ]['read_time'] = $sessions > 0 ? (int) round( $total / $sessions ) : 0;
			}
		}

		return $series;
	}

	/**
	 * Clear all statistics data.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function clear_all(): bool {
		$table_name = supercharger_schema()->get_statistics_table_name();

		$result = supercharger_db()->wpdb()->query( "TRUNCATE TABLE `{$table_name}`" );

		// Update table statistics so information_schema shows correct size.
		supercharger_db()->wpdb()->query( "ANALYZE TABLE `{$table_name}`" );

		// Clear related cache if available.
		if ( $this->cache ) {
			$this->cache->clear_all();
		}

		return false !== $result;
	}
}
