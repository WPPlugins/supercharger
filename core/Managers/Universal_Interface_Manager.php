<?php
/**
 * Universal Interface Manager for Supercharger
 * Handles interfaces for modules, extensions, and main plugin
 *
 * @package Supercharger\Core\Managers
 */

declare(strict_types=1);

namespace Supercharger\Core\Managers;

use Supercharger\Core\Database\Options_Store;
use Supercharger\Core\Utils\Field_Validator;
use Supercharger\Core\Utils\Field_Normalizer;

/**
 * Universal Interface Manager class
 */
class Universal_Interface_Manager {

	/**
	 * Singleton instance
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Options store instance
	 *
	 * @var Options_Store|null
	 */
	private ?Options_Store $options_store = null;

	/**
	 * Field validator instance
	 *
	 * @var Field_Validator|null
	 */
	private ?Field_Validator $field_validator = null;

	/**
	 * Cached field definitions
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $cached_fields = array();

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
	 * Private constructor for singleton pattern
	 */
	private function __construct() {
		$this->options_store   = new Options_Store();
		$this->field_validator = new Field_Validator();
	}

	/**
	 * Load configuration from module or extension
	 *
	 * @param string $type   Type: 'module' or 'extension'.
	 * @param string $slug   Module/extension slug.
	 * @param string $path   Path to the module/extension directory.
	 * @return array<string, mixed>
	 */
	public function load_config( string $type, string $slug, string $path ): array {
		$cache_key = $type . '_' . $slug;

		if ( isset( $this->cached_fields[ $cache_key ] ) ) {
			return $this->cached_fields[ $cache_key ];
		}

		$interface_file = trailingslashit( $path ) . 'interface.php';
		$config         = array();

		if ( file_exists( $interface_file ) && is_readable( $interface_file ) ) {
			// Include the interface file and expect it to return an array.
			$loaded_config = include $interface_file;

			if ( is_array( $loaded_config ) ) {
				$config = $loaded_config;
			}
		}

		// Cache the configuration.
		$this->cached_fields[ $cache_key ] = $config;

		return $config;
	}

	/**
	 * Get all settings for a module or extension
	 *
	 * @param string $type   Type: 'module' or 'extension'.
	 * @param string $slug   Module/extension slug.
	 * @param array  $config Configuration array with 'fields' key.
	 * @return array<string, mixed>
	 */
	public function get_all_settings( string $type, string $slug, array $config ): array {
		$settings = array();

		// Use the 'fields' array directly.
		foreach ( $config['fields'] as $field_key => $field_config ) {
			if ( in_array( $field_config['type'] ?? '', array( 'separator', 'heading', 'divider', 'title', 'custom' ), true ) ) {
				continue; // Skip visual elements and custom fields.
			}

			// Check if value exists in DB first.
			$stored_value  = $this->options_store->get_option( $type, $field_key, null, $slug );
			$value_from_db = null !== $stored_value;

			// Use stored value if exists, otherwise use default.
			if ( ! $value_from_db ) {
				$stored_value = $field_config['default'] ?? null;
			}

			// Validate style_preset to ensure it's enabled.
			if ( 'style_preset' === $field_key && is_string( $stored_value ) ) {
				$stored_value = supercharger_validate_style_preset( $stored_value );
			}

			/** This filter is documented in core/Abstracts/Abstract_Module.php */
			$stored_value = apply_filters( 'supercharger_module_setting_value', $stored_value, $field_key, $slug );

			$settings[ $field_key ] = $this->normalize_field_value( $stored_value, $field_config, $value_from_db );
		}

		return $settings;
	}

	/**
	 * Normalize stored value for frontend consumers.
	 *
	 * @param mixed                $value        Stored value.
	 * @param array<string, mixed> $field_config Field configuration.
	 * @param bool                 $from_db      Whether value came from database.
	 * @return mixed
	 */
	private function normalize_field_value( $value, array $field_config, bool $from_db = true ) {
		return Field_Normalizer::normalize_field_value( $value, $field_config, $from_db );
	}

	/**
	 * Update multiple settings for a module or extension
	 *
	 * @param string $type         Type: 'module' or 'extension'.
	 * @param string $slug         Module/extension slug.
	 * @param array  $fields       Field definitions.
	 * @param array  $new_settings Settings to update.
	 * @return array Array with success, errors, and settings keys.
	 */
	public function update_settings( string $type, string $slug, array $fields, array $new_settings ): array {
		$success          = true;
		$updated_settings = array();

		/**
		 * Filters whether the current site has Pro-tier access.
		 *
		 * The Pro plugin hooks into this filter to grant access. When no Pro
		 * plugin is installed the filter returns false and pro_only fields
		 * are stripped before they reach validation/storage.
		 *
		 * @param bool $has_pro_access Default false.
		 */
		$has_pro_access = (bool) apply_filters( 'supercharger_has_pro_access', false );

		if ( ! $has_pro_access ) {
			foreach ( $new_settings as $field_key => $value ) {
				$field_config = $this->field_validator->find_field_config_in_interface( $field_key, $fields );
				if ( null !== $field_config && ! empty( $field_config['pro_only'] ) ) {
					unset( $new_settings[ $field_key ] );
				}
			}
		}

		// Validate all fields first using interface field finder.
		$validation_errors = $this->field_validator->validate_multiple_fields(
			$new_settings,
			$fields,
			array( $this->field_validator, 'find_field_config_in_interface' )
		);

		foreach ( $new_settings as $field_key => $value ) {
			// Skip if validation failed for this field.
			if ( isset( $validation_errors[ $field_key ] ) ) {
				continue;
			}

			// Find field configuration.
			$field_config = $this->field_validator->find_field_config_in_interface( $field_key, $fields );
			if ( null === $field_config ) {
				continue;
			}

			// Sanitize value.
			$sanitized_value = $this->field_validator->sanitize_field_value( $value, $field_config );

			// Update setting.
			$update_result = $this->options_store->update_option( $type, $field_key, $sanitized_value, $slug );
			if ( ! $update_result ) {
				$success = false;
			} else {
				$updated_settings[ $field_key ] = $sanitized_value;
			}
		}

		$result = array(
			'success'  => $success,
			'errors'   => $validation_errors,
			'settings' => $updated_settings,
		);

		return $result;
	}

	/**
	 * Get validation errors from last update
	 *
	 * @return array<string, string>
	 */
	public function get_validation_errors(): array {
		return $this->field_validator->get_validation_errors();
	}

	/**
	 * Safely extract the fields array from a module/extension configuration.
	 *
	 * @param array<string, mixed> $config Configuration array returned by interface.php.
	 * @return array<string, array<string, mixed>>
	 */
	public function get_fields_from_config( array $config ): array {
		return ( isset( $config['fields'] ) && is_array( $config['fields'] ) ) ? $config['fields'] : array();
	}

	/**
	 * Get hash_bind settings for a module.
	 *
	 * Returns field values for all fields marked with hash_bind = true.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $module_path Module directory path.
	 * @return array<string, mixed> Array of field_key => setting_value.
	 */
	public function get_hash_bind_settings( string $module_slug, string $module_path ): array {
		$hash_settings = array();

		// Load cached configuration.
		$config = $this->load_config( 'module', $module_slug, $module_path );

		if ( empty( $config['fields'] ) ) {
			return $hash_settings;
		}

		// Find fields with hash_bind = true and get their current values.
		foreach ( $config['fields'] as $field_key => $field_config ) {
			if ( empty( $field_config['hash_bind'] ) ) {
				continue;
			}

			$hash_settings[ $field_key ] = supercharger_get_module_setting(
				$module_slug,
				$field_key,
				$field_config['default'] ?? null
			);
		}

		return $hash_settings;
	}
}
