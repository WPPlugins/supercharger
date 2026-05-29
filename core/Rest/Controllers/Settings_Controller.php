<?php
/**
 * Plugin Settings REST controller
 *
 * @package Supercharger\Core\Rest\Controllers
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Bootstrap\Settings;
use Supercharger\Core\Rest\Abstract_Controller;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for plugin settings management
 */
class Settings_Controller extends Abstract_Controller {

	/**
	 * Route prefix for this controller
	 *
	 * @var string
	 */
	protected string $route_prefix = 'settings';

	/**
	 * Register routes for this controller
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Main settings endpoints.
		$this->register_route(
			'',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
				),
			)
		);

		// Custom field renderer endpoint.
		$this->register_route(
			'/render-custom-field',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'render_custom_field' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'module_slug' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'field_key'   => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'callback'    => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Export settings endpoint.
		$this->register_route(
			'/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export_settings' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);

		// Import settings endpoint.
		$this->register_route(
			'/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'import_settings' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
				'args'                => array(
					'settings' => array(
						'required' => true,
						'type'     => 'object',
					),
				),
			)
		);
	}

	/**
	 * Get settings endpoint
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_settings( WP_REST_Request $request ): WP_REST_Response {
		try {
			$settings_instance = Settings::instance();

			// Get field definitions for frontend.
			$fields = $settings_instance->get_fields();

			// Get current settings values.
			$values = $settings_instance->get_all_settings();

			$response_data = array(
				'fields' => $fields,
				'values' => $values,
			);

			supercharger_log_system(
				'Loaded settings',
				'settings',
				null,
				'get'
			);

			return $this->success_response( $response_data );
		} catch ( \Exception $e ) {

			supercharger_log_error(
				'Failed to retrieve settings',
				'settings',
				null,
				'get',
				array( 'exception' => $e->getMessage() )
			);

			return $this->server_error_response( __( 'Failed to retrieve settings.', 'supercharger' ), $e );
		}
	}

	/**
	 * Update settings endpoint
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function update_settings( WP_REST_Request $request ): WP_REST_Response {
		$new_settings = $this->validate_json_request( $request );

		if ( $new_settings instanceof WP_REST_Response ) {
			return $new_settings; // Validation error.
		}

		try {
			$settings_instance = Settings::instance();

			// Update settings.
			$success = $settings_instance->update_settings( $new_settings );

			// Check for validation errors first, regardless of success status.
			$validation_errors = $settings_instance->get_validation_errors();
			$updated_settings  = $settings_instance->get_all_settings();

			if ( ! empty( $validation_errors ) ) {
				// Partial save with validation issues. Compute actually saved keys: requested minus errored.
				$saved_keys = array_values( array_diff( array_keys( $new_settings ), array_keys( $validation_errors ) ) );

				supercharger_log_notice(
					'Settings partially saved with validation warnings',
					'settings',
					null,
					'update',
					array(
						'errors_count' => count( $validation_errors ),
						'error_keys'   => array_keys( $validation_errors ),
						'saved_keys'   => $saved_keys,
					)
				);

				// Fire hook even for partial saves.
				if ( ! empty( $saved_keys ) ) {
					do_action( 'supercharger_settings_saved', $new_settings, $updated_settings );
				}

				return $this->success_response(
					array(
						'values'            => $updated_settings,
						'validation_errors' => $validation_errors,
					),
					__( 'Settings partially saved with validation warnings.', 'supercharger' )
				);
			}

			if ( $success ) {
				// Successful save.
				supercharger_log_success(
					'Settings updated successfully',
					'settings',
					null,
					'update',
					array(
						'saved_keys' => array_keys( $new_settings ),
						'total'      => count( $new_settings ),
					)
				);

				// Fire hook for other components to react to settings changes.
				do_action( 'supercharger_settings_saved', $new_settings, $updated_settings );

				return $this->success_response(
					$updated_settings,
					__( 'Settings updated successfully.', 'supercharger' )
				);
			}

			// Failed to update without specific validation errors.
			supercharger_log_error(
				'Failed to update settings',
				'settings',
				null,
				'update',
				array(
					'saved_keys' => array_keys( $new_settings ),
				)
			);
			return $this->error_response( __( 'Failed to update settings.', 'supercharger' ), 500 );

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Internal error occurred while updating settings',
				'settings',
				null,
				'update',
				array(
					'exception' => $e->getMessage(),
				)
			);
			return $this->server_error_response( __( 'Internal error occurred.', 'supercharger' ), $e );
		}
	}

	/**
	 * Render custom field endpoint
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function render_custom_field( WP_REST_Request $request ): WP_REST_Response {
		$module_slug = $request->get_param( 'module_slug' );
		$field_key   = $request->get_param( 'field_key' );
		$callback    = $request->get_param( 'callback' );

		try {
			// Get module instance.
			$module_registry = \Supercharger\Bootstrap\Module_Registry::instance();
			$module          = $module_registry->get_module_instance( $module_slug );

			if ( ! $module ) {
				return $this->error_response( __( 'Module not found.', 'supercharger' ), 404 );
			}

			// Check if callback method exists.
			if ( ! method_exists( $module, $callback ) ) {
				return $this->error_response( __( 'Callback method not found.', 'supercharger' ), 400 );
			}

			// Call the callback method and get rendered HTML.
			$rendered_html = call_user_func( array( $module, $callback ) );

			if ( ! is_string( $rendered_html ) ) {
				return $this->error_response( __( 'Invalid callback response.', 'supercharger' ), 500 );
			}

			supercharger_log_info(
				"Rendered custom field '{$field_key}' for module '{$module_slug}'",
				'settings',
				$module_slug,
				'render_custom_field'
			);

			return $this->success_response(
				array(
					'html'      => $rendered_html,
					'field_key' => $field_key,
					'module'    => $module_slug,
					'callback'  => $callback,
				)
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				"Failed to render custom field '{$field_key}' for module '{$module_slug}'",
				'settings',
				$module_slug,
				'render_custom_field',
				array( 'exception' => $e->getMessage() )
			);

			return $this->server_error_response( __( 'Failed to render custom field.', 'supercharger' ), $e );
		}
	}

	/**
	 * Export settings endpoint
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function export_settings( WP_REST_Request $request ): WP_REST_Response {
		try {
			$options_store = supercharger_plugin()->options();

			$settings_data = $options_store->get_options_by_type( 'settings' );

			$modules_data = $this->get_all_module_configurations();

			$export_data = array(
				'version'     => SUPERCHARGER_VERSION,
				'exported_at' => current_time( 'c' ),
				'export_type' => 'full',
				'settings'    => $settings_data,
				'modules'     => $modules_data,
			);

			supercharger_log_system(
				'Settings exported successfully',
				'settings',
				null,
				'export',
				array(
					'settings_count' => count( $settings_data ),
					'modules_count'  => count( $modules_data ),
				)
			);

			return $this->success_response(
				$export_data,
				__( 'Settings exported successfully.', 'supercharger' )
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to export settings',
				'settings',
				null,
				'export',
				array( 'exception' => $e->getMessage() )
			);

			return $this->server_error_response( __( 'Failed to export settings.', 'supercharger' ), $e );
		}
	}

	/**
	 * Import settings endpoint
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function import_settings( WP_REST_Request $request ): WP_REST_Response {
		$import_data = $this->validate_json_request( $request );

		if ( $import_data instanceof WP_REST_Response ) {
			return $import_data; // Validation error.
		}

		// Validate import structure.
		if ( ! isset( $import_data['settings'] ) && ! isset( $import_data['modules'] ) ) {
			return $this->error_response( __( 'Invalid import data structure. Must contain settings or modules data.', 'supercharger' ), 400 );
		}

		try {
			$options_store  = supercharger_plugin()->options();
			$imported_count = 0;
			$failed_count   = 0;
			$errors         = array();

			// Import settings.
			if ( isset( $import_data['settings'] ) && is_array( $import_data['settings'] ) ) {
				foreach ( $import_data['settings'] as $key => $value ) {
					try {
						if ( $options_store->update_option( 'settings', $key, $value ) ) {
							++$imported_count;
						} else {
							++$failed_count;
							$errors[] = "Failed to import setting: {$key}";
						}
					} catch ( \Exception $e ) {
						++$failed_count;
						$errors[] = "Error importing setting '{$key}': " . $e->getMessage();
					}
				}
			}

			// Import module configurations (grouped by module slug).
			if ( isset( $import_data['modules'] ) && is_array( $import_data['modules'] ) ) {
				foreach ( $import_data['modules'] as $module_slug => $module_settings ) {
					if ( ! is_array( $module_settings ) ) {
						continue;
					}
					foreach ( $module_settings as $key => $value ) {
						try {
							if ( $options_store->update_option( 'module', $key, $value, $module_slug ) ) {
								++$imported_count;
							} else {
								++$failed_count;
								$errors[] = "Failed to import module setting '{$module_slug}.{$key}'";
							}
						} catch ( \Exception $e ) {
							++$failed_count;
							$errors[] = "Error importing module setting '{$module_slug}.{$key}': " . $e->getMessage();
						}
					}
				}
			}

			$response_data = array(
				'imported_count' => $imported_count,
				'failed_count'   => $failed_count,
				'errors'         => $errors,
			);

			if ( $failed_count > 0 ) {
				supercharger_log_notice(
					'Settings imported with some failures',
					'settings',
					null,
					'import',
					$response_data
				);

				return $this->success_response(
					$response_data,
					sprintf(
						/* translators: %d: number of failures */
						__( 'Settings imported with %d failures. Check errors for details.', 'supercharger' ),
						$failed_count
					)
				);
			}

			supercharger_log_success(
				'Settings imported successfully',
				'settings',
				null,
				'import',
				$response_data
			);

			return $this->success_response(
				$response_data,
				__( 'Settings imported successfully.', 'supercharger' )
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to import settings',
				'settings',
				null,
				'import',
				array( 'exception' => $e->getMessage() )
			);

			return $this->server_error_response( __( 'Failed to import settings.', 'supercharger' ), $e );
		}
	}

	/**
	 * Get all module configurations from database
	 *
	 * @return array Array of all module configurations grouped by module slug.
	 */
	private function get_all_module_configurations(): array {
		$options_store = supercharger_plugin()->options();

		$table_name = supercharger_schema()->get_options_table_name();

		// Get all unique module filters from type 'module'.
		$module_slugs = supercharger_db()->wpdb()->get_col(
			"SELECT DISTINCT option_filter FROM {$table_name} WHERE option_type = 'module'"
		);

		$all_modules = array();

		foreach ( $module_slugs as $module_slug ) {
			$module_options = $options_store->get_options_by_type( 'module', $module_slug );

			$all_modules[ $module_slug ] = $module_options;
		}

		return $all_modules;
	}
}
