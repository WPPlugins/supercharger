<?php

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Core\Rest\Abstract_Controller;
use Supercharger\Bootstrap\Extension_Registry;
use Supercharger\Core\Managers\Universal_Interface_Manager;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * REST API controller for extension interface
 *
 * @package Supercharger\Core\Rest\Controllers
 */
class Extension_Interface_Controller extends Abstract_Controller {
	/**
	 * Extension registry instance
	 *
	 * @var Extension_Registry
	 */
	private Extension_Registry $extension_registry;

	/**
	 * Universal interface manager instance
	 *
	 * @var Universal_Interface_Manager
	 */
	private Universal_Interface_Manager $interface_manager;

	/**
	 * Constructor
	 *
	 * @param Extension_Registry          $extension_registry Extension registry instance.
	 * @param Universal_Interface_Manager $interface_manager  Interface manager instance.
	 */
	public function __construct( Extension_Registry $extension_registry, Universal_Interface_Manager $interface_manager ) {
		$this->extension_registry = $extension_registry;
		$this->interface_manager  = $interface_manager;
	}

	/**
	 * Register REST routes
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/extensions/(?P<slug>[a-zA-Z0-9_-]+)/interface',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_extension_interface' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/extensions/(?P<slug>[a-zA-Z0-9_-]+)/interface',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_extension_interface' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/extensions/(?P<slug>[a-zA-Z0-9_-]+)/interface/fields',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_extension_fields' ),
					'permission_callback' => array( $this, 'check_admin_permissions' ),
				),
			)
		);
	}

	/**
	 * Get extension interface and structure
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_extension_interface( WP_REST_Request $request ) {
		$slug = $request->get_param( 'slug' );

		if ( ! $slug ) {
			return new WP_Error(
				'missing_slug',
				__( 'Extension slug is required.', 'supercharger' ),
				array( 'status' => 400 )
			);
		}

		$extension = $this->extension_registry->get_extension_instance( $slug );
		if ( ! $extension ) {
			return new WP_Error(
				'extension_not_found',
				__( 'Extension not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $extension->has_settings() ) {
			return new WP_Error(
				'no_settings',
				__( 'Extension has no settings.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		try {
			$fields_data = $this->interface_manager->load_config( 'extension', $slug, $extension->get_path() );
			$settings    = $this->interface_manager->get_all_settings( 'extension', $slug, $fields_data );

			return new WP_REST_Response(
				array(
					'success' => true,
					'data'    => array(
						'fields'    => $fields_data['fields'] ?? array(),
						'tabs'      => $fields_data['tabs'] ?? array(),
						'settings'  => $settings,
						'extension' => array(
							'slug'        => $slug,
							'name'        => $extension->get_title(),
							'description' => $extension->get_description(),
							'enabled'     => $this->extension_registry->is_extension_enabled( $slug ),
						),
					),
					'message' => __( 'Extension interface loaded successfully.', 'supercharger' ),
				),
				200
			);
		} catch ( \Exception $e ) {
			return new WP_Error(
				'settings_load_error',
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to load extension interface: %s', 'supercharger' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Update extension interface
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_extension_interface( WP_REST_Request $request ) {
		$slug     = $request->get_param( 'slug' );
		$settings = $request->get_json_params();

		if ( ! $slug ) {
			return new WP_Error(
				'missing_slug',
				__( 'Extension slug is required.', 'supercharger' ),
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

		$extension = $this->extension_registry->get_extension_instance( $slug );
		if ( ! $extension ) {
			return new WP_Error(
				'extension_not_found',
				__( 'Extension not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $extension->has_settings() ) {
			return new WP_Error(
				'no_settings',
				__( 'Extension has no settings.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		try {
			$fields_data = $this->interface_manager->load_config( 'extension', $slug, $extension->get_path() );
			$result      = $this->interface_manager->update_settings( 'extension', $slug, $fields_data, $settings );

			if ( $result['success'] ) {
				return new WP_REST_Response(
					array(
						'success' => true,
						'data'    => array(
							'settings' => $result['settings'],
						),
						'message' => __( 'Extension interface updated successfully.', 'supercharger' ),
					),
					200
				);
			} else {
				return new WP_REST_Response(
					array(
						'success' => false,
						'data'    => array(
							'errors' => $result['errors'],
						),
						'message' => __( 'Settings validation failed.', 'supercharger' ),
					),
					400
				);
			}
		} catch ( \Exception $e ) {
			return new WP_Error(
				'settings_update_error',
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to update extension interface: %s', 'supercharger' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		}
	}

	/**
	 * Get extension fields structure only
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_extension_fields( WP_REST_Request $request ) {
		$slug = $request->get_param( 'slug' );

		if ( ! $slug ) {
			return new WP_Error(
				'missing_slug',
				__( 'Extension slug is required.', 'supercharger' ),
				array( 'status' => 400 )
			);
		}

		$extension = $this->extension_registry->get_extension_instance( $slug );
		if ( ! $extension ) {
			return new WP_Error(
				'extension_not_found',
				__( 'Extension not found.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		if ( ! $extension->has_settings() ) {
			return new WP_Error(
				'no_settings',
				__( 'Extension has no settings.', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		try {
			$fields_data = $this->interface_manager->load_config( 'extension', $slug, $extension->get_path() );

			return new WP_REST_Response(
				array(
					'success' => true,
					'data'    => array(
						'fields' => $fields_data['fields'] ?? array(),
						'tabs'   => $fields_data['tabs'] ?? array(),
					),
					'message' => __( 'Extension fields loaded successfully.', 'supercharger' ),
				),
				200
			);
		} catch ( \Exception $e ) {
			return new WP_Error(
				'fields_load_error',
				sprintf(
					/* translators: %s: Error message */
					__( 'Failed to load extension fields: %s', 'supercharger' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		}
	}
}
