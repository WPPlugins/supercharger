<?php

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Core\Rest\Abstract_Controller;
use Supercharger\Bootstrap\Module_Registry;
use Supercharger\Core\Managers\Universal_Interface_Manager;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * REST API controller for module interface
 *
 * @package Supercharger\Core\Rest\Controllers
 */
class Module_Interface_Controller extends Abstract_Controller {
	/**
	 * Module registry instance
	 *
	 * @var Module_Registry
	 */
	private Module_Registry $module_registry;

	/**
	 * Universal interface manager instance
	 *
	 * @var Universal_Interface_Manager
	 */
	private Universal_Interface_Manager $interface_manager;

	/**
	 * Constructor
	 *
	 * @param Module_Registry             $module_registry   Module registry instance.
	 * @param Universal_Interface_Manager $interface_manager Interface manager instance.
	 */
	public function __construct( Module_Registry $module_registry, Universal_Interface_Manager $interface_manager ) {
		$this->module_registry   = $module_registry;
		$this->interface_manager = $interface_manager;
	}

	/**
	 * Register REST routes
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/modules/(?P<slug>[a-zA-Z0-9_-]+)/interface',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_module_interface' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/modules/(?P<slug>[a-zA-Z0-9_-]+)/interface',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_module_interface' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/modules/(?P<slug>[a-zA-Z0-9_-]+)/interface/fields',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_module_fields' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
				),
			)
		);
	}

	/**
	 * Get module interface and structure
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_module_interface( WP_REST_Request $request ) {
		$slug = $request->get_param( 'slug' );

		if ( ! $slug ) {
			return new WP_Error(
				'missing_slug',
				__( 'Module slug is required.', 'supercharger' ),
				array( 'status' => 400 )
			);
		}

		$module = $this->module_registry->get_module_instance( $slug );
		if ( ! $module ) {
			return new WP_Error(
				'module_not_found',
				__( 'Module not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $module->has_settings() ) {
			return new WP_Error(
				'no_settings',
				__( 'Module has no settings.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		try {
			$fields_data = $this->interface_manager->load_config( 'module', $slug, $module->get_path() );
			$settings    = $this->interface_manager->get_all_settings( 'module', $slug, $fields_data );

			return new WP_REST_Response(
				array(
					'success' => true,
					'data'    => array(
						'fields'   => $fields_data['fields'] ?? array(),
						'tabs'     => $fields_data['tabs'] ?? array(),
						'settings' => $settings,
						'module'   => array(
							'slug'        => $slug,
							'name'        => $module->get_title(),
							'description' => $module->get_description(),
							'enabled'     => $module->is_enabled(),
						),
					),
					'message' => __( 'Module interface loaded successfully.', 'supercharger' ),
				),
				200
			);
		} catch ( \Exception $e ) {
			return new WP_Error(
				'interface_load_error',
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to load module interface: %s', 'supercharger' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Update module interface
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_module_interface( WP_REST_Request $request ) {
		$slug     = $request->get_param( 'slug' );
		$settings = $request->get_json_params();

		if ( ! $slug ) {
			return new WP_Error(
				'missing_slug',
				__( 'Module slug is required.', 'supercharger' ),
				array( 'status' => 400 )
			);
		}

		if ( empty( $settings ) || ! is_array( $settings ) ) {
			return new WP_Error(
				'invalid_settings',
				__( 'Settings data is required and must be an object.', 'supercharger' ),
				array( 'status' => 400 )
			);
		}

		$module = $this->module_registry->get_module_instance( $slug );
		if ( ! $module ) {
			return new WP_Error(
				'module_not_found',
				__( 'Module not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $module->has_settings() ) {
			return new WP_Error(
				'no_settings',
				__( 'Module has no settings.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		try {
			$fields_data = $this->interface_manager->load_config( 'module', $slug, $module->get_path() );

			// Get current settings before update to detect hash_bind changes.
			$old_settings = $this->interface_manager->get_all_settings( 'module', $slug, $fields_data );

			$result = $this->interface_manager->update_settings( 'module', $slug, $fields_data, $settings );

			if ( $result['success'] ) {
				// Check if any hash_bind fields were changed.
				$has_hash_bind_changes = false;
				foreach ( $settings as $field_key => $new_value ) {
					$field_config = $fields_data['fields'][ $field_key ] ?? null;
					if ( $field_config && ! empty( $field_config['hash_bind'] ) ) {
						$old_value = $old_settings[ $field_key ] ?? null;
						if ( $old_value !== $new_value ) {
							$has_hash_bind_changes = true;
							break;
						}
					}
				}

				// If hash_bind settings changed, invalidate cache for all posts.
				if ( $has_hash_bind_changes ) {
					$content_generator = \Supercharger\Core\ContentGeneration\Content_Generator::instance();
					$content_generator->invalidate_module_cache( $slug );
				}

				supercharger_log_success(
					'Module interface updated successfully',
					'module-interface',
					$slug,
					'update',
					array(
						'saved_keys'            => array_keys( $result['settings'] ?? array() ),
						'total'                 => is_array( $result['settings'] ?? null ) ? count( $result['settings'] ) : 0,
						'hash_bind_invalidated' => $has_hash_bind_changes,
					)
				);
				return new WP_REST_Response(
					array(
						'success' => true,
						'data'    => array(
							'settings' => $result['settings'],
						),
						'message' => __( 'Module interface updated successfully.', 'supercharger' ),
					),
					200
				);
			} else {
				supercharger_log_notice(
					'Module interface validation failed',
					'module-interface',
					$slug,
					'update',
					array(
						'errors_count' => is_array( $result['errors'] ?? null ) ? count( $result['errors'] ) : 0,
						'error_keys'   => is_array( $result['errors'] ?? null ) ? array_keys( $result['errors'] ) : array(),
					)
				);
				return new WP_REST_Response(
					array(
						'success' => false,
						'data'    => array(
							'errors' => $result['errors'],
						),
						'message' => __( 'Interface validation failed.', 'supercharger' ),
					),
					400
				);
			}
		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to update module interface',
				'module-interface',
				$slug,
				'update',
				array(
					'exception' => $e->getMessage(),
				)
			);
			return new WP_Error(
				'interface_update_error',
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to update module interface: %s', 'supercharger' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Get module fields structure only
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_module_fields( WP_REST_Request $request ) {
		$slug = $request->get_param( 'slug' );

		if ( ! $slug ) {
			return new WP_Error(
				'missing_slug',
				__( 'Module slug is required.', 'supercharger' ),
				array( 'status' => 400 )
			);
		}

		$module = $this->module_registry->get_module_instance( $slug );
		if ( ! $module ) {
			return new WP_Error(
				'module_not_found',
				__( 'Module not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $module->has_settings() ) {
			return new WP_Error(
				'no_settings',
				__( 'Module has no settings.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		try {
			$fields_data = $this->interface_manager->load_config( 'module', $slug, $module->get_path() );

			return new WP_REST_Response(
				array(
					'success' => true,
					'data'    => array(
						'fields' => $fields_data['fields'] ?? array(),
						'tabs'   => $fields_data['tabs'] ?? array(),
					),
					'message' => __( 'Module fields loaded successfully.', 'supercharger' ),
				),
				200
			);
		} catch ( \Exception $e ) {
			return new WP_Error(
				'fields_load_error',
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to load module fields: %s', 'supercharger' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		}
	}
}
