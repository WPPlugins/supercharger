<?php
/**
 * Cache Manager for Supercharger
 *
 * Manages caching using custom database table.
 *
 * @package Supercharger\Core\Managers
 */

declare(strict_types=1);

namespace Supercharger\Core\Managers;

use Supercharger\Core\Database\Cache_Store;

/**
 * Cache Manager class for efficient data caching using custom database table
 */
class Cache_Manager {

	/**
	 * Default cache TTL (1 hour)
	 */
	private const DEFAULT_TTL = 3600;

	/**
	 * Cache store instance
	 *
	 * @var Cache_Store|null
	 */
	private ?Cache_Store $cache_store = null;

	/**
	 * Singleton instance
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get singleton instance
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		$this->cache_store = new Cache_Store();
	}

	/**
	 * Get cached value
	 *
	 * @param string $key Cache key.
	 * @param string $group Cache group.
	 * @return mixed Cached value or null if not found.
	 */
	public function get( string $key, string $group = 'default' ) {
		$value = $this->cache_store->get( $key, $group );

		if ( null !== $value ) {
			supercharger_log_debug(
				'Cache hit',
				'cache',
				'system',
				'get',
				array(
					'key'   => $key,
					'group' => $group,
				)
			);

			return $value;
		}

		supercharger_log_debug(
			'Cache miss',
			'cache',
			'system',
			'get',
			array(
				'key'   => $key,
				'group' => $group,
			)
		);

		return null;
	}

	/**
	 * Set cached value
	 *
	 * @param string   $key Cache key.
	 * @param mixed    $value Value to cache.
	 * @param string   $group Cache group.
	 * @param int|null $ttl Time to live in seconds (null for group default).
	 * @return bool True on success, false on failure.
	 */
	public function set( string $key, $value, string $group = 'default', ?int $ttl = null ): bool {
		$ttl    = $ttl ?? $this->get_group_ttl( $group );
		$result = $this->cache_store->set( $key, $value, $group, $ttl );

		if ( $result ) {
			supercharger_log_debug(
				'Cache set',
				'cache',
				'system',
				'set',
				array(
					'key'   => $key,
					'group' => $group,
					'ttl'   => $ttl,
				)
			);
		} else {
			supercharger_log_warning(
				'Failed to set cache',
				'cache',
				'system',
				'set',
				array(
					'key'   => $key,
					'group' => $group,
					'ttl'   => $ttl,
				)
			);
		}

		return $result;
	}

	/**
	 * Delete cached value
	 *
	 * @param string $key Cache key.
	 * @param string $group Cache group.
	 * @return bool True on success, false on failure.
	 */
	public function delete( string $key, string $group = 'default' ): bool {
		$result = $this->cache_store->delete( $key, $group );

		supercharger_log_debug(
			'Cache delete',
			'cache',
			'system',
			'delete',
			array(
				'key'     => $key,
				'group'   => $group,
				'success' => $result,
			)
		);

		return $result;
	}

	/**
	 * Clear all cache for a specific group
	 *
	 * @param string $group Cache group.
	 * @return int Number of deleted cache entries.
	 */
	public function clear_group( string $group ): int {
		$deleted = $this->cache_store->clear_group( $group );

		supercharger_log_debug(
			'Cache group cleared',
			'cache',
			'system',
			'clear_group',
			array(
				'group'   => $group,
				'deleted' => $deleted,
			)
		);

		return $deleted;
	}

	/**
	 * Clear all plugin cache
	 *
	 * @return int Number of deleted cache entries.
	 */
	public function clear_all(): int {
		$deleted = $this->cache_store->clear_all();

		supercharger_log_info(
			'All cache cleared',
			'cache',
			'system',
			'clear_all',
			array( 'deleted' => $deleted )
		);

		return $deleted;
	}

	/**
	 * Get or set cached value (get with callback)
	 *
	 * @param string   $key Cache key.
	 * @param callable $callback Callback to generate value if not cached.
	 * @param string   $group Cache group.
	 * @param int|null $ttl Time to live in seconds.
	 * @return mixed Cached or generated value.
	 */
	public function remember( string $key, callable $callback, string $group = 'default', ?int $ttl = null ) {
		$ttl = $ttl ?? $this->get_group_ttl( $group );

		return $this->cache_store->remember( $key, $callback, $group, $ttl );
	}

	/**
	 * Get cache statistics
	 *
	 * @return array<string, mixed> Cache statistics.
	 */
	public function get_stats(): array {
		return $this->cache_store->get_stats();
	}

	/**
	 * Get TTL for cache group
	 *
	 * @param string $group Cache group.
	 * @return int TTL in seconds.
	 */
	private function get_group_ttl( string $group ): int {
		switch ( $group ) {
			case 'aggregated':
				return 3600; // 1 hour.
			case 'daily':
				return 86400; // 24 hours.
			case 'weekly':
				return 604800; // 7 days.
			default:
				return self::DEFAULT_TTL;
		}
	}

	/**
	 * Generate cache key from prefix, parameters, and settings
	 *
	 * Creates a unique cache key based on current URL, custom parameters,
	 * and settings that affect the cached results. This ensures proper cache
	 * invalidation when any of these factors change.
	 *
	 * @param string $prefix Optional prefix for the cache key.
	 * @param array  $params Optional parameters to include in cache key.
	 * @param array  $affecting_settings Settings that affect the cached results.
	 * @return string Generated cache key.
	 */
	public function generate_cache_key( string $prefix = '', array $params = array(), array $affecting_settings = array() ): string {
		// Get current page URL as base.
		$current_uri = isset( $_SERVER['REQUEST_URI'] )
			? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';

		$parsed = wp_parse_url( $current_uri );

		if ( ! is_array( $parsed ) ) {
			$parsed = array(
				'path'  => '',
				'query' => '',
			);
		}

		$path  = $parsed['path'] ?? '';
		$query = array();

		if ( ! empty( $parsed['query'] ) ) {
			parse_str( $parsed['query'], $query );

			// Remove irrelevant params
			$ignore_params = array(
				'utm_source',
				'utm_medium',
				'utm_campaign',
				'utm_term',
				'utm_content',
				'fbclid',
				'gclid',
				'preview',
			);

			foreach ( $ignore_params as $param ) {
				unset( $query[ $param ] );
			}

			// Normalize values
			array_walk_recursive( $query, function ( &$value ) {
				$value = (string) $value;
			});

			ksort( $query );
		}

		$normalized_query = http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );

		$current_url = home_url(
			$path . ( $normalized_query ? '?' . $normalized_query : '' )
		);

		// Build context array.
		$context = array(
			'url'      => $current_url,
			'params'   => $params,
			'settings' => $affecting_settings,
		);

		// Generate hash from context.
		$hash = md5( serialize( $context ) );

		return $prefix ? $prefix . '_' . $hash : $hash;
	}

	/**
	 * Clean up expired cache entries
	 *
	 * @param int $retention_days How many days to keep expired entries (0 = delete immediately).
	 * @return int Number of cleaned entries.
	 */
	public function cleanup_expired( int $retention_days = 0 ): int {
		$deleted = $this->cache_store->cleanup_expired( $retention_days );

		supercharger_log_info(
			'Expired cache cleaned up',
			'cache',
			'system',
			'cleanup_expired',
			array(
				'deleted'        => $deleted,
				'retention_days' => $retention_days,
			)
		);

		return $deleted;
	}

	/**
	 * Check if cache key exists
	 *
	 * @param string $key Cache key.
	 * @param string $group Cache group.
	 * @return bool True if key exists and is not expired.
	 */
	public function exists( string $key, string $group = 'default' ): bool {
		return $this->cache_store->exists( $key, $group );
	}

	/**
	 * Increment cache value
	 *
	 * @param string   $key Cache key.
	 * @param int      $offset Offset to increment by.
	 * @param string   $group Cache group.
	 * @param int|null $ttl Time to live in seconds.
	 * @return int|false New value on success, false on failure.
	 */
	public function increment( string $key, int $offset = 1, string $group = 'default', ?int $ttl = null ) {
		$ttl = $ttl ?? $this->get_group_ttl( $group );

		return $this->cache_store->increment( $key, $offset, $group, $ttl );
	}

	/**
	 * Decrement cache value
	 *
	 * @param string   $key Cache key.
	 * @param int      $offset Offset to decrement by.
	 * @param string   $group Cache group.
	 * @param int|null $ttl Time to live in seconds.
	 * @return int|false New value on success, false on failure.
	 */
	public function decrement( string $key, int $offset = 1, string $group = 'default', ?int $ttl = null ) {
		$ttl = $ttl ?? $this->get_group_ttl( $group );

		return $this->cache_store->decrement( $key, $offset, $group, $ttl );
	}
}
