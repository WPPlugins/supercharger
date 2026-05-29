<?php
/**
 * General utility helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_get_mysql_timestamp' ) ) {
	/**
	 * Get current timestamp in MySQL format.
	 *
	 * @return string Current timestamp.
	 */
	function supercharger_get_mysql_timestamp(): string {
		return current_time( 'mysql' );
	}
}

if ( ! function_exists( 'supercharger_get_current_date' ) ) {
	/**
	 * Get current date in Y-m-d format.
	 *
	 * @return string Current date.
	 */
	function supercharger_get_current_date(): string {
		return current_time( 'Y-m-d' );
	}
}

if ( ! function_exists( 'supercharger_generate_uuid' ) ) {
	/**
	 * Generate UUID4.
	 *
	 * @return string UUID4 string.
	 */
	function supercharger_generate_uuid(): string {
		return wp_generate_uuid4();
	}
}

if ( ! function_exists( 'supercharger_get_session_id' ) ) {
	/**
	 * Get session ID.
	 *
	 * @return string Session ID.
	 */
	function supercharger_get_session_id(): string {
		if ( ! session_id() ) {
			return supercharger_generate_uuid();
		}
		return session_id();
	}
}

if ( ! function_exists( 'supercharger_get_client_ip' ) ) {
	/**
	 * Get client IP address.
	 *
	 * @return string Client IP address.
	 */
	function supercharger_get_client_ip(): string {
		$ip_keys = array( 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' );

		foreach ( $ip_keys as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
				if ( strpos( $ip, ',' ) !== false ) {
					$ip = trim( explode( ',', $ip )[0] );
				}
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					return $ip;
				}
			}
		}

		return __return_empty_string();
	}
}

if ( ! function_exists( 'supercharger_get_user_agent' ) ) {
	/**
	 * Get user agent.
	 *
	 * @return string User agent string.
	 */
	function supercharger_get_user_agent(): string {
		return ! empty( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
	}
}

if ( ! function_exists( 'supercharger_get_current_url' ) ) {
	/**
	 * Get current URL.
	 *
	 * @return string Current URL.
	 */
	function supercharger_get_current_url(): string {
		if ( isset( $_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI'] ) ) {
			$protocol = is_ssl() ? 'https://' : 'http://';
			return $protocol . sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) . sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		}
		return '';
	}
}

if ( ! function_exists( 'supercharger_get_referrer' ) ) {
	/**
	 * Get referrer URL.
	 *
	 * @return string Referrer URL.
	 */
	function supercharger_get_referrer(): string {
		return ! empty( $_SERVER['HTTP_REFERER'] ) ? sanitize_url( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
	}
}

if ( ! function_exists( 'supercharger_is_ajax' ) ) {
	/**
	 * Check if request is AJAX.
	 *
	 * @return bool True if AJAX, false otherwise.
	 */
	function supercharger_is_ajax(): bool {
		return wp_doing_ajax();
	}
}

if ( ! function_exists( 'supercharger_is_rest_api' ) ) {
	/**
	 * Check if request is REST API.
	 *
	 * @return bool True if REST API, false otherwise.
	 */
	function supercharger_is_rest_api(): bool {
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}
}

if ( ! function_exists( 'supercharger_is_admin' ) ) {
	/**
	 * Check if in admin area (not AJAX).
	 *
	 * @return bool True if admin, false otherwise.
	 */
	function supercharger_is_admin(): bool {
		return is_admin() && ! supercharger_is_ajax();
	}
}

if ( ! function_exists( 'supercharger_json_encode' ) ) {
	/**
	 * Convert array to JSON with error handling.
	 *
	 * @param array $data Data to encode.
	 * @return string|false JSON string or false on error.
	 */
	function supercharger_json_encode( array $data ) {
		$json = wp_json_encode( $data );
		if ( false === $json ) {
			supercharger_log_error( 'Failed to encode JSON', 'utility', null, 'json_encode', array( 'data' => $data ) );
		}
		return $json;
	}
}

if ( ! function_exists( 'supercharger_json_decode' ) ) {
	/**
	 * Decode JSON with error handling.
	 *
	 * @param string $json JSON string.
	 * @param bool   $associative Return as associative array.
	 * @return mixed Decoded data or null on error.
	 */
	function supercharger_json_decode( string $json, bool $associative = true ) {
		$data = json_decode( $json, $associative );
		if ( null === $data && json_last_error() !== JSON_ERROR_NONE ) {
			supercharger_log_error(
				'Failed to decode JSON',
				'utility',
				null,
				'json_decode',
				array(
					'json'  => $json,
					'error' => json_last_error_msg(),
				)
			);
		}
		return $data;
	}
}

if ( ! function_exists( 'supercharger_get_post_types' ) ) {
	/**
	 * Get available post types for indexing or content generation.
	 *
	 * @return array<string, string>
	 */
	function supercharger_get_post_types(): array {
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		$choices    = array();

		foreach ( $post_types as $post_type ) {
			$choices[ $post_type->name ] = esc_html( $post_type->label );
		}

		if ( isset( $choices['attachment'] ) ) {
			unset( $choices['attachment'] );
		}
		if ( isset( $choices['elementor_library'] ) ) {
			unset( $choices['elementor_library'] );
		}
		if ( isset( $choices['e-floating-buttons'] ) ) {
			unset( $choices['e-floating-buttons'] );
		}

		return $choices;
	}
}

if ( ! function_exists( 'supercharger_get_safe_excerpt' ) ) {
	/**
	 * Get a lightweight excerpt without triggering heavy content filters.
	 *
	 * Falls back to stripped content when the post has no manual excerpt.
	 *
	 * @param int|\WP_Post $post   Post object or ID.
	 * @param int          $length Number of words to trim to.
	 * @return string Safe excerpt string.
	 */
	function supercharger_get_safe_excerpt( $post, int $length = 20 ): string {
		$post_object = $post instanceof \WP_Post ? $post : get_post( $post );
		if ( ! $post_object ) {
			return '';
		}

		$source_excerpt = $post_object->post_excerpt;

		if ( '' === trim( (string) $source_excerpt ) ) {
			$source_excerpt = $post_object->post_content;
			$source_excerpt = strip_shortcodes( $source_excerpt );
		}

		$text = wp_strip_all_tags( (string) $source_excerpt );
		$text = preg_replace( '/\s+/', ' ', $text );
		$text = trim( (string) $text );

		if ( '' === $text ) {
			return '';
		}

		return wp_trim_words( $text, $length );
	}
}

if ( ! function_exists( 'supercharger_get_skip_reason_message' ) ) {
	/**
	 * Convert technical skip reason codes to human-readable messages.
	 *
	 * @param string|null $reason  Technical reason code.
	 * @param string      $context Context: 'indexing' or 'generation'.
	 * @return string Human-readable message.
	 */
	function supercharger_get_skip_reason_message( ?string $reason, string $context = 'generation' ): string {
		if ( empty( $reason ) ) {
			return __( 'Skipped', 'supercharger' );
		}

		// Map of technical codes to human-readable messages.
		$indexing_reasons = array(
			'not_indexable'       => __( 'Content does not meet indexing requirements (too short or empty)', 'supercharger' ),
			'content_too_short'   => __( 'Content is too short for indexing', 'supercharger' ),
			'empty_content'       => __( 'Post has no content to index', 'supercharger' ),
			'password_protected'  => __( 'Post is password protected', 'supercharger' ),
			'invalid_post_type'   => __( 'Post type is not configured for indexing', 'supercharger' ),
			'invalid_post_status' => __( 'Post status is not configured for indexing', 'supercharger' ),
		);

		$generation_reasons = array(
			'content_too_short'      => __( 'Content is too short for AI generation', 'supercharger' ),
			'empty_content'          => __( 'Post has no content for AI to analyze', 'supercharger' ),
			'not_indexed'            => __( 'Post must be indexed first', 'supercharger' ),
			'no_embeddings'          => __( 'Post has no embeddings data', 'supercharger' ),
			'insufficient_content'   => __( 'Insufficient content for this task', 'supercharger' ),
			'no_suitable_paragraphs' => __( 'No suitable paragraphs found', 'supercharger' ),
			'no_highlights'          => __( 'No highlights available', 'supercharger' ),
			'ai_error'               => __( 'AI processing error occurred', 'supercharger' ),
			'validation_failed'      => __( 'AI response validation failed', 'supercharger' ),
			'no_ai_response'         => __( 'No response received from AI', 'supercharger' ),
			'processing_failed'      => __( 'Failed to process AI response', 'supercharger' ),
		);

		$reasons = 'indexing' === $context ? $indexing_reasons : $generation_reasons;

		// Check for exact match first.
		if ( isset( $reasons[ $reason ] ) ) {
			return $reasons[ $reason ];
		}

		// Check for partial match (reason might contain additional info).
		foreach ( $reasons as $code => $message ) {
			if ( false !== strpos( $reason, $code ) ) {
				return $message;
			}
		}

		// Return original reason if no translation found (might already be human-readable).
		return $reason;
	}
}

if ( ! function_exists( 'supercharger_format_range' ) ) {
	/**
	 * Format a range array as a string.
	 *
	 * Returns single value when both values are equal, otherwise "min-max".
	 *
	 * @param array $range Array with two values [min, max].
	 * @return string Formatted range string.
	 */
	function supercharger_format_range( array $range ): string {
		if ( count( $range ) !== 2 ) {
			return '';
		}

		$min = $range[0];
		$max = $range[1];

		return $min === $max ? (string) $min : "{$min}-{$max}";
	}
}

if ( ! function_exists( 'supercharger_sanitize_inline_css' ) ) {
	/**
	 * Escape generated CSS for safe output inside an inline style tag.
	 *
	 * @param string $css Raw CSS.
	 * @return string CSS safe to print inside a <style> tag.
	 */
	function supercharger_sanitize_inline_css( string $css ): string {
		// Strip any HTML tags so a value cannot break out of the <style> wrapper.
		$css = wp_strip_all_tags( $css );

		// Neutralise constructs that can execute inside a CSS/style context.
		$css = (string) preg_replace( '#expression\s*\(#i', '', $css );
		$css = (string) preg_replace( '#(?:javascript|vbscript)\s*:#i', '', $css );

		return trim( $css );
	}
}
