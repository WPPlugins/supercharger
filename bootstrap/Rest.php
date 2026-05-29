<?php
/**
 * REST API management class for Supercharger
 *
 * @package Supercharger\Bootstrap
 */

declare(strict_types=1);

namespace Supercharger\Bootstrap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Supercharger\Core\Rest\Controllers\Indexing_Controller;
use Supercharger\Core\Rest\Controllers\Modules_Controller;
use Supercharger\Core\Rest\Controllers\Settings_Controller;
use Supercharger\Core\Rest\Controllers\Config_Controller;
use Supercharger\Core\Rest\Controllers\AI_Stats_Controller;
use Supercharger\Core\Rest\Controllers\Stats_Controller;
use Supercharger\Core\Rest\Controllers\Module_Interface_Controller;
use Supercharger\Core\Rest\Controllers\Extension_Interface_Controller;
use Supercharger\Core\Rest\Controllers\Logs_Controller;
use Supercharger\Core\Rest\Controllers\Cleanup_Controller;
use Supercharger\Core\Rest\Controllers\Content_Generation_Controller;
use Supercharger\Core\Rest\Controllers\Preview_Controller;
use Supercharger\Core\Rest\Controllers\Post_Status_Controller;
use Supercharger\Core\Managers\Universal_Interface_Manager;
use Supercharger\Bootstrap\Module_Registry;
use Supercharger\Bootstrap\Extension_Registry;
use Supercharger\Core\Database\Options_Store;

/**
 * REST API class for managing plugin endpoints
 */
class Rest {

	/**
	 * API namespace
	 */
	private const NAMESPACE = 'supercharger/v1';

	/**
	 * Singleton instance
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * REST controllers
	 *
	 * @var array
	 */
	private array $controllers = array();

	/**
	 * Private constructor for singleton pattern
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Get singleton instance
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize REST controllers
	 *
	 * @return void
	 */
	private function init_controllers(): void {
		// Initialize dependencies for module/extension interface controllers.
		$interface_manager  = Universal_Interface_Manager::instance();
		$module_registry    = Module_Registry::instance();
		$extension_registry = Extension_Registry::instance();

		$this->controllers = array(
			'settings'            => new Settings_Controller(),
			'config'              => new Config_Controller(),
			'ai-stats'            => new AI_Stats_Controller(),
			'modules'             => new Modules_Controller(),
			'stats'               => new Stats_Controller(),
			'indexing'            => new Indexing_Controller(),
			'logs'                => new Logs_Controller(),
			'cleanup'             => new Cleanup_Controller(),
			'module_interface'    => new Module_Interface_Controller( $module_registry, $interface_manager ),
			'extension_interface' => new Extension_Interface_Controller( $extension_registry, $interface_manager ),
			'content_generation'  => new Content_Generation_Controller(),
			'preview'             => new Preview_Controller(),
			'post_status'         => new Post_Status_Controller(),
		);

		/**
		 * Filters the REST controllers before initialization
		 *
		 * @param array $controllers Array of controller instances
		 */
		$this->controllers = apply_filters( 'supercharger_rest_controllers', $this->controllers );
	}

	/**
	 * Initialize WordPress hooks
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST API routes
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Build controller list lazily so plugins that hook later (e.g. Pro
		// on plugins_loaded:20) can extend `supercharger_rest_controllers`.
		if ( empty( $this->controllers ) ) {
			$this->init_controllers();
		}

		foreach ( $this->controllers as $name => $controller ) {
			if ( method_exists( $controller, 'register_routes' ) ) {
				$controller->register_routes();
			}
		}

		// Register Google Fonts endpoint.
		register_rest_route(
			self::NAMESPACE,
			'/google-fonts',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_google_fonts' ),
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
			)
		);

		/**
		 * Fires when REST API routes are being registered
		 *
		 * @param string $namespace The API namespace
		 * @param Rest $rest_instance The REST instance
		 */
		do_action( 'supercharger_register_rest_routes', self::NAMESPACE, $this );
	}

	/**
	 * Get a specific controller
	 *
	 * @param string $name Controller name.
	 * @return object|null
	 */
	public function get_controller( string $name ): ?object {
		return $this->controllers[ $name ] ?? null;
	}

	/**
	 * Get all controllers
	 *
	 * @return array
	 */
	public function get_controllers(): array {
		return $this->controllers;
	}

	/**
	 * Add a custom controller
	 *
	 * @param string $name Controller name.
	 * @param object $controller Controller instance.
	 * @return void
	 */
	public function add_controller( string $name, object $controller ): void {
		$this->controllers[ $name ] = $controller;
	}

	/**
	 * Remove a controller
	 *
	 * @param string $name Controller name.
	 * @return bool
	 */
	public function remove_controller( string $name ): bool {
		if ( isset( $this->controllers[ $name ] ) ) {
			unset( $this->controllers[ $name ] );
			return true;
		}

		return false;
	}

	/**
	 * Get the API namespace
	 *
	 * @return string
	 */
	public function get_namespace(): string {
		return self::NAMESPACE;
	}

	/**
	 * Check if REST API is available
	 *
	 * @return bool
	 */
	public function is_rest_enabled(): bool {
		return function_exists( 'register_rest_route' ) && get_option( 'permalink_structure' );
	}

	/**
	 * Get REST API base URL
	 *
	 * @return string
	 */
	public function get_api_url(): string {
		return rest_url( self::NAMESPACE );
	}

	/**
	 * Get Google Fonts list
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_google_fonts() {
		$fonts_file = SUPERCHARGER_PLUGIN_DIR . 'assets/webfonts.json';

		if ( ! file_exists( $fonts_file ) ) {
			return new \WP_Error(
				'fonts_not_found',
				__( 'Google Fonts file not found', 'supercharger' ),
				array( 'status' => 404 )
			);
		}

		$fonts_data = wp_json_file_decode( $fonts_file, array( 'associative' => true ) );
		if ( ! is_array( $fonts_data ) ) {
			return new \WP_Error(
				'fonts_parse_error',
				__( 'Could not read Google Fonts data', 'supercharger' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( $fonts_data );
	}

	/**
	 * Log REST API activity
	 *
	 * @param string $message Log message.
	 * @param array  $context Additional context data.
	 * @return void
	 */
	public function log( string $message, array $context = array() ): void {
		if ( function_exists( 'supercharger_log' ) ) {
			supercharger_log( sprintf( 'REST API: %s', $message ), $context );
		}
	}
}
