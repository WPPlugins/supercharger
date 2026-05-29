<?php
/**
 * Option and setting helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_add_option' ) ) {
	/**
	 * Add plugin option.
	 *
	 * @param string $option_name Option name.
	 * @param mixed  $value       Option value.
	 * @param bool   $autoload    Whether to autoload.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_add_option( string $option_name, $value, bool $autoload = true ): bool {
		return supercharger_plugin()->options()->add_option( 'plugin', $option_name, $value, '', $autoload );
	}
}

if ( ! function_exists( 'supercharger_get_option' ) ) {
	/**
	 * Get plugin option.
	 *
	 * @param string $option_name Option name.
	 * @param mixed  $fallback    Default value.
	 * @return mixed Option value or default.
	 */
	function supercharger_get_option( string $option_name, $fallback = false ) {
		return supercharger_plugin()->options()->get_option( 'plugin', $option_name, $fallback );
	}
}

if ( ! function_exists( 'supercharger_update_option' ) ) {
	/**
	 * Update plugin option.
	 *
	 * @param string $option_name Option name.
	 * @param mixed  $value       Option value.
	 * @param bool   $autoload    Whether to autoload.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_update_option( string $option_name, $value, bool $autoload = true ): bool {
		return supercharger_plugin()->options()->update_option( 'plugin', $option_name, $value, '', $autoload );
	}
}

if ( ! function_exists( 'supercharger_delete_option' ) ) {
	/**
	 * Delete plugin option.
	 *
	 * @param string $option_name Option name.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_delete_option( string $option_name ): bool {
		return supercharger_plugin()->options()->delete_option( 'plugin', $option_name );
	}
}

if ( ! function_exists( 'supercharger_add_setting' ) ) {
	/**
	 * Add setting.
	 *
	 * @param string $option_name Option name.
	 * @param mixed  $value       Option value.
	 * @param bool   $autoload    Whether to autoload.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_add_setting( string $option_name, $value, bool $autoload = true ): bool {
		return supercharger_plugin()->options()->add_option( 'settings', $option_name, $value, '', $autoload );
	}
}

if ( ! function_exists( 'supercharger_get_setting' ) ) {
	/**
	 * Get setting.
	 *
	 * @param string $option_name Option name.
	 * @param mixed  $fallback    Default value.
	 * @return mixed Option value or default.
	 */
	function supercharger_get_setting( string $option_name, $fallback = false ) {
		return supercharger_plugin()->options()->get_option( 'settings', $option_name, $fallback );
	}
}

if ( ! function_exists( 'supercharger_update_setting' ) ) {
	/**
	 * Update setting.
	 *
	 * @param string $option_name Option name.
	 * @param mixed  $value       Option value.
	 * @param bool   $autoload    Whether to autoload.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_update_setting( string $option_name, $value, bool $autoload = true ): bool {
		return supercharger_plugin()->options()->update_option( 'settings', $option_name, $value, '', $autoload );
	}
}

if ( ! function_exists( 'supercharger_delete_setting' ) ) {
	/**
	 * Delete setting.
	 *
	 * @param string $option_name Option name.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_delete_setting( string $option_name ): bool {
		return supercharger_plugin()->options()->delete_option( 'settings', $option_name );
	}
}

if ( ! function_exists( 'supercharger_add_module_setting' ) ) {
	/**
	 * Add module setting.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $option_name Option name.
	 * @param mixed  $value       Option value.
	 * @param bool   $autoload    Whether to autoload.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_add_module_setting( string $module_slug, string $option_name, $value, bool $autoload = true ): bool {
		return supercharger_plugin()->options()->add_option( 'module', $option_name, $value, $module_slug, $autoload );
	}
}

if ( ! function_exists( 'supercharger_get_module_setting' ) ) {
	/**
	 * Get module setting.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $option_name Option name.
	 * @param mixed  $fallback    Default value.
	 * @return mixed Option value or default.
	 */
	function supercharger_get_module_setting( string $module_slug, string $option_name, $fallback = false ) {
		return supercharger_plugin()->options()->get_option( 'module', $option_name, $fallback, $module_slug );
	}
}

if ( ! function_exists( 'supercharger_update_module_setting' ) ) {
	/**
	 * Update module setting.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $option_name Option name.
	 * @param mixed  $value       Option value.
	 * @param bool   $autoload    Whether to autoload.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_update_module_setting( string $module_slug, string $option_name, $value, bool $autoload = true ): bool {
		return supercharger_plugin()->options()->update_option( 'module', $option_name, $value, $module_slug, $autoload );
	}
}

if ( ! function_exists( 'supercharger_delete_module_setting' ) ) {
	/**
	 * Delete module setting.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $option_name Option name.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_delete_module_setting( string $module_slug, string $option_name ): bool {
		return supercharger_plugin()->options()->delete_option( 'module', $option_name, $module_slug );
	}
}

if ( ! function_exists( 'supercharger_add_extension_setting' ) ) {
	/**
	 * Add extension setting.
	 *
	 * @param string $extension_slug Extension slug.
	 * @param string $option_name    Option name.
	 * @param mixed  $value          Option value.
	 * @param bool   $autoload       Whether to autoload.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_add_extension_setting( string $extension_slug, string $option_name, $value, bool $autoload = true ): bool {
		return supercharger_plugin()->options()->add_option( 'extension', $option_name, $value, $extension_slug, $autoload );
	}
}

if ( ! function_exists( 'supercharger_get_extension_setting' ) ) {
	/**
	 * Get extension setting.
	 *
	 * @param string $extension_slug Extension slug.
	 * @param string $option_name    Option name.
	 * @param mixed  $fallback       Default value.
	 * @return mixed Option value or default.
	 */
	function supercharger_get_extension_setting( string $extension_slug, string $option_name, $fallback = false ) {
		return supercharger_plugin()->options()->get_option( 'extension', $option_name, $fallback, $extension_slug );
	}
}

if ( ! function_exists( 'supercharger_update_extension_setting' ) ) {
	/**
	 * Update extension setting.
	 *
	 * @param string $extension_slug Extension slug.
	 * @param string $option_name    Option name.
	 * @param mixed  $value          Option value.
	 * @param bool   $autoload       Whether to autoload.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_update_extension_setting( string $extension_slug, string $option_name, $value, bool $autoload = true ): bool {
		return supercharger_plugin()->options()->update_option( 'extension', $option_name, $value, $extension_slug, $autoload );
	}
}

if ( ! function_exists( 'supercharger_delete_extension_setting' ) ) {
	/**
	 * Delete extension setting.
	 *
	 * @param string $extension_slug Extension slug.
	 * @param string $option_name    Option name.
	 * @return bool True on success, false on failure.
	 */
	function supercharger_delete_extension_setting( string $extension_slug, string $option_name ): bool {
		return supercharger_plugin()->options()->delete_option( 'extension', $option_name, $extension_slug );
	}
}
