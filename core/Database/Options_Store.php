<?php
/**
 * Custom Options Store for Supercharger
 *
 * @package Supercharger\Core\Database
 */

declare(strict_types=1);

namespace Supercharger\Core\Database;

/**
 * Custom options storage system with caching and type safety
 */
class Options_Store {

	/**
	 * Cache group for wp_cache
	 */
	private const CACHE_GROUP = 'supercharger_options';

	/**
	 * Cache expiry time (1 hour)
	 */
	private const CACHE_EXPIRY = 3600;

	/**
	 * Object cache marker for an option that has no row in the table.
	 */
	private const MISSING_MARKER = '__supercharger_option_missing__';

	/**
	 * Valid option types
	 */
	private const VALID_TYPES = array( 'plugin', 'settings', 'module', 'extension' );

	/**
	 * In-memory cache for autoloaded options
	 *
	 * @var array<string, mixed>
	 */
	private static array $autoload_cache = array();

	/**
	 * Flag indicating autoload cache has been populated.
	 *
	 * @var bool
	 */
	private static bool $autoload_loaded = false;

	/**
	 * Add option
	 *
	 * @param string $type Option type (settings, plugin, module, extension).
	 * @param string $key Option key.
	 * @param mixed  $value Option value.
	 * @param string $filter Optional filter (module/extension slug).
	 * @param bool   $autoload Whether to autoload this option.
	 * @return bool True on success, false on failure.
	 */
	public function add_option( string $type, string $key, $value, string $filter = '', bool $autoload = true ): bool {
		if ( ! $this->validate_type( $type ) ) {
			return false;
		}

		$table_name = supercharger_schema()->get_options_table_name();

		// Check if option already exists.
		if ( $this->has_option( $type, $key, $filter ) ) {
			return false;
		}

		$result = supercharger_db()->wpdb()->insert(
			$table_name,
			array(
				'option_type'   => $type,
				'option_filter' => $filter,
				'option_name'   => $key,
				'option_value'  => maybe_serialize( $value ),
				'autoload'      => $autoload ? 'yes' : 'no',
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		if ( $result ) {
			$this->clear_cache( $type, $key, $filter );
			$this->update_autoload_cache( $type, $key, $filter, $value, $autoload );
		}

		return false !== $result;
	}

	/**
	 * Update option
	 *
	 * @param string $type Option type.
	 * @param string $key Option key.
	 * @param mixed  $value Option value.
	 * @param string $filter Optional filter.
	 * @param bool   $autoload Whether to autoload this option.
	 * @return bool True on success, false on failure.
	 */
	public function update_option( string $type, string $key, $value, string $filter = '', bool $autoload = true ): bool {
		if ( ! $this->validate_type( $type ) ) {
			return false;
		}

		$table_name = supercharger_schema()->get_options_table_name();

		$serialized_value = maybe_serialize( $value );

		$result = supercharger_db()->wpdb()->replace(
			$table_name,
			array(
				'option_type'   => $type,
				'option_filter' => $filter,
				'option_name'   => $key,
				'option_value'  => $serialized_value,
				'autoload'      => $autoload ? 'yes' : 'no',
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);

		if ( $result ) {
			$this->clear_cache( $type, $key, $filter );
			$this->update_autoload_cache( $type, $key, $filter, $value, $autoload );
		}

		return false !== $result;
	}

	/**
	 * Get option
	 *
	 * @param string $type Option type.
	 * @param string $key Option key.
	 * @param mixed  $fallback Default value if option doesn't exist.
	 * @param string $filter Optional filter.
	 * @return mixed Option value or default.
	 */
	public function get_option( string $type, string $key, $fallback = null, string $filter = '' ) {
		if ( ! $this->validate_type( $type ) ) {
			return $fallback;
		}

		// Check autoload cache first.
		$cache_key = $this->get_cache_key( $type, $key, $filter );
		if ( isset( self::$autoload_cache[ $cache_key ] ) ) {
			$value = self::$autoload_cache[ $cache_key ];
			return $this->apply_type_filter( $type, $value, $key, $filter );
		}

		// Check object cache.
		$found  = false;
		$cached = wp_cache_get( $cache_key, self::CACHE_GROUP, false, $found );
		if ( $found ) {
			if ( self::MISSING_MARKER === $cached ) {
				return $this->apply_type_filter( $type, $fallback, $key, $filter );
			}

			return $this->apply_type_filter( $type, $cached, $key, $filter );
		}

		// Look the option up in its group (all rows of this type and filter, one query).
		$group = $this->get_group( $type, $filter );

		if ( ! isset( $group[ $key ] ) ) {
			return $this->apply_type_filter( $type, $fallback, $key, $filter );
		}

		if ( $group[ $key ]['autoload'] ) {
			return $this->apply_type_filter( $type, $group[ $key ]['value'], $key, $filter );
		}

		// Not autoloaded: the group holds only its name, so load its value on its own.
		$table_name = supercharger_schema()->get_options_table_name();

		$row = supercharger_db()->wpdb()->get_row(
			supercharger_db()->wpdb()->prepare(
				"SELECT option_value FROM {$table_name} WHERE option_type = %s AND option_name = %s AND option_filter = %s",
				$type,
				$key,
				$filter
			),
			ARRAY_A
		);

		// If record doesn't exist in database - return fallback.
		if ( null === $row ) {
			// Remember the miss instead of querying for it again on the next read.
			wp_cache_set( $cache_key, self::MISSING_MARKER, self::CACHE_GROUP, self::CACHE_EXPIRY );

			return $this->apply_type_filter( $type, $fallback, $key, $filter );
		}

		// Record exists, but value might be empty (which is valid).
		$unserialized = maybe_unserialize( $row['option_value'] );

		// Cache the result.
		wp_cache_set( $cache_key, $unserialized, self::CACHE_GROUP, self::CACHE_EXPIRY );

		return $this->apply_type_filter( $type, $unserialized, $key, $filter );
	}

	/**
	 * Apply type-specific filter to option value
	 *
	 * @param string $type   Option type.
	 * @param mixed  $value  Option value.
	 * @param string $key    Option key.
	 * @param string $filter Option filter (module/extension slug).
	 * @return mixed Filtered value.
	 */
	private function apply_type_filter( string $type, $value, string $key, string $filter ) {
		if ( 'module' === $type && ! empty( $filter ) ) {
			/**
			 * Filter module setting value.
			 *
			 * Allows preview and other systems to override module settings.
			 *
			 * @param mixed  $value       Setting value.
			 * @param string $key         Option name.
			 * @param string $filter      Module slug.
			 */
			return apply_filters( 'supercharger_get_module_setting', $value, $key, $filter );
		}

		return $value;
	}

	/**
	 * Delete option
	 *
	 * @param string $type Option type.
	 * @param string $key Option key.
	 * @param string $filter Optional filter.
	 * @return bool True on success, false on failure.
	 */
	public function delete_option( string $type, string $key, string $filter = '' ): bool {
		if ( ! $this->validate_type( $type ) ) {
			return false;
		}

		$table_name = supercharger_schema()->get_options_table_name();

		$result = supercharger_db()->wpdb()->delete(
			$table_name,
			array(
				'option_type'   => $type,
				'option_name'   => $key,
				'option_filter' => $filter,
			),
			array( '%s', '%s', '%s' )
		);

		if ( $result ) {
			$this->clear_cache( $type, $key, $filter );
			$this->remove_from_autoload_cache( $type, $key, $filter );
		}

		return false !== $result;
	}

	/**
	 * Check if option exists
	 *
	 * @param string $type Option type.
	 * @param string $key Option key.
	 * @param string $filter Optional filter.
	 * @return bool True if exists, false otherwise.
	 */
	public function has_option( string $type, string $key, string $filter = '' ): bool {
		if ( ! $this->validate_type( $type ) ) {
			return false;
		}

		$table_name = supercharger_schema()->get_options_table_name();

		$exists = supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT COUNT(*) FROM {$table_name} WHERE option_type = %s AND option_name = %s AND option_filter = %s",
				$type,
				$key,
				$filter
			)
		);

		return (int) $exists > 0;
	}

	/**
	 * Get all options by type and filter
	 *
	 * @param string $type Option type.
	 * @param string $filter Optional filter.
	 * @return array<string, mixed> Array of options.
	 */
	public function get_options_by_type( string $type, string $filter = '' ): array {
		if ( ! $this->validate_type( $type ) ) {
			return array();
		}

		$table_name = supercharger_schema()->get_options_table_name();

		$results = supercharger_db()->wpdb()->get_results(
			supercharger_db()->wpdb()->prepare(
				"SELECT option_name, option_value FROM {$table_name} WHERE option_type = %s AND option_filter = %s",
				$type,
				$filter
			),
			ARRAY_A
		);

		$options = array();

		foreach ( $results as $row ) {
			$options[ $row['option_name'] ] = maybe_unserialize( $row['option_value'] );
		}

		return $options;
	}

	/**
	 * Delete all options by type and filter
	 *
	 * @param string $type Option type.
	 * @param string $filter Optional filter.
	 * @return bool True on success, false on failure.
	 */
	public function delete_options_by_type( string $type, string $filter = '' ): bool {
		if ( ! $this->validate_type( $type ) ) {
			return false;
		}

		$table_name = supercharger_schema()->get_options_table_name();

		$result = supercharger_db()->wpdb()->delete(
			$table_name,
			array(
				'option_type'   => $type,
				'option_filter' => $filter,
			),
			array( '%s', '%s' )
		);

		// Clear related caches.
		$this->clear_type_cache( $type, $filter );

		return false !== $result;
	}

	/**
	 * Validate option type
	 *
	 * @param string $type Option type.
	 * @return bool True if valid, false otherwise.
	 */
	private function validate_type( string $type ): bool {
		return in_array( $type, self::VALID_TYPES, true );
	}

	/**
	 * Get cache key
	 *
	 * @param string $type Option type.
	 * @param string $key Option key.
	 * @param string $filter Option filter.
	 * @return string Cache key.
	 */
	private function get_cache_key( string $type, string $key, string $filter ): string {
		return sprintf( '%s:%s:%s', $type, $filter, $key );
	}

	/**
	 * Clear cache for specific option
	 *
	 * @param string $type Option type.
	 * @param string $key Option key.
	 * @param string $filter Option filter.
	 * @return void
	 */
	private function clear_cache( string $type, string $key, string $filter ): void {
		$cache_key = $this->get_cache_key( $type, $key, $filter );
		wp_cache_delete( $cache_key, self::CACHE_GROUP );
		wp_cache_delete( $this->get_group_cache_key( $type, $filter ), self::CACHE_GROUP );
	}

	/**
	 * Get every option of a type and filter, loaded with one query and cached.
	 *
	 * Settings are read one key at a time (a few hundred keys per page), so
	 * loading them per key cost one query each on every page view. Values of
	 * options that are not autoloaded (such as the activity log) are left out:
	 * the group only records that they exist.
	 *
	 * @param string $type   Option type.
	 * @param string $filter Option filter.
	 * @return array<string, array{autoload: bool, value: mixed}> Options by name.
	 */
	private function get_group( string $type, string $filter ): array {
		$group_key = $this->get_group_cache_key( $type, $filter );

		$found = false;
		$group = wp_cache_get( $group_key, self::CACHE_GROUP, false, $found );
		if ( $found && is_array( $group ) ) {
			return $group;
		}

		$table_name = supercharger_schema()->get_options_table_name();

		$rows = supercharger_db()->wpdb()->get_results(
			supercharger_db()->wpdb()->prepare(
				"SELECT option_name, autoload, IF( autoload = 'yes', option_value, NULL ) AS option_value FROM {$table_name} WHERE option_type = %s AND option_filter = %s",
				$type,
				$filter
			),
			ARRAY_A
		);

		$group = array();
		foreach ( (array) $rows as $row ) {
			$autoload                     = 'yes' === $row['autoload'];
			$group[ $row['option_name'] ] = array(
				'autoload' => $autoload,
				'value'    => $autoload ? maybe_unserialize( $row['option_value'] ) : null,
			);
		}

		wp_cache_set( $group_key, $group, self::CACHE_GROUP, self::CACHE_EXPIRY );

		return $group;
	}

	/**
	 * Get the object cache key of an option group.
	 *
	 * Option keys start with their type, so this key cannot clash with them.
	 *
	 * @param string $type   Option type.
	 * @param string $filter Option filter.
	 * @return string Cache key.
	 */
	private function get_group_cache_key( string $type, string $filter ): string {
		return sprintf( '__group:%s:%s', $type, $filter );
	}

	/**
	 * Clear cache for all options of a type
	 *
	 * @param string $type Option type.
	 * @param string $filter Option filter.
	 * @return void
	 */
	private function clear_type_cache( string $type, string $filter ): void {
		wp_cache_delete( $this->get_group_cache_key( $type, $filter ), self::CACHE_GROUP );

		// Clear autoload cache for this type/filter.
		foreach ( self::$autoload_cache as $cache_key => $value ) {
			if ( strpos( $cache_key, "{$type}:{$filter}:" ) === 0 ) {
				unset( self::$autoload_cache[ $cache_key ] );
			}
		}
	}

	/**
	 * Update autoload cache
	 *
	 * @param string $type Option type.
	 * @param string $key Option key.
	 * @param string $filter Option filter.
	 * @param mixed  $value Option value.
	 * @param bool   $autoload Whether option should be autoloaded.
	 * @return void
	 */
	private function update_autoload_cache( string $type, string $key, string $filter, $value, bool $autoload ): void {
		$cache_key = $this->get_cache_key( $type, $key, $filter );

		if ( $autoload ) {
			self::$autoload_cache[ $cache_key ] = $value;
		} else {
			unset( self::$autoload_cache[ $cache_key ] );
		}
	}

	/**
	 * Remove from autoload cache
	 *
	 * @param string $type Option type.
	 * @param string $key Option key.
	 * @param string $filter Option filter.
	 * @return void
	 */
	private function remove_from_autoload_cache( string $type, string $key, string $filter ): void {
		$cache_key = $this->get_cache_key( $type, $key, $filter );
		unset( self::$autoload_cache[ $cache_key ] );
	}

	/**
	 * Load autoloaded options into cache
	 *
	 * @return void
	 */
	private function load_autoload_cache(): void {
		if ( self::$autoload_loaded ) {
			return;
		}

		$table_name = supercharger_schema()->get_options_table_name();

		$results = supercharger_db()->wpdb()->get_results(
			"SELECT option_type, option_filter, option_name, option_value FROM {$table_name} WHERE autoload = 'yes'",
			ARRAY_A
		);

		foreach ( $results as $row ) {
			$cache_key                          = $this->get_cache_key( $row['option_type'], $row['option_name'], $row['option_filter'] );
			self::$autoload_cache[ $cache_key ] = maybe_unserialize( $row['option_value'] );
		}

		self::$autoload_loaded = true;
	}
}
