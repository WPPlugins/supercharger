<?php
/**
 * Instance helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_db' ) ) {
	/**
	 * Get database instance.
	 *
	 * @return \Supercharger\Core\Database\Database Database instance.
	 */
	function supercharger_db() {
		return \Supercharger\Core\Database\Database::instance();
	}
}

if ( ! function_exists( 'supercharger_schema' ) ) {
	/**
	 * Get schema instance.
	 *
	 * @return \Supercharger\Core\Database\Schema Schema instance.
	 */
	function supercharger_schema() {
		return \Supercharger\Core\Database\Schema::instance();
	}
}

if ( ! function_exists( 'supercharger_logger' ) ) {
	/**
	 * Get logger instance.
	 *
	 * @return \Supercharger\Core\Logging\Logger Logger instance.
	 */
	function supercharger_logger() {
		return \Supercharger\Core\Logging\Logger::instance();
	}
}

if ( ! function_exists( 'supercharger_activity' ) ) {
	/**
	 * Get activity logger instance.
	 *
	 * @return \Supercharger\Core\Utils\Activity_Logger Activity logger instance.
	 */
	function supercharger_activity() {
		return \Supercharger\Core\Utils\Activity_Logger::instance();
	}
}

if ( ! function_exists( 'supercharger_cache' ) ) {
	/**
	 * Get cache manager instance.
	 *
	 * @return \Supercharger\Core\Managers\Cache_Manager Cache manager instance.
	 */
	function supercharger_cache() {
		return \Supercharger\Core\Managers\Cache_Manager::instance();
	}
}

if ( ! function_exists( 'supercharger_get_cache_key' ) ) {
	/**
	 * Generate unique cache key for current page context and settings.
	 *
	 * @param string $prefix             Cache key prefix.
	 * @param array  $params             Additional parameters to include in the key.
	 * @param array  $affecting_settings Settings that affect the results.
	 * @return string Unique cache key.
	 */
	function supercharger_get_cache_key( string $prefix = '', array $params = array(), array $affecting_settings = array() ): string {
		return supercharger_cache()->generate_cache_key( $prefix, $params, $affecting_settings );
	}
}
