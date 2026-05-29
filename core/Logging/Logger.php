<?php
/**
 * Logger class for Supercharger
 *
 * @package Supercharger\Core\Logging
 */

declare(strict_types=1);

namespace Supercharger\Core\Logging;

/**
 * Main Logger class for handling log entries.
 */
class Logger {

	/**
	 * Log levels.
	 */
	public const LEVEL_SUCCESS = 'success';
	public const LEVEL_INFO    = 'info';
	public const LEVEL_NOTICE  = 'notice';
	public const LEVEL_WARNING = 'warning';
	public const LEVEL_ERROR   = 'error';
	public const LEVEL_SYSTEM  = 'system';
	public const LEVEL_DEBUG   = 'debug';

	/**
	 * Logger instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Log Repository instance.
	 *
	 * @var Log_Repository|null
	 */
	private ?Log_Repository $log_repository = null;

	/**
	 * Current request ID for grouping related logs.
	 *
	 * @var string|null
	 */
	private ?string $request_id = null;

	/**
	 * Private constructor for singleton pattern.
	 */
	private function __construct() {
		$this->request_id = $this->generate_request_id();
	}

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
	 * Get Log Repository instance.
	 *
	 * @return Log_Repository
	 */
	public function log_repository(): Log_Repository {
		if ( null === $this->log_repository ) {
			$this->log_repository = new Log_Repository();
		}
		return $this->log_repository;
	}

	/**
	 * Check if logging is enabled.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		$logging_enabled = supercharger_get_setting( 'logging_enabled', true );

		return (bool) $logging_enabled;
	}

	/**
	 * Check if log level should be logged.
	 *
	 * @param string $level Log level to check.
	 * @return bool
	 */
	public function should_log( string $level ): bool {
		if ( ! $this->is_enabled() ) {
			return false;
		}

		$current_level = supercharger_get_setting( 'logging_log_level', 'error' );

		if ( ! is_string( $current_level ) ) {
			$current_level = self::LEVEL_ERROR;
		}

		$levels = array(
			self::LEVEL_SUCCESS => 0,
			self::LEVEL_INFO    => 1,
			self::LEVEL_NOTICE  => 2,
			self::LEVEL_WARNING => 3,
			self::LEVEL_ERROR   => 4,
			self::LEVEL_SYSTEM  => 5,
			self::LEVEL_DEBUG   => 6,
		);

		$current_level_value = $levels[ $current_level ] ?? 4;
		$log_level_value     = $levels[ $level ] ?? 4;

		return $log_level_value <= $current_level_value;
	}

	/**
	 * Log a debug message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool
	 */
	public function debug( string $message, string $component, ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return $this->log( self::LEVEL_DEBUG, $message, $component, $module, $operation, $context );
	}

	/**
	 * Log a system message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool
	 */
	public function system( string $message, string $component, ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return $this->log( self::LEVEL_SYSTEM, $message, $component, $module, $operation, $context );
	}

	/**
	 * Log a success message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool
	 */
	public function success( string $message, string $component, ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return $this->log( self::LEVEL_SUCCESS, $message, $component, $module, $operation, $context );
	}

	/**
	 * Log a notice message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool
	 */
	public function notice( string $message, string $component, ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return $this->log( self::LEVEL_NOTICE, $message, $component, $module, $operation, $context );
	}

	/**
	 * Log an info message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool
	 */
	public function info( string $message, string $component, ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return $this->log( self::LEVEL_INFO, $message, $component, $module, $operation, $context );
	}

	/**
	 * Log a warning message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool
	 */
	public function warning( string $message, string $component, ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return $this->log( self::LEVEL_WARNING, $message, $component, $module, $operation, $context );
	}

	/**
	 * Log an error message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool
	 */
	public function error( string $message, string $component, ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return $this->log( self::LEVEL_ERROR, $message, $component, $module, $operation, $context );
	}

	/**
	 * Log a message with specified level.
	 *
	 * @param string      $level      Log level.
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool
	 */
	public function log( string $level, string $message, string $component, ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		if ( ! $this->should_log( $level ) ) {
			return true; // Not an error, just not logging.
		}

		try {
			$log_entry = array(
				'timestamp'  => current_time( 'mysql' ),
				'level'      => $level,
				'component'  => $component,
				'module'     => $module,
				'operation'  => $operation,
				'message'    => $message,
				'context'    => ! empty( $context ) ? wp_json_encode( $context ) : null,
				'user_id'    => get_current_user_id() ? get_current_user_id() : null,
				'ip_address' => $this->get_client_ip(),
				'request_id' => $this->request_id,
			);

			$result = $this->log_repository()->store_log( $log_entry );

			// Enforce max entries limit if set.
			$max_entries = (int) supercharger_get_setting( 'logging_max_entries', 10000 );
			if ( $result && $max_entries > 0 ) {
				$this->log_repository()->limit_total_logs( $max_entries );
			}

			return $result;

		} catch ( \Exception $e ) {
			supercharger_log_error( "SUPERCHARGER Logger Error: {$e->getMessage()}" );

			return false;
		}
	}

	/**
	 * Get logs with filtering options.
	 *
	 * @param array $filters Filter options.
	 * @return array
	 */
	public function get_logs( array $filters = array() ): array {
		try {
			return $this->log_repository()->get_logs( $filters );
		} catch ( \Exception $e ) {
			return array(
				'logs'        => array(),
				'total_count' => 0,
				'error'       => $e->getMessage(),
			);
		}
	}

	/**
	 * Clear logs older than specified days.
	 *
	 * @param int $days Number of days to keep.
	 * @return int Number of deleted logs.
	 */
	public function clear_old_logs( int $days = 30 ): int {
		try {
			return $this->log_repository()->clear_old_logs( $days );
		} catch ( \Exception $e ) {
			return 0;
		}
	}

	/**
	 * Clear all logs.
	 *
	 * @return int Number of deleted logs.
	 */
	public function clear_all_logs(): int {
		try {
			return $this->log_repository()->clear_all_logs();
		} catch ( \Exception $e ) {
			return 0;
		}
	}

	/**
	 * Get logging statistics.
	 *
	 * @return array
	 */
	public function get_stats(): array {
		try {
			return $this->log_repository()->get_stats();
		} catch ( \Exception $e ) {
			return array(
				'total_logs'      => 0,
				'by_level'        => array(),
				'by_component'    => array(),
				'recent_activity' => array(),
				'error'           => $e->getMessage(),
			);
		}
	}

	/**
	 * Generate unique request ID.
	 *
	 * @return string
	 */
	private function generate_request_id(): string {
		return substr( md5( uniqid( '', true ) ), 0, 12 );
	}

	/**
	 * Get client IP address.
	 *
	 * @return string|null
	 */
	private function get_client_ip(): ?string {
		$ip_keys = array(
			'HTTP_CF_CONNECTING_IP',
			'HTTP_CLIENT_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_X_FORWARDED',
			'HTTP_X_CLUSTER_CLIENT_IP',
			'HTTP_FORWARDED_FOR',
			'HTTP_FORWARDED',
			'REMOTE_ADDR',
		);

		foreach ( $ip_keys as $key ) {
			if ( array_key_exists( $key, $_SERVER ) && ! empty( $_SERVER[ $key ] ) ) {
				$ip = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );

				// Handle comma-separated IPs (from proxies).
				if ( strpos( $ip, ',' ) !== false ) {
					$ip = trim( explode( ',', $ip )[0] );
				}

				// Validate IP.
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					return $ip;
				}
			}
		}

		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : null;
	}
}
