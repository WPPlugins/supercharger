<?php
/**
 * Abstract Extension class for Supercharger
 *
 * @package Supercharger\Core\Abstracts
 */

declare(strict_types=1);

namespace Supercharger\Core\Abstracts;

use Supercharger\Core\Interfaces\Extension_Interface;
use Supercharger\Bootstrap\Extension_Registry;

/**
 * Abstract base class for all extensions
 */
abstract class Abstract_Extension implements Extension_Interface {

	/**
	 * Extension slug
	 *
	 * @var string
	 */
	protected string $slug;

	/**
	 * Extension title
	 *
	 * @var string
	 */
	protected string $title;

	/**
	 * Extension description
	 *
	 * @var string
	 */
	protected string $description;

	/**
	 * Extension version
	 *
	 * @var string
	 */
	protected string $version;

	/**
	 * Required license tier for this extension
	 *
	 * @var string 'free' | 'pro' | future tiers
	 */
	protected string $required_license;

	/**
	 * Extension icon
	 *
	 * @var string
	 */
	protected string $icon;

	/**
	 * Extension category
	 *
	 * @var string
	 */
	protected string $category;

	/**
	 * Whether extension can work standalone
	 *
	 * @var bool
	 */
	protected bool $standalone;

	/**
	 * Constructor
	 *
	 * @param string $slug Extension slug.
	 */
	public function __construct( string $slug ) {
		$this->slug = $slug;
		$this->set_defaults();
	}

	/**
	 * Set default values
	 *
	 * @return void
	 */
	protected function set_defaults(): void {
		$this->required_license = 'free';
		$this->icon             = 'dashicons-admin-plugins';
		$this->category         = 'Utility';
		$this->standalone       = false;
	}

	/**
	 * Get the extension slug
	 *
	 * @return string
	 */
	public function get_slug(): string {
		return $this->slug;
	}

	/**
	 * Get the extension directory path
	 *
	 * @return string|null
	 */
	public function get_path(): ?string {
		return $this->get_extension_directory();
	}

	/**
	 * Get the extension title
	 *
	 * @return string
	 */
	public function get_title(): string {
		return $this->title;
	}

	/**
	 * Get the extension description
	 *
	 * @return string
	 */
	public function get_description(): string {
		return $this->description;
	}

	/**
	 * Get extension version
	 *
	 * @return string
	 */
	public function get_version(): string {
		return $this->version;
	}

	/**
	 * Get required license tier for this extension
	 *
	 * @return string
	 */
	public function get_required_license(): string {
		return $this->required_license;
	}

	/**
	 * Get extension icon
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return $this->icon;
	}

	/**
	 * Get extension category
	 *
	 * @return string
	 */
	public function get_category(): string {
		return $this->category;
	}

	/**
	 * Check if extension can work standalone
	 *
	 * @return bool
	 */
	public function is_standalone(): bool {
		return $this->standalone;
	}

	/**
	 * Register WordPress hooks for the extension
	 *
	 * @return void
	 */
	abstract public function register_hooks(): void;

	/**
	 * Get setting value
	 *
	 * @param string $key Setting key.
	 * @param mixed  $fallback Default value.
	 * @return mixed Option value or default.
	 */
	protected function get_setting( string $key, $fallback = null ) {

		return supercharger_get_extension_setting( $this->slug, $key, $fallback );
	}

	/**
	 * Update setting value
	 *
	 * @param string $key Setting key.
	 * @param mixed  $value Setting value.
	 * @return bool True on success, false on failure.
	 */
	protected function update_setting( string $key, $value ): bool {

		return supercharger_update_extension_setting( $this->slug, $key, $value );
	}

	/**
	 * Add setting value
	 *
	 * @param string $key Setting key.
	 * @param mixed  $value Setting value.
	 * @return bool True on success, false on failure.
	 */
	protected function supercharger_add_setting( string $key, $value ): bool {

		return supercharger_add_extension_setting( $this->slug, $key, $value );
	}

	/**
	 * Delete setting value
	 *
	 * @param string $key Setting key.
	 * @return bool True on success, false on failure.
	 */
	protected function delete_setting( string $key ): bool {

		return supercharger_delete_extension_setting( $this->slug, $key );
	}

	/**
	 * Check if extension has settings interface
	 *
	 * @return bool True if extension has settings.
	 */
	public function has_settings(): bool {
		$extension_dir = $this->get_extension_directory();
		if ( ! $extension_dir ) {
			return false;
		}

		$interface_file = trailingslashit( $extension_dir ) . 'interface.php';
		return file_exists( $interface_file ) && is_readable( $interface_file );
	}

	/**
	 * Get extension directory path
	 *
	 * @return string|null Extension directory path or null if not found.
	 */
	protected function get_extension_directory(): ?string {
		// Try to get directory from reflection.
		try {
			$reflection = new \ReflectionClass( $this );
			$file_path  = $reflection->getFileName();

			if ( $file_path ) {
				return dirname( $file_path );
			}
		} catch ( \Exception $e ) {
			// Silent failure.
		}

		// Fallback: construct path based on slug.
		$extensions_dir = SUPERCHARGER_PLUGIN_DIR . 'extensions/' . $this->slug;
		if ( is_dir( $extensions_dir ) ) {
			return $extensions_dir;
		}

		return null;
	}

	/**
	 * Load settings fields for this extension
	 *
	 * @return array<string, mixed> Field definitions.
	 */
	public function load_settings_fields(): array {
		$extension_dir = $this->get_extension_directory();
		if ( ! $extension_dir ) {
			return array();
		}

		$settings_manager = \Supercharger\Core\Settings\Universal_Settings_Manager::instance();
		return $settings_manager->load_fields( 'extension', $this->slug, $extension_dir );
	}

	/**
	 * Load custom tabs for this extension
	 *
	 * @return array<string, mixed> Tab definitions.
	 */
	public function load_custom_tabs(): array {
		$extension_dir = $this->get_extension_directory();
		if ( ! $extension_dir ) {
			return array();
		}

		$settings_manager = \Supercharger\Core\Settings\Universal_Settings_Manager::instance();
		return $settings_manager->load_tabs( 'extension', $this->slug, $extension_dir );
	}
}
