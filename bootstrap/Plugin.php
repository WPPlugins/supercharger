<?php
/**
 * Main Plugin class for Supercharger
 *
 * @package Supercharger\Bootstrap
 */

declare(strict_types=1);

namespace Supercharger\Bootstrap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Supercharger\Core\Database\Database;
use Supercharger\Core\Database\Options_Store;
use Supercharger\Core\Managers\Cleanup_Manager;
use Supercharger\Core\Indexing\Indexing;
use Supercharger\Core\ContentGeneration\Content_Generator;
use Supercharger\Core\Preview\Preview_Handler;
use Supercharger\Core\Admin\Post_Column_Manager;
use Supercharger\Core\Admin\Editor_Assets;
use Supercharger\Core\Admin\Block_Assets;
use Supercharger\Core\Compatibility\Powerkit_Compatibility;

use Exception;

/**
 * Main Plugin class - singleton pattern for managing plugin lifecycle
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Plugin file path.
	 *
	 * @var string
	 */
	private string $plugin_file;

	/**
	 * Plugin directory path.
	 *
	 * @var string
	 */
	private string $plugin_dir;

	/**
	 * Plugin URL.
	 *
	 * @var string
	 */
	private string $plugin_url;

	/**
	 * Plugin basename.
	 *
	 * @var string
	 */
	private string $plugin_basename;

	/**
	 * Whether the plugin is initialized.
	 *
	 * @var bool
	 */
	private bool $initialized = false;

	/**
	 * Module_Registry instance.
	 *
	 * @var Module_Registry|null
	 */
	private ?Module_Registry $module_registry = null;

	/**
	 * Extension_Registry instance.
	 *
	 * @var Extension_Registry|null
	 */
	private ?Extension_Registry $extension_registry = null;

	/**
	 * Rest instance.
	 *
	 * @var Rest|null
	 */
	private ?Rest $rest = null;

	/**
	 * Admin instance.
	 *
	 * @var Admin|null
	 */
	private ?Admin $admin = null;

	/**
	 * Database instance.
	 *
	 * @var Database|null
	 */
	private ?Database $database = null;

	/**
	 * Cleanup Manager instance.
	 *
	 * @var Cleanup_Manager|null
	 */
	private ?Cleanup_Manager $cleanup_manager = null;

	/**
	 * Indexing instance.
	 *
	 * @var Indexing|null
	 */
	private ?Indexing $indexing = null;

	/**
	 * Content Generator instance.
	 *
	 * @var Content_Generator|null
	 */
	private ?Content_Generator $generator = null;

	/**
	 * Options Store instance for convenient access.
	 *
	 * @var Options_Store|null
	 */
	private ?Options_Store $options_store = null;

	/**
	 * Assets Manager instance.
	 *
	 * @var Assets_Manager|null
	 */
	private ?Assets_Manager $assets_manager = null;

	/**
	 * Preview Handler instance.
	 *
	 * @var Preview_Handler|null
	 */
	private ?Preview_Handler $preview_handler = null;

	/**
	 * Post Column Manager instance.
	 *
	 * @var Post_Column_Manager|null
	 */
	private ?Post_Column_Manager $post_column_manager = null;

	/**
	 * Editor Assets instance.
	 *
	 * @var Editor_Assets|null
	 */
	private ?Editor_Assets $editor_assets = null;

	/**
	 * Block Assets instance.
	 *
	 * @var Block_Assets|null
	 */
	private ?Block_Assets $block_assets = null;

	/**
	 * Powerkit Compatibility instance.
	 *
	 * @var Powerkit_Compatibility|null
	 */
	private ?Powerkit_Compatibility $powerkit_compatibility = null;

	/**
	 * Get Module_Registry instance.
	 *
	 * @return Module_Registry
	 */
	public function modules(): Module_Registry {
		if ( null === $this->module_registry ) {
			$this->module_registry = Module_Registry::instance();
		}
		return $this->module_registry;
	}

	/**
	 * Get Extension_Registry instance.
	 *
	 * @return Extension_Registry
	 */
	public function extensions(): Extension_Registry {
		if ( null === $this->extension_registry ) {
			$this->extension_registry = Extension_Registry::instance();
		}
		return $this->extension_registry;
	}

	/**
	 * Get Rest instance.
	 *
	 * @return Rest
	 */
	public function rest(): Rest {
		if ( null === $this->rest ) {
			$this->rest = Rest::instance();
		}
		return $this->rest;
	}

	/**
	 * Get Admin instance (only in admin context).
	 *
	 * @return Admin|null
	 */
	public function admin(): ?Admin {
		if ( ! is_admin() ) {
			return null;
		}

		if ( null === $this->admin ) {
			$this->admin = Admin::instance();
		}
		return $this->admin;
	}

	/**
	 * Get Database instance.
	 *
	 * @return Database
	 */
	public function database(): Database {
		if ( null === $this->database ) {
			$this->database = Database::instance();
		}
		return $this->database;
	}

	/**
	 * Get or create Cleanup Manager instance.
	 *
	 * @return Cleanup_Manager
	 */
	public function cleanup_manager(): Cleanup_Manager {
		if ( null === $this->cleanup_manager ) {
			$this->cleanup_manager = Cleanup_Manager::instance();
		}
		return $this->cleanup_manager;
	}

	/**
	 * Get Indexing instance.
	 *
	 * @return Indexing
	 */
	public function indexing(): Indexing {
		if ( null === $this->indexing ) {
			$this->indexing = Indexing::instance();
		}
		return $this->indexing;
	}

	/**
	 * Get Content Generator instance.
	 *
	 * @return Content_Generator
	 */
	public function generator(): Content_Generator {
		if ( null === $this->generator ) {
			$this->generator = Content_Generator::instance();
		}
		return $this->generator;
	}

	/**
	 * Get Options Store instance for convenient access.
	 *
	 * @return Options_Store
	 */
	public function options(): Options_Store {
		if ( null === $this->options_store ) {
			$this->options_store = $this->database()->options();
		}
		return $this->options_store;
	}

	/**
	 * Get Assets Manager instance.
	 *
	 * @return Assets_Manager
	 */
	public function assets(): Assets_Manager {
		if ( null === $this->assets_manager ) {
			$this->assets_manager = Assets_Manager::instance();
		}
		return $this->assets_manager;
	}

	/**
	 * Get Preview Handler instance.
	 *
	 * @return Preview_Handler
	 */
	public function preview(): Preview_Handler {
		if ( null === $this->preview_handler ) {
			$this->preview_handler = Preview_Handler::instance();
		}
		return $this->preview_handler;
	}

	/**
	 * Get Post Column Manager instance (only in admin context).
	 *
	 * @return Post_Column_Manager|null
	 */
	public function post_column_manager(): ?Post_Column_Manager {
		if ( ! is_admin() ) {
			return null;
		}

		if ( null === $this->post_column_manager ) {
			$this->post_column_manager = Post_Column_Manager::instance();
		}
		return $this->post_column_manager;
	}

	/**
	 * Get Editor Assets instance (only in admin context).
	 *
	 * @return Editor_Assets|null
	 */
	public function editor_assets(): ?Editor_Assets {
		if ( ! is_admin() ) {
			return null;
		}

		if ( null === $this->editor_assets ) {
			$this->editor_assets = Editor_Assets::instance();
		}
		return $this->editor_assets;
	}

	/**
	 * Get Block Assets instance.
	 *
	 * @return Block_Assets
	 */
	public function block_assets(): Block_Assets {
		if ( null === $this->block_assets ) {
			$this->block_assets = Block_Assets::instance();
		}
		return $this->block_assets;
	}

	/**
	 * Get Powerkit Compatibility instance.
	 *
	 * @return Powerkit_Compatibility
	 */
	public function powerkit_compatibility(): Powerkit_Compatibility {
		if ( null === $this->powerkit_compatibility ) {
			$this->powerkit_compatibility = Powerkit_Compatibility::instance();
		}
		return $this->powerkit_compatibility;
	}

	/**
	 * Private constructor for singleton pattern.
	 *
	 * @param string $plugin_file Main plugin file path.
	 */
	private function __construct( string $plugin_file ) {
		$this->plugin_file     = $plugin_file;
		$this->plugin_dir      = plugin_dir_path( $plugin_file );
		$this->plugin_url      = plugin_dir_url( $plugin_file );
		$this->plugin_basename = plugin_basename( $plugin_file );
	}

	/**
	 * Get singleton instance.
	 *
	 * @param string|null $plugin_file Plugin file path (required on first call).
	 * @return self
	 * @throws Exception If plugin file path is not provided on first call.
	 */
	public static function instance( ?string $plugin_file = null ): self {
		if ( null === self::$instance ) {
			if ( null === $plugin_file ) {
				throw new Exception( 'Plugin file path must be provided on first instance call' );
			}
			self::$instance = new self( $plugin_file );
		}
		return self::$instance;
	}

	/**
	 * Initialize the plugin.
	 *
	 * @return bool Whether initialization was successful.
	 */
	public function init(): bool {
		if ( $this->initialized ) {
				return true;
		}

		// Check system requirements.
		if ( ! $this->check_requirements() ) {
			return false;
		}



		// Initialize core components.
		try {
			$this->init_core_components();
			$this->init_core_hooks();

			/**
			 * Fires after plugin initialization.
			 *
			 * @param Plugin $plugin Plugin instance.
			 */
			do_action( 'supercharger_plugin_initialized', $this );

			$this->initialized = true;

			return true;
		} catch ( Exception $e ) {
			$this->add_admin_notice(
				sprintf(
				/* translators: %s: Error message */
					__( 'Supercharger initialization error: %s', 'supercharger' ),
					$e->getMessage()
				),
				'error'
			);
			return false;
		}
	}

	/**
	 * Plugin activation hook.
	 *
	 * @return void
	 */
	public function activate(): void {
		// Check requirements on activation.
		if ( ! $this->check_requirements() ) {
			deactivate_plugins( $this->plugin_basename );
			wp_die(
				esc_html__( 'Supercharger could not be activated due to system requirements not being met.', 'supercharger' ),
				esc_html__( 'Plugin Activation Error', 'supercharger' ),
				array( 'back_link' => true )
			);
		}

		// Initialize database schema FIRST.
		$database_initialized = $this->database()->init();
		if ( ! $database_initialized ) {
			deactivate_plugins( $this->plugin_basename );
			wp_die(
				esc_html__( 'Supercharger could not initialize database schema.', 'supercharger' ),
				esc_html__( 'Plugin Activation Error', 'supercharger' ),
				array( 'back_link' => true )
			);
		}

		add_filter( 'cron_schedules', array( $this, 'add_cron_intervals' ) );

		// Setup automatic cron for indexing.
		if ( $this->indexing()->init() ) {
			$this->indexing()->setup_cron();
		}

		// Setup cron for content generation.
		if ( $this->generator()->init() ) {
			$this->generator()->setup_cron();
		}

		// Setup cleanup crons.
		$this->cleanup_manager()->setup_cron();

		// Flush rewrite rules.
		flush_rewrite_rules();

		/**
		 * Fires after plugin activation.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'supercharger_plugin_activated', $this );
	}

	/**
	 * Plugin deactivation hook.
	 *
	 * @return void
	 */
	public function deactivate(): void {
		// Clear site-specific scheduled events only.
		wp_clear_scheduled_hook( $this->indexing()->get_cron_hook() );
		wp_clear_scheduled_hook( $this->generator()->get_cron_hook() );
		$this->cleanup_manager()->clear_cron();

		// Flush rewrite rules.
		flush_rewrite_rules();

		/**
		 * Fires after plugin deactivation.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'supercharger_plugin_deactivated', $this );
	}

	/**
	 * Get plugin file path.
	 *
	 * @return string
	 */
	public function get_plugin_file(): string {
		return $this->plugin_file;
	}

	/**
	 * Get plugin directory path.
	 *
	 * @return string
	 */
	public function get_plugin_dir(): string {
		return $this->plugin_dir;
	}

	/**
	 * Get plugin URL.
	 *
	 * @return string
	 */
	public function get_plugin_url(): string {
		return $this->plugin_url;
	}

	/**
	 * Get plugin basename.
	 *
	 * @return string
	 */
	public function get_plugin_basename(): string {
		return $this->plugin_basename;
	}
	/**
	 * Check if plugin is initialized.
	 *
	 * @return bool
	 */
	public function is_initialized(): bool {
		return $this->initialized;
	}

	/**
	 * Check system requirements.
	 *
	 * @return bool
	 */
	private function check_requirements(): bool {

		global $wp_version;

		// Check WordPress version.
		if ( version_compare( $wp_version, SUPERCHARGER_WP_MIN_VERSION, '<' ) ) {
			$this->add_admin_notice(
				sprintf(
					'Supercharger requires WordPress %1$s or higher. You are running %2$s.',
					SUPERCHARGER_WP_MIN_VERSION,
					$wp_version
				),
				'error'
			);
			return false;
		}

		// Check PHP version.
		if ( version_compare( PHP_VERSION, SUPERCHARGER_PHP_MIN_VERSION, '<' ) ) {
			$this->add_admin_notice(
				sprintf(
					'Supercharger requires PHP %1$s or higher. You are running %2$s.',
					SUPERCHARGER_PHP_MIN_VERSION,
					PHP_VERSION
				),
				'error'
			);
			return false;
		}

		return true;
	}

	/**
	 * Initialize core components.
	 *
	 * @return void
	 * @throws Exception If component initialization fails.
	 */
	private function init_core_components(): void {
		// Initialize block assets first (registers script on init:5).
		$this->block_assets();

		// Initialize core components in proper order.
		$this->modules();
		$this->extensions();
		$this->rest();

		// Initialize database.
		$database_initialized = $this->database()->init();
		if ( ! $database_initialized ) {
			throw new Exception( 'Failed to initialize database' );
		}

		// Initialize indexing system.
		$indexing_initialized = $this->indexing()->init();
		if ( ! $indexing_initialized ) {
			throw new Exception( 'Failed to initialize indexing system' );
		}

		// Initialize content generator.
		$generator_initialized = $this->generator()->init();
		if ( ! $generator_initialized ) {
			throw new Exception( 'Failed to initialize content generator' );
		}

		// Initialize cleanup manager.
		$this->cleanup_manager()->init();

		// Initialize preview handler.
		$this->preview();

		// Register third-party plugin compatibility (Powerkit).
		$this->powerkit_compatibility();

		// Initialize admin interface if in admin area.
		if ( is_admin() ) {
				$this->admin();
				$this->post_column_manager();
				$this->editor_assets();
		}

		// Load CLI commands if WP-CLI is available.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$this->init_cli_commands();
		}
	}

	/**
	 * Initialize core hooks.
	 *
	 * @return void
	 */
	private function init_core_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_filter( 'cron_schedules', array( $this, 'add_cron_intervals' ) );

		// Ensure cron jobs are scheduled (self-healing mechanism).
		add_action( 'init', array( $this, 'ensure_cron_scheduled' ), 99 );
	}

	/**
	 * Ensure cron jobs are properly scheduled.
	 *
	 * Self-healing mechanism that re-schedules cron events if they were lost
	 * (e.g., after database restore, cache clear, etc.).
	 * Only runs setup for missing crons to avoid unnecessary overhead.
	 *
	 * @return void
	 */
	public function ensure_cron_scheduled(): void {
		$content_cron_enabled = (bool) supercharger_get_setting( 'content_cron_enabled', true );

		// Use site-specific hooks for multisite compatibility.
		$crons = array(
			$this->indexing()->get_cron_hook()        => $content_cron_enabled ? array( $this->indexing(), 'setup_cron' ) : null,
			$this->generator()->get_cron_hook()       => $content_cron_enabled ? array( $this->generator(), 'setup_cron' ) : null,
			$this->cleanup_manager()->get_daily_cron_hook() => array( $this->cleanup_manager(), 'setup_cron' ),
		);

		/**
		 * Filters the map of cron hooks the base plugin keeps healthy.
		 *
		 * Pro plugin hooks here to add its license-check cron without the
		 * base plugin needing to know it exists.
		 *
		 * @param array $crons Map of hook name => callable to (re)schedule.
		 */
		$crons = apply_filters( 'supercharger_self_healing_crons', $crons );

		foreach ( $crons as $hook => $callback ) {
			if ( null === $callback || wp_next_scheduled( $hook ) ) {
				continue;
			}
			call_user_func( $callback );
		}
	}

	/**
	 * Enqueue frontend scripts.
	 *
	 * @return void
	 */
	public function enqueue_scripts(): void {
		$this->assets()->enqueue_frontend_assets();
	}

	/**
	 * Add admin notice.
	 *
	 * @param string $message Notice message.
	 * @param string $type Notice type (error, warning, success, info).
	 * @return void
	 */
	private function add_admin_notice( string $message, string $type = 'info' ): void {
		add_action(
			'admin_notices',
			function () use ( $message, $type ) {
				printf(
					'<div class="notice notice-%s"><p>%s</p></div>',
					esc_attr( $type ),
					esc_html( $message )
				);
			}
		);
	}

	/**
	 * Add custom cron intervals.
	 *
	 * @param array<string, array<string, mixed>> $schedules WordPress cron schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_cron_intervals( array $schedules ): array {
		$schedules['supercharger_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 15 Minutes (SUPERCHARGER)', 'supercharger' ),
		);

		$schedules['supercharger_30min'] = array(
			'interval' => 30 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 30 Minutes (SUPERCHARGER)', 'supercharger' ),
		);

		$schedules['supercharger_45min'] = array(
			'interval' => 45 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 45 Minutes (SUPERCHARGER)', 'supercharger' ),
		);

		return $schedules;
	}

	/**
	 * Get all available style presets.
	 * This is the single source of truth for preset definitions.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_available_style_presets(): array {
		$presets = array(
			'standard' => array(
				'label'       => __( 'Standard - Traditional look', 'supercharger' ),
				'description' => __( 'Clean, professional styling with traditional design patterns', 'supercharger' ),
			),
			'minimal' => array(
				'label'       => __( 'Minimal - Black & white', 'supercharger' ),
				'description' => __( 'Black & white colors with Standard-rounded borders and no shadows', 'supercharger' ),
			),
			'outline' => array(
				'label'       => __( 'Outline - Bordered style', 'supercharger' ),
				'description' => __( 'Standard colors with rounded borders around, white background and no shadows', 'supercharger' ),
			),
			'flat' => array(
				'label'       => __( 'Flat - No shadows', 'supercharger' ),
				'description' => __( 'Standard colors with no shadows', 'supercharger' ),
			),
			'sharp' => array(
				'label'       => __( 'Sharp - Square edges', 'supercharger' ),
				'description' => __( 'Standard colors with no shadows and 0px border-radius', 'supercharger' ),
			),
			'embedded' => array(
				'label'       => __( 'Embedded - Content integrated', 'supercharger' ),
				'description' => __( 'Standard colors with no background, borders or shadows. No inner-padding', 'supercharger' ),
			),
		);

		/**
		 * Filter available style presets.
		 * Use this to add custom presets.
		 *
		 * @param array $presets Array of preset definitions.
		 */
		return apply_filters( 'supercharger_available_style_presets', $presets );
	}

	/**
	 * Get enabled style presets based on user settings.
	 * Returns presets in the order defined in get_available_style_presets().
	 *
	 * @return array<string>
	 */
	public static function get_enabled_style_presets(): array {
		$enabled = supercharger_get_setting( 'enabled_presets', array( 'standard' ) );

		// Ensure it's an array.
		if ( ! is_array( $enabled ) ) {
			$enabled = array( 'standard' );
		}

		// Validate against available presets.
		$available = array_keys( self::get_available_style_presets() );
		$enabled   = array_intersect( $enabled, $available );

		// Sort enabled presets according to the order in available presets.
		$enabled = array_intersect( $available, $enabled );

		return array_values( $enabled );
	}

	/**
	 * Initialize CLI commands.
	 *
	 * @return void
	 */
	private function init_cli_commands(): void {
		$cli_file = $this->plugin_dir . 'cli/Commands.php';
		if ( file_exists( $cli_file ) ) {
			require_once $cli_file;
		}
	}
}
