<?php
/**
 * Cleanup Manager for Supercharger
 *
 * Handles automatic cleanup of old statistics data.
 *
 * @package Supercharger\Core\Managers
 */

declare(strict_types=1);

namespace Supercharger\Core\Managers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Supercharger\Core\Database\Schema;

/**
 * Manages automatic data cleanup with configurable retention periods.
 */
class Cleanup_Manager {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Cleanup statistics.
	 *
	 * @var array<string, int>
	 */
	private array $cleanup_stats = array();

	/**
	 * Default retention periods (in days).
	 */
	private const DEFAULT_RETENTION_PERIODS = array(
		'statistics' => 90,
		'logs'       => 7,
		'cache'      => 1,
	);

	/**
	 * Base cron hook names.
	 */
	private const CRON_HOOK_DAILY  = 'supercharger_daily_cleanup';
	private const CRON_HOOK_WEEKLY = 'supercharger_weekly_cleanup';

	/**
	 * Get singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Get site-specific daily cron hook name.
	 *
	 * @return string
	 */
	public function get_daily_cron_hook(): string {
		return supercharger_get_cron_hook( self::CRON_HOOK_DAILY );
	}

	/**
	 * Get site-specific weekly cron hook name.
	 *
	 * @return string
	 */
	public function get_weekly_cron_hook(): string {
		return supercharger_get_cron_hook( self::CRON_HOOK_WEEKLY );
	}

	/**
	 * Initialize cleanup hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		// Register cron hooks - use site-specific hooks for multisite compatibility.
		add_action( $this->get_daily_cron_hook(), array( $this, 'run_daily_cleanup' ) );
		add_action( $this->get_weekly_cron_hook(), array( $this, 'run_weekly_cleanup' ) );
	}

	/**
	 * Setup cleanup cron schedules.
	 *
	 * @return void
	 */
	public function setup_cron(): void {
		// Skip if cleanup is disabled.
		if ( ! supercharger_get_setting( 'cleanup_enabled', true ) ) {
			return;
		}

		$daily_hook  = $this->get_daily_cron_hook();
		$weekly_hook = $this->get_weekly_cron_hook();

		// Schedule events if not already scheduled.
		if ( ! wp_next_scheduled( $daily_hook ) ) {
			wp_schedule_event( time(), 'daily', $daily_hook );
		}

		if ( ! wp_next_scheduled( $weekly_hook ) ) {
			wp_schedule_event( time(), 'weekly', $weekly_hook );
		}
	}

	/**
	 * Clear cleanup cron schedules.
	 *
	 * @return void
	 */
	public function clear_cron(): void {
		$daily_hook  = $this->get_daily_cron_hook();
		$weekly_hook = $this->get_weekly_cron_hook();

		wp_clear_scheduled_hook( $daily_hook );
		wp_clear_scheduled_hook( $weekly_hook );
	}

	/**
	 * Run daily cleanup tasks.
	 *
	 * @return array<string, int> Cleanup statistics.
	 */
	public function run_daily_cleanup(): array {
		$this->reset_cleanup_stats();
		$this->log_info( 'Starting daily cleanup tasks' );

		// Clean up expired cache entries.
		$cache_cleaned                        = $this->cleanup_expired_cache();
		$this->cleanup_stats['cache_cleaned'] = $cache_cleaned;

		// Clean up old logs.
		$logs_cleaned                        = $this->cleanup_old_logs();
		$this->cleanup_stats['logs_cleaned'] = $logs_cleaned;

		$this->log_info(
			sprintf(
				'Daily cleanup completed. Cache: %d, Logs: %d',
				$cache_cleaned,
				$logs_cleaned
			)
		);

		return $this->cleanup_stats;
	}

	/**
	 * Run weekly cleanup tasks.
	 *
	 * @return array<string, int> Cleanup statistics.
	 */
	public function run_weekly_cleanup(): array {
		$this->reset_cleanup_stats();
		$this->log_info( 'Starting weekly cleanup tasks' );

		// Clean up old statistics data.
		$statistics_cleaned                        = $this->cleanup_old_statistics();
		$this->cleanup_stats['statistics_cleaned'] = $statistics_cleaned;

		// Optimize database tables.
		$tables_optimized                        = $this->optimize_database_tables();
		$this->cleanup_stats['tables_optimized'] = $tables_optimized;

		$this->log_info(
			sprintf(
				'Weekly cleanup completed. Statistics: %d, Tables optimized: %d',
				$statistics_cleaned,
				$tables_optimized
			)
		);

		return $this->cleanup_stats;
	}

	/**
	 * Clean up old statistics data.
	 *
	 * @param int|null $retention_days Number of days to retain (default: 90).
	 * @return int Number of records cleaned.
	 */
	public function cleanup_old_statistics( ?int $retention_days = null ): int {
		$retention_days = $retention_days ?? $this->get_retention_period( 'statistics' );
		$cutoff_date    = gmdate( 'Y-m-d', strtotime( "-{$retention_days} days" ) );
		$table_name     = supercharger_schema()->get_statistics_table_name();

		$sql = supercharger_db()->wpdb()->prepare(
			"DELETE FROM `{$table_name}` WHERE date_created < %s",
			$cutoff_date
		);

		$result = supercharger_db()->wpdb()->query( $sql );

		if ( false === $result ) {
			$this->log_error( 'Failed to cleanup old statistics data: ' . supercharger_db()->wpdb()->last_error );
			return 0;
		}

		$this->log_info( sprintf( 'Cleaned up %d old statistics records (older than %s)', $result, $cutoff_date ) );
		return $result;
	}

	/**
	 * Clean up old log entries.
	 *
	 * @param int|null $retention_days Number of days to retain (default: 7).
	 * @return int Number of records cleaned.
	 */
	public function cleanup_old_logs( ?int $retention_days = null ): int {
		$retention_days = $retention_days ?? $this->get_retention_period( 'logs' );
		$cutoff_date    = gmdate( 'Y-m-d H:i:s', strtotime( "-{$retention_days} days" ) );
		$table_name     = supercharger_schema()->get_logs_table_name();

		$sql = supercharger_db()->wpdb()->prepare(
			"DELETE FROM `{$table_name}` WHERE timestamp < %s",
			$cutoff_date
		);

		$result = supercharger_db()->wpdb()->query( $sql );

		if ( false === $result ) {
			$this->log_error( 'Failed to cleanup old log data: ' . supercharger_db()->wpdb()->last_error );
			return 0;
		}

		$this->log_info( sprintf( 'Cleaned up %d old log records (older than %s)', $result, $cutoff_date ) );
		return $result;
	}

	/**
	 * Clean up expired cache entries.
	 *
	 * @param int|null $retention_days Number of days to keep expired entries (default from settings).
	 * @return int Number of cache entries cleaned.
	 */
	public function cleanup_expired_cache( ?int $retention_days = null ): int {
		$retention_days = $retention_days ?? $this->get_retention_period( 'cache' );
		$result         = supercharger_cache()->cleanup_expired( $retention_days );

		$this->log_info( sprintf( 'Cleaned up %d expired cache entries (older than %d days)', $result, $retention_days ) );
		return $result;
	}

	/**
	 * Optimize database tables.
	 *
	 * @return int Number of tables optimized.
	 */
	public function optimize_database_tables(): int {
		$tables = array(
			supercharger_schema()->get_statistics_table_name(),
			supercharger_schema()->get_logs_table_name(),
			supercharger_schema()->get_cache_table_name(),
		);

		$optimized = 0;
		foreach ( $tables as $table ) {
			// Only optimize tables that have more than 1000 rows to avoid blocking small tables.
			$row_count = supercharger_db()->wpdb()->get_var( "SELECT COUNT(*) FROM `{$table}`" );

			if ( (int) $row_count < 1000 ) {
				continue;
			}

			$sql = "OPTIMIZE TABLE `{$table}`";

			$result = supercharger_db()->wpdb()->query( $sql );

			if ( false !== $result ) {
				++$optimized;
				$this->log_info( sprintf( 'Optimized table: %s (%d rows)', $table, $row_count ) );
			} else {
				$this->log_error( sprintf( 'Failed to optimize table %s: %s', $table, supercharger_db()->wpdb()->last_error ) );
			}
		}

		return $optimized;
	}

	/**
	 * Get cleanup statistics.
	 *
	 * @return array<string, mixed> Cleanup statistics and database info.
	 */
	public function get_cleanup_stats(): array {
		$statistics_table = supercharger_schema()->get_statistics_table_name();
		$logs_table       = supercharger_schema()->get_logs_table_name();

		// Get record counts.
		$statistics_count = supercharger_db()->wpdb()->get_var( "SELECT COUNT(*) FROM `{$statistics_table}`" );
		$logs_count       = supercharger_db()->wpdb()->get_var( "SELECT COUNT(*) FROM `{$logs_table}`" );

		// Get oldest records.
		$oldest_stats = supercharger_db()->wpdb()->get_var( "SELECT MIN(date_created) FROM `{$statistics_table}`" );
		$oldest_logs  = supercharger_db()->wpdb()->get_var( "SELECT MIN(timestamp) FROM `{$logs_table}`" );

		// Get table sizes in bytes.
		// Note: InnoDB tables have a minimum size (~112KB) even when empty due to initial page allocation.
		// We show 0 bytes when there are no records for better UX.
		$db_name         = DB_NAME;
		$statistics_size = 0 === (int) $statistics_count ? 0 : (int) supercharger_db()->wpdb()->get_var(
			"SELECT data_length + index_length FROM information_schema.tables WHERE table_schema = '{$db_name}' AND table_name = '{$statistics_table}'"
		);
		$logs_size = 0 === (int) $logs_count ? 0 : (int) supercharger_db()->wpdb()->get_var(
			"SELECT data_length + index_length FROM information_schema.tables WHERE table_schema = '{$db_name}' AND table_name = '{$logs_table}'"
		);

		// Get cache stats.
		$cache_stats = supercharger_cache()->get_stats();

		return array(
			'last_cleanup'      => $this->cleanup_stats,
			'retention_periods' => array(
				'statistics' => $this->get_retention_period( 'statistics' ),
				'logs'       => $this->get_retention_period( 'logs' ),
			),
			'current_data'      => array(
				'statistics_count' => (int) $statistics_count,
				'statistics_size'  => (int) $statistics_size,
				'logs_count'       => (int) $logs_count,
				'logs_size'        => (int) $logs_size,
				'oldest_stats'     => $oldest_stats,
				'oldest_logs'      => $oldest_logs,
			),
			'cache_data'        => $cache_stats,
			'next_cleanup'      => array(
				'daily'  => wp_next_scheduled( $this->get_daily_cron_hook() ),
				'weekly' => wp_next_scheduled( $this->get_weekly_cron_hook() ),
			),
		);
	}

	/**
	 * Get retention period for a data type.
	 *
	 * @param string $type Data type (statistics, logs, cache).
	 * @return int Retention period in days.
	 */
	public function get_retention_period( string $type ): int {
		switch ( $type ) {
			case 'statistics':
				return (int) supercharger_get_setting( 'cleanup_statistics_retention', 90 );
			case 'logs':
				return (int) supercharger_get_setting( 'cleanup_logs_retention', 7 );
			case 'cache':
				return (int) supercharger_get_setting( 'cleanup_cache_retention', 1 );
			default:
				return 30; // Default fallback.
		}
	}

	/**
	 * Force run cleanup for specific data type.
	 *
	 * @param string   $type Data type to cleanup.
	 * @param int|null $retention_days Override retention period.
	 * @return int Number of records cleaned.
	 */
	public function force_cleanup( string $type, ?int $retention_days = null ): int {
		switch ( $type ) {
			case 'statistics':
				return $this->cleanup_old_statistics( $retention_days );

			case 'logs':
				return $this->cleanup_old_logs( $retention_days );

			case 'cache':
				return $this->cleanup_expired_cache();

			default:
				$this->log_error( sprintf( 'Unknown cleanup type: %s', $type ) );
				return 0;
		}
	}

	/**
	 * Unschedule cleanup events.
	 *
	 * @return void
	 */
	public function unschedule_cleanups(): void {
		wp_unschedule_hook( $this->get_daily_cron_hook() );
		wp_unschedule_hook( $this->get_weekly_cron_hook() );
	}

	/**
	 * Reset cleanup statistics.
	 *
	 * @return void
	 */
	private function reset_cleanup_stats(): void {
		$this->cleanup_stats = array(
			'statistics_cleaned' => 0,
			'logs_cleaned'       => 0,
			'cache_cleaned'      => 0,
			'tables_optimized'   => 0,
		);
	}

	/**
	 * Log info message.
	 *
	 * @param string $message Log message.
	 * @return void
	 */
	private function log_info( string $message ): void {
		if ( function_exists( 'supercharger_log_info' ) ) {
			supercharger_log_info( $message, 'cleanup' );
		}
	}

	/**
	 * Log error message.
	 *
	 * @param string $message Log message.
	 * @return void
	 */
	private function log_error( string $message ): void {
		if ( function_exists( 'supercharger_log_error' ) ) {
			supercharger_log_error( $message, 'cleanup' );
		}
	}
}
