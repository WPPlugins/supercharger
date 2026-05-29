<?php
/**
 * Field Validator utility class for Supercharger
 *
 * @package Supercharger\Core\Utils
 */

declare(strict_types=1);

namespace Supercharger\Core\Utils;

/**
 * Field Validator class for unified field validation and sanitization
 */
class Field_Validator {

	/**
	 * Validation errors from last validation
	 *
	 * @var array<string, string>
	 */
	private array $validation_errors = array();

	/**
	 * Get validation errors from last validation
	 *
	 * @return array<string, string>
	 */
	public function get_validation_errors(): array {
		return $this->validation_errors;
	}

	/**
	 * Clear validation errors
	 *
	 * @return void
	 */
	public function clear_validation_errors(): void {
		$this->validation_errors = array();
	}

	/**
	 * Validate field value
	 *
	 * @param string               $field_key    Field key.
	 * @param mixed                $value        Value to validate.
	 * @param array<string, mixed> $field_config Field configuration.
	 * @return bool|string True if valid, error message if invalid.
	 */
	public function validate_field_value( string $field_key, $value, array $field_config ) {
		$validation = $field_config['validation'] ?? array();

		// Required validation.
		if ( ! empty( $validation['required'] ) && empty( $value ) ) {
			return $validation['message'] ?? __( 'This field is required.', 'supercharger' );
		}

		// Pattern validation.
		if ( ! empty( $validation['pattern'] ) && ! empty( $value ) ) {
			if ( ! preg_match( $validation['pattern'], $value ) ) {
				return $validation['message'] ?? __( 'Invalid format.', 'supercharger' );
			}
		}

		// Dimension validation (auto-validation for dimension type).
		if ( 'dimension' === ( $field_config['type'] ?? '' ) ) {
			$dimension_value = $value;
			$attributes      = $field_config['attributes'] ?? array();
			$allow_shorthand = ! empty( $attributes['allow_shorthand'] );

			// If value is an array (global support), extract the actual value.
			if ( is_array( $value ) ) {
				// Skip validation if using global styles.
				if ( ! empty( $value['use_global'] ) ) {
					return true;
				}
				$dimension_value = $value['value'] ?? '';
			}

			// Skip empty values (already handled by required validation).
			if ( '' === trim( (string) $dimension_value ) ) {
				return true;
			}

			// Validate dimension format.
			$single_pattern = '/^-?\d+\.?\d*(px|rem|em|%|vh|vw|vmin|vmax|ch|ex)?$/i';
			$parts          = $allow_shorthand ? preg_split( '/\s+/', trim( (string) $dimension_value ) ) : array( trim( (string) $dimension_value ) );
			$is_valid       = ! empty( $parts ) && array_reduce(
				$parts,
				function ( bool $carry, string $part ) use ( $single_pattern ): bool {
					return $carry && preg_match( $single_pattern, $part ) === 1;
				},
				true
			);

			if ( ! $is_valid ) {
				if ( ! empty( $validation['message'] ) ) {
					return $validation['message'];
				}
				return __( 'Invalid dimension format. Use values like 16px, 2rem, 1.5em, or 100%.', 'supercharger' );
			}
		}

		// Number range validation.
		if ( 'number' === ( $field_config['type'] ?? '' ) && is_numeric( $value ) ) {
			$num_value = (float) $value;

			if ( isset( $validation['min'] ) && $num_value < $validation['min'] ) {
				/* translators: %s: minimum value for validation */
				return $validation['message'] ?? sprintf( __( 'Value must be at least %s.', 'supercharger' ), $validation['min'] );
			}

			if ( isset( $validation['max'] ) && $num_value > $validation['max'] ) {
				/* translators: %s: maximum value for validation */
				return $validation['message'] ?? sprintf( __( 'Value must be at most %s.', 'supercharger' ), $validation['max'] );
			}
		}

		return true;
	}

	/**
	 * Sanitize field value based on field configuration
	 *
	 * @param mixed                $value        Value to sanitize.
	 * @param array<string, mixed> $field_config Field configuration.
	 * @return mixed Sanitized value.
	 */
	public function sanitize_field_value( $value, array $field_config ) {
		$sanitize_callback = $field_config['sanitize_callback'] ?? null;

		// If no sanitize callback is provided, apply default sanitization based on field type.
		if ( null === $sanitize_callback || ( is_array( $sanitize_callback ) && empty( $sanitize_callback ) ) ) {
			return $this->apply_default_sanitization( $value, $field_config );
		}

		// Handle different callback formats.
		if ( is_string( $sanitize_callback ) && function_exists( $sanitize_callback ) ) {
			return call_user_func( $sanitize_callback, $value );
		}

		if ( is_array( $sanitize_callback ) && ! empty( $sanitize_callback ) ) {
			return call_user_func( $sanitize_callback, $value );
		}

		if ( is_callable( $sanitize_callback ) && ! is_array( $sanitize_callback ) ) {
			return call_user_func( $sanitize_callback, $value );
		}

		return $value;
	}

	/**
	 * Find field configuration by key
	 *
	 * @param string                              $field_key Field key to find.
	 * @param array<string, array<string, mixed>> $fields    All field definitions.
	 * @return array<string, mixed>|null Field configuration or null if not found.
	 */
	public function find_field_config_in_tabs( string $field_key, array $fields ): ?array {
		foreach ( $fields as $tab_config ) {
			if ( isset( $tab_config['fields'][ $field_key ] ) ) {
				return $tab_config['fields'][ $field_key ];
			}
		}

		return null;
	}

	/**
	 * Find field configuration by key in module/extension config
	 *
	 * @param string $field_key Field key to find.
	 * @param array  $config    Configuration array.
	 * @return array<string, mixed>|null Field configuration or null if not found.
	 */
	public function find_field_config_in_interface( string $field_key, array $config ): ?array {
		// Check if config has the 'fields' key (new interface structure).
		if ( isset( $config['fields'] ) && is_array( $config['fields'] ) ) {
			return $config['fields'][ $field_key ] ?? null;
		}

		return null;
	}

	/**
	 * Validate multiple fields
	 *
	 * @param array<string, mixed>                $new_settings Settings to validate.
	 * @param array<string, array<string, mixed>> $fields       Field definitions.
	 * @param callable|null                       $field_finder Field finder function.
	 * @return array<string, string> Validation errors array.
	 */
	public function validate_multiple_fields( array $new_settings, array $fields, ?callable $field_finder = null ): array {
		$this->validation_errors = array();

		if ( null === $field_finder ) {
			$field_finder = array( $this, 'find_field_config_in_tabs' );
		}

		foreach ( $new_settings as $field_key => $value ) {
			$field_config = call_user_func( $field_finder, $field_key, $fields );
			if ( null === $field_config ) {
				continue; // Skip unknown fields.
			}

			$validation_result = $this->validate_field_value( $field_key, $value, $field_config );
			if ( true !== $validation_result ) {
				$this->validation_errors[ $field_key ] = $validation_result;
			}
		}

		return $this->validation_errors;
	}

	/**
	 * Apply default sanitization based on field type
	 *
	 * @param mixed                $value        Value to sanitize.
	 * @param array<string, mixed> $field_config Field configuration.
	 * @return mixed Sanitized value.
	 */
	private function apply_default_sanitization( $value, array $field_config ) {
		$field_type = $field_config['type'] ?? '';

		switch ( $field_type ) {
			case 'switch':
			case 'toggle':
			case 'checkbox':
				// Boolean fields - ensure proper boolean conversion.
				return (bool) $value;

			case 'number':
			case 'range':
				// Numeric fields - ensure numeric conversion.
				if ( '' === $value || null === $value ) {
					return $field_config['default'] ?? 0;
				}
				return is_numeric( $value ) ? (float) $value : 0;

			case 'range_slider':
				// Range slider - array of two numbers [min, max].
				return $this->sanitize_range_slider_value( $value, $field_config );

			case 'text':
			case 'textarea':
				// Text fields - basic text sanitization.
				return sanitize_text_field( (string) $value );

			case 'email':
				// Email fields - proper email sanitization.
				return sanitize_email( (string) $value );

			case 'url':
				// URL fields - proper URL sanitization.
				return esc_url_raw( (string) $value );

			case 'color':
				return $this->sanitize_color_value( $value );

			case 'dimension':
				return $this->sanitize_dimension_value( $value );

			case 'typography':
				return $this->sanitize_typography_value( $value );

			case 'markdown':
				// Markdown fields - read-only, no sanitization needed for display.
				// These fields should not accept user input.
				return null;

			case 'utilities':
				// Utilities fields - read-only, component-based, no user input.
				return null;

			case 'preview':
				// Preview fields - read-only, no user input.
				return null;

			case 'module_stats':
			case 'cleanup_stats':
				// Stats display fields - read-only, no user input.
				return null;

			case 'fieldset':
			case 'fieldset_start':
			case 'fieldset_end':
			case 'title':
			case 'heading':
			case 'divider':
			case 'separator':
				// Visual/structural fields - no user input, no value to sanitize.
				return null;

			case 'select':
			case 'radio':
				// Special handling for style_preset fields - validate and fallback to enabled preset.
				if ( isset( $field_config['key'] ) && 'style_preset' === $field_config['key'] && is_string( $value ) ) {
					return supercharger_validate_style_preset( $value );
				}

				// Choice fields - ensure value is one of the allowed options.
				$options = $field_config['options'] ?? array();
				if ( ! empty( $options ) && is_array( $options ) ) {
					return in_array( $value, array_keys( $options ), true ) ? $value : ( $field_config['default'] ?? '' );
				}
				return sanitize_text_field( (string) $value );

			case 'multiselect':
			case 'checkboxes':
				// Multi-choice fields - ensure array and validate each option.
				if ( ! is_array( $value ) ) {
					return array();
				}
				$options = $field_config['options'] ?? array();
				if ( ! empty( $options ) && is_array( $options ) ) {
					return array_intersect( $value, array_keys( $options ) );
				}
				return array_map( 'sanitize_text_field', $value );

			case 'password':
				return (string) $value;

			case 'custom':
				return $value;

			default:
				return $value;
		}
	}

	/**
	 * Sanitize a font-family string while keeping safe characters.
	 *
	 * @param string $value Raw font family input.
	 * @return string
	 */
	private function sanitize_font_family( string $value ): string {
		$sanitized = trim( $value );

		if ( '' === $sanitized ) {
			return '';
		}

		if ( 'inherit' === strtolower( $sanitized ) ) {
			return 'inherit';
		}

		return preg_replace( '/[<>{}]/', '', $sanitized );
	}

	/**
	 * Sanitize structured typography values coming from the UI control.
	 *
	 * @param mixed $value Raw typography value.
	 * @return array<string, string|array>
	 */
	private function sanitize_typography_value( $value ): array {
		if ( is_string( $value ) && '' !== trim( $value ) ) {
			$value = array( 'font-family' => $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$use_global = null;
		if ( array_key_exists( 'use_global', $value ) ) {
			$use_global = (bool) $value['use_global'];
			unset( $value['use_global'] );
		}

		$sanitized = array();
		$allowed   = array(
			'font-family',
			'variant',
			'subsets',
			'font-weight',
			'font-style',
			'font-size',
			'line-height',
			'letter-spacing',
			'text-transform',
		);

		foreach ( $allowed as $key ) {
			if ( ! array_key_exists( $key, $value ) ) {
				continue;
			}

			$raw = $value[ $key ];

			switch ( $key ) {
				case 'font-family':
					$sanitized[ $key ] = $this->sanitize_font_family( (string) $raw );
					break;

				case 'subsets':
					$sanitized[ $key ] = is_array( $raw ) ? array_map( 'sanitize_text_field', $raw ) : array();
					break;

				case 'font-weight':
					if ( is_numeric( $raw ) ) {
						$sanitized[ $key ] = (string) absint( $raw );
					} else {
						$sanitized[ $key ] = sanitize_text_field( (string) $raw );
					}
					break;

				default:
					$sanitized[ $key ] = sanitize_text_field( (string) $raw );
			}
		}

		if ( null !== $use_global ) {
			$sanitized['use_global'] = $use_global;
		}

		return array_filter(
			$sanitized,
			function ( $item ) {
				if ( is_array( $item ) ) {
					return ! empty( $item );
				}
				return '' !== $item;
			}
		);
	}

	/**
	 * Sanitize structured color field values that can opt into global styles.
	 * Supports hex (#fff, #ffffff), rgb(), and rgba() formats.
	 *
	 * @param mixed $value Raw color value.
	 * @return string|array{value:string,value_dark:string,use_global:bool}
	 */
	private function sanitize_color_value( $value ) {
		if ( is_array( $value ) ) {
			$color = '';
			if ( isset( $value['value'] ) ) {
				$color = $this->sanitize_color_string( (string) $value['value'] );
			} elseif ( isset( $value['color'] ) ) {
				$color = $this->sanitize_color_string( (string) $value['color'] );
			}

			// Sanitize dark mode value if present.
			$color_dark = '';
			if ( isset( $value['value_dark'] ) ) {
				$color_dark = $this->sanitize_color_string( (string) $value['value_dark'] );
			}

			return array(
				'value'      => $color,
				'value_dark' => $color_dark,
				'use_global' => ! empty( $value['use_global'] ),
			);
		}

		return $this->sanitize_color_string( (string) $value );
	}

	/**
	 * Sanitize a color string. Supports hex, rgb(), and rgba() formats.
	 *
	 * @param string $color Raw color string.
	 * @return string Sanitized color or empty string if invalid.
	 */
	private function sanitize_color_string( string $color ): string {
		$color = trim( $color );

		if ( '' === $color ) {
			return '';
		}

		// Try hex color first (most common).
		$hex = sanitize_hex_color( $color );
		if ( $hex ) {
			return $hex;
		}

		// Try rgba(r, g, b, a) format.
		if ( preg_match( '/^rgba?\s*\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*([\d.]+))?\s*\)$/i', $color, $matches ) ) {
			$r = min( 255, max( 0, (int) $matches[1] ) );
			$g = min( 255, max( 0, (int) $matches[2] ) );
			$b = min( 255, max( 0, (int) $matches[3] ) );

			if ( isset( $matches[4] ) ) {
				$a = min( 1, max( 0, (float) $matches[4] ) );
				return sprintf( 'rgba(%d, %d, %d, %s)', $r, $g, $b, rtrim( rtrim( number_format( $a, 2 ), '0' ), '.' ) );
			}

			return sprintf( 'rgb(%d, %d, %d)', $r, $g, $b );
		}

		return '';
	}

	/**
	 * Sanitize structured dimension field values that can opt into global styles.
	 *
	 * @param mixed $value Raw dimension value.
	 * @return string|array{value:string,use_global:bool}
	 */
	private function sanitize_dimension_value( $value ) {
		if ( is_array( $value ) ) {
			$dimension_value = '';
			if ( isset( $value['value'] ) ) {
				$dimension_value = $this->sanitize_dimension_string( (string) $value['value'] );
			} elseif ( isset( $value['dimension'] ) ) {
				$dimension_value = $this->sanitize_dimension_string( (string) $value['dimension'] );
			}

			return array(
				'value'      => $dimension_value,
				'use_global' => ! empty( $value['use_global'] ),
			);
		}

		return $this->sanitize_dimension_string( (string) $value );
	}

	/**
	 * Sanitize dimension string (e.g., "16px", "2rem", "1rem 2rem", "10px 20px 10px 20px").
	 * Supports shorthand notation (multiple space-separated values).
	 *
	 * @param string $value Raw dimension value.
	 * @return string Sanitized dimension value.
	 */
	private function sanitize_dimension_string( string $value ): string {
		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		$single_pattern = '/^-?\d+\.?\d*(px|rem|em|%|vh|vw|vmin|vmax|ch|ex)?$/i';
		$parts          = preg_split( '/\s+/', $value );

		if ( empty( $parts ) ) {
			return '';
		}

		$sanitized_parts = array();
		foreach ( $parts as $part ) {
			if ( preg_match( $single_pattern, $part ) ) {
				$sanitized_parts[] = $part;
			} else {
				// Any invalid part invalidates the whole value.
				return '';
			}
		}

		return implode( ' ', $sanitized_parts );
	}

	/**
	 * Sanitize range slider value (array of two numbers).
	 *
	 * @param mixed                $value        Raw range slider value.
	 * @param array<string, mixed> $field_config Field configuration.
	 * @return array{0: int, 1: int} Sanitized range slider value.
	 */
	private function sanitize_range_slider_value( $value, array $field_config ): array {
		$attributes = $field_config['attributes'] ?? array();
		$min        = (int) ( $attributes['min'] ?? 1 );
		$max        = (int) ( $attributes['max'] ?? 10 );
		$default    = $field_config['default'] ?? array( $min, $max );

		if ( ! is_array( $value ) || count( $value ) !== 2 ) {
			return is_array( $default ) ? array_map( 'intval', $default ) : array( $min, $max );
		}

		$range_min = max( $min, min( $max, (int) $value[0] ) );
		$range_max = max( $min, min( $max, (int) $value[1] ) );

		// Ensure min <= max.
		if ( $range_min > $range_max ) {
			list( $range_min, $range_max ) = array( $range_max, $range_min );
		}

		return array( $range_min, $range_max );
	}
}
