<?php
/**
 * Post Status REST Controller
 *
 * REST API endpoints for post-level SUPERCHARGER status management.
 * Used by Gutenberg sidebar panel and admin interfaces.
 *
 * @package Supercharger\Core\Rest\Controllers
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Core\Rest\Abstract_Controller;
use Supercharger\Core\Admin\Post_Status_Provider;
use Supercharger\Core\ContentGeneration\Content_Generator;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * REST controller for post-level status operations
 */
class Post_Status_Controller extends Abstract_Controller {

	/**
	 * Route prefix for this controller
	 *
	 * @var string
	 */
	protected string $route_prefix = 'post';

	/**
	 * Post Status Provider instance.
	 *
	 * @var Post_Status_Provider
	 */
	private Post_Status_Provider $status_provider;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->status_provider = Post_Status_Provider::instance();
	}

	/**
	 * Register routes for this controller
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Get post SUPERCHARGER status.
		$this->register_route(
			'/(?P<id>\d+)/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_status' ),
				'permission_callback' => array( $this, 'check_edit_post_permissions' ),
				'args'                => array(
					'id' => array(
						'validate_callback' => array( $this, 'validate_post_id' ),
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		// Set exclusion flags.
		$this->register_route(
			'/(?P<id>\d+)/exclude',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'set_exclusion' ),
				'permission_callback' => array( $this, 'check_edit_post_permissions' ),
				'args'                => array(
					'id'         => array(
						'validate_callback' => array( $this, 'validate_post_id' ),
						'sanitize_callback' => 'absint',
					),
					'indexing'   => array(
						'type'              => 'boolean',
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'generation' => array(
						'type'              => 'boolean',
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		// Set per-post auto-insert override for a module.
		$this->register_route(
			'/(?P<id>\d+)/auto-insert',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'set_auto_insert' ),
				'permission_callback' => array( $this, 'check_edit_post_permissions' ),
				'args'                => array(
					'id'     => array(
						'validate_callback' => array( $this, 'validate_post_id' ),
						'sanitize_callback' => 'absint',
					),
					'module' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'value'  => array(
						'required'          => true,
						'type'              => 'string',
						'enum'              => array( 'inherit', 'on', 'off' ),
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		// Trigger indexing for post.
		$this->register_route(
			'/(?P<id>\d+)/index',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'trigger_indexing' ),
				'permission_callback' => array( $this, 'check_edit_post_permissions' ),
				'args'                => array(
					'id'    => array(
						'validate_callback' => array( $this, 'validate_post_id' ),
						'sanitize_callback' => 'absint',
					),
					'force' => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		// Trigger generation for post.
		$this->register_route(
			'/(?P<id>\d+)/generate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'trigger_generation' ),
				'permission_callback' => array( $this, 'check_edit_post_permissions' ),
				'args'                => array(
					'id'     => array(
						'validate_callback' => array( $this, 'validate_post_id' ),
						'sanitize_callback' => 'absint',
					),
					'force'  => array(
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'module' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
					'task'   => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		// Get all overrides for a post.
		$this->register_route(
			'/(?P<id>\d+)/overrides',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_overrides' ),
				'permission_callback' => array( $this, 'check_edit_post_permissions' ),
				'args'                => array(
					'id' => array(
						'validate_callback' => array( $this, 'validate_post_id' ),
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		// Save override for a specific task.
		$this->register_route(
			'/(?P<id>\d+)/override/(?P<module>[a-z0-9-]+)/(?P<task>[a-z0-9_]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_override' ),
				'permission_callback' => array( $this, 'check_edit_post_permissions' ),
				'args'                => array(
					'id'          => array(
						'validate_callback' => array( $this, 'validate_post_id' ),
						'sanitize_callback' => 'absint',
					),
					'module'      => array(
						'sanitize_callback' => 'sanitize_key',
					),
					'task'        => array(
						'sanitize_callback' => 'sanitize_key',
					),
					'content'     => array(
						'type'     => 'string',
						'required' => false,
					),
					'use_override' => array(
						'type'              => 'boolean',
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		// Delete override for a specific task.
		$this->register_route(
			'/(?P<id>\d+)/override/(?P<module>[a-z0-9-]+)/(?P<task>[a-z0-9_]+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'delete_override' ),
				'permission_callback' => array( $this, 'check_edit_post_permissions' ),
				'args'                => array(
					'id'     => array(
						'validate_callback' => array( $this, 'validate_post_id' ),
						'sanitize_callback' => 'absint',
					),
					'module' => array(
						'sanitize_callback' => 'sanitize_key',
					),
					'task'   => array(
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	/**
	 * Validate post ID parameter.
	 *
	 * @param mixed $value Value to validate.
	 * @return bool
	 */
	public function validate_post_id( $value ): bool {
		$post_id = absint( $value );

		if ( ! $post_id ) {
			return false;
		}

		return (bool) get_post( $post_id );
	}

	/**
	 * Check if user can edit the specific post.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function check_edit_post_permissions( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'id' );

		if ( ! $post_id ) {
			return $this->check_admin_permissions( $request );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'You do not have permission to edit this post.', 'supercharger' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Get post SUPERCHARGER status.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_status( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'id' );

		$status = $this->status_provider->get_post_status( $post_id );

		return $this->success_response( $status );
	}

	/**
	 * Set exclusion flags for a post.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_exclusion( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'id' );

		$indexing   = $request->get_param( 'indexing' );
		$generation = $request->get_param( 'generation' );

		// Get current values if not provided.
		if ( null === $indexing ) {
			$indexing = $this->status_provider->is_excluded_from_indexing( $post_id );
		}
		if ( null === $generation ) {
			$generation = $this->status_provider->is_excluded_from_generation( $post_id );
		}

		$this->status_provider->set_exclusion( $post_id, (bool) $indexing, (bool) $generation );

		return $this->success_response(
			array(
				'post_id'  => $post_id,
				'excluded' => array(
					'indexing'   => (bool) $indexing,
					'generation' => (bool) $generation,
				),
			),
			__( 'Exclusion settings updated.', 'supercharger' )
		);
	}

	/**
	 * Set a per-post auto-insert override for a module.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_auto_insert( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'id' );
		$module  = (string) $request->get_param( 'module' );
		$value   = (string) $request->get_param( 'value' );

		$module_obj = supercharger_get_module( $module );
		if ( ! $module_obj || ! $module_obj->supports_auto_insert() ) {
			return $this->error_response( __( 'Invalid module.', 'supercharger' ), 400 );
		}

		$this->status_provider->set_auto_insert_override( $post_id, $module, $value );

		return $this->success_response(
			array(
				'post_id'     => $post_id,
				'auto_insert' => $this->status_provider->get_auto_insert_status( $post_id ),
			),
			__( 'Auto-insert preference updated.', 'supercharger' )
		);
	}

	/**
	 * Trigger indexing for a post.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function trigger_indexing( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'id' );
		$force   = (bool) $request->get_param( 'force' );

		// Check if excluded.
		if ( $this->status_provider->is_excluded_from_indexing( $post_id ) ) {
			return $this->error_response(
				__( 'Post is excluded from indexing.', 'supercharger' ),
				400,
				array( 'code' => 'excluded' )
			);
		}

		$indexing = supercharger_plugin()->indexing();
		if ( ! $indexing ) {
			return $this->error_response(
				__( 'Indexing system is not available.', 'supercharger' ),
				500,
				array( 'code' => 'indexing_unavailable' )
			);
		}

		$result = $indexing->index_post( $post_id, $force );

		if ( is_wp_error( $result ) ) {
			return $this->error_response(
				$result->get_error_message(),
				400,
				array( 'code' => $result->get_error_code() )
			);
		}

		// Handle error status (e.g., spending limit exceeded).
		if ( isset( $result['status'] ) && 'error' === $result['status'] ) {
			return $this->error_response(
				$result['message'] ?? __( 'Indexing failed.', 'supercharger' ),
				400,
				array( 'code' => 'indexing_error' )
			);
		}

		// Handle skipped status with human-readable message.
		if ( isset( $result['status'] ) && 'skipped' === $result['status'] ) {
			$reason  = $result['reason'] ?? '';
			$message = supercharger_get_skip_reason_message( $reason, 'indexing' );

			return $this->success_response(
				array(
					'post_id' => $post_id,
					'status'  => 'skipped',
					'reason'  => $reason,
				),
				$message
			);
		}

		return $this->success_response(
			array(
				'post_id' => $post_id,
				'status'  => 'indexed',
			),
			__( 'Post indexed successfully.', 'supercharger' )
		);
	}

	/**
	 * Trigger generation for a post.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function trigger_generation( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'id' );
		$force   = (bool) $request->get_param( 'force' );
		$module  = $request->get_param( 'module' );
		$task    = $request->get_param( 'task' );

		// Normalize empty strings to null.
		$module = ! empty( $module ) ? $module : null;
		$task   = ! empty( $task ) ? $task : null;

		// Check if excluded.
		if ( $this->status_provider->is_excluded_from_generation( $post_id ) ) {
			return $this->error_response(
				__( 'Post is excluded from generation.', 'supercharger' ),
				400,
				array( 'code' => 'excluded' )
			);
		}

		$generator = supercharger_content_generator();
		if ( ! $generator ) {
			return $this->error_response(
				__( 'Content generator is not available.', 'supercharger' ),
				500,
				array( 'code' => 'generator_unavailable' )
			);
		}

		$result = $generator->generate_content( $post_id, $module, $task, $force );

		// Parse results to extract statistics.
		$generated     = 0;
		$skipped       = 0;
		$total         = 0;
		$skipped_tasks = array();

		if ( is_array( $result ) ) {
			foreach ( $result as $module_slug => $tasks ) {
				if ( ! is_array( $tasks ) ) {
					continue;
				}
				foreach ( $tasks as $task_id => $task_result ) {
					++$total;
					if ( isset( $task_result['status'] ) ) {
						if ( 'generated' === $task_result['status'] || 'success' === $task_result['status'] ) {
							++$generated;
						} elseif ( 'skipped' === $task_result['status'] ) {
							++$skipped;
							$reason          = $task_result['reason'] ?? $task_result['message'] ?? '';
							$skipped_tasks[] = array(
								'module' => $module_slug,
								'task'   => $task_id,
								'title'  => $task_result['title'] ?? $task_id,
								'reason' => supercharger_get_skip_reason_message( $reason, 'generation' ),
							);
						}
					}
				}
			}
		}

		// Determine overall status.
		$status = 'success';
		if ( $generated === 0 && $skipped > 0 ) {
			$status = 'skipped';
		} elseif ( $skipped > 0 ) {
			$status = 'partial';
		}

		return $this->success_response(
			array(
				'post_id'       => $post_id,
				'status'        => $status,
				'generated'     => $generated,
				'skipped'       => $skipped,
				'total'         => $total,
				'skipped_tasks' => $skipped_tasks,
				'results'       => $result,
			),
			__( 'Generation completed.', 'supercharger' )
		);
	}

	/**
	 * Get all overrides for a post.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_overrides( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'id' );

		$generator = supercharger_content_generator();
		if ( ! $generator ) {
			return $this->error_response(
				__( 'Content generator is not available.', 'supercharger' ),
				500,
				array( 'code' => 'generator_unavailable' )
			);
		}

		$overrides = array();
		$all_tasks = $generator->get_registered_tasks();

		foreach ( $all_tasks as $module_slug => $tasks ) {
			foreach ( $tasks as $task ) {
				if ( ! $task->supports_override() ) {
					continue;
				}

				$overrides[] = array(
					'module'         => $module_slug,
					'task_id'        => $task->get_id(),
					'title'          => $task->get_title(),
					'field_type'     => $task->get_override_field_type(),
					'field_config'   => $task->get_override_field_config(),
					'content'        => $task->get_override_content( $post_id ),
					'use_override'   => $task->has_override_enabled( $post_id ),
					'ai_content'     => $task->get_ai_content( $post_id ),
				);
			}
		}

		return $this->success_response( array( 'overrides' => $overrides ) );
	}

	/**
	 * Save override for a specific task.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_override( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'id' );
		$module  = $request->get_param( 'module' );
		$task_id = $request->get_param( 'task' );

		$generator = supercharger_content_generator();
		if ( ! $generator ) {
			return $this->error_response(
				__( 'Content generator is not available.', 'supercharger' ),
				500,
				array( 'code' => 'generator_unavailable' )
			);
		}

		$task = $generator->get_task_by_id( $module, $task_id );
		if ( ! $task ) {
			return $this->error_response(
				__( 'Task not found.', 'supercharger' ),
				404,
				array( 'code' => 'task_not_found' )
			);
		}

		if ( ! $task->supports_override() ) {
			return $this->error_response(
				__( 'This task does not support content override.', 'supercharger' ),
				400,
				array( 'code' => 'override_not_supported' )
			);
		}

		// Save content if provided.
		$content = $request->get_param( 'content' );
		if ( null !== $content ) {
			$task->save_override_content( $post_id, $content );
		}

		// Set use_override if provided.
		$use_override = $request->get_param( 'use_override' );
		if ( null !== $use_override ) {
			$task->set_use_override( $post_id, (bool) $use_override );
		}

		return $this->success_response(
			array(
				'post_id'      => $post_id,
				'module'       => $module,
				'task_id'      => $task_id,
				'content'      => $task->get_override_content( $post_id ),
				'use_override' => $task->has_override_enabled( $post_id ),
			),
			__( 'Override saved successfully.', 'supercharger' )
		);
	}

	/**
	 * Delete override for a specific task.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_override( WP_REST_Request $request ) {
		$post_id = (int) $request->get_param( 'id' );
		$module  = $request->get_param( 'module' );
		$task_id = $request->get_param( 'task' );

		$generator = supercharger_content_generator();
		if ( ! $generator ) {
			return $this->error_response(
				__( 'Content generator is not available.', 'supercharger' ),
				500,
				array( 'code' => 'generator_unavailable' )
			);
		}

		$task = $generator->get_task_by_id( $module, $task_id );
		if ( ! $task ) {
			return $this->error_response(
				__( 'Task not found.', 'supercharger' ),
				404,
				array( 'code' => 'task_not_found' )
			);
		}

		$task->delete_override( $post_id );

		return $this->success_response(
			array(
				'post_id' => $post_id,
				'module'  => $module,
				'task_id' => $task_id,
			),
			__( 'Override deleted successfully.', 'supercharger' )
		);
	}
}
