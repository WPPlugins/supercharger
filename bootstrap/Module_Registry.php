<?php
/**
 * Module Registry for Supercharger
 *
 * @package Supercharger\Bootstrap
 */

declare(strict_types=1);

namespace Supercharger\Bootstrap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Supercharger\Core\Interfaces\Module_Interface;

/**
 * Module Registry class for auto-discovering and managing modules
 */
class Module_Registry {

	/**
	 * Cache key for module list
	 */
	private const CACHE_KEY = 'supercharger_modules_cache';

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
	 * Cached modules list
	 *
	 * @var array<string, Module_Interface>|null
	 */
	private ?array $modules = null;

	/**
	 * Directories to scan for module.php files.
	 *
	 * Populated lazily on first scan with the base plugin's modules dir.
	 * Other plugins (e.g. Supercharger Pro) extend this via register_directory().
	 *
	 * @var array<int, string>
	 */
	private array $directories = array();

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
		add_action( 'init', array( $this, 'load_modules' ) );
		add_action( 'supercharger_clear_cache', array( $this, 'clear_cache' ) );
	}

	/**
	 * Register an additional directory to scan for module.php files.
	 *
	 * Pro plugin (or any other extension) calls this before modules are
	 * discovered to add `pro/modules` to the list of scanned roots.
	 *
	 * @param string $directory Absolute path to a directory containing
	 *                          per-module folders.
	 * @return void
	 */
	public function register_directory( string $directory ): void {
		$normalized = rtrim( $directory, '/\\' );

		if ( '' === $normalized || in_array( $normalized, $this->directories, true ) ) {
			return;
		}

		$this->directories[] = $normalized;

		// If modules were already discovered, force a re-scan on next access.
		$this->modules = null;
	}

	/**
	 * Get all registered modules
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_modules(): array {
		$module_instances = $this->get_module_instances();
		$modules_data     = array();

		foreach ( $module_instances as $slug => $module ) {
			$modules_data[ $slug ] = array(
				'slug'               => $module->get_slug(),
				'title'              => $module->get_title(),
				'description'        => $module->get_description(),
				'version'            => $module->get_version(),
				'license'            => $module->get_required_license(),
				'enabled'            => $module->is_enabled(),
				'enabled_by_default' => $module->is_enabled_by_default(),
				'entry_front'        => $module->get_entry_front(),
				'entry_admin'        => $module->get_entry_admin(),
				'rest_namespace'     => $module->get_rest_namespace(),
				'category'           => $module->get_category(),
				'icon'               => $module->get_icon(),
				'docs_url'           => $module->get_docs_url(),
				'dependencies'       => $module->get_dependencies(),
				'badge'              => $module->get_badge(),
				'path'               => $module->get_path(),
			);
		}

		return $modules_data;
	}

	/**
	 * Get module instances
	 *
	 * @return array<string, Module_Interface>
	 */
	public function get_module_instances(): array {
		if ( null === $this->modules ) {
			$this->modules = $this->discover_and_register_php_modules();
		}

		return $this->modules;
	}

	/**
	 * Get enabled module instances (with valid license).
	 *
	 * @return array<string, Module_Interface>
	 */
	public function get_enabled_modules(): array {
		return array_filter(
			$this->get_module_instances(),
			fn( Module_Interface $module ) => $module->is_enabled() && $module->has_required_license()
		);
	}

	/**
	 * Load and initialize active modules
	 *
	 * @return void
	 */
	public function load_modules(): void {
		$module_instances = $this->get_module_instances();

		foreach ( $module_instances as $module ) {
			if ( $module->is_enabled() && $module->has_required_license() ) {
				$module->register_hooks();

				// Register cache invalidation hook for modules that use caching.
				if ( method_exists( $module, 'uses_caching' ) && $module->uses_caching() ) {
					add_action( 'save_post', array( $module, 'invalidate_cache_on_post_save' ), 20 );
				}
			}
		}

		// Register Gutenberg blocks for all enabled modules.
		$this->register_module_blocks();

		/**
		 * Fires when modules are being loaded
		 *
		 * @param array<string, Module_Interface> $modules Module instances
		 * @param Module_Registry $registry Module registry instance
		 */
		do_action( 'supercharger_modules_loading', $module_instances, $this );
	}

	/**
	 * Register Gutenberg blocks for all enabled modules.
	 *
	 * @return void
	 */
	public function register_module_blocks(): void {
		foreach ( $this->get_enabled_modules() as $module ) {
			if ( method_exists( $module, 'register_blocks' ) ) {
				$module->register_blocks();
			}
		}
	}

	/**
	 * Discover and register PHP modules across every registered directory.
	 *
	 * @return array<string, Module_Interface>
	 */
	private function discover_and_register_php_modules(): array {
		$modules = array();
		$roots   = $this->get_module_roots();

		foreach ( $roots as $modules_dir ) {
			if ( ! is_dir( $modules_dir ) ) {
				continue;
			}

			$directories = glob( $modules_dir . '/*', GLOB_ONLYDIR );

			if ( false === $directories ) {
				continue;
			}

			foreach ( $directories as $module_dir ) {
				$module_php = $module_dir . '/module.php';

				if ( ! file_exists( $module_php ) ) {
					continue;
				}

				$module_slug = basename( $module_dir );

				// First registered directory wins for a given slug.
				if ( isset( $modules[ $module_slug ] ) ) {
					continue;
				}

				$module_instance = $this->load_module_php( $module_php );

				if ( null === $module_instance ) {
					continue;
				}

				$modules[ $module_slug ] = $module_instance;
			}
		}

		return $modules;
	}

	/**
	 * List of root directories to scan for modules.
	 *
	 * The base plugin's `modules/` directory is always included; additional
	 * roots added via register_directory() come after it.
	 *
	 * @return array<int, string>
	 */
	private function get_module_roots(): array {
		$roots = array( SUPERCHARGER_PLUGIN_DIR . 'modules' );

		foreach ( $this->directories as $directory ) {
			if ( ! in_array( $directory, $roots, true ) ) {
				$roots[] = $directory;
			}
		}

		return $roots;
	}

	/**
	 * Load module.php file and return module instance.
	 *
	 * @param string $module_php Path to module.php file.
	 * @return Module_Interface|null
	 */
	private function load_module_php( string $module_php ): ?Module_Interface {
		try {
			$module_instance = include $module_php;

			if ( ! $module_instance instanceof Module_Interface ) {
				supercharger_log_error( "Module file {$module_php} did not return a Module_Interface instance" );
				return null;
			}

			return $module_instance;
		} catch ( \Throwable $e ) {
			supercharger_log_error( "Error loading module from {$module_php}: " . $e->getMessage() );
			return null;
		}
	}

	/**
	 * Clear the modules cache
	 *
	 * @return void
	 */
	public function clear_cache(): void {
		delete_site_transient( self::CACHE_KEY );
		$this->modules = null;
	}

	/**
	 * Get a specific module by slug
	 *
	 * @param string $slug Module slug.
	 * @return array<string, mixed>|null
	 */
	public function get_module( string $slug ): ?array {
		$modules = $this->get_modules();
		return $modules[ $slug ] ?? null;
	}

	/**
	 * Get a specific module instance by slug
	 *
	 * @param string $slug Module slug.
	 * @return Module_Interface|null
	 */
	public function get_module_instance( string $slug ): ?Module_Interface {
		$module_instances = $this->get_module_instances();
		return $module_instances[ $slug ] ?? null;
	}

	/**
	 * Check if a module exists
	 *
	 * @param string $slug Module slug.
	 * @return bool
	 */
	public function module_exists( string $slug ): bool {
		return $this->get_module( $slug ) !== null;
	}

	/**
	 * Enable or disable a module
	 *
	 * @param string $slug Module slug.
	 * @param bool   $enabled Whether to enable the module.
	 * @return bool Success status
	 */
	public function set_module_enabled( string $slug, bool $enabled ): bool {
		$module_instance = $this->get_module_instance( $slug );

		if ( null === $module_instance ) {
			return false;
		}

		$module_instance->set_enabled( $enabled );

		// Clear cache to force reload.
		$this->clear_cache();

		return true;
	}
}
