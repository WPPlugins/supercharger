<?php
/**
 * Color utility functions for Supercharger
 *
 * @package Supercharger\Core\Utils
 */

declare(strict_types=1);

namespace Supercharger\Core\Utils;

/**
 * Color utility class for color manipulation and conversion
 */
class Color_Utils {

	/**
	 * Convert hex color to RGB array.
	 *
	 * @param string $hex Hex color code (with or without #).
	 * @return array RGB values [r, g, b].
	 */
	public static function hex_to_rgb( string $hex ): array {
		$hex = ltrim( $hex, '#' );

		// Expand shorthand notation (e.g., #fff -> #ffffff).
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		return array(
			hexdec( substr( $hex, 0, 2 ) ),
			hexdec( substr( $hex, 2, 2 ) ),
			hexdec( substr( $hex, 4, 2 ) ),
		);
	}

	/**
	 * Convert RGB values to hex color.
	 *
	 * @param int $red   Red value (0-255).
	 * @param int $green Green value (0-255).
	 * @param int $blue  Blue value (0-255).
	 * @return string Hex color code with #.
	 */
	public static function rgb_to_hex( int $red, int $green, int $blue ): string {
		$red   = max( 0, min( 255, $red ) );
		$green = max( 0, min( 255, $green ) );
		$blue  = max( 0, min( 255, $blue ) );

		return sprintf( '#%02x%02x%02x', $red, $green, $blue );
	}

	/**
	 * Darken a hex color by a percentage.
	 *
	 * @param string $hex     Hex color code.
	 * @param int    $percent Percentage to darken (0-100).
	 * @return string Darkened hex color.
	 */
	public static function darken( string $hex, int $percent ): string {
		$percent = max( 0, min( 100, $percent ) );
		$rgb     = self::hex_to_rgb( $hex );

		foreach ( $rgb as &$component ) {
			$component = max( 0, (int) ( $component - ( $component * $percent / 100 ) ) );
		}

		return self::rgb_to_hex( $rgb[0], $rgb[1], $rgb[2] );
	}

	/**
	 * Lighten a hex color by a percentage.
	 *
	 * @param string $hex     Hex color code.
	 * @param int    $percent Percentage to lighten (0-100).
	 * @return string Lightened hex color.
	 */
	public static function lighten( string $hex, int $percent ): string {
		$percent = max( 0, min( 100, $percent ) );
		$rgb     = self::hex_to_rgb( $hex );

		foreach ( $rgb as &$component ) {
			$component = min( 255, (int) ( $component + ( ( 255 - $component ) * $percent / 100 ) ) );
		}

		return self::rgb_to_hex( $rgb[0], $rgb[1], $rgb[2] );
	}

	/**
	 * Adjust color brightness.
	 *
	 * @param string $hex        Hex color code.
	 * @param int    $brightness Brightness adjustment (-255 to 255).
	 * @return string Adjusted hex color.
	 */
	public static function adjust_brightness( string $hex, int $brightness ): string {
		$brightness = max( -255, min( 255, $brightness ) );
		$rgb        = self::hex_to_rgb( $hex );

		foreach ( $rgb as &$component ) {
			$component = max( 0, min( 255, $component + $brightness ) );
		}

		return self::rgb_to_hex( $rgb[0], $rgb[1], $rgb[2] );
	}

	/**
	 * Calculate relative luminance of a color (WCAG 2.0).
	 *
	 * @param string $hex Hex color code.
	 * @return float Relative luminance (0-1).
	 */
	public static function get_luminance( string $hex ): float {
		$rgb = self::hex_to_rgb( $hex );

		$rgb_normalized = array_map(
			function ( $value ) {
				$value /= 255;
				return $value <= 0.03928 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
			},
			$rgb
		);

		return 0.2126 * $rgb_normalized[0] + 0.7152 * $rgb_normalized[1] + 0.0722 * $rgb_normalized[2];
	}

	/**
	 * Calculate contrast ratio between two colors (WCAG 2.0).
	 *
	 * @param string $hex1 First hex color code.
	 * @param string $hex2 Second hex color code.
	 * @return float Contrast ratio (1-21).
	 */
	public static function get_contrast_ratio( string $hex1, string $hex2 ): float {
		$l1 = self::get_luminance( $hex1 );
		$l2 = self::get_luminance( $hex2 );

		$lighter = max( $l1, $l2 );
		$darker  = min( $l1, $l2 );

		return ( $lighter + 0.05 ) / ( $darker + 0.05 );
	}

	/**
	 * Check if color meets WCAG AA accessibility standards.
	 *
	 * @param string $foreground Foreground hex color.
	 * @param string $background Background hex color.
	 * @param bool   $large_text Whether text is large (18pt+ or 14pt+ bold).
	 * @return bool True if meets AA standards.
	 */
	public static function meets_wcag_aa( string $foreground, string $background, bool $large_text = false ): bool {
		$ratio    = self::get_contrast_ratio( $foreground, $background );
		$required = $large_text ? 3.0 : 4.5;

		return $ratio >= $required;
	}

	/**
	 * Check if color meets WCAG AAA accessibility standards.
	 *
	 * @param string $foreground Foreground hex color.
	 * @param string $background Background hex color.
	 * @param bool   $large_text Whether text is large (18pt+ or 14pt+ bold).
	 * @return bool True if meets AAA standards.
	 */
	public static function meets_wcag_aaa( string $foreground, string $background, bool $large_text = false ): bool {
		$ratio    = self::get_contrast_ratio( $foreground, $background );
		$required = $large_text ? 4.5 : 7.0;

		return $ratio >= $required;
	}

	/**
	 * Get best contrasting text color (black or white) for a background.
	 *
	 * @param string $background_hex Background hex color.
	 * @return string '#000000' or '#ffffff'.
	 */
	public static function get_contrasting_text_color( string $background_hex ): string {
		$luminance = self::get_luminance( $background_hex );

		// Use white text for dark backgrounds, black for light.
		return $luminance > 0.5 ? '#000000' : '#ffffff';
	}

	/**
	 * Validate hex color format.
	 *
	 * @param string $hex Hex color code.
	 * @return bool True if valid hex color.
	 */
	public static function is_valid_hex( string $hex ): bool {
		return (bool) preg_match( '/^#?([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $hex );
	}

	/**
	 * Sanitize hex color code.
	 *
	 * @param string $hex      Hex color code.
	 * @param string $fallback Default color if invalid.
	 * @return string Sanitized hex color with #.
	 */
	public static function sanitize_hex( string $hex, string $fallback = '#000000' ): string {
		if ( ! self::is_valid_hex( $hex ) ) {
			return $fallback;
		}

		$hex = ltrim( $hex, '#' );

		// Expand shorthand.
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		return '#' . strtolower( $hex );
	}

	/**
	 * Convert hex color to RGBA CSS string.
	 *
	 * @param string $hex   Hex color code.
	 * @param float  $alpha Alpha value (0-1).
	 * @return string RGBA CSS string.
	 */
	public static function hex_to_rgba( string $hex, float $alpha = 1.0 ): string {
		$rgb   = self::hex_to_rgb( $hex );
		$alpha = max( 0, min( 1, $alpha ) );

		return sprintf( 'rgba(%d, %d, %d, %.2f)', $rgb[0], $rgb[1], $rgb[2], $alpha );
	}

	/**
	 * Convert hex color to comma-separated RGB string (without rgb()).
	 *
	 * @param string $hex Hex color code.
	 * @return string Comma separated RGB components (e.g. "255, 255, 255").
	 */
	public static function hex_to_rgb_string( string $hex ): string {
		$rgb = self::hex_to_rgb( $hex );
		return implode( ', ', array_map( 'intval', $rgb ) );
	}

	/**
	 * Convert hex color to CSS-ready rgba() string.
	 *
	 * @param string $hex   Hex color.
	 * @param float  $alpha Alpha channel (0-1).
	 * @return string RGBA CSS string.
	 */
	public static function hex_to_rgba_string( string $hex, float $alpha = 1.0 ): string {
		return self::hex_to_rgba( $hex, $alpha );
	}

	/**
	 * Determine if a hex color is considered dark based on luminance.
	 *
	 * @param string $hex Hex color.
	 * @return bool True when luminance is below 0.5.
	 */
	public static function is_dark( string $hex ): bool {
		return self::get_luminance( $hex ) < 0.5;
	}

	/**
	 * Mix two colors together by ratio.
	 *
	 * @param string $hex1   First color.
	 * @param string $hex2   Second color.
	 * @param float  $ratio  Mix ratio (0-1). 0 returns $hex1, 1 returns $hex2.
	 * @return string Resulting hex color.
	 */
	public static function mix( string $hex1, string $hex2, float $ratio = 0.5 ): string {
		$ratio = max( 0, min( 1, $ratio ) );
		$rgb1  = self::hex_to_rgb( $hex1 );
		$rgb2  = self::hex_to_rgb( $hex2 );

		$mix_rgb = array(
			(int) round( $rgb1[0] + ( $rgb2[0] - $rgb1[0] ) * $ratio ),
			(int) round( $rgb1[1] + ( $rgb2[1] - $rgb1[1] ) * $ratio ),
			(int) round( $rgb1[2] + ( $rgb2[2] - $rgb1[2] ) * $ratio ),
		);

		return self::rgb_to_hex( $mix_rgb[0], $mix_rgb[1], $mix_rgb[2] );
	}

	/**
	 * Generate color palette from base color.
	 *
	 * @param string $base_hex Base hex color.
	 * @return array Associative array of color variations.
	 */
	public static function generate_palette( string $base_hex ): array {
		return array(
			'base'      => $base_hex,
			'lighter'   => self::lighten( $base_hex, 20 ),
			'light'     => self::lighten( $base_hex, 10 ),
			'dark'      => self::darken( $base_hex, 10 ),
			'darker'    => self::darken( $base_hex, 20 ),
			'rgb'       => self::hex_to_rgb( $base_hex ),
			'luminance' => self::get_luminance( $base_hex ),
		);
	}
}
