<?php
/**
 * Cache Store for Supercharger
 *
 * Handles cache data storage and retrieval using custom database table.
 *
 * @package Supercharger\Core\Database
 */

declare(strict_types=1);

namespace Supercharger\Core\Database;

/**
 * Manages cache data operations using custom table instead of WordPress transients.
 */
class Cache_Store {

	/**
	 * Get cached value.
	 *
	 * @param string $key Cache key.
	 * @param string $group Cache group.
	 * @return mixed Cached value or null if not found or expired.
	 */
	public function get( string $key, string $group = 'default' ) {
		$table_name = supercharger_schema()->get_cache_table_name();
		$now        = current_time( 'mysql' );

		$cache_value = supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT cache_value FROM `{$table_name}`
				WHERE cache_key = %s AND cache_group = %s AND expires_at > %s",
				$key,
				$group,
				$now
			)
		);

		if ( null === $cache_value ) {
			return null;
		}

		// Try to unserialize the value.
		$unserialized = maybe_unserialize( $cache_value );
		return $unserialized;
	}

	/**
	 * Set cached value.
	 *
	 * @param string $key Cache key.
	 * @param mixed  $value Value to cache.
	 * @param string $group Cache group.
	 * @param int    $ttl Time to live in seconds.
	 * @return bool True on success, false on failure.
	 */
	public function set( string $key, $value, string $group = 'default', int $ttl = 3600 ): bool {
		// Validate inputs.
		if ( empty( $key ) || empty( $group ) ) {
			return false;
		}

		$table_name = supercharger_schema()->get_cache_table_name();
		$now        = current_time( 'mysql' );

		// Calculate expiration time using DateTime to avoid timezone issues.
		$expires_dt = new \DateTime( $now );
		$expires_dt->add( new \DateInterval( 'PT' . $ttl . 'S' ) );
		$expires_at = $expires_dt->format( 'Y-m-d H:i:s' );

		// Serialize the value.
		$serialized_value = maybe_serialize( $value );

		// Use REPLACE to insert or update.
		$result = supercharger_db()->wpdb()->replace(
			$table_name,
			array(
				'cache_key'   => $key,
				'cache_group' => $group,
				'cache_value' => $serialized_value,
				'expires_at'  => $expires_at,
				'created_at'  => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		return false !== $result;
	}

	/**
	 * Delete cached value.
	 *
	 * @param string $key Cache key.
	 * @param string $group Cache group.
	 * @return bool True on success, false on failure.
	 */
	public function delete( string $key, string $group = 'default' ): bool {
		$table_name = supercharger_schema()->get_cache_table_name();

		$result = supercharger_db()->wpdb()->delete(
			$table_name,
			array(
				'cache_key'   => $key,
				'cache_group' => $group,
			),
			array( '%s', '%s' )
		);

		return false !== $result;
	}

	/**
	 * Clear all cache for a specific group.
	 *
	 * @param string $group Cache group.
	 * @return int Number of deleted cache entries.
	 */
	public function clear_group( string $group ): int {
		$table_name = supercharger_schema()->get_cache_table_name();

		$result = supercharger_db()->wpdb()->delete(
			$table_name,
			array( 'cache_group' => $group ),
			array( '%s' )
		);

		return $result ? (int) $result : 0;
	}

	/**
	 * Clear all cache.
	 *
	 * @return int Number of deleted cache entries.
	 */
	public function clear_all(): int {
		$table_name = supercharger_schema()->get_cache_table_name();

		$result = supercharger_db()->wpdb()->query( "TRUNCATE TABLE `{$table_name}`" );

		return $result ? (int) $result : 0;
	}

	/**
	 * Clean up expired cache entries.
	 *
	 * @param int $retention_days How many days to keep expired entries (0 = delete immediately).
	 * @return int Number of deleted cache entries.
	 */
	public function cleanup_expired( int $retention_days = 0 ): int {
		$table_name = supercharger_schema()->get_cache_table_name();

		// Calculate cutoff date: entries expired more than $retention_days ago.
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$retention_days} days" ) );

		$result = supercharger_db()->wpdb()->query(
			supercharger_db()->wpdb()->prepare(
				"DELETE FROM `{$table_name}` WHERE expires_at <= %s",
				$cutoff
			)
		);

		return $result ? (int) $result : 0;
	}

	/**
	 * Get cache statistics.
	 *
	 * @return array<string, mixed> Cache statistics.
	 */
	public function get_stats(): array {
		$table_name = supercharger_schema()->get_cache_table_name();
		$now        = current_time( 'mysql' );

		// Total entries.
		$total_count = supercharger_db()->wpdb()->get_var(
			"SELECT COUNT(*) FROM `{$table_name}`"
		);

		// Active (non-expired) entries.
		$active_count = supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT COUNT(*) FROM `{$table_name}` WHERE expires_at > %s",
				$now
			)
		);

		// Expired entries.
		$expired_count = supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT COUNT(*) FROM `{$table_name}` WHERE expires_at <= %s",
				$now
			)
		);

		// Total size (active entries only).
		$total_size = supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT SUM(LENGTH(cache_value)) FROM `{$table_name}` WHERE expires_at > %s",
				$now
			)
		);

		// Stats by group.
		$group_stats = supercharger_db()->wpdb()->get_results(
			supercharger_db()->wpdb()->prepare(
				"SELECT cache_group, COUNT(*) as count, SUM(LENGTH(cache_value)) as size
				FROM `{$table_name}` WHERE expires_at > %s GROUP BY cache_group",
				$now
			),
			ARRAY_A
		);

		$groups = array();
		foreach ( $group_stats as $group_stat ) {
			$groups[ $group_stat['cache_group'] ] = array(
				'entries' => (int) $group_stat['count'],
				'size'    => (int) $group_stat['size'],
			);
		}

		return array(
			'total_entries'   => (int) $total_count,
			'active_entries'  => (int) $active_count,
			'expired_entries' => (int) $expired_count,
			'total_size'      => (int) $total_size,
			'groups'          => $groups,
		);
	}

	/**
	 * Check if key exists and is not expired.
	 *
	 * @param string $key Cache key.
	 * @param string $group Cache group.
	 * @return bool True if key exists and is not expired.
	 */
	public function exists( string $key, string $group = 'default' ): bool {
		$table_name = supercharger_schema()->get_cache_table_name();
		$now        = current_time( 'mysql' );

		$count = supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT COUNT(*) FROM `{$table_name}`
				WHERE cache_key = %s AND cache_group = %s AND expires_at > %s",
				$key,
				$group,
				$now
			)
		);

		return (int) $count > 0;
	}

	/**
	 * Get or set cached value (get with callback).
	 *
	 * @param string   $key Cache key.
	 * @param callable $callback Callback to generate value if not cached.
	 * @param string   $group Cache group.
	 * @param int      $ttl Time to live in seconds.
	 * @return mixed Cached or generated value.
	 */
	public function remember( string $key, callable $callback, string $group = 'default', int $ttl = 3600 ) {
		$value = $this->get( $key, $group );

		if ( null !== $value ) {
			return $value;
		}

		// Generate value using callback.
		$value = call_user_func( $callback );

		// Cache the result.
		$this->set( $key, $value, $group, $ttl );

		return $value;
	}

	/**
	 * Increment cache value.
	 *
	 * @param string $key Cache key.
	 * @param int    $offset Offset to increment by.
	 * @param string $group Cache group.
	 * @param int    $ttl Time to live in seconds (for new entries).
	 * @return int|false New value on success, false on failure.
	 */
	public function increment( string $key, int $offset = 1, string $group = 'default', int $ttl = 3600 ) {
		$current_value = $this->get( $key, $group );

		if ( null === $current_value ) {
			// Key doesn't exist, set it to the offset.
			$new_value = $offset;
		} else {
			// Key exists, increment it.
			$new_value = (int) $current_value + $offset;
		}

		$success = $this->set( $key, $new_value, $group, $ttl );

		return $success ? $new_value : false;
	}

	/**
	 * Decrement cache value.
	 *
	 * @param string $key Cache key.
	 * @param int    $offset Offset to decrement by.
	 * @param string $group Cache group.
	 * @param int    $ttl Time to live in seconds (for new entries).
	 * @return int|false New value on success, false on failure.
	 */
	public function decrement( string $key, int $offset = 1, string $group = 'default', int $ttl = 3600 ) {
		return $this->increment( $key, -$offset, $group, $ttl );
	}
}
