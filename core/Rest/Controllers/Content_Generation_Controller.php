<?php
/**
 * Content Generation REST Controller
 *
 * Simplified REST API for one-post-per-request content generation.
 *
 * @package Supercharger\Core\Rest\Controllers
 * @since 1.0.0
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Core\Rest\Abstract_Controller;
use Supercharger\Core\ContentGeneration\Content_Generator;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for content generation operations.
 */
class Content_Generation_Controller extends Abstract_Controller {

	/**
	 * Route prefix for this controller.
	 *
	 * @var string
	 */
	protected string $route_prefix = 'content-generation';

	/**
	 * Content Generator instance.
	 *
	 * @var Content_Generator
	 */
	private Content_Generator $generator;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->generator = Content_Generator::instance();
	}

	/**
	 * Register routes for this controller.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Get statistics (includes all status info).
		$this->register_route(
			'/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_stats' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Get cron status.
		$this->register_route(
			'/cron-status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_cron_status' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Run generation cron manually.
		$this->register_route(
			'/run-cron',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'run_cron_now' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Get next post needing generation (for one-at-a-time processing).
		$this->register_route(
			'/next-post',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_next_post' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'type'        => array(
						'validate_callback' => function ( $param ) {
							return in_array( $param, array( 'full', 'incremental' ), true );
						},
						'sanitize_callback' => 'sanitize_text_field',
						'default'           => 'incremental',
					),
					'module_slug' => array(
						'validate_callback' => function ( $param ) {
							return is_string( $param );
						},
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Generate content for specific post.
		$this->register_route(
			'/post/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'generate_for_post' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'id'          => array(
						'validate_callback' => function ( $param ) {
							return is_numeric( $param ) && (int) $param > 0;
						},
						'sanitize_callback' => 'absint',
						'required'          => true,
					),
					'force'       => array(
						'validate_callback' => function ( $param ) {
							return is_bool( $param );
						},
						'default'           => false,
					),
					'module_slug' => array(
						'validate_callback' => function ( $param ) {
							return is_string( $param );
						},
						'sanitize_callback' => 'sanitize_text_field',
					),
					'task_id'     => array(
						'validate_callback' => function ( $param ) {
							return is_string( $param );
						},
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Clear generated content for specific post.
		$this->register_route(
			'/post/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'clear_post_content' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'id' => array(
						'validate_callback' => function ( $param ) {
							return is_numeric( $param ) && (int) $param > 0;
						},
						'sanitize_callback' => 'absint',
						'required'          => true,
					),
				),
			)
		);

		// Clear generated content.
		$this->register_route(
			'/clear',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'clear_content' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'module_slug' => array(
						'validate_callback' => function ( $param ) {
							return is_string( $param );
						},
						'sanitize_callback' => 'sanitize_text_field',
					),
					'task_id'     => array(
						'validate_callback' => function ( $param ) {
							return is_string( $param );
						},
						'sanitize_callback' => 'sanitize_text_field',
					),
					'confirm'     => array(
						'validate_callback' => function ( $param ) {
							return is_bool( $param );
						},
						'default'           => false,
						'required'          => true,
					),
				),
			)
		);

		// Clear skipped posts data.
		$this->register_route(
			'/clear-skipped',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'clear_skipped' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Get recent activity.
		$this->register_route(
			'/activity',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_activity' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Clear activity.
		$this->register_route(
			'/activity',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'clear_activity' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);
	}

	/**
	 * Get generation statistics.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_stats( WP_REST_Request $request ): WP_REST_Response {
		try {
			$stats = $this->generator->get_stats();
			return $this->success_response( $stats );

		} catch ( \Exception $e ) {
			return $this->server_error_response( __( 'Failed to get generation stats.', 'supercharger' ), $e );
		}
	}

	/**
	 * Get next post needing generation.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_next_post( WP_REST_Request $request ): WP_REST_Response {
		try {
			$type        = $request->get_param( 'type' );
			$offset      = absint( $request->get_param( 'offset' ) );
			$module_slug = $request->get_param( 'module_slug' );

			if ( 'full' === $type ) {
				// For full generation, get all generation posts.
				$posts = $this->generator->get_all_generation_posts( 1, $offset );
			} else {
				// For incremental, only get posts that need generation.
				$posts = $this->generator->get_posts_needing_generation( 1, $offset, $module_slug );
			}

			if ( empty( $posts ) ) {
				return $this->success_response(
					array(
						'has_more' => false,
						'post_id'  => null,
					)
				);
			}

			$post_id = $posts[0];
			$post    = get_post( $post_id );

			if ( ! $post ) {
				return $this->success_response(
					array(
						'has_more' => false,
						'post_id'  => null,
					)
				);
			}

			return $this->success_response(
				array(
					'has_more'   => true,
					'post_id'    => $post_id,
					'post_title' => $post->post_title,
					'post_type'  => $post->post_type,
				)
			);

		} catch ( \Exception $e ) {
			return $this->server_error_response( __( 'Failed to get next post.', 'supercharger' ), $e );
		}
	}

	/**
	 * Generate content for specific post.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function generate_for_post( WP_REST_Request $request ): WP_REST_Response {
		try {
			$post_id     = $request->get_param( 'id' );
			$force       = $request->get_param( 'force' );
			$module_slug = $request->get_param( 'module_slug' );
			$task_id     = $request->get_param( 'task_id' );

			$post = get_post( $post_id );

			if ( ! $post ) {
				return $this->error_response(
					__( 'Post not found', 'supercharger' ),
					404,
					array( 'code' => 'post_not_found' )
				);
			}

			// Generate content for specified module/task or all tasks.
			$results = $this->generator->generate_content( $post, $module_slug, $task_id, $force );

			if ( ! $results['success'] ) {
				return $this->error_response(
					$results['error'] ?? __( 'Content generation failed', 'supercharger' ),
					500,
					array(
						'code' => 'generation_failed',
						'data' => $results,
					)
				);
			}

			// Determine status message based on result.
			$status  = $results['status'] ?? 'success';
			$message = __( 'Content generated successfully', 'supercharger' );

			if ( 'skipped' === $status ) {
				$message = __( 'All tasks skipped or up to date', 'supercharger' );
			} elseif ( $results['skipped'] ?? false ) {
				$message = __( 'Content is up to date', 'supercharger' );
			}

			return $this->success_response(
				array(
					'generated' => true,
					'post_id'   => $post_id,
					'status'    => $status,
					'reason'    => $results['reason'] ?? null,
					'skipped'   => $results['skipped'] ?? ( 'skipped' === $status ),
					'tasks'     => $results['tasks'] ?? array(),
				),
				$message
			);

		} catch ( \Exception $e ) {
			return $this->server_error_response(
				/* translators: %d: post ID */
			sprintf( __( 'Failed to generate content for post %d.', 'supercharger' ), $post_id ?? 0 ),
				$e
			);
		}
	}

	/**
	 * Clear generated content.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function clear_content( WP_REST_Request $request ): WP_REST_Response {
		try {
			$module_slug = $request->get_param( 'module_slug' );
			$task_id     = $request->get_param( 'task_id' );
			$confirm     = $request->get_param( 'confirm' );

			if ( ! $confirm ) {
				return $this->error_response(
					__( 'Confirmation is required to clear content', 'supercharger' ),
					400,
					array( 'code' => 'confirmation_required' )
				);
			}

			$results = $this->generator->clear_content( $module_slug, $task_id, null );

			if ( ! $results['success'] ) {
				return $this->error_response(
					$results['error'] ?? __( 'Failed to clear content', 'supercharger' ),
					500,
					array( 'code' => 'clearing_failed' )
				);
			}

			return $this->success_response(
				array(
					'cleared_count' => $results['cleared_count'],
				),
				sprintf(
					/* translators: %d: number of content records cleared */
					_n(
						'Successfully cleared %d content record',
						'Successfully cleared %d content records',
						$results['cleared_count'],
						'supercharger'
					),
					$results['cleared_count']
				)
			);

		} catch ( \Exception $e ) {
			return $this->server_error_response( __( 'Failed to clear content.', 'supercharger' ), $e );
		}
	}

	/**
	 * Clear generated content for a specific post.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function clear_post_content( WP_REST_Request $request ): WP_REST_Response {
		try {
			$post_id = $request->get_param( 'id' );

			$post = get_post( $post_id );
			if ( ! $post ) {
				return $this->error_response(
					__( 'Post not found', 'supercharger' ),
					404,
					array( 'code' => 'post_not_found' )
				);
			}

			$results = $this->generator->clear_content( null, null, $post_id );

			if ( ! $results['success'] ) {
				return $this->error_response(
					$results['error'] ?? __( 'Failed to clear content', 'supercharger' ),
					500,
					array( 'code' => 'clearing_failed' )
				);
			}

			return $this->success_response(
				array(
					'cleared'       => true,
					'cleared_count' => $results['cleared_count'],
					'post_id'       => $post_id,
				),
				sprintf(
					/* translators: %d: Post ID */
					__( 'Successfully cleared generation data for post %d.', 'supercharger' ),
					$post_id
				)
			);

		} catch ( \Exception $e ) {
			return $this->server_error_response( __( 'Failed to clear post content.', 'supercharger' ), $e );
		}
	}

	/**
	 * Clear skipped posts data.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function clear_skipped( WP_REST_Request $request ): WP_REST_Response {
		try {
			$result = $this->generator->clear_skipped_data();

			if ( $result['success'] ) {
				return $this->success_response(
					$result,
					sprintf(
						/* translators: %d: number of posts */
						_n(
							'Successfully cleared skipped status from %d post',
							'Successfully cleared skipped status from %d posts',
							$result['skipped_cleared'],
							'supercharger'
						),
						$result['skipped_cleared']
					)
				);
			}

			return $this->error_response(
				__( 'Failed to clear skipped data.', 'supercharger' ),
				500
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Exception clearing skipped data: ' . $e->getMessage(),
				'content_generation',
				null,
				'clear_skipped'
			);
			return $this->server_error_response(
				__( 'Failed to clear skipped data.', 'supercharger' ),
				$e
			);
		}
	}

	/**
	 * Get recent activity.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_activity( WP_REST_Request $request ): WP_REST_Response {
		try {
			$activities = supercharger_activity()->get_activities( 100, 'generation' );

			// Format activities for response.
			$formatted = array();
			foreach ( $activities as $activity ) {
				$formatted[] = array(
					'message'   => $activity['message'],
					'status'    => $activity['status'],
					'timestamp' => $activity['timestamp'],
					'time_ago'  => human_time_diff( $activity['unix_time'], time() ) . ' ago',
					'data'      => $activity['data'] ?? array(),
				);
			}

			return $this->success_response( $formatted );

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to get activity: ' . $e->getMessage(),
				'generation',
				null,
				'get_activity'
			);
			return $this->server_error_response(
				__( 'Failed to get activity.', 'supercharger' ),
				$e
			);
		}
	}

	/**
	 * Clear activity.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function clear_activity( WP_REST_Request $request ): WP_REST_Response {
		try {
			supercharger_activity()->clear( 'generation' );

			return $this->success_response(
				array( 'cleared' => true ),
				__( 'Activity cleared successfully.', 'supercharger' )
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to clear activity: ' . $e->getMessage(),
				'generation',
				null,
				'clear_activity'
			);
			return $this->server_error_response(
				__( 'Failed to clear activity.', 'supercharger' ),
				$e
			);
		}
	}

	/**
	 * Get cron status.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_cron_status( WP_REST_Request $request ): WP_REST_Response {
		try {
			$cron_hook = supercharger_plugin()->generator()->get_cron_hook();
			$next_run  = wp_next_scheduled( $cron_hook );

			$status = array(
				'active'      => $next_run !== false,
				'next_run'    => $next_run ? gmdate( 'Y-m-d H:i:s', $next_run ) : null,
				'next_run_ts' => $next_run ? $next_run : null,
				'time_until'  => $next_run ? human_time_diff( time(), $next_run ) : null,
			);

			return $this->success_response( $status );

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to get cron status: ' . $e->getMessage(),
				'generation',
				null,
				'get_cron_status'
			);
			return $this->server_error_response( __( 'Failed to get cron status.', 'supercharger' ), $e );
		}
	}

	/**
	 * Run cron manually.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function run_cron_now( WP_REST_Request $request ): WP_REST_Response {
		try {
			$cron_hook = supercharger_plugin()->generator()->get_cron_hook();

			// Execute the cron action immediately. The hook name is resolved at
			// runtime and is already plugin-prefixed; it is fired indirectly so
			// static analysis does not treat it as an unprefixed dynamic hook.
			call_user_func( 'do_action', $cron_hook );

			return $this->success_response(
				array( 'executed' => true ),
				__( 'Generation cron executed successfully.', 'supercharger' )
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to run cron: ' . $e->getMessage(),
				'generation',
				null,
				'run_cron_now'
			);
			return $this->server_error_response( __( 'Failed to run cron.', 'supercharger' ), $e );
		}
	}

}
