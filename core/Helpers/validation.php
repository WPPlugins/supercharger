<?php
/**
 * Validation and sanitization helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_is_valid_email' ) ) {
	/**
	 * Validate email address.
	 *
	 * @param string $email Email to validate.
	 * @return bool True if valid, false otherwise.
	 */
	function supercharger_is_valid_email( string $email ): bool {
		return is_email( $email ) !== false;
	}
}

if ( ! function_exists( 'supercharger_is_valid_url' ) ) {
	/**
	 * Validate URL.
	 *
	 * @param string $url URL to validate.
	 * @return bool True if valid, false otherwise.
	 */
	function supercharger_is_valid_url( string $url ): bool {
		return filter_var( $url, FILTER_VALIDATE_URL ) !== false;
	}
}

if ( ! function_exists( 'supercharger_is_valid_slug' ) ) {
	/**
	 * Validate slug (alphanumeric, hyphens, underscores).
	 *
	 * @param string $slug Slug to validate.
	 * @return bool True if valid, false otherwise.
	 */
	function supercharger_is_valid_slug( string $slug ): bool {
		return preg_match( '/^[a-z0-9_-]+$/', $slug ) === 1;
	}
}

if ( ! function_exists( 'supercharger_is_valid_json' ) ) {
	/**
	 * Validate JSON string.
	 *
	 * @param string $json JSON string to validate.
	 * @return bool True if valid, false otherwise.
	 */
	function supercharger_is_valid_json( string $json ): bool {
		json_decode( $json );
		return json_last_error() === JSON_ERROR_NONE;
	}
}

if ( ! function_exists( 'supercharger_sanitize_module_slug' ) ) {
	/**
	 * Sanitize module slug.
	 *
	 * @param string $slug Module slug.
	 * @return string Sanitized slug.
	 */
	function supercharger_sanitize_module_slug( string $slug ): string {
		return sanitize_key( $slug );
	}
}

if ( ! function_exists( 'supercharger_sanitize_html' ) ) {
	/**
	 * Sanitize HTML content (allowed tags only).
	 *
	 * @param string $content HTML content.
	 * @param array  $allowed_tags Allowed HTML tags.
	 * @return string Sanitized content.
	 */
	function supercharger_sanitize_html( string $content, array $allowed_tags = array() ): string {
		if ( empty( $allowed_tags ) ) {
			$allowed_tags = array(
				'a'      => array(
					'href'   => array(),
					'title'  => array(),
					'target' => array(),
				),
				'p'      => array(),
				'br'     => array(),
				'strong' => array(),
				'em'     => array(),
				'ul'     => array(),
				'ol'     => array(),
				'li'     => array(),
				'h1'     => array(),
				'h2'     => array(),
				'h3'     => array(),
				'h4'     => array(),
				'h5'     => array(),
				'h6'     => array(),
			);
		}

		return wp_kses( $content, $allowed_tags );
	}
}
