<?php
/**
 * Dynamic style output builder for Supercharger
 *
 * @package Supercharger\Core\Managers
 */

declare(strict_types=1);

namespace Supercharger\Core\Managers;

use Supercharger\Bootstrap\Module_Registry;
use Supercharger\Bootstrap\Settings;
use Supercharger\Core\Utils\Color_Utils;

/**
 * Generates CSS from field output definitions provided by plugin settings and modules.
 */
class Style_Output_Manager {

	/**
	 * Typography CSS properties that can be output.
	 *
	 * @var array<string, array{property: string, load_font?: bool}>
	 */
	private const TYPOGRAPHY_PROPERTIES = array(
		'font-family'     => array(
			'property'  => 'font-family',
			'load_font' => true,
		),
		'font-weight'     => array( 'property' => 'font-weight' ),
		'font-style'      => array( 'property' => 'font-style' ),
		'font-size'       => array( 'property' => 'font-size' ),
		'line-height'     => array( 'property' => 'line-height' ),
		'letter-spacing'  => array( 'property' => 'letter-spacing' ),
		'text-transform'  => array( 'property' => 'text-transform' ),
	);

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Interface manager instance for resolving module configs.
	 *
	 * @var Universal_Interface_Manager
	 */
	private Universal_Interface_Manager $interface_manager;

	/**
	 * Fonts queued for loading on the frontend.
	 *
	 * @var array<string, bool>
	 */
	private array $fonts_to_enqueue = array();

	/**
	 * Get singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {
		$this->interface_manager = Universal_Interface_Manager::instance();
	}

	/**
	 * Generate CSS from plugin settings fields only.
	 *
	 * @return array{css:string,fonts:array<int,string>}
	 */
	public function generate_plugin_styles_only(): array {
		$this->fonts_to_enqueue = array();

		$css = $this->generate_plugin_styles();

		return array(
			'css'   => $css,
			'fonts' => array_keys( $this->fonts_to_enqueue ),
		);
	}

	/**
	 * Generate CSS from plugin settings fields.
	 */
	private function generate_plugin_styles(): string {
		$settings    = Settings::instance();
		$tabs        = $settings->get_fields();
		$values      = $settings->get_all_settings();
		$flat_fields = $this->flatten_tab_fields( $tabs );

		return $this->generate_from_fields( $flat_fields, $values, array() );
	}

	/**
	 * Generate CSS for a specific module.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $module_path Module directory path.
	 * @return array{css:string,fonts:array<int,string>}
	 */
	public function generate_module_styles_for_module( string $module_slug, string $module_path ): array {
		$this->fonts_to_enqueue = array();

		$style_preset = sanitize_key( supercharger_get_module_setting( $module_slug, 'style_preset', 'standard' ) );
		if ( 'none' === $style_preset ) {
			return array(
				'css'   => '',
				'fonts' => array(),
			);
		}

		$config = $this->interface_manager->load_config( 'module', $module_slug, $module_path );
		$fields = $this->interface_manager->get_fields_from_config( $config );
		if ( empty( $fields ) ) {
			return array(
				'css'   => '',
				'fonts' => array(),
			);
		}

		$values = $this->interface_manager->get_all_settings( 'module', $module_slug, $config );
		$css    = $this->generate_from_fields( $fields, $values, array( 'module_slug' => $module_slug ) );

		return array(
			'css'   => $css,
			'fonts' => array_keys( $this->fonts_to_enqueue ),
		);
	}

	/**
	 * Flatten tabbed settings into a single field map.
	 *
	 * @param array<string, array<string, mixed>> $tabs Tab definitions.
	 * @return array<string, array<string, mixed>>
	 */
	private function flatten_tab_fields( array $tabs ): array {
		$flat = array();

		foreach ( $tabs as $tab_config ) {
			if ( empty( $tab_config['fields'] ) || ! is_array( $tab_config['fields'] ) ) {
				continue;
			}

			foreach ( $tab_config['fields'] as $field_key => $field_config ) {
				$flat[ $field_key ] = $field_config;
			}
		}

		return $flat;
	}

	/**
	 * Convert field output definitions into CSS declarations.
	 *
	 * @param array $fields   Field configs indexed by key.
	 * @param array $values   Stored values keyed by field.
	 * @param array $context  Additional context (e.g. module slug).
	 */
	private function generate_from_fields( array $fields, array $values, array $context ): string {
		$css_map = array();

		foreach ( $fields as $field_key => $field_config ) {
			$has_output     = ! empty( $field_config['output'] );
			$has_output_all = ! empty( $field_config['output_all'] );

			if ( ! $has_output && ! $has_output_all ) {
				continue;
			}

			$field_value = $values[ $field_key ] ?? null;

			if ( $this->should_skip_global_value( $field_value ) ) {
				continue;
			}

			// Extract dark mode value before stripping metadata.
			$dark_value  = $this->extract_dark_value( $field_value );
			$field_value = $this->strip_global_metadata( $field_value );

			// Build rules from output_all for typography fields.
			$rules = array();

			if ( $has_output_all && 'typography' === ( $field_config['type'] ?? '' ) ) {
				$output_all_rules = $this->expand_typography_output_all( $field_config['output_all'] );
				$rules            = array_merge( $rules, $output_all_rules );
			}

			// Add explicit output rules.
			if ( $has_output ) {
				$explicit_rules = $field_config['output'];
				if ( isset( $explicit_rules['property'] ) || isset( $explicit_rules['variable'] ) ) {
					$explicit_rules = array( $explicit_rules );
				}
				if ( is_array( $explicit_rules ) ) {
					$rules = array_merge( $rules, $explicit_rules );
				}
			}

			foreach ( $rules as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}

				// Process light mode value.
				$value = $this->resolve_rule_value( $field_value, $rule );

				if ( null !== $value && '' !== $value ) {
					$this->add_rule_to_css_map( $value, $rule, $context, $css_map, false );
				}

				// Process dark mode value with -dark suffix.
				if ( null !== $dark_value && '' !== $dark_value ) {
					$this->add_rule_to_css_map( $dark_value, $rule, $context, $css_map, true );
				}
			}
		}

		return $this->compile_css( $css_map );
	}

	/**
	 * Expand output_all configuration into individual output rules for typography.
	 *
	 * Supports two modes:
	 * 1. Properties mode: outputs CSS properties directly (font-family, font-size, etc.)
	 * 2. Variables mode: outputs CSS custom properties with a prefix (--prefix-font-size, etc.)
	 *
	 * @param array $output_all The output_all configuration.
	 * @return array<int, array<string, mixed>> Expanded output rules.
	 */
	private function expand_typography_output_all( array $output_all ): array {
		$rules    = array();
		$selector = $output_all['selector'] ?? '{{module_selector}}';

		$variable_prefix = $output_all['variable_prefix'] ?? null;
		$include         = $output_all['include'] ?? array();
		$exclude         = $output_all['exclude'] ?? array();

		// Determine which properties to include.
		$properties_to_output = array_keys( self::TYPOGRAPHY_PROPERTIES );

		if ( ! empty( $include ) ) {
			$properties_to_output = array_intersect( $properties_to_output, (array) $include );
		}

		if ( ! empty( $exclude ) ) {
			$properties_to_output = array_diff( $properties_to_output, (array) $exclude );
		}

		foreach ( $properties_to_output as $prop_key ) {
			if ( ! isset( self::TYPOGRAPHY_PROPERTIES[ $prop_key ] ) ) {
				continue;
			}

			$prop_config = self::TYPOGRAPHY_PROPERTIES[ $prop_key ];
			$rule        = array(
				'selector'  => $selector,
				'value_key' => $prop_key,
			);

			if ( $variable_prefix ) {
				// Variables mode: --prefix-font-size, --prefix-font-weight, etc.
				$rule['variable'] = $variable_prefix . '-' . $prop_key;
			} else {
				// Properties mode: font-size, font-weight, etc.
				$rule['property'] = $prop_config['property'];
			}

			// Copy load_font flag for font-family.
			if ( ! empty( $prop_config['load_font'] ) ) {
				$rule['load_font'] = true;
			}

			$rules[] = $rule;
		}

		return $rules;
	}

	/**
	 * Add a rule value to the CSS map.
	 *
	 * @param mixed $value     The value to process.
	 * @param array $rule      Output rule configuration.
	 * @param array $context   Context data (module slug, etc.).
	 * @param array $css_map   Reference to CSS map to update.
	 * @param bool  $is_dark   Whether this is a dark mode value.
	 */
	private function add_rule_to_css_map( $value, array $rule, array $context, array &$css_map, bool $is_dark ): void {
		if ( isset( $rule['map'] ) && is_array( $rule['map'] ) ) {
			$map_key = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
			if ( array_key_exists( $map_key, $rule['map'] ) ) {
				$value = $rule['map'][ $map_key ];
			} else {
				return;
			}
		}

		$formatted_value = $this->format_value( $value, $rule );
		if ( null === $formatted_value ) {
			return;
		}

		if ( ! empty( $rule['load_font'] ) ) {
			$this->queue_font( $value );
		}

		$property = $this->resolve_property( $rule );
		if ( null === $property ) {
			return;
		}

		// Support Dark mode.
		if ( $is_dark && ! empty( $rule['variable'] ) ) {
			$property .= '-dark';

			$context['is_dark'] = true;
		}

		$selectors = $this->resolve_selectors( $rule, $context );
		if ( empty( $selectors ) ) {
			return;
		}

		$declaration = $this->build_declaration( $property, $formatted_value, ! empty( $rule['important'] ) );

		foreach ( $selectors as $selector ) {
			$css_map[ $selector ][] = $declaration;
		}
	}

	/**
	 * Extract dark mode value from field value.
	 *
	 * @param mixed $value Field value.
	 * @return string|null Dark mode value or null.
	 */
	private function extract_dark_value( $value ): ?string {
		if ( ! is_array( $value ) ) {
			return null;
		}

		if ( array_key_exists( 'value_dark', $value ) && '' !== $value['value_dark'] ) {
			return (string) $value['value_dark'];
		}

		return null;
	}

	/**
	 * Resolve a nested value for an output rule.
	 *
	 * @param mixed                $value Field value.
	 * @param array<string, mixed> $rule  Output rule.
	 * @return mixed
	 */
	private function resolve_rule_value( $value, array $rule ) {
		if ( isset( $rule['value_path'] ) && is_array( $rule['value_path'] ) ) {
			foreach ( $rule['value_path'] as $segment ) {
				if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
					return null;
				}
				$value = $value[ $segment ];
			}
		} elseif ( isset( $rule['value_key'] ) && is_array( $value ) ) {
			$segments = explode( '.', (string) $rule['value_key'] );
			foreach ( $segments as $segment ) {
				if ( ! is_array( $value ) || ! array_key_exists( $segment, $value ) ) {
					return null;
				}
				$value = $value[ $segment ];
			}
		}

		return $value;
	}

	/**
	 * Format a CSS value with optional unit/format.
	 *
	 * @param mixed                $value Raw value.
	 * @param array<string, mixed> $rule  Output rule.
	 */
	private function format_value( $value, array $rule ): ?string {
		if ( is_array( $value ) ) {
			return null;
		}

		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '0';
		}

		$value = (string) $value;

		if ( '' === $value ) {
			return null;
		}

		if ( isset( $rule['transform'] ) ) {
			$value = $this->apply_transform( $value, $rule );
			if ( null === $value ) {
				return null;
			}
		}

		if ( isset( $rule['unit'] ) ) {
			$unit = (string) $rule['unit'];
			if ( is_numeric( $value ) ) {
				$value .= $unit;
			} elseif ( '' !== $unit && ! str_ends_with( $value, $unit ) ) {
				$value .= $unit;
			}
		}

		if ( isset( $rule['format'] ) ) {
			$value = str_replace( '%value%', $value, (string) $rule['format'] );
		}

		return $value;
	}

	/**
	 * Apply optional color/value transform helpers before formatting.
	 *
	 * @param string               $value Raw value.
	 * @param array<string, mixed> $rule  Rule definition.
	 * @return string|null
	 */
	private function apply_transform( string $value, array $rule ): ?string {
		$transform = (string) $rule['transform'];

		switch ( $transform ) {
			case 'hex-to-rgb':
				return Color_Utils::hex_to_rgb_string( $value );

			case 'hex-to-rgba':
				$alpha = isset( $rule['alpha'] ) ? (float) $rule['alpha'] : 1.0;
				return Color_Utils::hex_to_rgba_string( $value, $alpha );

			case 'hex-to-contrast':
				return Color_Utils::get_contrasting_text_color( $value );
		}

		return $value;
	}

	/**
	 * Determine which CSS property a rule targets.
	 *
	 * @param array<string, mixed> $rule Output rule configuration.
	 */
	private function resolve_property( array $rule ): ?string {
		if ( ! empty( $rule['variable'] ) ) {
			return (string) $rule['variable'];
		}

		if ( ! empty( $rule['property'] ) ) {
			return (string) $rule['property'];
		}

		return null;
	}

	/**
	 * Resolve selectors, applying module placeholders if needed.
	 *
	 * @param array $rule    Output rule config.
	 * @param array $context Context data (module slug, etc.).
	 * @return array<int, string>
	 */
	private function resolve_selectors( array $rule, array $context ): array {
		$selectors     = $rule['selector'] ?? ':root';
		$selector_list = is_array( $selectors ) ? $selectors : array( $selectors );

		$module_slug = isset( $context['module_slug'] ) ? sanitize_key( (string) $context['module_slug'] ) : null;

		$module_selector = $module_slug ? '.' . $module_slug . '' : null;

		if ( $context['is_dark'] ?? false ) {
			$module_selector = $module_slug ? '.' . $module_slug . '[data-dark-mode]' : null;
		}

		$resolved = array();

		foreach ( $selector_list as $selector ) {
			$selector = (string) $selector;

			if ( $module_slug ) {
				$selector = str_replace( '{{module}}', $module_slug, $selector );
				if ( $module_selector ) {
					$selector = str_replace( '{{module_selector}}', $module_selector, $selector );
				}
			}

			$selector = trim( $selector );

			if ( '' !== $selector ) {
				$resolved[] = $selector;
			}
		}

		return array_values( array_unique( $resolved ) );
	}

	/**
	 * Build CSS declaration string.
	 *
	 * @param string $property  CSS property name.
	 * @param string $value     CSS value.
	 * @param bool   $important Whether to append !important.
	 */
	private function build_declaration( string $property, string $value, bool $important ): string {
		$important_suffix = $important ? ' !important' : '';
		return sprintf( '%s: %s%s;', $property, $value, $important_suffix );
	}

	/**
	 * Turn selector -> declarations map into CSS blocks.
	 *
	 * @param array<string, array<int, string>> $css_map Map of selectors to declarations.
	 */
	private function compile_css( array $css_map ): string {
		if ( empty( $css_map ) ) {
			return '';
		}

		$blocks = array();

		foreach ( $css_map as $selector => $declarations ) {
			$unique_declarations = array_unique( $declarations );
			$blocks[]            = $selector . " {\n\t" . implode( "\n\t", $unique_declarations ) . "\n}";
		}

		return implode( "\n", $blocks );
	}

	/**
	 * Determine if a field defers to global styles and should be skipped.
	 *
	 * @param mixed $value Field value.
	 * @return bool
	 */
	private function should_skip_global_value( $value ): bool {
		return is_array( $value ) && ! empty( $value['use_global'] );
	}

	/**
	 * Remove global metadata wrappers from stored field values.
	 *
	 * @param mixed $value Field value.
	 * @return mixed
	 */
	private function strip_global_metadata( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		$normalized = $value;

		if ( array_key_exists( 'use_global', $normalized ) ) {
			unset( $normalized['use_global'] );
		}

		// Remove dark mode value - it's processed separately.
		if ( array_key_exists( 'value_dark', $normalized ) ) {
			unset( $normalized['value_dark'] );
		}

		if ( array_key_exists( 'value', $normalized ) ) {
			$scalar = $normalized['value'];
			$temp   = $normalized;
			unset( $temp['value'] );

			if ( empty( $temp ) ) {
				return $scalar;
			}

			$normalized['value'] = $scalar;
		}

		return $normalized;
	}

	/**
	 * Track fonts that should be loaded as Google Fonts.
	 *
	 * @param mixed $value Typography value.
	 */
	private function queue_font( $value ): void {
		if ( ! is_string( $value ) ) {
			return;
		}

		$font_family = trim( $value );
		if ( '' === $font_family || 'inherit' === strtolower( $font_family ) ) {
			return;
		}

		$this->fonts_to_enqueue[ $font_family ] = true;
	}
}
