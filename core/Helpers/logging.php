<?php
/**
 * Logging helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_log' ) ) {
	/**
	 * Log a message with specified level.
	 *
	 * @param string      $level      Log level.
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_log( string $level, string $message, string $component = 'general', ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return supercharger_logger()->log( $level, $message, $component, $module, $operation, $context );
	}
}

if ( ! function_exists( 'supercharger_log_debug' ) ) {
	/**
	 * Log a debug message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_log_debug( string $message, string $component = 'general', ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return supercharger_logger()->debug( $message, $component, $module, $operation, $context );
	}
}

if ( ! function_exists( 'supercharger_log_system' ) ) {
	/**
	 * Log a system message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_log_system( string $message, string $component = 'general', ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return supercharger_logger()->system( $message, $component, $module, $operation, $context );
	}
}

if ( ! function_exists( 'supercharger_log_success' ) ) {
	/**
	 * Log a success message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_log_success( string $message, string $component = 'general', ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return supercharger_logger()->success( $message, $component, $module, $operation, $context );
	}
}

if ( ! function_exists( 'supercharger_log_notice' ) ) {
	/**
	 * Log a notice message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_log_notice( string $message, string $component = 'general', ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return supercharger_logger()->notice( $message, $component, $module, $operation, $context );
	}
}

if ( ! function_exists( 'supercharger_log_info' ) ) {
	/**
	 * Log an info message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_log_info( string $message, string $component = 'general', ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return supercharger_logger()->info( $message, $component, $module, $operation, $context );
	}
}

if ( ! function_exists( 'supercharger_log_warning' ) ) {
	/**
	 * Log a warning message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_log_warning( string $message, string $component = 'general', ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return supercharger_logger()->warning( $message, $component, $module, $operation, $context );
	}
}

if ( ! function_exists( 'supercharger_log_error' ) ) {
	/**
	 * Log an error message.
	 *
	 * @param string      $message    Log message.
	 * @param string      $component  Component name.
	 * @param string|null $module     Module name.
	 * @param string|null $operation  Operation name.
	 * @param array       $context    Additional context.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_log_error( string $message, string $component = 'general', ?string $module = null, ?string $operation = null, array $context = array() ): bool {
		return supercharger_logger()->error( $message, $component, $module, $operation, $context );
	}
}
