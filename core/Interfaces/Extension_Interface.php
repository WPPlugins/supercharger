<?php
/**
 * Extension Interface for Supercharger
 *
 * @package Supercharger\Core\Interfaces
 */

declare(strict_types=1);

namespace Supercharger\Core\Interfaces;

/**
 * Interface for all extensions in the Supercharger plugin
 */
interface Extension_Interface {

	/**
	 * Get the extension slug
	 *
	 * @return string Unique slug [a-z0-9-]
	 */
	public function get_slug(): string;

	/**
	 * Get the extension directory path
	 *
	 * @return string|null
	 */
	public function get_path(): ?string;

	/**
	 * Get the extension title
	 *
	 * @return string Human-readable name
	 */
	public function get_title(): string;

	/**
	 * Get the extension description
	 *
	 * @return string Brief description
	 */
	public function get_description(): string;

	/**
	 * Get extension version
	 *
	 * @return string Semver format, e.g. '0.1.0'
	 */
	public function get_version(): string;

	/**
	 * Get required license tier for this extension
	 *
	 * Example values: 'free', 'pro', 'enterprise'
	 *
	 * @return string
	 */
	public function get_required_license(): string;

	/**
	 * Get extension icon
	 *
	 * @return string data:svg+xml;base64 or dashicon/class
	 */
	public function get_icon(): string;

	/**
	 * Get extension category
	 *
	 * @return string 'Search'|'Reading'|'Navigation'|'Retention'|'Utility'
	 */
	public function get_category(): string;

	/**
	 * Check if extension can work standalone (without being attached to a module)
	 *
	 * @return bool
	 */
	public function is_standalone(): bool;

	/**
	 * Register WordPress hooks for the extension
	 * Called ONLY when extension is enabled and either:
	 * (a) attached to active module(s), or
	 * (b) working standalone
	 *
	 * @return void
	 */
	public function register_hooks(): void;

	/**
	 * Check if extension has settings
	 *
	 * @return bool
	 */
	public function has_settings(): bool;

	/**
	 * Load settings fields for this extension
	 *
	 * @return array<string, mixed>
	 */
	public function load_settings_fields(): array;

	/**
	 * Load custom tabs for this extension
	 *
	 * @return array<string, mixed>
	 */
	public function load_custom_tabs(): array;
}
