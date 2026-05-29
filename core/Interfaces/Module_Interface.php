<?php
/**
 * Module Interface for Supercharger
 *
 * @package Supercharger\Core\Interfaces
 */

declare(strict_types=1);

namespace Supercharger\Core\Interfaces;

/**
 * Interface for all modules in the Supercharger plugin
 */
interface Module_Interface {

	/**
	 * Get the module slug
	 *
	 * @return string
	 */
	public function get_slug(): string;

	/**
	 * Get the module directory path
	 *
	 * @return string|null
	 */
	public function get_path(): ?string;

	/**
	 * Get the module title
	 *
	 * @return string
	 */
	public function get_title(): string;

	/**
	 * Get the module description
	 *
	 * @return string
	 */
	public function get_description(): string;

	/**
	 * Get required license tier for this module
	 *
	 * Example values: 'free', 'pro', 'enterprise'
	 *
	 * @return string
	 */
	public function get_required_license(): string;

	/**
	 * Check if current license satisfies module requirement
	 *
	 * @return bool
	 */
	public function has_required_license(): bool;

	/**
	 * Check if the module is enabled
	 *
	 * @return bool
	 */
	public function is_enabled(): bool;

	/**
	 * Enable or disable the module
	 *
	 * @param bool $enabled Whether to enable the module.
	 * @return void
	 */
	public function set_enabled( bool $enabled ): void;

	/**
	 * Register admin UI elements for the module
	 *
	 * @return void
	 */
	public function register_admin_ui(): void;

	/**
	 * Register frontend assets for the module
	 *
	 * @return void
	 */
	public function register_frontend_assets(): void;

	/**
	 * Register WordPress hooks for the module
	 *
	 * @return void
	 */
	public function register_hooks(): void;

	/**
	 * Get module version
	 *
	 * @return string
	 */
	public function get_version(): string;

	/**
	 * Get module category
	 *
	 * @return string
	 */
	public function get_category(): string;

	/**
	 * Get module icon
	 *
	 * @return string|null
	 */
	public function get_icon(): ?string;

	/**
	 * Get documentation URL
	 *
	 * @return string|null
	 */
	public function get_docs_url(): ?string;

	/**
	 * Get module dependencies
	 *
	 * @return array<string>
	 */
	public function get_dependencies(): array;

	/**
	 * Check if module is enabled by default
	 *
	 * @return bool
	 */
	public function is_enabled_by_default(): bool;

	/**
	 * Get frontend entry file
	 *
	 * @return string|null
	 */
	public function get_entry_front(): ?string;

	/**
	 * Get admin entry file
	 *
	 * @return string|null
	 */
	public function get_entry_admin(): ?string;

	/**
	 * Get REST namespace
	 *
	 * @return string
	 */
	public function get_rest_namespace(): string;

	/**
	 * Check if module has settings
	 *
	 * @return bool
	 */
	public function has_settings(): bool;

	/**
	 * Load settings fields for this module
	 *
	 * @return array<string, mixed>
	 */
	public function load_settings_fields(): array;

	/**
	 * Load custom tabs for this module
	 *
	 * @return array<string, mixed>
	 */
	public function load_custom_tabs(): array;

	/**
	 * Render module preview
	 *
	 * Optional method for custom preview rendering.
	 * If not implemented, default preview will be shown.
	 *
	 * @param \WP_Post $post Post object for preview context.
	 * @param string   $mode Preview mode: 'real' or 'dummy'.
	 * @return void
	 */
	public function render_preview( \WP_Post $post, string $mode ): void;

	/**
	 * Get dummy data for preview
	 *
	 * Optional method to provide module-specific dummy data.
	 * Used when rendering dummy preview mode.
	 *
	 * @return array<string, mixed> Dummy data array.
	 */
	public function get_preview_dummy_data(): array;
}
