<?php
/**
 * Stats REST API Controller for Supercharger
 *
 * Handles tracking and retrieving module engagement statistics.
 *
 * @package Supercharger\Core\Rest\Controllers
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Core\Rest\Abstract_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Handles REST API endpoints for module statistics.
 */
class Stats_Controller extends Abstract_Controller {

	/**
	 * Route prefix for this controller
	 *
	 * @var string
	 */
	protected string $route_prefix = 'stats';

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Track stat event (public - no auth required for frontend tracking).
		$this->register_route(
			'/track',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'track_event' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'module'   => array(
						'description' => __( 'Module slug', 'supercharger' ),
						'type'        => 'string',
						'required'    => true,
					),
					'action'   => array(
						'description' => __( 'Action type: impression, click, or read_time', 'supercharger' ),
						'type'        => 'string',
						'required'    => true,
						'enum'        => array( 'impression', 'click', 'read_time' ),
					),
					'visitor'  => array(
						'description' => __( 'Unique visitor hash for deduplication', 'supercharger' ),
						'type'        => 'string',
						'required'    => false,
						'default'     => '',
					),
					'duration' => array(
						'description' => __( 'Read time duration in seconds (for read_time action)', 'supercharger' ),
						'type'        => 'integer',
						'required'    => false,
						'default'     => 0,
					),
				),
			)
		);

		// Get overall stats (admin only).
		$this->register_route(
			'',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_overall_stats' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => $this->get_period_params(),
			)
		);

		// Get stats by module (admin only).
		$this->register_route(
			'/modules',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_modules_stats' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => $this->get_period_params(),
			)
		);

		// Get time series data for charts (admin only).
		$this->register_route(
			'/series',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_time_series' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array_merge(
					$this->get_period_params(),
					array(
						'module' => array(
							'description' => __( 'Module slug (optional, empty for all)', 'supercharger' ),
							'type'        => 'string',
							'default'     => '',
						),
					)
				),
			)
		);

		// Get/set favorite modules (admin only).
		$this->register_route(
			'/favorites',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_favorites' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'set_favorites' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
					'args'                => array(
						'modules' => array(
							'description' => __( 'Array of module slugs', 'supercharger' ),
							'type'        => 'array',
							'required'    => true,
							'items'       => array( 'type' => 'string' ),
						),
					),
				),
			)
		);

		// Toggle single favorite (admin only).
		$this->register_route(
			'/favorites/toggle',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'toggle_favorite' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'module' => array(
						'description' => __( 'Module slug to toggle', 'supercharger' ),
						'type'        => 'string',
						'required'    => true,
					),
				),
			)
		);

		// Get dashboard data (favorites + their stats, admin only).
		$this->register_route(
			'/dashboard',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_dashboard_data' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => $this->get_period_params(),
			)
		);

		// Clear all statistics (admin only).
		$this->register_route(
			'/clear',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'clear_stats' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);
	}

	/**
	 * Track a stat event from frontend.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function track_event( WP_REST_Request $request ) {
		$module_slug  = $this->sanitize_string( $request->get_param( 'module' ) );
		$action       = $this->sanitize_string( $request->get_param( 'action' ) );
		$visitor_hash = $this->sanitize_string( $request->get_param( 'visitor' ) );
		$duration     = (int) $request->get_param( 'duration' );

		if ( empty( $module_slug ) ) {
			return new WP_Error(
				'supercharger_stats_invalid_module',
				__( 'Module slug is required.', 'supercharger' ),
				array( 'status' => 400 )
			);
		}

		// Validate module exists.
		$module = supercharger_get_module( $module_slug );
		if ( ! $module ) {
			return new WP_Error(
				'supercharger_stats_module_not_found',
				__( 'Module not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		// Handle read_time action separately.
		if ( 'read_time' === $action ) {
			if ( $duration < 1 ) {
				return new WP_Error(
					'supercharger_stats_invalid_duration',
					__( 'Duration must be at least 1 second.', 'supercharger' ),
					array( 'status' => 400 )
				);
			}
			$result = supercharger_track_read_time( $module_slug, $duration );
		} else {
			// Track the event with visitor hash for unique visitor counting.
			$result = supercharger_track_stat( $module_slug, $action, 1, $visitor_hash );
		}

		if ( ! $result ) {
			return new WP_Error(
				'supercharger_stats_track_failed',
				__( 'Failed to track event.', 'supercharger' ),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response(
			array(
				'success' => true,
				'module'  => $module_slug,
				'action'  => $action,
			)
		);
	}

	/**
	 * Get overall statistics.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_overall_stats( WP_REST_Request $request ) {
		try {
			$period              = $this->sanitize_string( $request->get_param( 'period' ) ) ?: '7d';
			$date_range          = supercharger_get_date_range( $period );
			$previous_date_range = supercharger_get_previous_date_range( $period );

			$stats = supercharger_get_overall_stats( $date_range['from'], $date_range['to'] );

			// Get previous period stats for comparison (except for 'all').
			$previous_stats = null;
			$changes        = null;
			if ( 'all' !== $period && ! empty( $previous_date_range['from'] ) ) {
				$previous_stats = supercharger_get_overall_stats( $previous_date_range['from'], $previous_date_range['to'] );
				$changes        = $this->calculate_changes( $stats, $previous_stats, $period, $previous_date_range );
			}

			// Get module stats for insights generation.
			$stats_by_module = supercharger_get_stats_by_module( $date_range['from'], $date_range['to'] );
			$modules         = $this->enrich_modules_for_insights( $stats_by_module, $date_range );

			// Check if we have any data at all (all-time) to decide whether to show the insights banner.
			// Check impressions, clicks, and read_time - any engagement counts.
			$alltime_stats = supercharger_get_overall_stats( '', '' );

			$has_any_data = ( (int) ( $alltime_stats['impressions'] ?? 0 ) ) > 0
				|| ( (int) ( $alltime_stats['clicks'] ?? 0 ) ) > 0
				|| ( (int) ( $alltime_stats['total_read_time'] ?? 0 ) ) > 0;

			// Generate insights.
			$insights = supercharger_generate_insights( $stats, $previous_stats, $changes, $modules, $period );

			return new WP_REST_Response(
				array(
					'stats'              => $stats,
					'previous_stats'     => $previous_stats,
					'changes'            => $changes,
					'insights'           => $insights,
					'has_any_data'       => $has_any_data,
					'metric_definitions' => $this->get_metric_descriptions(),
					'period'             => $period,
					'range'              => $date_range,
				)
			);
		} catch ( \Exception $e ) {
			return new WP_Error(
				'supercharger_stats_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Get statistics breakdown by module.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_modules_stats( WP_REST_Request $request ) {
		try {
			$period     = $this->sanitize_string( $request->get_param( 'period' ) );
			$date_range = supercharger_get_date_range( $period ?: '7d' );

			$stats_by_module  = supercharger_get_stats_by_module( $date_range['from'], $date_range['to'] );
			$accessible_slugs = supercharger_get_accessible_module_slugs();

			// Enrich with module metadata.
			$modules = supercharger_plugin()->modules()->get_module_instances();
			$result  = array();

			foreach ( $modules as $slug => $module ) {
				$tracked_metrics = $module->get_tracked_metrics();
				$module_stats    = $stats_by_module[ $slug ] ?? array(
					'impressions' => 0,
					'clicks'      => 0,
					'ctr'         => 0.0,
				);

				// Add read_time stats if module tracks it.
				if ( $tracked_metrics['read_time'] ?? false ) {
					$read_time_stats                 = supercharger_get_read_time_stats( $slug, $date_range['from'], $date_range['to'] );
					$module_stats['avg_read_time']   = $read_time_stats['avg_seconds'];
					$module_stats['total_read_time'] = $read_time_stats['total_seconds'];
				}

				$result[] = array(
					'slug'            => $slug,
					'title'           => $module->get_title(),
					'category'        => $module->get_category(),
					'icon'            => $module->get_icon(),
					'enabled'         => $module->is_enabled(),
					'license'         => $module->get_required_license(),
					'accessible'      => in_array( $slug, $accessible_slugs, true ),
					'tracked_metrics' => $tracked_metrics,
					'stats'           => $module_stats,
				);
			}

			// Sort modules: free first, then pro, then enterprise (alphabetically within each tier).
			usort(
				$result,
				function ( $a, $b ) {
					$priority_map = array(
						'free'       => 1,
						'pro'        => 2,
						'enterprise' => 3,
					);

					$priority_a = $priority_map[ $a['license'] ] ?? 2;
					$priority_b = $priority_map[ $b['license'] ] ?? 2;

					if ( $priority_a !== $priority_b ) {
						return $priority_a <=> $priority_b;
					}

					return strcasecmp( $a['title'], $b['title'] );
				}
			);

			return new WP_REST_Response(
				array(
					'modules' => $result,
					'period'  => $period ?: '7d',
					'range'   => $date_range,
				)
			);
		} catch ( \Exception $e ) {
			return new WP_Error(
				'supercharger_stats_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Get time series data for charts.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_time_series( WP_REST_Request $request ) {
		try {
			$period      = $this->sanitize_string( $request->get_param( 'period' ) );
			$module_slug = $this->sanitize_string( $request->get_param( 'module' ) );
			$date_range  = supercharger_get_date_range( $period ?: '7d' );

			$series = supercharger_get_stats_time_series( $module_slug, $date_range['from'], $date_range['to'] );

			// Get tracked_metrics for the selected module (if any).
			$tracked_metrics = null;
			if ( ! empty( $module_slug ) ) {
				$modules = supercharger_plugin()->modules()->get_module_instances();
				if ( isset( $modules[ $module_slug ] ) ) {
					$tracked_metrics = $modules[ $module_slug ]->get_tracked_metrics();
				}
			}

			return new WP_REST_Response(
				array(
					'series'          => $series,
					'module'          => $module_slug ?: 'all',
					'tracked_metrics' => $tracked_metrics,
					'period'          => $period ?: '7d',
					'range'           => $date_range,
				)
			);
		} catch ( \Exception $e ) {
			return new WP_Error(
				'supercharger_stats_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Get favorite modules list.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_favorites( WP_REST_Request $request ) {
		$favorites = supercharger_get_favorite_modules();

		return new WP_REST_Response(
			array(
				'favorites' => $favorites,
			)
		);
	}

	/**
	 * Set favorite modules list.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_favorites( WP_REST_Request $request ) {
		$modules = $request->get_param( 'modules' );

		if ( ! is_array( $modules ) ) {
			return new WP_Error(
				'supercharger_stats_invalid_modules',
				__( 'Modules must be an array.', 'supercharger' ),
				array( 'status' => 400 )
			);
		}

		$result = supercharger_set_favorite_modules( $modules );

		return new WP_REST_Response(
			array(
				'success'   => $result,
				'favorites' => supercharger_get_favorite_modules(),
			)
		);
	}

	/**
	 * Toggle a single module's favorite status.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function toggle_favorite( WP_REST_Request $request ) {
		$module_slug = $this->sanitize_string( $request->get_param( 'module' ) );

		if ( empty( $module_slug ) ) {
			return new WP_Error(
				'supercharger_stats_invalid_module',
				__( 'Module slug is required.', 'supercharger' ),
				array( 'status' => 400 )
			);
		}

		$is_favorite = supercharger_toggle_favorite_module( $module_slug );

		return new WP_REST_Response(
			array(
				'success'     => true,
				'module'      => $module_slug,
				'is_favorite' => $is_favorite,
				'favorites'   => supercharger_get_favorite_modules(),
			)
		);
	}

	/**
	 * Get dashboard data (favorites with their stats).
	 *
	 * Logic:
	 * - If user has favorites (PRO feature): show only those modules
	 * - If no favorites: show default 3 free + 3 pro modules
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_dashboard_data( WP_REST_Request $request ) {
		try {
			$period              = $this->sanitize_string( $request->get_param( 'period' ) ) ?: '7d';
			$date_range          = supercharger_get_date_range( $period );
			$previous_date_range = supercharger_get_previous_date_range( $period );

			$has_user_favorites = supercharger_has_user_favorites();
			$favorites          = supercharger_get_favorite_modules();
			$modules            = supercharger_plugin()->modules()->get_module_instances();
			$accessible_slugs   = supercharger_get_accessible_module_slugs();

			// Determine which modules to show.
			if ( $has_user_favorites ) {
				// PRO user with favorites: show only their selected modules.
				$display_slugs = $favorites;
			} else {
				// No favorites: show default 3 free + 3 pro modules.
				$display_slugs = supercharger_get_default_dashboard_modules();
			}

			$cards = array();
			foreach ( $display_slugs as $slug ) {
				if ( ! isset( $modules[ $slug ] ) ) {
					continue;
				}

				$module          = $modules[ $slug ];
				$tracked_metrics = $module->get_tracked_metrics();
				$module_stats    = supercharger_get_module_stats( $slug, $date_range['from'], $date_range['to'] );

				$card = array(
					'slug'            => $slug,
					'title'           => $module->get_title(),
					'icon'            => $module->get_icon(),
					'enabled'         => $module->is_enabled(),
					'license'         => $module->get_required_license(),
					'accessible'      => in_array( $slug, $accessible_slugs, true ),
					'tracked_metrics' => $tracked_metrics,
					'impressions'     => $module_stats['impressions'],
					'unique_visitors' => $module_stats['unique_visitors'],
				);

				// Add metrics based on what module tracks.
				if ( $tracked_metrics['clicks'] ?? true ) {
					$card['clicks'] = $module_stats['clicks'];
					$card['ctr']    = $module_stats['ctr'];
				}

				if ( $tracked_metrics['read_time'] ?? false ) {
					$read_time_stats         = supercharger_get_read_time_stats( $slug, $date_range['from'], $date_range['to'] );
					$card['avg_read_time']   = $read_time_stats['avg_seconds'];
					$card['total_read_time'] = $read_time_stats['total_seconds'];
				}

				$cards[] = $card;
			}

			// Sort cards: free first, then pro, then enterprise (alphabetically within each tier).
			usort(
				$cards,
				function ( $a, $b ) {
					$priority_map = array(
						'free'       => 1,
						'pro'        => 2,
						'enterprise' => 3,
					);

					$priority_a = $priority_map[ $a['license'] ] ?? 2;
					$priority_b = $priority_map[ $b['license'] ] ?? 2;

					if ( $priority_a !== $priority_b ) {
						return $priority_a <=> $priority_b;
					}

					return strcasecmp( $a['title'], $b['title'] );
				}
			);

			// Get overall stats.
			$overall = supercharger_get_overall_stats( $date_range['from'], $date_range['to'] );

			// Get previous period stats for comparison (except for 'all').
			$previous_overall = null;
			$changes          = null;
			if ( 'all' !== $period && ! empty( $previous_date_range['from'] ) ) {
				$previous_overall = supercharger_get_overall_stats( $previous_date_range['from'], $previous_date_range['to'] );
				$changes          = $this->calculate_changes( $overall, $previous_overall, $period, $previous_date_range );
			}

			return new WP_REST_Response(
				array(
					'cards'              => $cards,
					'overall'            => $overall,
					'changes'            => $changes,
					'metric_definitions' => $this->get_metric_descriptions(),
					'favorites'          => $favorites,
					'has_user_favorites' => $has_user_favorites,
					'period'             => $period,
					'range'              => $date_range,
				)
			);
		} catch ( \Exception $e ) {
			return new WP_Error(
				'supercharger_stats_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Clear all statistics data.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function clear_stats( WP_REST_Request $request ) {
		try {
			$result = supercharger_db()->module_statistics()->clear_all();

			if ( ! $result ) {
				return new WP_Error(
					'supercharger_stats_clear_failed',
					__( 'Failed to clear statistics.', 'supercharger' ),
					array( 'status' => 500 )
				);
			}

			return new WP_REST_Response(
				array(
					'success' => true,
					'message' => __( 'All statistics have been cleared.', 'supercharger' ),
				)
			);
		} catch ( \Exception $e ) {
			return new WP_Error(
				'supercharger_stats_error',
				$e->getMessage(),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Get period filter parameters.
	 *
	 * @return array
	 */
	private function get_period_params(): array {
		return array(
			'period' => array(
				'description' => __( 'Time period: today, 7d, 30d, or all', 'supercharger' ),
				'type'        => 'string',
				'default'     => '7d',
				'enum'        => array( 'today', '7d', '30d', 'all' ),
			),
		);
	}

	/**
	 * Get metric descriptions for tooltips.
	 *
	 * @return array<string, array{title: string, description: string}>
	 */
	private function get_metric_descriptions(): array {
		return array(
			'impressions'     => array(
				'title'       => __( 'Total Impressions', 'supercharger' ),
				'description' => __( 'Number of times AI modules were displayed to visitors on your site.', 'supercharger' ),
			),
			'unique_visitors' => array(
				'title'       => __( 'Unique Visitors', 'supercharger' ),
				'description' => __( 'Individual visitors who saw at least one AI module. Each visitor is counted once per day.', 'supercharger' ),
			),
			'clicks'          => array(
				'title'       => __( 'Total Clicks', 'supercharger' ),
				'description' => __( 'Number of interactions with AI module content (clicks on links, buttons, recommendations).', 'supercharger' ),
			),
			'ctr'             => array(
				'title'       => __( 'Click-Through Rate', 'supercharger' ),
				'description' => __( 'Percentage of impressions that resulted in a click. Higher CTR indicates more engaging content.', 'supercharger' ),
			),
			'avg_read_time'   => array(
				'title'       => __( 'Avg. Read Time', 'supercharger' ),
				'description' => __( 'Average time visitors spent viewing the module content. Higher time indicates more engaging content.', 'supercharger' ),
			),
			'total_read_time' => array(
				'title'       => __( 'Read Time', 'supercharger' ),
				'description' => __( 'Total time visitors spent viewing the module content across all sessions.', 'supercharger' ),
			),
			'active_modules'  => array(
				'title'       => __( 'Active Modules', 'supercharger' ),
				'description' => __( 'Number of AI modules that received at least one impression in this period.', 'supercharger' ),
			),
		);
	}

	/**
	 * Get period label for display.
	 *
	 * @param string $period Period identifier.
	 * @return string Human-readable period label.
	 */
	private function get_period_label( string $period ): string {
		$labels = array(
			'today' => __( 'today', 'supercharger' ),
			'7d'    => __( 'last 7 days', 'supercharger' ),
			'30d'   => __( 'last 30 days', 'supercharger' ),
			'all'   => __( 'all time', 'supercharger' ),
		);
		return $labels[ $period ] ?? $period;
	}

	/**
	 * Enrich module stats with metadata for insights generation.
	 *
	 * @param array $stats_by_module Stats keyed by module slug.
	 * @param array $date_range      Date range for stats.
	 * @return array Enriched module data.
	 */
	private function enrich_modules_for_insights( array $stats_by_module, array $date_range ): array {
		$modules          = supercharger_plugin()->modules()->get_module_instances();
		$accessible_slugs = supercharger_get_accessible_module_slugs();
		$result           = array();

		foreach ( $modules as $slug => $module ) {
			$tracked_metrics = $module->get_tracked_metrics();
			$module_stats    = $stats_by_module[ $slug ] ?? array(
				'impressions' => 0,
				'clicks'      => 0,
				'ctr'         => 0.0,
			);

			$result[] = array(
				'slug'            => $slug,
				'title'           => $module->get_title(),
				'enabled'         => $module->is_enabled(),
				'accessible'      => in_array( $slug, $accessible_slugs, true ),
				'tracked_metrics' => $tracked_metrics,
				'stats'           => $module_stats,
			);
		}

		return $result;
	}

	/**
	 * Calculate percentage changes between current and previous stats.
	 *
	 * @param array  $current      Current period stats.
	 * @param array  $previous     Previous period stats.
	 * @param string $period       Period identifier for labels.
	 * @param array  $prev_range   Previous period date range.
	 * @return array Changes with percentage, direction, and descriptions.
	 */
	private function calculate_changes( array $current, array $previous, string $period = '7d', array $prev_range = array() ): array {
		$changes           = array();
		$metrics           = array( 'impressions', 'unique_visitors', 'clicks', 'ctr', 'avg_read_time', 'total_read_time' );
		$metric_desc       = $this->get_metric_descriptions();
		$period_label      = $this->get_period_label( $period );
		$prev_period_label = '';

		// Threshold for showing colored (red/green) changes.
		// Changes below this are "soft" — show arrow but neutral color.
		$color_threshold = 10;

		// For "today" period, consider time of day.
		// Before 6 PM (18:00), treat low/no data as neutral (day is still in progress).
		$is_early_today = false;
		if ( 'today' === $period ) {
			$current_hour   = (int) wp_date( 'G' ); // 0-23 hour in site timezone.
			$is_early_today = $current_hour < 18;
		}

		if ( ! empty( $prev_range['from'] ) && ! empty( $prev_range['to'] ) ) {
			$from_formatted    = wp_date( 'M j', strtotime( $prev_range['from'] ) );
			$to_formatted      = wp_date( 'M j', strtotime( $prev_range['to'] ) );
			$prev_period_label = $from_formatted . ' - ' . $to_formatted;
		}

		foreach ( $metrics as $metric ) {
			$curr_value  = (float) ( $current[ $metric ] ?? 0 );
			$prev_value  = (float) ( $previous[ $metric ] ?? 0 );
			$description = $metric_desc[ $metric ]['description'] ?? '';

			if ( 0.0 === $prev_value && 0.0 === $curr_value ) {
				$changes[ $metric ] = array(
					'value'       => 0,
					'direction'   => 'neutral',
					'is_positive' => true,
					'severity'    => 'none',
					'label'       => '0%',
					'tooltip'     => __( 'No data recorded for this metric in either period.', 'supercharger' ),
					'description' => $description,
				);
			} elseif ( 0.0 === $prev_value ) {
				// New data, no previous baseline.
				$changes[ $metric ] = array(
					'value'       => 100,
					'direction'   => 'up',
					'is_positive' => true,
					'severity'    => 'soft',
					'label'       => __( 'New', 'supercharger' ),
					'tooltip'     => sprintf(
						/* translators: %s: previous period date range */
						__( 'First data for this metric. No previous data available%s.', 'supercharger' ),
						$prev_period_label ? ' (' . $prev_period_label . ')' : ''
					),
					'description' => $description,
				);
			} elseif ( 0.0 === $curr_value ) {
				// No current data yet (e.g., start of day).
				// For early "today", treat as neutral; for late day or other periods, show attention.
				$severity           = $is_early_today ? 'none' : 'soft';
				$changes[ $metric ] = array(
					'value'       => 0,
					'direction'   => 'neutral',
					'is_positive' => true,
					'severity'    => $severity,
					'label'       => __( 'No data', 'supercharger' ),
					'tooltip'     => sprintf(
						/* translators: %s: previous period value */
						__( 'No data recorded yet for this period. Previous: %s', 'supercharger' ),
						'ctr' === $metric ? round( $prev_value, 2 ) . '%' : supercharger_format_number( (float) $prev_value )
					),
					'description' => $description,
				);
			} else {
				$change    = ( ( $curr_value - $prev_value ) / $prev_value ) * 100;
				$direction = 'neutral';
				if ( $change > 0 ) {
					$direction = 'up';
				} elseif ( $change < 0 ) {
					$direction = 'down';
				}

				// For most metrics, up is good.
				$is_positive = 'up' === $direction;

				// Determine severity: changes below threshold are "soft" (no color emphasis).
				$abs_change = abs( $change );
				$severity   = 'none';
				if ( $abs_change >= $color_threshold ) {
					$severity = 'significant';
				} elseif ( $abs_change > 0 ) {
					$severity = 'soft';
				}

				// For "today" before 6 PM, be more lenient with negative changes.
				if ( $is_early_today && 'down' === $direction ) {
					$severity = 'soft'; // Never show red for early "today".
				}

				$change_label = ( $change >= 0 ? '+' : '' ) . round( $change, 1 ) . '%';
				$tooltip      = sprintf(
					/* translators: 1: change label, 2: previous value, 3: current value, 4: period label */
					__( '%1$s compared to previous %4$s (%2$s → %3$s)', 'supercharger' ),
					$change_label,
					'ctr' === $metric ? round( $prev_value, 2 ) . '%' : supercharger_format_number( (float) $prev_value ),
					'ctr' === $metric ? round( $curr_value, 2 ) . '%' : supercharger_format_number( (float) $curr_value ),
					$period_label
				);

				if ( $prev_period_label ) {
					$tooltip .= ' [' . $prev_period_label . ']';
				}

				$changes[ $metric ] = array(
					'value'       => round( $abs_change, 1 ),
					'direction'   => $direction,
					'is_positive' => $is_positive,
					'severity'    => $severity,
					'label'       => $change_label,
					'tooltip'     => $tooltip,
					'description' => $description,
				);
			}
		}

		return $changes;
	}
}
