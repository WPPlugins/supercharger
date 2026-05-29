<?php
/**
 * Post duplicate tracking helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_track_shown_post' ) ) {
	/**
	 * Track shown post ID to avoid duplicates across modules.
	 *
	 * @param int $post_id Post ID to track.
	 * @return void
	 */
	function supercharger_track_shown_post( int $post_id ): void {
		global $supercharger_shown_posts;

		if ( ! isset( $supercharger_shown_posts ) || ! is_array( $supercharger_shown_posts ) ) {
			$supercharger_shown_posts = array();
		}

		if ( ! in_array( $post_id, $supercharger_shown_posts, true ) ) {
			$supercharger_shown_posts[] = $post_id;
		}
	}
}

if ( ! function_exists( 'supercharger_get_shown_posts' ) ) {
	/**
	 * Get all shown post IDs on current page.
	 *
	 * @return array<int> Array of shown post IDs.
	 */
	function supercharger_get_shown_posts(): array {
		global $supercharger_shown_posts;

		if ( ! isset( $supercharger_shown_posts ) || ! is_array( $supercharger_shown_posts ) ) {
			return array();
		}

		return $supercharger_shown_posts;
	}
}

if ( ! function_exists( 'supercharger_reset_shown_posts' ) ) {
	/**
	 * Reset shown posts tracking.
	 *
	 * @return void
	 */
	function supercharger_reset_shown_posts(): void {
		global $supercharger_shown_posts;
		$supercharger_shown_posts = array();
	}
}

if ( ! function_exists( 'supercharger_is_post_shown' ) ) {
	/**
	 * Check if post was already shown.
	 *
	 * @param int $post_id Post ID to check.
	 * @return bool True if post was already shown, false otherwise.
	 */
	function supercharger_is_post_shown( int $post_id ): bool {
		global $supercharger_shown_posts;

		if ( ! isset( $supercharger_shown_posts ) || ! is_array( $supercharger_shown_posts ) ) {
			return false;
		}

		return in_array( $post_id, $supercharger_shown_posts, true );
	}
}

if ( ! function_exists( 'supercharger_parse_time_frame' ) ) {
	/**
	 * Parse time frame string to WordPress query date parameters.
	 *
	 * @param string $time_frame Time frame string (e.g., "2 months", "14 days", "1 year").
	 * @return array WordPress date_query array or empty array if invalid.
	 */
	function supercharger_parse_time_frame( string $time_frame ): array {
		$time_frame = trim( $time_frame );

		if ( empty( $time_frame ) ) {
			return array();
		}

		$parts = preg_split( '/\s+/', $time_frame, 2 );

		if ( count( $parts ) !== 2 ) {
			return array();
		}

		$value       = (int) $parts[0];
		$unit        = strtolower( trim( $parts[1] ) );
		$unit        = rtrim( $unit, 's' );
		$valid_units = array( 'day', 'week', 'month', 'year' );

		if ( ! in_array( $unit, $valid_units, true ) || $value <= 0 ) {
			return array();
		}

		$date = gmdate( 'Y-m-d', strtotime( "-{$value} {$unit}" ) );

		return array(
			array(
				'after' => $date,
			),
		);
	}
}
