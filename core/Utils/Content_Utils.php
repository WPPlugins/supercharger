<?php
/**
 * Content Utilities
 *
 * Helper functions for content manipulation and comparison.
 *
 * @package Supercharger\Core\Utils
 */

declare(strict_types=1);

namespace Supercharger\Core\Utils;

/**
 * Content utility functions
 */
class Content_Utils {

	/**
	 * Normalize content for hashing/comparison.
	 *
	 * Strips HTML, removes whitespace variations, and normalizes text
	 * to minimize false-positive content change detection.
	 *
	 * @param string $content Raw content (may contain HTML).
	 * @return string Normalized plain text content.
	 */
	public static function normalize_for_hash( string $content ): string {

		// Strip all HTML tags.
		$content = wp_strip_all_tags( $content );

		// Decode HTML entities.
		$content = html_entity_decode( $content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// Normalize whitespace: convert all whitespace sequences to single space.
		$content = preg_replace( '/\s+/u', ' ', $content );

		// Remove leading/trailing whitespace.
		$content = trim( $content );

		// Normalize to lowercase for case-insensitive comparison.
		$content = mb_strtolower( $content, 'UTF-8' );

		return $content;
	}

	/**
	 * Calculate similarity percentage between two strings.
	 *
	 * Uses PHP's similar_text() for percentage calculation.
	 *
	 * @param string $text1 First text.
	 * @param string $text2 Second text.
	 * @return float Similarity percentage (0-100).
	 */
	public static function get_similarity_percent( string $text1, string $text2 ): float {
		if ( empty( $text1 ) && empty( $text2 ) ) {
			return 100.0;
		}

		if ( empty( $text1 ) || empty( $text2 ) ) {
			return 0.0;
		}

		similar_text( $text1, $text2, $percent );

		return $percent;
	}

	/**
	 * Check if content change exceeds threshold.
	 *
	 * Compares normalized versions of old and new content.
	 * Returns true if content changed more than the threshold percentage.
	 *
	 * @param string $old_content Old content.
	 * @param string $new_content New content.
	 * @param float  $threshold   Change threshold percentage (0-100). 0 = any change triggers, 100 = never triggers.
	 * @return bool True if change exceeds threshold.
	 */
	public static function content_change_exceeds_threshold( string $old_content, string $new_content, float $threshold = 0.0 ): bool {
		// If threshold is 0, any difference triggers (default behavior).
		if ( $threshold <= 0.0 ) {
			$old_normalized = self::normalize_for_hash( $old_content );
			$new_normalized = self::normalize_for_hash( $new_content );
			return $old_normalized !== $new_normalized;
		}

		// Calculate similarity and check against threshold.
		$old_normalized = self::normalize_for_hash( $old_content );
		$new_normalized = self::normalize_for_hash( $new_content );

		$similarity = self::get_similarity_percent( $old_normalized, $new_normalized );
		$change     = 100.0 - $similarity;

		return $change >= $threshold;
	}
}
