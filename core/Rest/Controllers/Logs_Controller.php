<?php
/**
 * Logs REST API Controller for Supercharger
 *
 * @package Supercharger\Core\Rest\Controllers
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Core\Rest\Abstract_Controller;
use Supercharger\Core\Logging\Logger;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Handles REST API endpoints for logs.
 */
class Logs_Controller extends Abstract_Controller {

	/**
	 * Route prefix for this controller
	 *
	 * @var string
	 */
	protected string $route_prefix = 'logs';

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Get logs.
		$this->register_route(
			'',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_logs' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => $this->get_logs_params(),
			)
		);

		// Get log statistics.
		$this->register_route(
			'/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_stats' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Get log metadata (components, modules).
		$this->register_route(
			'/metadata',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_metadata' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Clear old logs.
		$this->register_route(
			'/clear',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'clear_logs' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'days' => array(
						'description' => __( 'Number of days to keep logs', 'supercharger' ),
						'type'        => 'integer',
						'default'     => 30,
						'minimum'     => 1,
						'maximum'     => 365,
					),
				),
			)
		);

		// Clear all logs.
		$this->register_route(
			'/clear-all',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'clear_all_logs' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Export logs.
		$this->register_route(
			'/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export_logs' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => $this->get_export_params(),
			)
		);
	}

	/**
	 * Get logs with filtering.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_logs( WP_REST_Request $request ) {
		try {
			$level_param = $request->get_param( 'level' );
			$levels      = null;

			// Handle multiple levels separated by comma.
			if ( ! empty( $level_param ) ) {
				$levels = explode( ',', $level_param );
				$levels = array_map( 'trim', $levels );
				$levels = array_filter( $levels );

				// Validate that all levels are valid.
				$valid_levels = array(
					Logger::LEVEL_SUCCESS,
					Logger::LEVEL_INFO,
					Logger::LEVEL_NOTICE,
					Logger::LEVEL_WARNING,
					Logger::LEVEL_ERROR,
					Logger::LEVEL_SYSTEM,
					Logger::LEVEL_DEBUG,
				);

				$invalid_levels = array_diff( $levels, $valid_levels );
				if ( ! empty( $invalid_levels ) ) {
					return new WP_Error(
						'supercharger_invalid_log_levels',
						sprintf(
							/* translators: %s: Invalid log levels */
							__( 'Invalid log levels: %1$s. Valid levels are: %2$s', 'supercharger' ),
							implode( ', ', $invalid_levels ),
							implode( ', ', $valid_levels )
						),
						array( 'status' => 400 )
					);
				}
			}

			$page     = $request->get_param( 'page' ) ? $request->get_param( 'page' ) : 1;
			$per_page = $request->get_param( 'per_page' ) ? $request->get_param( 'per_page' ) : 50;

			$filters = array(
				'levels'    => $levels, // Changed from 'level' to 'levels'.
				'component' => $request->get_param( 'component' ),
				'module'    => $request->get_param( 'module' ),
				'user_id'   => $request->get_param( 'user_id' ),
				'date_from' => $request->get_param( 'date_from' ),
				'date_to'   => $request->get_param( 'date_to' ),
				'search'    => $request->get_param( 'search' ),
				'order_by'  => $request->get_param( 'order_by' ),
				'order'     => $request->get_param( 'order' ),
				'limit'     => $per_page,
				'offset'    => ( $page - 1 ) * $per_page,
			);

			// Remove empty filters.
			$filters = array_filter(
				$filters,
				function ( $value ) {
					return ! empty( $value ) || 0 === $value;
				}
			);

			$result = supercharger_logger()->get_logs( $filters );

			if ( isset( $result['error'] ) ) {
				return new WP_Error(
					'supercharger_logs_error',
					$result['error'],
					array( 'status' => 500 )
				);
			}

			$response = new WP_REST_Response( $result );

			// Add pagination headers.
			$total_items = $result['total_count'];
			$total_pages = ceil( $total_items / $per_page );

			$response->header( 'X-WP-Total', $total_items );
			$response->header( 'X-WP-TotalPages', $total_pages );

			return $response;

		} catch ( \Exception $e ) {
			return new WP_Error(
				'supercharger_logs_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Get log statistics.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_stats( WP_REST_Request $request ) {
		try {
			$stats = supercharger_logger()->get_stats();

			if ( isset( $stats['error'] ) ) {
				return new WP_Error(
					'supercharger_logs_stats_error',
					$stats['error'],
					array( 'status' => 500 )
				);
			}

			return new WP_REST_Response( $stats );

		} catch ( \Exception $e ) {
			return new WP_Error(
				'supercharger_logs_stats_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Get log metadata (components, modules).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_metadata( WP_REST_Request $request ) {
		try {
			$log_repository = supercharger_logger()->log_repository();

			$metadata = array(
				'components' => $log_repository->get_components(),
				'modules'    => $log_repository->get_modules(),
				'levels'     => array(
					Logger::LEVEL_SUCCESS,
					Logger::LEVEL_INFO,
					Logger::LEVEL_NOTICE,
					Logger::LEVEL_WARNING,
					Logger::LEVEL_SYSTEM,
					Logger::LEVEL_ERROR,
					Logger::LEVEL_DEBUG,
				),
			);

			return new WP_REST_Response( $metadata );

		} catch ( \Exception $e ) {
			return new WP_Error(
				'supercharger_logs_metadata_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Clear old logs.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function clear_logs( WP_REST_Request $request ) {
		try {
			$days          = $request->get_param( 'days' );
			$deleted_count = supercharger_logger()->clear_old_logs( $days );

			return new WP_REST_Response(
				array(
					'success'       => true,
					'message'       => sprintf(
						/* translators: %d: Number of deleted logs */
						__( 'Deleted %1$d log entries older than %2$d days.', 'supercharger' ),
						$deleted_count,
						$days
					),
					'deleted_count' => $deleted_count,
				)
			);

		} catch ( \Exception $e ) {
			return new WP_Error(
				'supercharger_logs_clear_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Clear all logs.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function clear_all_logs( WP_REST_Request $request ) {
		try {
			$deleted_count = supercharger_logger()->clear_all_logs();

			return new WP_REST_Response(
				array(
					'success'       => true,
					'message'       => sprintf(
						/* translators: %d: Number of deleted logs */
						__( 'Deleted all %d log entries.', 'supercharger' ),
						$deleted_count
					),
					'deleted_count' => $deleted_count,
				)
			);

		} catch ( \Exception $e ) {
			return new WP_Error(
				'supercharger_logs_clear_all_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Export logs to file.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function export_logs( WP_REST_Request $request ) {
		try {
			$format = $request->get_param( 'format' ) ? $request->get_param( 'format' ) : 'csv';

			// Export all logs with basic limits.
			$filters = array(
				'limit'  => 10000,
				'offset' => 0,
			);

			$result = supercharger_logger()->get_logs( $filters );

			if ( isset( $result['error'] ) ) {
				return new WP_Error(
					'supercharger_logs_export_error',
					$result['error'],
					array( 'status' => 500 )
				);
			}

			$logs = $result['logs'] ?? array();

			if ( empty( $logs ) ) {
				return new WP_Error(
					'supercharger_no_logs_to_export',
					__( 'No logs found to export', 'supercharger' ),
					array( 'status' => 404 )
				);
			}

			// Generate export content based on format.
			$export_data = $this->generate_export_content( $logs, $format );

			if ( ! $export_data ) {
				return new WP_Error(
					'supercharger_export_generation_failed',
					__( 'Failed to generate export file', 'supercharger' ),
					array( 'status' => 500 )
				);
			}

			$filename   = 'supercharger-logs-' . gmdate( 'Y-m-d-H-i-s' ) . '.' . $format;
			$mime_types = array(
				'csv'  => 'text/csv; charset=utf-8',
				'json' => 'application/json; charset=utf-8',
			);

			// Set headers and output content directly.
			header( 'Content-Type: ' . ( $mime_types[ $format ] ?? 'text/plain' ) );
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			header( 'Cache-Control: no-cache, must-revalidate' );
			header( 'Access-Control-Allow-Origin: *' );
			header( 'Access-Control-Expose-Headers: Content-Disposition' );

			// Output content directly and exit.
			call_user_func( 'printf', '%s', $export_data );
			exit;

		} catch ( \Exception $e ) {
			return new WP_Error(
				'supercharger_logs_export_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Generate export content based on format.
	 *
	 * @param array  $logs   Array of log entries.
	 * @param string $format Export format (csv, json).
	 * @return string|false
	 */
	private function generate_export_content( array $logs, string $format ) {
		switch ( $format ) {
			case 'csv':
				return $this->generate_csv_export( $logs );
			case 'json':
				return $this->generate_json_export( $logs );
			default:
				return false;
		}
	}

	/**
	 * Generate CSV export content.
	 *
	 * @param array $logs Array of log entries.
	 * @return string
	 */
	private function generate_csv_export( array $logs ): string {
		// CSV Headers.
		$headers = array(
			'ID',
			'Timestamp',
			'Level',
			'Component',
			'Module',
			'Operation',
			'Message',
			'User ID',
			'IP Address',
			'Context',
		);

		$csv_lines   = array();
		$csv_lines[] = implode( ',', array_map( array( $this, 'escape_csv_field' ), $headers ) );

		// CSV Data.
		foreach ( $logs as $log ) {
			$context = '';

			if ( ! empty( $log['context'] ) ) {
				if ( is_string( $log['context'] ) ) {
					$context = $log['context'];
				} else {
					$context = wp_json_encode( $log['context'] );
				}
			}

			$row = array(
				$log['id'] ?? '',
				$log['timestamp'] ?? '',
				$log['level'] ?? '',
				$log['component'] ?? '',
				$log['module'] ?? '',
				$log['operation'] ?? '',
				$log['message'] ?? '',
				$log['user_id'] ?? '',
				$log['ip_address'] ?? '',
				$context,
			);

			$csv_lines[] = implode( ',', array_map( array( $this, 'escape_csv_field' ), $row ) );
		}

		return implode( "\r\n", $csv_lines );
	}

	/**
	 * Escape CSV field.
	 *
	 * @param mixed $field Field value.
	 * @return string
	 */
	private function escape_csv_field( $field ): string {
		$field = (string) $field;

		// Remove or replace problematic characters that could break CSV structure.
		$field = str_replace( array( "\r\n", "\r", "\n" ), ' ', $field );

		// Always wrap in quotes and escape internal quotes for safety.
		$field = '"' . str_replace( '"', '""', $field ) . '"';

		return $field;
	}

	/**
	 * Generate JSON export content.
	 *
	 * @param array $logs Array of log entries.
	 * @return string
	 */
	private function generate_json_export( array $logs ): string {
		$export_data = array(
			'exported_at' => gmdate( 'Y-m-d H:i:s' ),
			'total_count' => count( $logs ),
			'logs'        => $logs,
		);

		return wp_json_encode( $export_data, JSON_PRETTY_PRINT );
	}

	/**
	 * Get export endpoint parameters.
	 *
	 * @return array
	 */
	private function get_export_params(): array {
		$base_params = $this->get_logs_params();

		// Add format parameter.
		$base_params['format'] = array(
			'description' => __( 'Export format', 'supercharger' ),
			'type'        => 'string',
			'default'     => 'csv',
			'enum'        => array( 'csv', 'json' ),
		);

		// Remove pagination parameters for export.
		unset( $base_params['page'], $base_params['per_page'] );

		return $base_params;
	}

	/**
	 * Get logs endpoint parameters.
	 *
	 * @return array
	 */
	private function get_logs_params(): array {
		return array(
			'level'     => array(
				'description' => __( 'Filter by log level (comma-separated for multiple)', 'supercharger' ),
				'type'        => 'string',
			),
			'component' => array(
				'description' => __( 'Filter by component', 'supercharger' ),
				'type'        => 'string',
			),
			'module'    => array(
				'description' => __( 'Filter by module', 'supercharger' ),
				'type'        => 'string',
			),
			'user_id'   => array(
				'description' => __( 'Filter by user ID', 'supercharger' ),
				'type'        => 'integer',
			),
			'date_from' => array(
				'description' => __( 'Filter logs from this date', 'supercharger' ),
				'type'        => 'string',
				'format'      => 'date-time',
			),
			'date_to'   => array(
				'description' => __( 'Filter logs until this date', 'supercharger' ),
				'type'        => 'string',
				'format'      => 'date-time',
			),
			'search'    => array(
				'description' => __( 'Search in log messages and operations', 'supercharger' ),
				'type'        => 'string',
			),
			'page'      => array(
				'description' => __( 'Current page of results', 'supercharger' ),
				'type'        => 'integer',
				'default'     => 1,
				'minimum'     => 1,
			),
			'per_page'  => array(
				'description' => __( 'Number of results per page', 'supercharger' ),
				'type'        => 'integer',
				'default'     => 50,
				'minimum'     => 1,
				'maximum'     => 200,
			),
			'order_by'  => array(
				'description' => __( 'Sort results by field', 'supercharger' ),
				'type'        => 'string',
				'default'     => 'timestamp',
				'enum'        => array( 'timestamp', 'level', 'component', 'module' ),
			),
			'order'     => array(
				'description' => __( 'Sort order', 'supercharger' ),
				'type'        => 'string',
				'default'     => 'DESC',
				'enum'        => array( 'ASC', 'DESC' ),
			),
		);
	}
}
