<?php
/**
 * Style preset helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_get_available_presets' ) ) {
	/**
	 * Get all available style presets.
	 *
	 * @return array<string, array<string, string>>
	 */
	function supercharger_get_available_presets(): array {
		return \Supercharger\Bootstrap\Plugin::get_available_style_presets();
	}
}

if ( ! function_exists( 'supercharger_get_enabled_presets' ) ) {
	/**
	 * Get enabled style presets.
	 *
	 * @return array<string>
	 */
	function supercharger_get_enabled_presets(): array {
		return \Supercharger\Bootstrap\Plugin::get_enabled_style_presets();
	}
}

if ( ! function_exists( 'supercharger_is_preset_enabled' ) ) {
	/**
	 * Check if a style preset is enabled.
	 *
	 * @param string $preset Preset slug.
	 * @return bool
	 */
	function supercharger_is_preset_enabled( string $preset ): bool {
		return in_array( $preset, supercharger_get_enabled_presets(), true );
	}
}

if ( ! function_exists( 'supercharger_get_style_preset_field' ) ) {
	/**
	 * Get field configuration for style_preset field.
	 *
	 * @return array|null Field configuration array or null if no presets enabled.
	 */
	function supercharger_get_style_preset_field(): ?array {
		$enabled_presets   = supercharger_get_enabled_presets();
		$available_presets = supercharger_get_available_presets();

		$choices = array(
			'none' => __( 'None - I will style it myself (no CSS loaded)', 'supercharger' ),
		);

		foreach ( $enabled_presets as $preset_slug ) {
			if ( isset( $available_presets[ $preset_slug ] ) ) {
				$choices[ $preset_slug ] = $available_presets[ $preset_slug ]['label'];
			}
		}

		$default_preset = ! empty( $enabled_presets ) ? reset( $enabled_presets ) : 'none';

		return array(
			'type'    => 'select',
			'title'   => __( 'Style Preset', 'supercharger' ),
			'help'    => __( 'Choose a style preset or use theme inheritance', 'supercharger' ),
			'default' => $default_preset,
			'choices' => $choices,
			'tab'     => 'design',
		);
	}
}

if ( ! function_exists( 'supercharger_get_dark_mode_field' ) ) {
	/**
	 * Get field configuration for dark_mode field.
	 *
	 * This is a PRO-only feature. Free users will see the field disabled
	 * and the value will be forced to 'none' on the backend.
	 *
	 * @return array Field configuration array.
	 */
	function supercharger_get_dark_mode_field(): array {
		return array(
			'type'              => 'select',
			'title'             => __( 'Dark Mode', 'supercharger' ),
			'help'              => __( 'How to detect and apply dark mode styles', 'supercharger' ),
			'default'           => 'none',
			'pro_only'          => true,
			'choices'           => array(
				'none'   => __( 'None - Disable dark mode support', 'supercharger' ),
				'system' => __( 'System - Use system preference (prefers-color-scheme)', 'supercharger' ),
				'auto'   => __( 'Auto - Smart detection (attribute + media + class)', 'supercharger' ),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		);
	}
}

if ( ! function_exists( 'supercharger_validate_style_preset' ) ) {
	/**
	 * Validate and sanitize style preset value.
	 *
	 * @param string $preset Selected preset value.
	 * @return string Validated preset value.
	 */
	function supercharger_validate_style_preset( string $preset ): string {
		if ( 'none' === $preset ) {
			return 'none';
		}

		if ( supercharger_is_preset_enabled( $preset ) ) {
			return $preset;
		}

		$enabled_presets = supercharger_get_enabled_presets();
		return ! empty( $enabled_presets ) ? $enabled_presets[0] : 'none';
	}
}
