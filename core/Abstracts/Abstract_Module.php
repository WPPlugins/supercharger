<?php
/**
 * Abstract Module class for Supercharger
 *
 * @package Supercharger\Core\Abstracts
 */

declare(strict_types=1);

namespace Supercharger\Core\Abstracts;

use Supercharger\Core\Interfaces\Module_Interface;

/**
 * Abstract base class for all modules
 */
abstract class Abstract_Module implements Module_Interface {

	/**
	 * Module slug
	 *
	 * @var string
	 */
	protected string $slug;

	/**
	 * Module title
	 *
	 * @var string
	 */
	protected string $title;

	/**
	 * Module description
	 *
	 * @var string
	 */
	protected string $description;

	/**
	 * Module version
	 *
	 * @var string
	 */
	protected string $version;

	/**
	 * Required license tier for this module
	 *
	 * @var string 'free' | 'pro' | future tiers
	 */
	protected string $required_license;

	/**
	 * Whether enabled by default
	 *
	 * @var bool
	 */
	protected bool $enabled_by_default;

	/**
	 * Frontend entry file
	 *
	 * @var string|null
	 */
	protected ?string $entry_front;

	/**
	 * Admin entry file
	 *
	 * @var string|null
	 */
	protected ?string $entry_admin;

	/**
	 * REST namespace
	 *
	 * @var string
	 */
	protected string $rest_namespace;

	/**
	 * Module category
	 *
	 * @var string
	 */
	protected string $category;

	/**
	 * Module icon
	 *
	 * @var string|null
	 */
	protected ?string $icon;

	/**
	 * Documentation URL
	 *
	 * @var string|null
	 */
	protected ?string $docs_url;

	/**
	 * Module dependencies
	 *
	 * @var array<string>
	 */
	protected array $dependencies;

	/**
	 * Module badge
	 *
	 * @var string|null 'new' | 'hot' | 'beta' | 'experimental' | 'updated'
	 */
	protected ?string $badge;

	/**
	 * Tracked metrics configuration for this module
	 *
	 * Determines which metrics are collected and displayed for this module:
	 * - impressions: Always true, tracks when module becomes visible
	 * - clicks: For modules with clickable links (enables CTR calculation)
	 * - read_time: For text-based modules (enables ER calculation)
	 *
	 * @var array{impressions: bool, clicks: bool, read_time: bool}
	 */
	protected array $tracked_metrics = array(
		'impressions' => true,
		'clicks'      => true,
		'read_time'   => false,
	);

	/**
	 * Generation tasks registered by this module
	 *
	 * @var array<string, array<string, mixed>>
	 */
	protected array $generation_tasks = array();

	/**
	 * Whether this module auto-displays content that a per-post toggle can control.
	 *
	 * @var bool
	 */
	protected bool $supports_auto_insert = false;

	/**
	 * Cache for loaded interface configurations
	 *
	 * @var array<string, array>
	 */
	protected static array $interface_cache = array();

	/**
	 * Field types that should be excluded from template context (UI-only fields)
	 */
	protected const EXCLUDED_FIELD_TYPES = array(
		'fieldset_start',
		'fieldset_end',
		'title',
		'module_stats',
		'utilities',
		'markdown',
	);

	/**
	 * Field types that generate CSS output and can be skipped in template
	 */
	protected const CSS_OUTPUT_FIELD_TYPES = array(
		'color',
		'dimension',
		'typography',
	);

	/**
	 * Constructor
	 *
	 * @param string $slug Module slug.
	 */
	public function __construct( string $slug ) {
		$this->slug = $slug;
		$this->set_defaults();
	}

	/**
	 * Check if module uses caching
	 *
	 * @return bool True if module has cache_recommendations setting.
	 */
	public function uses_caching(): bool {
		$module_dir = $this->get_module_directory();
		if ( ! $module_dir ) {
			return false;
		}

		$interface_file = trailingslashit( $module_dir ) . 'interface.php';
		if ( ! file_exists( $interface_file ) || ! is_readable( $interface_file ) ) {
			return false;
		}

		// Check if cache_recommendations field exists in interface.
		$interface = include $interface_file;

		if ( ! is_array( $interface ) ) {
			return false;
		}

		// Interface structure: ['tabs' => [...], 'fields' => [...]]
		$fields = $interface['fields'] ?? array();

		return isset( $fields['cache_recommendations'] );
	}

	/**
	 * Invalidate module cache on post save
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function invalidate_cache_on_post_save( int $post_id ): void {
		// Skip autosaves and revisions.
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		supercharger_cache()->clear_group( $this->slug );
	}

	/**
	 * Set default values
	 *
	 * @return void
	 */
	protected function set_defaults(): void {
		$this->version            = '1.0.0';
		$this->required_license   = 'free';
		$this->enabled_by_default = true;
		$this->entry_front        = null;
		$this->entry_admin        = null;
		$this->rest_namespace     = 'supercharger/v1';
		$this->category           = 'other';
		$this->icon               = null;
		$this->docs_url           = null;
		$this->dependencies       = array();
		$this->badge              = null;
	}

	/**
	 * Get the module slug
	 *
	 * @return string
	 */
	public function get_slug(): string {
		return $this->slug;
	}

	/**
	 * Get the module directory path
	 *
	 * @return string|null
	 */
	public function get_path(): ?string {
		return $this->get_module_directory();
	}

	/**
	 * Get the module title
	 *
	 * @return string
	 */
	public function get_title(): string {
		return $this->title;
	}

	/**
	 * Get the module description
	 *
	 * @return string
	 */
	public function get_description(): string {
		return $this->description;
	}

	/**
	 * Get required license tier for this module
	 *
	 * @return string
	 */
	public function get_required_license(): string {
		return $this->required_license;
	}

	/**
	 * Check if the module is enabled
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		$options = supercharger_get_option( 'supercharger_modules', array() );

		$default = $this->is_enabled_by_default();

		return isset( $options[ $this->slug ] ) ? (bool) $options[ $this->slug ] : $default;
	}

	/**
	 * Enable or disable the module
	 *
	 * @param bool $enabled Whether to enable the module.
	 * @return void
	 */
	public function set_enabled( bool $enabled ): void {
		$options = supercharger_get_option( 'supercharger_modules', array() );

		$options[ $this->slug ] = $enabled;

		supercharger_update_option( 'supercharger_modules', $options );
	}

	/**
	 * Check if current license satisfies module requirement.
	 *
	 * Free modules are always accessible. Modules requiring a higher tier
	 * delegate to the `supercharger_module_has_license_access` filter, which the
	 * Pro plugin hooks into. With no Pro plugin installed the filter returns
	 * its default value (false for non-free tiers), so non-free modules are
	 * not loaded.
	 *
	 * @return bool
	 */
	public function has_required_license(): bool {
		if ( 'free' === $this->required_license || '' === $this->required_license ) {
			return true;
		}

		/**
		 * Filters whether the current site has access to a given license tier.
		 *
		 * @param bool   $has_access       Whether the site has access. Default false.
		 * @param string $required_license License tier required by the module (e.g. "pro").
		 * @param string $module_slug      Module slug being checked.
		 */
		return (bool) apply_filters( 'supercharger_module_has_license_access', false, $this->required_license, $this->slug );
	}

	/**
	 * Register admin UI elements for the module
	 *
	 * @return void
	 */
	public function register_admin_ui(): void {
		// Default implementation - can be overridden by child classes.
	}

	/**
	 * Register frontend assets for the module
	 *
	 * @return void
	 */
	public function register_frontend_assets(): void {
		if ( ! $this->entry_front ) {
			return;
		}

		$module_dir = $this->get_path();
		if ( ! $module_dir ) {
			return;
		}

		$asset_path = $module_dir . '/' . $this->entry_front;
		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		$asset_url = plugins_url( $this->entry_front, $module_dir . '/.' );

		wp_enqueue_script(
			'supercharger-module-' . $this->slug,
			$asset_url,
			array(),
			$this->version,
			true
		);
	}

	/**
	 * Register WordPress hooks for the module
	 *
	 * @return void
	 */
	abstract public function register_hooks(): void;

	/**
	 * Get module version
	 *
	 * @return string
	 */
	public function get_version(): string {
		return $this->version;
	}

	/**
	 * Get module category
	 *
	 * @return string
	 */
	public function get_category(): string {
		return $this->category;
	}

	/**
	 * Get module icon
	 *
	 * Icon is expected to be a string Data URI (e.g. "data:image/svg+xml;base64,...").
	 *
	 * @return string|null Data URI for the icon or null if not set
	 */
	public function get_icon(): ?string {
		return $this->icon;
	}

	/**
	 * Set module icon from raw SVG markup by converting it to a base64 data URI.
	 *
	 * Example usage in child module:
	 * $this->set_icon_svg('<svg ...>...</svg>');
	 *
	 * @param string $svg Raw SVG markup.
	 * @return void
	 */
	protected function set_icon_svg( string $svg ): void {
		$this->icon = $this->build_svg_icon( $svg, true );
	}

	/**
	 * Build SVG icon string.
	 *
	 * Allows module authors to write:
	 * $this->icon = $this->build_svg_icon('<svg ...>...</svg>');
	 *
	 * If $as_data_uri is true, returns a base64 data URI string; otherwise returns raw SVG markup.
	 *
	 * @param string $svg Raw SVG markup.
	 * @param bool   $as_data_uri Whether to return as data URI (base64-encoded).
	 * @return string SVG string (raw or data URI)
	 */
	protected function build_svg_icon( string $svg, bool $as_data_uri = false ): string {
		if ( $as_data_uri ) {
			return 'data:image/svg+xml;base64,' . call_user_func( 'base64_encode', $svg );
		}
		return $svg;
	}

	/**
	 * Get documentation URL
	 *
	 * @return string|null
	 */
	public function get_docs_url(): ?string {
		return $this->docs_url;
	}

	/**
	 * Get module dependencies
	 *
	 * @return array<string>
	 */
	public function get_dependencies(): array {
		return $this->dependencies;
	}

	/**
	 * Check if module is enabled by default
	 *
	 * @return bool
	 */
	public function is_enabled_by_default(): bool {
		return $this->enabled_by_default;
	}

	/**
	 * Get frontend entry file
	 *
	 * @return string|null
	 */
	public function get_entry_front(): ?string {
		return $this->entry_front;
	}

	/**
	 * Get admin entry file
	 *
	 * @return string|null
	 */
	public function get_entry_admin(): ?string {
		return $this->entry_admin;
	}

	/**
	 * Get REST namespace
	 *
	 * @return string
	 */
	public function get_rest_namespace(): string {
		return $this->rest_namespace;
	}


	/**
	 * Get setting value
	 *
	 * @param string $key Setting key.
	 * @param mixed  $fallback Default value.
	 * @return mixed Option value or default.
	 */
	protected function get_setting( string $key, $fallback = null ) {

		$value = supercharger_get_module_setting( $this->slug, $key, $fallback );

		// Auto-validate style_preset to ensure it's enabled.
		if ( 'style_preset' === $key && is_string( $value ) ) {
			$value = supercharger_validate_style_preset( $value );
		}

		/**
		 * Filters a module setting value before it is returned to the module.
		 *
		 * Used by the Pro plugin to clamp paid-tier settings (e.g. dark_mode)
		 * to a safe default when the current site has no Pro access.
		 *
		 * @param mixed  $value       Stored value.
		 * @param string $key         Setting key.
		 * @param string $module_slug Module slug.
		 */
		return apply_filters( 'supercharger_module_setting_value', $value, $key, $this->slug );
	}

	/**
	 * Update setting value
	 *
	 * @param string $key Setting key.
	 * @param mixed  $value Setting value.
	 * @return bool True on success, false on failure.
	 */
	protected function update_setting( string $key, $value ): bool {

		return supercharger_update_module_setting( $this->slug, $key, $value );
	}

	/**
	 * Add setting value
	 *
	 * @param string $key Setting key.
	 * @param mixed  $value Setting value.
	 * @return bool True on success, false on failure.
	 */
	protected function supercharger_add_setting( string $key, $value ): bool {

		return supercharger_add_module_setting( $this->slug, $key, $value );
	}

	/**
	 * Delete setting value
	 *
	 * @param string $key Setting key.
	 * @return bool True on success, false on failure.
	 */
	protected function delete_setting( string $key ): bool {

		return supercharger_delete_module_setting( $this->slug, $key );
	}

	/**
	 * Check if module has settings interface
	 *
	 * @return bool True if module has settings.
	 */
	public function has_settings(): bool {
		$module_dir = $this->get_module_directory();
		if ( ! $module_dir ) {
			return false;
		}

		$interface_file = trailingslashit( $module_dir ) . 'interface.php';
		return file_exists( $interface_file ) && is_readable( $interface_file );
	}

	/**
	 * Get module directory path
	 *
	 * @return string|null Module directory path or null if not found.
	 */
	protected function get_module_directory(): ?string {
		try {
			$reflection = new \ReflectionClass( $this );
			$file_path  = $reflection->getFileName();

			if ( $file_path ) {
				return dirname( $file_path );
			}
		} catch ( \Exception $e ) {
			// Silent failure — fall through to null.
		}

		return null;
	}

	/**
	 * Load settings fields for this module
	 *
	 * @return array<string, mixed> Field definitions.
	 */
	public function load_settings_fields(): array {
		$module_dir = $this->get_module_directory();
		if ( ! $module_dir ) {
			return array();
		}

		$settings_manager = \Supercharger\Core\Settings\Universal_Settings_Manager::instance();
		return $settings_manager->load_fields( 'module', $this->slug, $module_dir );
	}

	/**
	 * Load custom tabs for this module
	 *
	 * @return array<string, mixed> Tab definitions.
	 */
	public function load_custom_tabs(): array {
		$module_dir = $this->get_module_directory();
		if ( ! $module_dir ) {
			return array();
		}

		$settings_manager = \Supercharger\Core\Settings\Universal_Settings_Manager::instance();
		return $settings_manager->load_tabs( 'module', $this->slug, $module_dir );
	}

	/**
	 * Get module badge
	 *
	 * @return string|null
	 */
	public function get_badge(): ?string {
		return $this->badge;
	}

	/**
	 * Whether the module supports the per-post auto-insert toggle.
	 *
	 * @return bool
	 */
	public function supports_auto_insert(): bool {
		return $this->supports_auto_insert;
	}

	/**
	 * Get tracked metrics configuration for this module
	 *
	 * Returns array indicating which metrics are enabled:
	 * - impressions: Always true
	 * - clicks: True for modules with clickable links
	 * - read_time: True for text-based modules
	 *
	 * @return array{impressions: bool, clicks: bool, read_time: bool}
	 */
	public function get_tracked_metrics(): array {
		return $this->tracked_metrics;
	}

	/**
	 * Check if module tracks a specific metric
	 *
	 * @param string $metric Metric name: 'impressions', 'clicks', or 'read_time'.
	 * @return bool True if metric is tracked.
	 */
	public function tracks_metric( string $metric ): bool {
		return $this->tracked_metrics[ $metric ] ?? false;
	}

	// =============================================================================
	// TEMPLATE CONTEXT METHODS
	// =============================================================================

	/**
	 * Load interface configuration for this module
	 *
	 * Loads and caches the interface.php configuration file.
	 *
	 * @return array Interface configuration with 'tabs' and 'fields' keys.
	 */
	protected function load_interface(): array {
		if ( isset( self::$interface_cache[ $this->slug ] ) ) {
			return self::$interface_cache[ $this->slug ];
		}

		$module_dir = $this->get_module_directory();
		if ( ! $module_dir ) {
			return array();
		}

		$interface_file = trailingslashit( $module_dir ) . 'interface.php';
		if ( ! file_exists( $interface_file ) || ! is_readable( $interface_file ) ) {
			return array();
		}

		$interface = include $interface_file;

		if ( ! is_array( $interface ) ) {
			return array();
		}

		self::$interface_cache[ $this->slug ] = $interface;

		return $interface;
	}

	/**
	 * Build template context from interface.php
	 *
	 * Automatically reads interface.php, extracts fields from specified tabs,
	 * applies proper type casting, and returns ready-to-use context array.
	 *
	 * @param array $data Module-specific data to include in context (e.g., 'chips', 'recommendations').
	 * @param array $args {
	 *     Optional arguments.
	 *     @type array $tabs       Tabs to include. Default: ['settings', 'design'].
	 *     @type array $exclude    Field keys to exclude from settings.
	 *     @type bool  $skip_css   Skip CSS output fields (color, dimension, typography with output). Default: true.
	 * }
	 * @return array Template context with 'settings', 'design', and data keys.
	 */
	protected function build_template_context( array $data = array(), array $args = array() ): array {
		// Variable key so the query-params sniff treats this option as dynamic.
		$exclude_key = 'exclude';

		$defaults = array(
			'tabs'       => array( 'settings', 'design' ),
			$exclude_key => array(),
			'skip_css'   => true,
		);

		$args = array_merge( $defaults, $args );

		$interface = $this->load_interface();
		$fields    = $interface['fields'] ?? array();

		$context = array();

		// Initialize tab arrays.
		foreach ( $args['tabs'] as $tab ) {
			$context[ $tab ] = array();
		}

		// Process each field.
		foreach ( $fields as $field_key => $field_config ) {
			// Skip if no tab defined.
			if ( ! isset( $field_config['tab'] ) ) {
				continue;
			}

			$tab = $field_config['tab'];

			// Skip if tab not in requested tabs.
			if ( ! in_array( $tab, $args['tabs'], true ) ) {
				continue;
			}

			// Skip excluded field types (UI-only).
			$field_type = $field_config['type'] ?? '';
			if ( in_array( $field_type, self::EXCLUDED_FIELD_TYPES, true ) ) {
				continue;
			}

			// Skip CSS output fields if requested.
			if ( $args['skip_css'] && $this->is_css_output_field( $field_config ) ) {
				continue;
			}

			// Skip explicitly excluded fields.
			if ( in_array( $field_key, $args['exclude'], true ) ) {
				continue;
			}

			// Get the setting value with proper type casting.
			$default = $field_config['default'] ?? null;
			$value   = $this->get_setting( $field_key, $default );
			$value   = $this->cast_field_value( $value, $field_config );

			$context[ $tab ][ $field_key ] = $value;
		}

		// Add module-specific data.
		foreach ( $data as $key => $value ) {
			$context[ $key ] = $value;
		}

		// Add standard HTML helpers.
		$context['class'] = $this->build_html_classes();
		$context['attrs'] = $this->build_html_attributes(
			array(
				'data-dark-mode' => $this->get_setting( 'dark_mode', 'auto' ),
			)
		);

		// Allow filtering the context.
		$context = apply_filters( "supercharger_{$this->slug}_template_context", $context, $this );
		$context = apply_filters( 'supercharger_module_template_context', $context, $this->slug, $this );

		return $context;
	}

	/**
	 * Check if field is a CSS output field
	 *
	 * @param array $field_config Field configuration.
	 * @return bool True if field generates CSS output.
	 */
	protected function is_css_output_field( array $field_config ): bool {
		$field_type = $field_config['type'] ?? '';

		if ( ! in_array( $field_type, self::CSS_OUTPUT_FIELD_TYPES, true ) ) {
			return false;
		}

		// Check if field has output configuration.
		return isset( $field_config['output'] ) || isset( $field_config['output_all'] );
	}

	/**
	 * Cast field value to appropriate type based on field configuration
	 *
	 * @param mixed $value        The value to cast.
	 * @param array $field_config Field configuration.
	 * @return mixed Properly typed value.
	 */
	protected function cast_field_value( $value, array $field_config ) {
		$field_type = $field_config['type'] ?? 'text';

		switch ( $field_type ) {
			case 'switch':
				return (bool) $value;

			case 'number':
				return (int) $value;

			case 'range':
				return (float) $value;

			case 'checkboxes':
			case 'range_slider':
				return (array) $value;

			case 'text':
			case 'textarea':
			case 'select':
			default:
				return $value;
		}
	}

	// =============================================================================
	// CONTENT GENERATION METHODS
	// =============================================================================

	/**
	 * Register a content generation task for this module
	 *
	 * @param string $task_id Task identifier.
	 * @param array  $config  Task configuration.
	 * @return void
	 */
	protected function register_generation_task( string $task_id, array $config ): void {
		// Store task config locally.
		$this->generation_tasks[ $task_id ] = $config;

		// Register with global Content Generator.
		supercharger_register_generation_task( $this->slug, $task_id, $config );
	}

	/**
	 * Get all generation tasks registered by this module
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_generation_tasks(): array {
		return $this->generation_tasks;
	}

	/**
	 * Get a specific generation task by ID
	 *
	 * @param string $task_id Task identifier.
	 * @return array<string, mixed>|null Task config or null if not found.
	 */
	public function get_generation_task( string $task_id ): ?array {
		return $this->generation_tasks[ $task_id ] ?? null;
	}

	/**
	 * Check if content should be regenerated for a post
	 *
	 * This method checks if the content needs to be regenerated based on:
	 * - Content doesn't exist
	 * - Post has been modified since last generation
	 * - Task configuration has changed
	 *
	 * @param int    $post_id Post ID.
	 * @param string $task_id Task ID.
	 * @return bool True if regeneration is needed.
	 */
	public function should_regenerate_content( int $post_id, string $task_id ): bool {
		$generator = supercharger_content_generator();
		$task      = $generator->get_task_by_id( $this->slug, $task_id );

		if ( ! $task ) {
			return false;
		}

		return $task->needs_generation( $post_id );
	}

	/**
	 * Get generated content for a post
	 *
	 * @param int    $post_id Post ID.
	 * @param string $task_id Task ID.
	 * @return string|null Generated content or null if not found.
	 */
	protected function get_generated_content( int $post_id, string $task_id ): ?string {
		// Don't return content if post is excluded from generation.
		if ( get_post_meta( $post_id, '_supercharger_post_excluded_generation', true ) ) {
			return null;
		}

		$generator = supercharger_content_generator();
		$task      = $generator->get_task_by_id( $this->slug, $task_id );

		if ( ! $task ) {
			return null;
		}

		return $task->get_stored_content( $post_id );
	}

	/**
	 * Trigger content generation for a post
	 *
	 * @param int         $post_id Post ID or object.
	 * @param string|null $task_id Optional task ID. If null, generates for all module tasks.
	 * @return array Generation results.
	 */
	protected function generate_content( int $post_id, ?string $task_id = null ): array {
		return supercharger_generate_content( $post_id, $this->slug, $task_id );
	}

	/**
	 * Check if this module has generation tasks
	 *
	 * @return bool
	 */
	public function has_generation_tasks(): bool {
		return ! empty( $this->generation_tasks );
	}

	/**
	 * Build HTML attributes string from array
	 *
	 * Automatically adds data-supercharger-module attribute with the module slug for stats tracking.
	 *
	 * @param array $attrs Associative array of attributes.
	 * @return string HTML attributes string.
	 */
	protected function build_html_attributes( array $attrs = array() ): string {
		// Automatically add module slug for stats tracking.
		$attrs = array_merge( array( 'data-supercharger-module' => $this->slug ), $attrs );

		// Allow filtering attributes.
		$attrs = apply_filters( "supercharger_{$this->slug}_html_attributes", $attrs, $this );
		$attrs = apply_filters( 'supercharger_module_html_attributes', $attrs, $this->slug, $this );

		// Build attributes string.
		$output = array();
		foreach ( $attrs as $key => $value ) {
			if ( is_bool( $value ) ) {
				if ( $value ) {
					$output[] = esc_attr( $key );
				}
			} elseif ( null !== $value ) {
				$output[] = sprintf( '%1$s="%2$s"', esc_attr( $key ), esc_attr( (string) $value ) );
			}
		}

		return implode( ' ', $output );
	}

	/**
	 * Build HTML classes based on style preset
	 *
	 * Generates BEM modifier classes based on the selected style_preset setting.
	 * - 'none': Returns empty string (no classes)
	 * - 'standard': Returns '--structure --standard' modifiers
	 *
	 * @param string $base_class Optional. The base BEM class. Defaults to module slug.
	 * @param array  $additional_classes Additional classes to append.
	 * @return string Space-separated class string.
	 */
	protected function build_html_classes( string $base_class = '', array $additional_classes = array() ): string {
		// Use module slug if no base class provided.
		if ( empty( $base_class ) ) {
			$base_class = $this->slug;
		}

		$style_preset = $this->get_setting( 'style_preset', 'standard' );

		// Validate preset - fallback if disabled in global settings.
		$style_preset = supercharger_validate_style_preset( $style_preset );

		$classes = array();

		// Add BEM modifier classes based on preset.
		if ( 'none' !== $style_preset ) {
			$classes[] = "{$base_class}--structure";
			$classes[] = "{$base_class}--{$style_preset}";
		}

		// Merge with additional classes.
		if ( ! empty( $additional_classes ) ) {
			$classes = array_merge( $classes, $additional_classes );
		}

		// Allow filtering classes.
		$classes = apply_filters( "supercharger_{$this->slug}_html_classes", $classes, $base_class, $this );
		$classes = apply_filters( 'supercharger_module_html_classes', $classes, $base_class, $this->slug, $this );

		// Remove empty values and duplicates.
		$classes = array_filter( array_unique( $classes ) );

		return implode( ' ', array_map( 'esc_attr', $classes ) );
	}

	/**
	 * Insert HTML content into paragraphs
	 *
	 * Universal method for inserting content after a specific paragraph number.
	 * This method splits content by closing paragraph tags and inserts the widget
	 * at the specified position.
	 *
	 * @param string $content         Post content.
	 * @param string $widget_html     HTML to insert.
	 * @param int    $insert_after    Paragraph number after which to insert (1-based).
	 * @return string Modified content.
	 */
	protected function insert_content_after_paragraph( string $content, string $widget_html, int $insert_after ): string {
		return \Supercharger\Core\Utils\HTML_Element_Helper::insert_after_element( $content, $widget_html, $insert_after, 'p' );
	}

	/**
	 * Get similar posts using vector similarity
	 *
	 * Universal method for getting similar posts across all modules.
	 * Uses the indexing service to find posts similar to the given post.
	 *
	 * @param int   $post_id Post ID.
	 * @param int   $count   Number of posts to get.
	 * @param array $args    Optional arguments.
	 * @return array Array of similar posts.
	 */
	protected function get_similar_posts( int $post_id, int $count, array $args = array() ): array {
		$recommendations = array();

		// Don't return similar posts if post is excluded from indexing.
		if ( get_post_meta( $post_id, '_supercharger_post_excluded_indexing', true ) ) {
			return $recommendations;
		}

		// Get indexing instance.
		$indexing = supercharger_plugin()->indexing();
		if ( ! $indexing ) {
			return $recommendations;
		}

		// Merge default arguments with provided ones.
		$defaults = array(
			'min_similarity' => (float) $this->get_setting( 'min_similarity_threshold', 0.25 ),
			'post_types'     => $this->get_setting( 'post_types', array( 'post' ) ),
			'exclude_terms'  => (string) $this->get_setting( 'exclude_terms', '' ),
			'offset'         => (int) $this->get_setting( 'results_offset', 0 ),
			'time_frame'     => (string) $this->get_setting( 'filter_by_time_frame', '' ),
		);

		$args = array_merge( $defaults, $args );

		// Ensure post_types is array.
		if ( ! is_array( $args['post_types'] ) ) {
			$args['post_types'] = array( 'post' );
		}

		// Handle avoid_duplicate_posts setting.
		$avoid_duplicates = (bool) $this->get_setting( 'avoid_duplicate_posts', false );
		if ( $avoid_duplicates ) {
			$shown_posts = supercharger_get_shown_posts();
			if ( ! empty( $shown_posts ) ) {
				// Merge with existing exclude_post_ids.
				if ( ! isset( $args['exclude_post_ids'] ) ) {
					$args['exclude_post_ids'] = array();
				}
				$args['exclude_post_ids'] = array_merge( $args['exclude_post_ids'], $shown_posts );
			}
		}

		// Handle exclude_posts setting.
		$exclude_posts = (string) $this->get_setting( 'exclude_posts', '' );
		if ( ! empty( $exclude_posts ) ) {
			$exclude_post_ids = array_map( 'intval', array_filter( explode( ',', $exclude_posts ) ) );
			if ( ! empty( $exclude_post_ids ) ) {
				if ( ! isset( $args['exclude_post_ids'] ) ) {
					$args['exclude_post_ids'] = array();
				}
				$args['exclude_post_ids'] = array_merge( $args['exclude_post_ids'], $exclude_post_ids );
			}
		}

		// Get similar posts using universal method.
		$similar_posts = $indexing->get_similar_posts( $post_id, $count, $args );

		// Track shown posts if avoid_duplicates is enabled.
		if ( $avoid_duplicates && ! empty( $similar_posts ) ) {
			foreach ( $similar_posts as $similar_post ) {
				if ( isset( $similar_post['post_id'] ) ) {
					supercharger_track_shown_post( (int) $similar_post['post_id'] );
				}
			}
		}

		return $similar_posts;
	}

	/**
	 * Get contextual recommendations based on current page context
	 *
	 * Universal method for getting recommendations that works on any page type.
	 * On singular pages uses the current post, on archives uses multiple reference posts.
	 * Applies module settings for filtering and duplicate avoidance.
	 *
	 * @param int   $count Number of recommendations to get.
	 * @param array $args  Optional arguments to override settings.
	 * @return array Array of recommendation posts.
	 */
	protected function get_contextual_recommendations( int $count, array $args = array() ): array {
		// Merge default arguments from module settings.
		$defaults = array(
			'min_similarity' => (float) $this->get_setting( 'min_similarity_threshold', 0.25 ),
			'post_types'     => $this->get_setting( 'post_types', array( 'post' ) ),
			'exclude_terms'  => (string) $this->get_setting( 'exclude_terms', '' ),
			'offset'         => (int) $this->get_setting( 'results_offset', 0 ),
			'time_frame'     => (string) $this->get_setting( 'filter_by_time_frame', '' ),
		);

		$args = array_merge( $defaults, $args );

		// Ensure post_types is array.
		if ( ! is_array( $args['post_types'] ) ) {
			$args['post_types'] = array( 'post' );
		}

		// Handle avoid_duplicate_posts setting.
		$avoid_duplicates = (bool) $this->get_setting( 'avoid_duplicate_posts', false );
		if ( $avoid_duplicates ) {
			$shown_posts = supercharger_get_shown_posts();
			if ( ! empty( $shown_posts ) ) {
				if ( ! isset( $args['exclude_post_ids'] ) ) {
					$args['exclude_post_ids'] = array();
				}
				$args['exclude_post_ids'] = array_merge( $args['exclude_post_ids'], $shown_posts );
			}
		}

		// Handle exclude_posts setting.
		$exclude_posts = (string) $this->get_setting( 'exclude_posts', '' );
		if ( ! empty( $exclude_posts ) ) {
			$exclude_post_ids = array_map( 'intval', array_filter( explode( ',', $exclude_posts ) ) );
			if ( ! empty( $exclude_post_ids ) ) {
				if ( ! isset( $args['exclude_post_ids'] ) ) {
					$args['exclude_post_ids'] = array();
				}
				$args['exclude_post_ids'] = array_merge( $args['exclude_post_ids'], $exclude_post_ids );
			}
		}

		// Get recommendations using the global contextual function.
		$recommendations = supercharger_get_contextual_recommendations( $count, $args );

		// Track shown posts if avoid_duplicates is enabled.
		if ( $avoid_duplicates && ! empty( $recommendations ) ) {
			foreach ( $recommendations as $recommendation ) {
				if ( isset( $recommendation['post_id'] ) ) {
					supercharger_track_shown_post( (int) $recommendation['post_id'] );
				}
			}
		}

		return $recommendations;
	}

	/**
	 * Get template path with theme override support
	 *
	 * Universal method for getting template paths across all modules.
	 * Checks for theme overrides before falling back to module templates.
	 *
	 * @param string $template_name Template file name.
	 * @param string $subfolder     Optional subfolder in theme (defaults to module slug).
	 * @return string Full template path.
	 */
	protected function get_template_path( string $template_name, string $subfolder = '' ): string {
		if ( empty( $subfolder ) ) {
			$subfolder = $this->slug;
		}

		// Remove 'ai-' prefix from subfolder for cleaner theme structure.
		$subfolder = str_replace( 'ai-', '', $subfolder );

		// Check theme override.
		$theme_template = locate_template( "supercharger/{$subfolder}/" . $template_name );

		if ( $theme_template ) {
			return $theme_template;
		}

		// Return module template path.
		return $this->get_module_directory() . '/templates/' . $template_name;
	}

	/**
	 * Render module preview
	 *
	 * Default implementation that directly renders the module widget.
	 * Bypasses apply_to_content to avoid enable_auto_insert check.
	 *
	 * @param \WP_Post $post Post object for preview context.
	 * @param string   $mode Preview mode: 'real' or 'dummy'.
	 * @return void
	 */
	public function render_preview( \WP_Post $post, string $mode ): void {
		// Save parameter before declaring global.
		$preview_post = $post;

		// Setup global post for widgets that use it.
		global $post;
		$original_post = $post;

		$post = $preview_post;
		setup_postdata( $post );

		try {
			// Render the module widget directly.
			$this->render_preview_widget( $preview_post, $mode );
		} catch ( \Exception $e ) {
			echo '<div style="padding: 20px; text-align: center; color: #ef4444; background: #fee2e2; border-radius: 8px;">';
			echo '<strong>' . esc_html__( 'Preview Error:', 'supercharger' ) . '</strong><br>';
			echo '<code>' . esc_html( $e->getMessage() ) . '</code>';
			echo '</div>';
		}

		// Restore original post.
		$post = $original_post;
		wp_reset_postdata();
	}

	/**
	 * Render the module widget for preview
	 *
	 * This method should be overridden by modules that have specific rendering logic.
	 * Default implementation tries to detect the module type and render accordingly.
	 *
	 * @param \WP_Post $post Post object.
	 * @param string   $mode Preview mode: 'real' or 'dummy'.
	 * @return void
	 */
	protected function render_preview_widget( \WP_Post $post, string $mode ): void {
		// Priority 1: Check if module has get_module_data method (data-based modules).
		// This includes modules that ALSO have generation tasks (like ai-continue-reading-chips).
		if ( method_exists( $this, 'get_module_data' ) ) {
			$this->render_data_preview( $post, $mode );
			return;
		}

		// Priority 2: Check if module has generation tasks (generation-only modules like ai-content-summarizer).
		if ( ! empty( $this->generation_tasks ) ) {
			$this->render_generation_preview( $post, $mode );
			return;
		}

		// Fallback: Show message that module doesn't support preview yet.
		echo '<div style="padding: 20px; text-align: center; color: #6b7280; background: #f3f4f6; border-radius: 8px;">';
		echo '<strong>' . esc_html( $this->get_title() ) . '</strong><br>';
		echo esc_html__( 'Preview not yet configured for this module type.', 'supercharger' );
		echo '</div>';
	}

	/**
	 * Render preview for generation-based modules
	 *
	 * @param \WP_Post $post Post object.
	 * @param string   $mode Preview mode.
	 * @return void
	 */
	protected function render_generation_preview( \WP_Post $post, string $mode ): void {
		// Get first generation task.
		$task_id = array_key_first( $this->generation_tasks );
		if ( ! $task_id ) {
			return;
		}

		$task = $this->generation_tasks[ $task_id ];

		// Get content: real or dummy.
		if ( 'real' === $mode ) {
			$content = $this->get_generated_content( $post->ID, $task_id );
		} else {
			// Call dummy_response callback if available.
			if ( isset( $task['dummy_response'] ) && is_callable( $task['dummy_response'] ) ) {
				$content = call_user_func( $task['dummy_response'], $post );
			} else {
				$dummy_data = $this->get_preview_dummy_data();
				$content    = $dummy_data['content'] ?? __( 'Sample generated content for preview.', 'supercharger' );
			}
		}

		// If no content, show placeholder.
		if ( empty( $content ) ) {
			echo '<div style="padding: 20px; text-align: center; color: #6b7280; background: #f3f4f6; border-radius: 8px;">';
			echo esc_html__( 'No content available for preview.', 'supercharger' );
			echo '</div>';
			return;
		}

		// Call render_widget if it exists.
		if ( method_exists( $this, 'render_widget' ) ) {
			// Decode JSON if content is JSON string.
			$data = json_decode( $content, true );
			if ( json_last_error() === JSON_ERROR_NONE && is_array( $data ) ) {
				call_user_func( 'printf', '%s', $this->render_widget( $data ) );
			} else {
				call_user_func( 'printf', '%s', $this->render_widget( $content ) );
			}
		} else {
			call_user_func( 'printf', '%s', $content );
		}
	}

	/**
	 * Render preview for data-based modules
	 *
	 * @param \WP_Post $post Post object.
	 * @param string   $mode Preview mode.
	 * @return void
	 */
	protected function render_data_preview( \WP_Post $post, string $mode ): void {
		if ( 'real' === $mode ) {
			// Call get_module_data with appropriate parameters based on method signature.
			$reflection = new \ReflectionMethod( $this, 'get_module_data' );
			$params     = $reflection->getParameters();

			if ( empty( $params ) ) {
				// No parameters (e.g., ai-footer-recirculation).
				$data = $this->get_module_data();
			} elseif ( count( $params ) === 1 ) {
				// One parameter: post_id (e.g., ai-continue-reading-chips).
				$data = $this->get_module_data( $post->ID );
			} else {
				// Multiple parameters (e.g., ai-recommendations with limit).
				$limit = (int) $this->get_setting( 'default_limit', 5 );
				$data  = $this->get_module_data( $post->ID, $limit );
			}
		} else {
			// Get dummy data.
			$dummy_data = $this->get_preview_dummy_data();
			$data       = $dummy_data['items'] ?? array();
		}

		// If no data, show placeholder.
		if ( empty( $data ) ) {
			echo '<div style="padding: 20px; text-align: center; color: #6b7280; background: #f3f4f6; border-radius: 8px;">';
			echo esc_html__( 'No items available for preview.', 'supercharger' );
			echo '</div>';
			return;
		}

		// Call render_widget if it exists.
		if ( method_exists( $this, 'render_widget' ) ) {
			call_user_func( 'printf', '%s', $this->render_widget( $data ) );
		} else {
			call_user_func( 'printf', '%s', '<pre>' . esc_html( wp_json_encode( $data, JSON_PRETTY_PRINT ) ) . '</pre>' );
		}
	}

	/**
	 * Get dummy data for preview
	 *
	 * Default implementation - modules can override for custom dummy data.
	 *
	 * @return array<string, mixed> Dummy data array.
	 */
	public function get_preview_dummy_data(): array {
		$dummy_items = array(
			array(
				'post_id'    => 1,
				'ID'         => 1,
				'post_title' => __( 'Related Article 1', 'supercharger' ),
				'permalink'  => '#',
				'thumbnail'  => '',
				'excerpt'    => __( 'Sample excerpt for the first related article.', 'supercharger' ),
				'similarity' => 0.85,
			),
			array(
				'post_id'    => 2,
				'ID'         => 2,
				'post_title' => __( 'Related Article 2', 'supercharger' ),
				'permalink'  => '#',
				'thumbnail'  => '',
				'excerpt'    => __( 'Sample excerpt for the second related article.', 'supercharger' ),
				'similarity' => 0.78,
			),
			array(
				'post_id'    => 3,
				'ID'         => 3,
				'post_title' => __( 'Related Article 3', 'supercharger' ),
				'permalink'  => '#',
				'thumbnail'  => '',
				'excerpt'    => __( 'Sample excerpt for the third related article.', 'supercharger' ),
				'similarity' => 0.72,
			),
			array(
				'post_id'    => 4,
				'ID'         => 4,
				'post_title' => __( 'Related Article 4', 'supercharger' ),
				'permalink'  => '#',
				'thumbnail'  => '',
				'excerpt'    => __( 'Sample excerpt for the fourth related article.', 'supercharger' ),
				'similarity' => 0.68,
			),
			array(
				'post_id'    => 5,
				'ID'         => 5,
				'post_title' => __( 'Related Article 5', 'supercharger' ),
				'permalink'  => '#',
				'thumbnail'  => '',
				'excerpt'    => __( 'Sample excerpt for the fifth related article.', 'supercharger' ),
				'similarity' => 0.65,
			),
		);

		return array(
			'title'   => __( 'Sample Article Title', 'supercharger' ),
			'excerpt' => __( 'This is a sample excerpt for preview purposes. It demonstrates how the module will appear with actual content.', 'supercharger' ),
			'content' => __( 'This is sample content for the preview. The actual module will use real generated content from AI.', 'supercharger' ),
			'items'   => $dummy_items, // For data-based modules.
		);
	}

	// =============================================================================
	// GUTENBERG BLOCK METHODS
	// =============================================================================

	/**
	 * Register Gutenberg blocks for this module.
	 *
	 * Override in child class to register module-specific blocks.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		// Get blocks directory.
		$blocks_dir = $this->get_module_directory() . '/blocks';

		if ( ! is_dir( $blocks_dir ) ) {
			return;
		}

		// Scan for block directories.
		$block_dirs = glob( $blocks_dir . '/*', GLOB_ONLYDIR );

		foreach ( $block_dirs as $block_dir ) {
			$block_json = $block_dir . '/block.json';

			if ( ! file_exists( $block_json ) ) {
				continue;
			}

			// Register block with render callback.
			register_block_type(
				$block_json,
				array(
					'render_callback' => array( $this, 'render_block_callback' ),
				)
			);
		}
	}

	/**
	 * Render block callback.
	 *
	 * This is the server-side render callback for Gutenberg blocks.
	 * Override in child class for custom rendering logic.
	 *
	 * @param array     $attributes Block attributes.
	 * @param string    $content    Block content.
	 * @param \WP_Block $block      Block instance.
	 * @return string Rendered block HTML.
	 */
	public function render_block_callback( array $attributes, string $content, \WP_Block $block ): string {
		// Get post ID from block context.
		$post_id = $block->context['postId'] ?? get_the_ID();

		if ( ! $post_id ) {
			return '';
		}

		return $this->render_block( $attributes, $post_id );
	}

	/**
	 * Render block HTML.
	 *
	 * Override in child class to provide module-specific block rendering.
	 *
	 * @param array $attributes Block attributes.
	 * @param int   $post_id    Post ID.
	 * @return string Rendered block HTML.
	 */
	public function render_block( array $attributes, int $post_id ): string {
		return '';
	}

	/**
	 * Merge block attributes with module settings.
	 *
	 * Block attributes with empty/null/zero values fall back to module settings.
	 *
	 * @param array  $attributes Block attributes.
	 * @param string $setting_key Module setting key.
	 * @param mixed  $default Default value if both are empty.
	 * @return mixed Merged value.
	 */
	protected function get_block_setting( array $attributes, string $setting_key, $default = null ) {
		// Map common block attribute names to setting keys.
		$attribute_map = array(
			'widget_title' => 'widgetTitle',
			'limit'        => 'limit',
			'layout'       => 'layout',
		);

		// Get attribute key (might be camelCase in block).
		$attr_key = $attribute_map[ $setting_key ] ?? $setting_key;

		// Check if block has a non-empty value.
		if ( isset( $attributes[ $attr_key ] ) && '' !== $attributes[ $attr_key ] && 0 !== $attributes[ $attr_key ] ) {
			return $attributes[ $attr_key ];
		}

		// Fall back to module setting.
		return $this->get_setting( $setting_key, $default );
	}
}
