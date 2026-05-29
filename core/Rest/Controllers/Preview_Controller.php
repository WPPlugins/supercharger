<?php
/**
 * Preview Controller for Supercharger
 *
 * @package Supercharger\Core\Rest\Controllers
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Bootstrap\Module_Registry;
use Supercharger\Core\Rest\Abstract_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * REST API controller for module preview functionality
 */
class Preview_Controller extends Abstract_Controller {

	/**
	 * Route prefix for this controller
	 *
	 * @var string
	 */
	protected string $route_prefix = 'preview';

	/**
	 * Register routes
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Prepare preview with temporary settings (for live preview).
		$this->register_route(
			'/(?P<module_slug>[a-zA-Z0-9_-]+)/prepare',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'prepare_preview' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'module_slug' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Get posts with generated content for a module.
		$this->register_route(
			'/(?P<module_slug>[a-zA-Z0-9_-]+)/posts',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_preview_posts' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'module_slug' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Get preview data for a specific post and module.
		$this->register_route(
			'/(?P<module_slug>[a-zA-Z0-9_-]+)/render',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_preview_render' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'module_slug' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'post_id'     => array(
						'required'          => false,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'mode'        => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => 'real',
						'enum'              => array( 'real', 'dummy' ),
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Get dummy preview data.
		$this->register_route(
			'/(?P<module_slug>[a-zA-Z0-9_-]+)/dummy',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_dummy_preview' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'module_slug' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Prepare preview with temporary settings for live preview
	 *
	 * Stores settings in a transient for use by Preview_Handler
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function prepare_preview( WP_REST_Request $request ) {
		$module_slug = $request->get_param( 'module_slug' );

		// Get module instance.
		$module = Module_Registry::instance()->get_module_instance( $module_slug );
		if ( ! $module ) {
			return new WP_Error(
				'module_not_found',
				__( 'Module not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		// Get settings from request body.
		$settings = $request->get_json_params();
		if ( empty( $settings ) || ! is_array( $settings ) ) {
			return new WP_Error(
				'invalid_settings',
				__( 'Settings are required.', 'supercharger' ),
				array( 'status' => 400 )
			);
		}

		// Generate unique token for this preview session.
		$user_id       = get_current_user_id();
		$preview_token = wp_generate_password( 32, false );
		$transient_key = 'supercharger_preview_' . $module_slug . '_' . $user_id;

		// Store settings in transient (30 second TTL).
		$transient_data = array(
			'token'    => $preview_token,
			'settings' => $settings,
			'created'  => time(),
		);

		set_transient( $transient_key, $transient_data, 30 );

		return $this->success_response(
			array(
				'preview_token' => $preview_token,
				'expires_in'    => 30,
			)
		);
	}

	/**
	 * Get posts with generated content for a module
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_preview_posts( WP_REST_Request $request ) {
		$module_slug = $request->get_param( 'module_slug' );

		// Get module instance.
		$module = Module_Registry::instance()->get_module_instance( $module_slug );
		if ( ! $module ) {
			return new WP_Error(
				'module_not_found',
				__( 'Module not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		// Find posts with generated content for this module.
		$posts = $this->find_posts_with_content( $module_slug );

		if ( empty( $posts ) ) {
			return $this->success_response(
				array(
					'posts'   => array(),
					'message' => __( 'No generated content available yet.', 'supercharger' ),
				)
			);
		}

		// Format posts for response.
		$formatted_posts = array_map(
			function ( $post ) {
				return array(
					'id'           => $post->ID,
					'title'        => get_the_title( $post->ID ),
					'excerpt'      => get_the_excerpt( $post->ID ),
					'post_type'    => $post->post_type,
					'edit_link'    => get_edit_post_link( $post->ID, 'raw' ),
					'permalink'    => get_permalink( $post->ID ),
					'modified_gmt' => $post->post_modified_gmt,
				);
			},
			$posts
		);

		return $this->success_response(
			array(
				'posts' => $formatted_posts,
				'count' => count( $formatted_posts ),
			)
		);
	}

	/**
	 * Get preview render data
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_preview_render( WP_REST_Request $request ) {
		$module_slug = $request->get_param( 'module_slug' );
		$post_id     = $request->get_param( 'post_id' );
		$mode        = $request->get_param( 'mode' );

		// Get module instance.
		$module = Module_Registry::instance()->get_module_instance( $module_slug );
		if ( ! $module ) {
			return new WP_Error(
				'module_not_found',
				__( 'Module not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		if ( 'dummy' === $mode ) {
			// Generate dummy preview URL with optional post_id.
			$url_args = array(
				'action'      => 'supercharger_module_preview',
				'module_slug' => $module_slug,
				'mode'        => 'dummy',
			);

			// If post_id provided, include it for real data in dummy mode.
			if ( $post_id ) {
				$url_args['post_id']  = $post_id;
				$url_args['_wpnonce'] = wp_create_nonce( 'supercharger_preview_' . $module_slug . '_' . $post_id );
			} else {
				$url_args['_wpnonce'] = wp_create_nonce( 'supercharger_preview_' . $module_slug );
			}

			$preview_url = add_query_arg( $url_args, admin_url( 'admin-ajax.php' ) );

			return $this->success_response(
				array(
					'preview_url' => $preview_url,
					'mode'        => 'dummy',
					'post_id'     => $post_id,
					'post_title'  => $post_id ? get_the_title( $post_id ) : null,
				)
			);
		}

		// Real preview mode.
		if ( ! $post_id ) {
			// Try to find a post with content.
			$posts = $this->find_posts_with_content( $module_slug, 1 );
			if ( empty( $posts ) ) {
				return new WP_Error(
					'no_content',
					__( 'No generated content available yet.', 'supercharger' ),
					array( 'status' => 404 )
				);
			}
			$post_id = $posts[0]->ID;
		}

		// Validate post exists.
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error(
				'post_not_found',
				__( 'Post not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		$preview_url = add_query_arg(
			array(
				'action'      => 'supercharger_module_preview',
				'module_slug' => $module_slug,
				'post_id'     => $post_id,
				'mode'        => 'real',
				'_wpnonce'    => wp_create_nonce( 'supercharger_preview_' . $module_slug . '_' . $post_id ),
			),
			admin_url( 'admin-ajax.php' )
		);

		return $this->success_response(
			array(
				'preview_url' => $preview_url,
				'mode'        => 'real',
				'post_id'     => $post_id,
				'post_title'  => get_the_title( $post_id ),
			)
		);
	}

	/**
	 * Get dummy preview
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_dummy_preview( WP_REST_Request $request ) {
		$module_slug = $request->get_param( 'module_slug' );

		// Get module instance.
		$module = Module_Registry::instance()->get_module_instance( $module_slug );
		if ( ! $module ) {
			return new WP_Error(
				'module_not_found',
				__( 'Module not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		// Generate dummy preview URL.
		$preview_url = add_query_arg(
			array(
				'action'      => 'supercharger_module_preview',
				'module_slug' => $module_slug,
				'mode'        => 'dummy',
				'_wpnonce'    => wp_create_nonce( 'supercharger_preview_' . $module_slug ),
			),
			admin_url( 'admin-ajax.php' )
		);

		return $this->success_response(
			array(
				'preview_url' => $preview_url,
				'mode'        => 'dummy',
			)
		);
	}

	/**
	 * Find posts with generated content for a module
	 *
	 * Handles two types of modules:
	 * - Modules with 'generation' dependency: look for generated content in postmeta
	 * - Modules with only 'indexing' or no dependencies: look for indexed posts with vectors
	 *
	 * @param string $module_slug Module slug.
	 * @param int    $limit       Maximum number of posts to return.
	 * @return array Array of WP_Post objects.
	 */
	private function find_posts_with_content( string $module_slug, int $limit = 10 ): array {

		// Get module instance to check its dependencies.
		$module = Module_Registry::instance()->get_module_instance( $module_slug );
		if ( ! $module ) {
			return array();
		}

		$dependencies   = $module->get_dependencies();
		$has_generation = in_array( 'generation', $dependencies, true );

		if ( $has_generation ) {
			$postmeta_table = supercharger_db()->wpdb()->postmeta;

			// Modules with generation: look for generated content in postmeta.
			// Pattern: _supercharger_{module-slug}_%_content.
			$meta_key_pattern = '_supercharger_' . $module_slug . '%_content';

			$post_ids = supercharger_db()->wpdb()->get_col(
				supercharger_db()->wpdb()->prepare(
					"SELECT DISTINCT post_id
					FROM {$postmeta_table}
					WHERE meta_key LIKE %s
					AND meta_value != ''
					ORDER BY meta_id DESC
					LIMIT %d",
					$meta_key_pattern,
					$limit
				)
			);
		} else {
			// Modules with only indexing or no dependencies: look for indexed posts.
			$vectors_table = supercharger_schema()->get_vectors_table_name();

			// Build query with table name (safe as it comes from internal function).
			$query = sprintf(
				'SELECT DISTINCT post_id
				FROM `%s`
				ORDER BY updated_at DESC
				LIMIT %%d',
				$vectors_table
			);

			$post_ids = supercharger_db()->wpdb()->get_col(
				supercharger_db()->wpdb()->prepare(
					$query,
					$limit
				)
			);
		}

		if ( empty( $post_ids ) ) {
			return array();
		}

		// Get full post objects.
		$posts = get_posts(
			array(
				'post__in'       => $post_ids,
				'posts_per_page' => $limit,
				'post_status'    => array( 'publish' ),
				'orderby'        => 'post__in',
				'order'          => 'ASC',
			)
		);

		return $posts;
	}
}
