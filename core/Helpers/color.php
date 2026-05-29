<?php
/**
 * Color helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_hex_to_rgb' ) ) {
	/**
	 * Convert hex color to RGB array.
	 *
	 * @param string $hex Hex color code (with or without #).
	 * @return array RGB values [r, g, b].
	 */
	function supercharger_hex_to_rgb( string $hex ): array {
		return \Supercharger\Core\Utils\Color_Utils::hex_to_rgb( $hex );
	}
}

if ( ! function_exists( 'supercharger_rgb_to_hex' ) ) {
	/**
	 * Convert RGB values to hex color.
	 *
	 * @param int $red   Red value (0-255).
	 * @param int $green Green value (0-255).
	 * @param int $blue  Blue value (0-255).
	 * @return string Hex color code with #.
	 */
	function supercharger_rgb_to_hex( int $red, int $green, int $blue ): string {
		return \Supercharger\Core\Utils\Color_Utils::rgb_to_hex( $red, $green, $blue );
	}
}

if ( ! function_exists( 'supercharger_darken_color' ) ) {
	/**
	 * Darken a hex color by a percentage.
	 *
	 * @param string $hex     Hex color code.
	 * @param int    $percent Percentage to darken (0-100).
	 * @return string Darkened hex color.
	 */
	function supercharger_darken_color( string $hex, int $percent ): string {
		return \Supercharger\Core\Utils\Color_Utils::darken( $hex, $percent );
	}
}

if ( ! function_exists( 'supercharger_lighten_color' ) ) {
	/**
	 * Lighten a hex color by a percentage.
	 *
	 * @param string $hex     Hex color code.
	 * @param int    $percent Percentage to lighten (0-100).
	 * @return string Lightened hex color.
	 */
	function supercharger_lighten_color( string $hex, int $percent ): string {
		return \Supercharger\Core\Utils\Color_Utils::lighten( $hex, $percent );
	}
}

if ( ! function_exists( 'supercharger_get_contrasting_text_color' ) ) {
	/**
	 * Get contrasting text color (black or white) for a background.
	 *
	 * @param string $background_hex Background hex color.
	 * @return string '#000000' or '#ffffff'.
	 */
	function supercharger_get_contrasting_text_color( string $background_hex ): string {
		return \Supercharger\Core\Utils\Color_Utils::get_contrasting_text_color( $background_hex );
	}
}

if ( ! function_exists( 'supercharger_sanitize_hex_color' ) ) {
	/**
	 * Sanitize hex color code.
	 *
	 * @param string $hex      Hex color code.
	 * @param string $fallback Default color if invalid.
	 * @return string Sanitized hex color with #.
	 */
	function supercharger_sanitize_hex_color( string $hex, string $fallback = '#000000' ): string {
		return \Supercharger\Core\Utils\Color_Utils::sanitize_hex( $hex, $fallback );
	}
}
