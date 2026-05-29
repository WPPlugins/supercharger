<?php
/**
 * Extension Registry for Supercharger
 *
 * @package Supercharger\Bootstrap
 */

declare(strict_types=1);

namespace Supercharger\Bootstrap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Supercharger\Core\Interfaces\Extension_Interface;

/**
 * Extension Registry class for auto-discovering and managing extensions
 */
class Extension_Registry {

	/**
	 * Cache key for extension list
	 */
	private const CACHE_KEY = 'supercharger_extensions_cache';

	/**
	 * Cache expiration time (1 hour)
	 */
	private const CACHE_EXPIRATION = HOUR_IN_SECONDS;

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Cached extensions list
	 *
	 * @var array<string, Extension_Interface>|null
	 */
	private ?array $extensions = null;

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
	 * Initialize WordPress hooks
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'init', array( $this, 'load_extensions' ), 15 ); // After modules load.
		add_action( 'supercharger_clear_cache', array( $this, 'clear_cache' ) );
	}

	/**
	 * Get all registered extensions
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_extensions(): array {
		$extension_instances = $this->get_extension_instances();
		$extensions_data     = array();

		foreach ( $extension_instances as $slug => $extension ) {
			$extensions_data[ $slug ] = array(
				'slug'        => $extension->get_slug(),
				'title'       => $extension->get_title(),
				'description' => $extension->get_description(),
				'version'     => $extension->get_version(),
				'license'     => $extension->get_required_license(),
				'icon'        => $extension->get_icon(),
				'category'    => $extension->get_category(),
				'standalone'  => $extension->is_standalone(),
				'enabled'     => $this->is_extension_enabled( $slug ),
				'path'        => SUPERCHARGER_PLUGIN_DIR . 'extensions/' . $slug,
			);
		}

		return $extensions_data;
	}

	/**
	 * Get extension instances
	 *
	 * @return array<string, Extension_Interface>
	 */
	public function get_extension_instances(): array {
		if ( null === $this->extensions ) {
			$this->extensions = $this->discover_and_register_extensions();
		}

		return $this->extensions;
	}

	/**
	 * Load and initialize active extensions
	 *
	 * @return void
	 */
	public function load_extensions(): void {
		$extension_instances = $this->get_extension_instances();

		foreach ( $extension_instances as $extension ) {
			if ( $this->is_extension_enabled( $extension->get_slug() ) ) {
				$extension->register_hooks();
			}
		}

		/**
		 * Fires when extensions are being loaded.
		 *
		 * @param array<string, Extension_Interface> $extensions Extension instances.
		 * @param Extension_Registry                 $registry   Extension registry instance.
		 */
		do_action( 'supercharger_extensions_loading', $extension_instances, $this );
	}

	/**
	 * Check if extension is enabled.
	 *
	 * @param string $slug Extension slug.
	 * @return bool
	 */
	public function is_extension_enabled( string $slug ): bool {
		$extension_instance = $this->get_extension_instance( $slug );

		if ( ! $extension_instance ) {
			return false;
		}

		// If standalone extension, it's always enabled.
		if ( $extension_instance->is_standalone() ) {
			return true;
		}

		// Check if extension is attached to any active module.
		return $this->is_extension_attached_to_active_module( $slug );
	}

	/**
	 * Check if extension is attached to any active module.
	 *
	 * @param string $extension_slug Extension slug.
	 * @return bool
	 */
	private function is_extension_attached_to_active_module( string $extension_slug ): bool {
		$module_registry = Module_Registry::instance();
		$modules         = $module_registry->get_module_instances();

		foreach ( $modules as $module ) {
			if ( ! $module->is_enabled() ) {
				continue;
			}

			$dependencies = $module->get_dependencies();
			if ( in_array( $extension_slug, $dependencies, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Discover and register extensions
	 *
	 * @return array<string, Extension_Interface>
	 */
	private function discover_and_register_extensions(): array {
		$extensions     = array();
		$extensions_dir = SUPERCHARGER_PLUGIN_DIR . 'extensions';

		if ( ! is_dir( $extensions_dir ) ) {
			return $extensions;
		}

		$directories = glob( $extensions_dir . '/*', GLOB_ONLYDIR );

		if ( false === $directories ) {
			return $extensions;
		}

		foreach ( $directories as $extension_dir ) {
			$extension_php = $extension_dir . '/extension.php';

			if ( ! file_exists( $extension_php ) ) {
				continue;
			}

			$extension_instance = $this->load_extension_php( $extension_php );

			if ( null === $extension_instance ) {
				continue;
			}

			$extension_slug                = basename( $extension_dir );
			$extensions[ $extension_slug ] = $extension_instance;
		}

		return $extensions;
	}

	/**
	 * Load extension.php file and return extension instance.
	 *
	 * @param string $extension_php Path to extension.php file.
	 * @return Extension_Interface|null
	 */
	private function load_extension_php( string $extension_php ): ?Extension_Interface {
		try {
			$extension_instance = include $extension_php;

			if ( ! $extension_instance instanceof Extension_Interface ) {
				supercharger_log_error( "Extension file {$extension_php} did not return an Extension_Interface instance" );
				return null;
			}

			return $extension_instance;
		} catch ( \Throwable $e ) {
			supercharger_log_error( "Error loading extension from {$extension_php}: " . $e->getMessage() );
			return null;
		}
	}

	/**
	 * Clear the extensions cache
	 *
	 * @return void
	 */
	public function clear_cache(): void {
		delete_site_transient( self::CACHE_KEY );
		$this->extensions = null;
	}

	/**
	 * Get a specific extension by slug
	 *
	 * @param string $slug Extension slug.
	 * @return array<string, mixed>|null
	 */
	public function get_extension( string $slug ): ?array {
		$extensions = $this->get_extensions();
		return $extensions[ $slug ] ?? null;
	}

	/**
	 * Get a specific extension instance by slug.
	 *
	 * @param string $slug Extension slug.
	 * @return Extension_Interface|null
	 */
	public function get_extension_instance( string $slug ): ?Extension_Interface {
		$extension_instances = $this->get_extension_instances();
		return $extension_instances[ $slug ] ?? null;
	}

	/**
	 * Check if an extension exists.
	 *
	 * @param string $slug Extension slug.
	 * @return bool
	 */
	public function extension_exists( string $slug ): bool {
		return $this->get_extension( $slug ) !== null;
	}
}
