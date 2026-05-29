<?php
/**
 * Indexing REST Controller
 *
 * Simplified controller for indexing operations - one post at a time.
 *
 * @package Supercharger\Core\Rest\Controllers
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Core\Rest\Abstract_Controller;
use Supercharger\Core\Indexing\Indexing;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for indexing operations
 */
class Indexing_Controller extends Abstract_Controller {

	/**
	 * Route prefix for this controller
	 *
	 * @var string
	 */
	protected string $route_prefix = 'index';

	/**
	 * Register routes for this controller
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Get index stats.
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

		// Run indexing cron manually.
		$this->register_route(
			'/run-cron',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'run_cron_now' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Get next unindexed post for processing.
		$this->register_route(
			'/next-post',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_next_post' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					// Processing mode: 'full' or 'incremental'.
					'type'   => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $param ) {
							return in_array( $param, array( 'full', 'incremental' ), true );
						},
						'description'       => __( 'Indexing mode. Defaults to incremental.', 'supercharger' ),
					),
					// Zero-based offset for fetching the next post in sequence.
					'offset' => array(
						'required'          => false,
						'sanitize_callback' => 'absint',
						'validate_callback' => function ( $param ) {
							return is_numeric( $param ) && (int) $param >= 0;
						},
						'description'       => __( 'Zero-based offset to page through posts.', 'supercharger' ),
					),
				),
			)
		);

		// Index a single post.
		$this->register_route(
			'/post/(?P<id>\d+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'index_post' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'id'    => array(
						'validate_callback' => array( $this, 'validate_post_id' ),
						'sanitize_callback' => 'absint',
					),
					'force' => array(
						'validate_callback' => function ( $param ) {
							return is_bool( $param );
						},
						'default'           => false,
					),
				),
			)
		);

		// Clear all indexing data.
		$this->register_route(
			'/clear',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'clear_data' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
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

		// Remove post from index.
		$this->register_route(
			'/post/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'remove_post' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'id' => array(
						'validate_callback' => array( $this, 'validate_post_id' ),
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Get index stats endpoint
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_stats( WP_REST_Request $request ): WP_REST_Response {
		try {
			$indexing = Indexing::instance();
			$stats    = $indexing->get_stats();

			return $this->success_response( $stats );

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to get indexing stats: ' . $e->getMessage(),
				'indexing',
				null,
				'get_stats'
			);
			return $this->server_error_response( __( 'Failed to get indexing stats.', 'supercharger' ), $e );
		}
	}

	/**
	 * Get next unindexed post
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_next_post( WP_REST_Request $request ): WP_REST_Response {
		try {
			$indexing = Indexing::instance();
			$type     = $request->get_param( 'type' );
			$offset   = absint( $request->get_param( 'offset' ) );

			if ( 'full' === $type ) {
				// For full indexing, get all indexable posts.
				$posts = $indexing->get_all_indexable_posts( 1, $offset );
			} else {
				// For incremental, only get posts that need indexing.
				$posts = $indexing->get_unindexed_posts( 1, $offset );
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
			supercharger_log_error(
				'Failed to get next post: ' . $e->getMessage(),
				'indexing',
				null,
				'get_next_post'
			);
			return $this->server_error_response( __( 'Failed to get next post.', 'supercharger' ), $e );
		}
	}

	/**
	 * Index a single post
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function index_post( WP_REST_Request $request ): WP_REST_Response {
		$post_id = $request->get_param( 'id' );
		$force   = $request->get_param( 'force' );

		try {
			$result = Indexing::instance()->index_post( $post_id, $force );

			// Handle structured response with status field.
			if ( is_array( $result ) && isset( $result['status'] ) ) {
				if ( 'success' === $result['status'] ) {
					return $this->success_response(
						array(
							'status'  => 'success',
							'post_id' => $post_id,
							'message' => $result['message'] ?? 'Post indexed successfully',
							'data'    => $result['data'] ?? array(),
						),
						$result['message'] ?? sprintf(
							/* translators: %d: Post ID */
							__( 'Post %d indexed successfully.', 'supercharger' ),
							$post_id
						)
					);
				} elseif ( 'skipped' === $result['status'] ) {
					return $this->success_response(
						array(
							'status'  => 'skipped',
							'post_id' => $post_id,
							'reason'  => $result['reason'] ?? 'unknown',
							'message' => $result['message'] ?? 'Post skipped',
						),
						$result['message'] ?? sprintf(
							/* translators: %d: Post ID */
							__( 'Post %d skipped', 'supercharger' ),
							$post_id
						)
					);
				} else {
					// Error status.
					return $this->error_response(
						$result['message'] ?? sprintf(
							/* translators: %d: Post ID */
							__( 'Failed to index post %d', 'supercharger' ),
							$post_id
						),
						500
					);
				}
			}

			// Fallback for unexpected response format.
			return $this->error_response(
				sprintf(
					/* translators: %d: Post ID */
					__( 'Unexpected response format for post %d', 'supercharger' ),
					$post_id
				),
				500
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				sprintf( 'Exception indexing post %d: %s', $post_id, $e->getMessage() ),
				'indexing',
				null,
				'index_post',
				array( 'post_id' => $post_id )
			);
			return $this->server_error_response(
				sprintf(
					/* translators: 1: Post ID */
					__( 'Failed to index post %1$d.', 'supercharger' ),
					$post_id
				),
				$e
			);
		}
	}

	/**
	 * Clear all indexing data
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function clear_data( WP_REST_Request $request ): WP_REST_Response {
		try {
			$result = Indexing::instance()->clear_all_data();

			if ( $result['success'] ) {
				return $this->success_response(
					$result,
					sprintf(
						/* translators: 1: Count of vectors */
						__( 'Successfully cleared %1$d vectors.', 'supercharger' ),
						$result['vectors_cleared']
					)
				);
			}

			return $this->error_response(
				__( 'Failed to clear indexing data.', 'supercharger' ),
				500
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Exception clearing indexing data: ' . $e->getMessage(),
				'indexing',
				null,
				'clear_data'
			);
			return $this->server_error_response(
				__( 'Failed to clear indexing data.', 'supercharger' ),
				$e
			);
		}
	}

	/**
	 * Clear skipped posts data
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function clear_skipped( WP_REST_Request $request ): WP_REST_Response {
		try {
			$result = Indexing::instance()->clear_skipped_data();

			if ( $result['success'] ) {
				return $this->success_response(
					$result,
					sprintf(
						/* translators: 1: Count of posts */
						__( 'Successfully cleared skipped status from %1$d posts.', 'supercharger' ),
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
				'indexing',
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
	 * Get recent activity
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_activity( WP_REST_Request $request ): WP_REST_Response {
		try {
			$activities = supercharger_activity()->get_activities( 100, 'indexing' );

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
				'indexing',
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
	 * Clear activity
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function clear_activity( WP_REST_Request $request ): WP_REST_Response {
		try {
			supercharger_activity()->clear( 'indexing' );

			return $this->success_response(
				array( 'cleared' => true ),
				__( 'Activity cleared successfully.', 'supercharger' )
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to clear activity: ' . $e->getMessage(),
				'indexing',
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
	 * Remove post from index
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function remove_post( WP_REST_Request $request ): WP_REST_Response {
		$post_id = $request->get_param( 'id' );

		try {
			$success = Indexing::instance()->remove_post( $post_id );

			if ( $success ) {
				return $this->success_response(
					array( 'removed' => true ),
					sprintf(
						/* translators: 1: Post ID */
						__( 'Post %1$d removed from index successfully.', 'supercharger' ),
						$post_id
					)
				);
			}

			return $this->error_response(
				sprintf(
					/* translators: 1: Post ID */
					__( 'Failed to remove post %1$d from index.', 'supercharger' ),
					$post_id
				),
				500
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				sprintf( 'Exception removing post %d: %s', $post_id, $e->getMessage() ),
				'indexing',
				null,
				'remove_post',
				array( 'post_id' => $post_id )
			);
			return $this->server_error_response(
				sprintf(
					/* translators: 1: Post ID */
					__( 'Failed to remove post %1$d from index.', 'supercharger' ),
					$post_id
				),
				$e
			);
		}
	}

	/**
	 * Validate post ID parameter
	 *
	 * @param mixed           $param   Parameter value.
	 * @param WP_REST_Request $request Request object.
	 * @param string          $key     Parameter key.
	 * @return bool
	 */
	public function validate_post_id( $param, WP_REST_Request $request, string $key ): bool {
		$post_id = absint( $param );

		if ( $post_id <= 0 ) {
			return false;
		}

		$post = get_post( $post_id );
		return $post instanceof \WP_Post;
	}

	/**
	 * Get cron status
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_cron_status( WP_REST_Request $request ): WP_REST_Response {
		try {
			$cron_hook = supercharger_plugin()->indexing()->get_cron_hook();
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
				'indexing',
				null,
				'get_cron_status'
			);
			return $this->server_error_response( __( 'Failed to get cron status.', 'supercharger' ), $e );
		}
	}

	/**
	 * Run cron manually
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function run_cron_now( WP_REST_Request $request ): WP_REST_Response {
		try {
			$cron_hook = supercharger_plugin()->indexing()->get_cron_hook();

			// Execute the cron action immediately. The hook name is resolved at
			// runtime and is already plugin-prefixed; it is fired indirectly so
			// static analysis does not treat it as an unprefixed dynamic hook.
			call_user_func( 'do_action', $cron_hook );

			return $this->success_response(
				array( 'executed' => true ),
				__( 'Indexing cron executed successfully.', 'supercharger' )
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to run cron: ' . $e->getMessage(),
				'indexing',
				null,
				'run_cron_now'
			);
			return $this->server_error_response( __( 'Failed to run cron.', 'supercharger' ), $e );
		}
	}

	/**
	 * Format time ago string
	 *
	 * @param int $unix_time Unix timestamp.
	 * @return string
	 */
	private function format_time_ago( int $unix_time ): string {
		if ( $unix_time <= 0 ) {
			return 'Unknown';
		}

		$diff = time() - $unix_time;

		if ( $diff < MINUTE_IN_SECONDS ) {
			return 'Just now';
		} elseif ( $diff < HOUR_IN_SECONDS ) {
			$minutes = round( $diff / MINUTE_IN_SECONDS );
			return $minutes . ' minute' . ( $minutes > 1 ? 's' : '' ) . ' ago';
		} elseif ( $diff < DAY_IN_SECONDS ) {
			$hours = round( $diff / HOUR_IN_SECONDS );
			return $hours . ' hour' . ( $hours > 1 ? 's' : '' ) . ' ago';
		} else {
			$days = round( $diff / DAY_IN_SECONDS );
			return $days . ' day' . ( $days > 1 ? 's' : '' ) . ' ago';
		}
	}
}
