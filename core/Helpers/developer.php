<?php
/**
 * Developer helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_debug_dump' ) ) {
	/**
	 * Debug variable dump (only for logged-in admins).
	 *
	 * @param mixed  $data Variable to dump.
	 * @param string $label Optional label.
	 * @return void
	 */
	function supercharger_debug_dump( $data, string $label = '' ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$output  = $label ? "<strong>{$label}:</strong><br>" : '';
		$output .= '<pre>' . esc_html( wp_json_encode( $data, JSON_PRETTY_PRINT ) ) . '</pre>';

		if ( supercharger_is_ajax() || supercharger_is_rest_api() ) {
			supercharger_log_debug( "Debug dump: {$label}", 'debug', null, 'dump', array( 'data' => $data ) );
		} else {
			echo wp_kses_post( $output );
		}
	}
}

if ( ! function_exists( 'supercharger_get_memory_usage' ) ) {
	/**
	 * Memory usage info.
	 *
	 * @param bool $peak Get peak usage instead of current.
	 * @return string Formatted memory usage.
	 */
	function supercharger_get_memory_usage( bool $peak = false ): string {
		$bytes = $peak ? memory_get_peak_usage( true ) : memory_get_usage( true );
		$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );

		for ( $i = 0; $bytes > 1024; $i++ ) {
			$bytes /= 1024;
		}

		return round( $bytes, 2 ) . ' ' . $units[ $i ];
	}
}

if ( ! function_exists( 'supercharger_execution_time' ) ) {
	/**
	 * Execution time tracker.
	 *
	 * @param string $action Action name ('start' or 'stop').
	 * @param string $label Optional label.
	 * @return float|null Execution time in seconds or null.
	 */
	function supercharger_execution_time( string $action, string $label = 'default' ): ?float {
		static $start_times = array();

		if ( 'start' === $action ) {
			$start_times[ $label ] = microtime( true );
			return null;
		}

		if ( 'stop' === $action && isset( $start_times[ $label ] ) ) {
			$execution_time = microtime( true ) - $start_times[ $label ];
			unset( $start_times[ $label ] );
			return $execution_time;
		}

		return null;
	}
}

if ( ! function_exists( 'supercharger_log_performance' ) ) {
	/**
	 * Log performance metrics.
	 *
	 * @param string $operation Operation name.
	 * @param string $module_slug Module slug.
	 * @param float  $execution_time Execution time in seconds.
	 * @param array  $additional_data Additional metrics.
	 * @return void
	 */
	function supercharger_log_performance( string $operation, string $module_slug, float $execution_time, array $additional_data = array() ): void {
		$metrics = array_merge(
			array(
				'execution_time' => $execution_time,
				'memory_usage'   => supercharger_get_memory_usage(),
				'peak_memory'    => supercharger_get_memory_usage( true ),
			),
			$additional_data
		);

		supercharger_log_info(
			"Performance: {$operation} completed in {$execution_time}s",
			'performance',
			$module_slug,
			$operation,
			$metrics
		);
	}
}

if ( ! function_exists( 'supercharger_get_version' ) ) {
	/**
	 * Get plugin version.
	 *
	 * @return string Plugin version.
	 */
	function supercharger_get_version(): string {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugin_file = supercharger_plugin()->get_plugin_file();
		$plugin_data = get_plugin_data( $plugin_file );

		return $plugin_data['Version'] ?? '1.0.0';
	}
}

if ( ! function_exists( 'supercharger_get_table_prefix' ) ) {
	/**
	 * Get database table prefix for plugin tables.
	 *
	 * @return string Table prefix.
	 */
	function supercharger_get_table_prefix(): string {
		return supercharger_db()->wpdb()->prefix . 'supercharger_';
	}
}

if ( ! function_exists( 'supercharger_get_plugin_dir' ) ) {
	/**
	 * Get plugin directory path.
	 *
	 * @return string Plugin directory path.
	 */
	function supercharger_get_plugin_dir(): string {
		return plugin_dir_path( supercharger_plugin()->get_plugin_file() );
	}
}

if ( ! function_exists( 'supercharger_get_plugin_url' ) ) {
	/**
	 * Get plugin directory URL.
	 *
	 * @return string Plugin directory URL.
	 */
	function supercharger_get_plugin_url(): string {
		return plugin_dir_url( supercharger_plugin()->get_plugin_file() );
	}
}

if ( ! function_exists( 'supercharger_format_bytes' ) ) {
	/**
	 * Format bytes to human readable format.
	 *
	 * @param int $bytes Bytes.
	 * @param int $precision Decimal precision.
	 * @return string Formatted string.
	 */
	function supercharger_format_bytes( int $bytes, int $precision = 2 ): string {
		$units       = array( 'B', 'KB', 'MB', 'GB', 'TB' );
		$units_count = count( $units ) - 1;

		for ( $i = 0; $bytes > 1024 && $i < $units_count; $i++ ) {
			$bytes /= 1024;
		}

		return round( $bytes, $precision ) . ' ' . $units[ $i ];
	}
}

if ( ! function_exists( 'supercharger_is_module_preview' ) ) {
	/**
	 * Check if current request is a module preview.
	 *
	 * @return bool True if in preview mode.
	 */
	function supercharger_is_module_preview(): bool {
		// Check AJAX preview action.
		if ( doing_action( 'wp_ajax_supercharger_module_preview' ) ) {
			return true;
		}

		// Check AJAX request with preview action.
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX && 'supercharger_module_preview' === filter_input( INPUT_GET, 'action' ) ) {
			return true;
		}

		// Check preview parameter in URL.
		if ( '1' === filter_input( INPUT_GET, 'supercharger_preview' ) ) {
			return true;
		}

		return false;
	}
}
