<?php
/**
 * Modules REST controller
 *
 * @package Supercharger\Core\Rest\Controllers
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Bootstrap\Module_Registry;
use Supercharger\Core\Rest\Abstract_Controller;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for modules management
 */
class Modules_Controller extends Abstract_Controller {

	/**
	 * Route prefix for this controller
	 *
	 * @var string
	 */
	protected string $route_prefix = 'modules';

	/**
	 * Register routes for this controller
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Get all modules.
		$this->register_route(
			'',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_modules' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Enable specific module.
		$this->register_route(
			'/(?P<slug>[a-zA-Z0-9_-]+)/enable',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'enable_module' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Disable specific module.
		$this->register_route(
			'/(?P<slug>[a-zA-Z0-9_-]+)/disable',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'disable_module' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);
	}

	/**
	 * Get modules endpoint
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_modules( WP_REST_Request $request ): WP_REST_Response {
		try {
			$registry = Module_Registry::instance();
			$modules  = $registry->get_modules();

			// Transform modules data for frontend.
			$modules_with_status = array();
			foreach ( $modules as $slug => $module ) {
				$module_instance       = $registry->get_module_instance( $slug );
				$module['status']      = $module['enabled'] ? 'active' : 'inactive';
				$module['hasSettings'] = $module_instance ? $module_instance->has_settings() : false;

				$modules_with_status[] = $module;
			}

			// Sort modules: free modules first (alphabetically), then pro/enterprise (alphabetically).
			usort(
				$modules_with_status,
				function ( $a, $b ) {
					$license_a = $a['license'] ?? 'free';
					$license_b = $b['license'] ?? 'free';

					// Priority order: free = 1, pro = 2, enterprise = 3.
					$priority_map = array(
						'free'       => 1,
						'pro'        => 2,
						'enterprise' => 3,
					);

					$priority_a = $priority_map[ $license_a ] ?? 2;
					$priority_b = $priority_map[ $license_b ] ?? 2;

					if ( $priority_a !== $priority_b ) {
						return $priority_a <=> $priority_b;
					}

					return strcasecmp( $a['title'], $b['title'] );
				}
			);

			supercharger_log_system(
				'Loaded modules list',
				'modules',
				null,
				'get',
				array( 'count' => count( $modules_with_status ) )
			);

			return $this->success_response( $modules_with_status );
		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to retrieve modules',
				'modules',
				null,
				'get',
				array( 'exception' => $e->getMessage() )
			);
			return $this->server_error_response( __( 'Failed to retrieve modules.', 'supercharger' ), $e );
		}
	}

	/**
	 * Enable module endpoint
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function enable_module( WP_REST_Request $request ): WP_REST_Response {
		$slug = $this->sanitize_string( $request->get_param( 'slug' ) );

		if ( empty( $slug ) ) {
			return $this->validation_error_response( 'slug', __( 'Module slug is required.', 'supercharger' ) );
		}

		try {
			$registry = Module_Registry::instance();

			if ( ! $registry->module_exists( $slug ) ) {
				supercharger_log_warning(
					'Module not found on enable',
					'modules',
					$slug,
					'enable'
				);
				return $this->not_found_response( 'module' );
			}

			$success = $registry->set_module_enabled( $slug, true );

			if ( $success ) {
				supercharger_log_success(
					'Module enabled',
					'modules',
					$slug,
					'enable'
				);
				return $this->success_response(
					null,
					__( 'Module enabled successfully.', 'supercharger' )
				);
			}
			supercharger_log_error(
				'Failed to enable module',
				'modules',
				$slug,
				'enable'
			);
			return $this->error_response( __( 'Failed to enable module.', 'supercharger' ), 500 );

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Error enabling module',
				'modules',
				$slug,
				'enable',
				array( 'exception' => $e->getMessage() )
			);
			return $this->server_error_response( __( 'Failed to enable module.', 'supercharger' ), $e );
		}
	}

	/**
	 * Disable module endpoint
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function disable_module( WP_REST_Request $request ): WP_REST_Response {
		$slug = $this->sanitize_string( $request->get_param( 'slug' ) );

		if ( empty( $slug ) ) {
			return $this->validation_error_response( 'slug', __( 'Module slug is required.', 'supercharger' ) );
		}

		try {
			$registry = Module_Registry::instance();

			if ( ! $registry->module_exists( $slug ) ) {
				supercharger_log_warning(
					'Module not found on disable',
					'modules',
					$slug,
					'disable'
				);
				return $this->not_found_response( 'module' );
			}

			$success = $registry->set_module_enabled( $slug, false );

			if ( $success ) {
				supercharger_log_success(
					'Module disabled',
					'modules',
					$slug,
					'disable'
				);
				return $this->success_response(
					null,
					__( 'Module disabled successfully.', 'supercharger' )
				);
			}
			supercharger_log_error(
				'Failed to disable module',
				'modules',
				$slug,
				'disable'
			);
			return $this->error_response( __( 'Failed to disable module.', 'supercharger' ), 500 );

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Error disabling module',
				'modules',
				$slug,
				'disable',
				array( 'exception' => $e->getMessage() )
			);
			return $this->server_error_response( __( 'Failed to disable module.', 'supercharger' ), $e );
		}
	}
}
