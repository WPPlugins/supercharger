<?php
/**
 * PSR-4 Autoloader for Supercharger
 *
 * @package Supercharger\Bootstrap
 */

declare(strict_types=1);

namespace Supercharger\Bootstrap;

/**
 * PSR-4 Autoloader class
 */
class Autoloader {

	/**
	 * Namespace prefix
	 */
	private const NAMESPACE_PREFIX = 'Supercharger\\';

	/**
	 * Base directory for the namespace prefix
	 */
	private const BASE_DIR = SUPERCHARGER_PLUGIN_DIR;

	/**
	 * Class map for faster loading of core classes
	 *
	 * @var array<string, string>
	 */
	private static array $class_map = array();

	/**
	 * Whether the autoloader is registered.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Register the autoloader
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}

		spl_autoload_register( array( self::class, 'load_class' ), true, true );
		self::$registered = true;

		// Build class map for better performance.
		self::build_class_map();
	}

	/**
	 * Unregister the autoloader
	 *
	 * @return void
	 */
	public static function unregister(): void {
		if ( ! self::$registered ) {
			return;
		}

		spl_autoload_unregister( array( self::class, 'load_class' ) );
		self::$registered = false;
	}

	/**
	 * Load a class file.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load_class( string $class_name ): void {
		// Check if class uses our namespace prefix.
		if ( strpos( $class_name, self::NAMESPACE_PREFIX ) !== 0 ) {
			return;
		}

		// Check class map first for faster loading.
		if ( isset( self::$class_map[ $class_name ] ) ) {
			$file = self::$class_map[ $class_name ];
			if ( file_exists( $file ) && is_readable( $file ) ) {
				require_once $file;
				return;
			}
		}

		// Remove namespace prefix (fixed typo in substr usage).
		$relative_class = substr( $class_name, strlen( self::NAMESPACE_PREFIX ) );
		$file_path      = str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class );
		$parts          = explode( DIRECTORY_SEPARATOR, $file_path );
		$base_path      = self::BASE_DIR;

		if ( ! empty( $parts[0] ) ) {
			switch ( $parts[0] ) {
				case 'Bootstrap':
					$base_path .= 'bootstrap' . DIRECTORY_SEPARATOR;
					array_shift( $parts );
					break;
				case 'Core':
					$base_path .= 'core' . DIRECTORY_SEPARATOR;
					array_shift( $parts );
					break;
				case 'Modules':
					$base_path .= 'modules' . DIRECTORY_SEPARATOR;
					array_shift( $parts );
					break;
				case 'Extensions':
					$base_path .= 'extensions' . DIRECTORY_SEPARATOR;
					array_shift( $parts );
					break;
				default:
					break;
			}
		}

		$file = $base_path . implode( DIRECTORY_SEPARATOR, $parts ) . '.php';

		if ( file_exists( $file ) && is_readable( $file ) ) { // Fail-soft: skip unreadable.
			require_once $file;
			self::$class_map[ $class_name ] = $file;
		}
	}

	/**
	 * Build class map for core classes
	 *
	 * @return void
	 */
	private static function build_class_map(): void {
		// Core bootstrap classes.
		$bootstrap_classes = array(
			'Supercharger\\Bootstrap\\Plugin'             => 'bootstrap/Plugin.php',
			'Supercharger\\Bootstrap\\Settings'           => 'bootstrap/Settings.php',
			'Supercharger\\Bootstrap\\Module_Registry'    => 'bootstrap/Module_Registry.php',
			'Supercharger\\Bootstrap\\Extension_Registry' => 'bootstrap/Extension_Registry.php',
			'Supercharger\\Bootstrap\\Rest'               => 'bootstrap/Rest.php',
			'Supercharger\\Bootstrap\\Admin'              => 'bootstrap/Admin.php',
			'Supercharger\\Bootstrap\\Assets_Manager'     => 'bootstrap/Assets_Manager.php',
		);

		// Core utility classes.
		$core_classes = array(
			'Supercharger\\Core\\Database\\Database'         => 'core/Database/Database.php',
			'Supercharger\\Core\\Database\\Schema'           => 'core/Database/Schema.php',
			'Supercharger\\Core\\Database\\Vector_Store'     => 'core/Database/Vector_Store.php',
			'Supercharger\\Core\\Database\\Options_Store'    => 'core/Database/Options_Store.php',
			'Supercharger\\Core\\Database\\Cache_Store'      => 'core/Database/Cache_Store.php',
			'Supercharger\\Core\\Database\\Statistics_Store' => 'core/Database/Statistics_Store.php',
			'Supercharger\\Core\\Indexing\\Indexing'         => 'core/Indexing/Indexing.php',
			'Supercharger\\Core\\Indexing\\Content_Processor' => 'core/Indexing/Content_Processor.php',
			'Supercharger\\Core\\Logging\\Logger'            => 'core/Logging/Logger.php',
			'Supercharger\\Core\\Logging\\Log_Repository'    => 'core/Logging/Log_Repository.php',
			'Supercharger\\Core\\Managers\\Cache_Manager'    => 'core/Managers/Cache_Manager.php',
			'Supercharger\\Core\\Managers\\Cleanup_Manager'  => 'core/Managers/Cleanup_Manager.php',
			'Supercharger\\Core\\Utils\\Activity_Logger'     => 'core/Utils/Activity_Logger.php',
			'Supercharger\\Core\\Utils\\Color_Utils'         => 'core/Utils/Color_Utils.php',
			'Supercharger\\Core\\Admin\\Post_Column_Manager'  => 'core/Admin/Post_Column_Manager.php',
			'Supercharger\\Core\\Admin\\Post_Status_Provider' => 'core/Admin/Post_Status_Provider.php',
			'Supercharger\\Core\\Admin\\Editor_Assets'        => 'core/Admin/Editor_Assets.php',
			'Supercharger\\Core\\Abstracts\\Abstract_Module'  => 'core/Abstracts/Abstract_Module.php',
		);

		// REST API controllers.
		$rest_classes = array(
			'Supercharger\\Core\\Rest\\Abstract_Controller'              => 'core/Rest/Abstract_Controller.php',
			'Supercharger\\Core\\Rest\\Controllers\\Settings_Controller' => 'core/Rest/Controllers/Settings_Controller.php',
			'Supercharger\\Core\\Rest\\Controllers\\Config_Controller'   => 'core/Rest/Controllers/Config_Controller.php',
			'Supercharger\\Core\\Rest\\Controllers\\AI_Stats_Controller' => 'core/Rest/Controllers/AI_Stats_Controller.php',
			'Supercharger\\Core\\Rest\\Controllers\\Modules_Controller'  => 'core/Rest/Controllers/Modules_Controller.php',
			'Supercharger\\Core\\Rest\\Controllers\\Stats_Controller'    => 'core/Rest/Controllers/Stats_Controller.php',
			'Supercharger\\Core\\Rest\\Controllers\\Indexing_Controller' => 'core/Rest/Controllers/Indexing_Controller.php',
			'Supercharger\\Core\\Rest\\Controllers\\Post_Status_Controller' => 'core/Rest/Controllers/Post_Status_Controller.php',
		);

		// Merge all classes.
		$all_classes = array_merge( $bootstrap_classes, $core_classes, $rest_classes );

		// Build full paths.
		foreach ( $all_classes as $class => $relative_path ) {
			$full_path = self::BASE_DIR . $relative_path;
			if ( file_exists( $full_path ) ) {
				self::$class_map[ $class ] = $full_path;
			}
		}
	}

	/**
	 * Get all registered classes in the class map
	 *
	 * @return array<string, string>
	 */
	public static function get_class_map(): array {
		return self::$class_map;
	}
}
