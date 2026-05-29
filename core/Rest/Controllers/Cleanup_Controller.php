<?php
/**
 * Cleanup REST API Controller for Supercharger
 *
 * @package Supercharger\Core\Rest\Controllers
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Core\Rest\Abstract_Controller;
use Supercharger\Core\Managers\Cleanup_Manager;
use Supercharger\Bootstrap\Module_Registry;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Handles REST API endpoints for cleanup and data management.
 */
class Cleanup_Controller extends Abstract_Controller {

	/**
	 * Route prefix for this controller
	 *
	 * @var string
	 */
	protected string $route_prefix = 'cleanup';

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Get all data statistics.
		$this->register_route(
			'/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_stats' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Clear cache.
		$this->register_route(
			'/cache/clear',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'clear_cache' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'group' => array(
						'description' => __( 'Cache group to clear. If empty, clears all cache.', 'supercharger' ),
						'type'        => 'string',
						'required'    => false,
						'default'     => '',
					),
				),
			)
		);

		// Clear statistics.
		$this->register_route(
			'/statistics/clear',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'clear_statistics' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Clear logs.
		$this->register_route(
			'/logs/clear',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'clear_logs' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);
	}

	/**
	 * Get all data statistics.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function get_stats( WP_REST_Request $request ) {
		$cache_stats   = supercharger_cache()->get_stats();
		$cleanup_stats = Cleanup_Manager::instance()->get_cleanup_stats();

		// Build cache groups list.
		$cache_groups = array();
		foreach ( $cache_stats['groups'] as $slug => $group_stats ) {
			$cache_groups[] = array(
				'slug'    => $slug,
				'name'    => $this->get_group_display_name( $slug ),
				'entries' => $group_stats['entries'],
				'size'    => $group_stats['size'],
			);
		}

		return new WP_REST_Response(
			array(
				'success'    => true,
				'cache'      => array(
					'total_entries'  => $cache_stats['total_entries'],
					'active_entries' => $cache_stats['active_entries'],
					'expired_entries' => $cache_stats['expired_entries'],
					'total_size'     => $cache_stats['total_size'],
					'groups'         => $cache_groups,
				),
				'statistics' => array(
					'count'  => $cleanup_stats['current_data']['statistics_count'],
					'size'   => $cleanup_stats['current_data']['statistics_size'],
					'oldest' => $cleanup_stats['current_data']['oldest_stats'],
				),
				'logs'       => array(
					'count'  => $cleanup_stats['current_data']['logs_count'],
					'size'   => $cleanup_stats['current_data']['logs_size'],
					'oldest' => $cleanup_stats['current_data']['oldest_logs'],
				),
				'next_cleanup' => $cleanup_stats['next_cleanup'],
			),
			200
		);
	}

	/**
	 * Clear cache.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function clear_cache( WP_REST_Request $request ) {
		$group         = $request->get_param( 'group' );
		$cache_manager = supercharger_cache();

		if ( ! empty( $group ) ) {
			$deleted = $cache_manager->clear_group( $group );
			$message = sprintf(
				/* translators: %1$d: number of entries, %2$s: group name */
				__( 'Cleared %1$d cache entries from group "%2$s".', 'supercharger' ),
				$deleted,
				$group
			);
		} else {
			$deleted = $cache_manager->clear_all();
			$message = sprintf(
				/* translators: %d: number of entries */
				__( 'Cleared %d cache entries.', 'supercharger' ),
				$deleted
			);
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'deleted' => $deleted,
				'message' => $message,
			),
			200
		);
	}

	/**
	 * Clear statistics data.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function clear_statistics( WP_REST_Request $request ) {
		// Get count before clearing.
		$stats   = Cleanup_Manager::instance()->get_cleanup_stats();
		$count   = $stats['current_data']['statistics_count'];

		// Use Statistics_Store::clear_all() for complete truncation.
		$success = supercharger_db()->module_statistics()->clear_all();

		return new WP_REST_Response(
			array(
				'success' => $success,
				'deleted' => $success ? $count : 0,
				'message' => $success
					? sprintf(
						/* translators: %d: number of entries */
						__( 'Cleared %d statistics records.', 'supercharger' ),
						$count
					)
					: __( 'Failed to clear statistics.', 'supercharger' ),
			),
			200
		);
	}

	/**
	 * Clear logs data.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function clear_logs( WP_REST_Request $request ) {
		// Use Logger::clear_all_logs() for complete deletion.
		$deleted = supercharger_logger()->clear_all_logs();

		return new WP_REST_Response(
			array(
				'success' => true,
				'deleted' => $deleted,
				'message' => sprintf(
					/* translators: %d: number of entries */
					__( 'Cleared %d log records.', 'supercharger' ),
					$deleted
				),
			),
			200
		);
	}

	/**
	 * Get display name for cache group.
	 *
	 * @param string $slug Cache group slug.
	 * @return string Display name.
	 */
	private function get_group_display_name( string $slug ): string {
		$module = Module_Registry::instance()->get_module_instance( $slug );
		if ( $module ) {
			return $module->get_title();
		}

		return ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
	}
}
