<?php
/**
 * Database Schema Manager for Supercharger
 *
 * @package Supercharger\Core\Database
 */

declare(strict_types=1);

namespace Supercharger\Core\Database;

/**
 * Handles database schema creation, updates, and migrations.
 */
class Schema {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get singleton instance.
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
	 * Database schema version.
	 */
	public const SCHEMA_VERSION = '1.2.1';

	/**
	 * Database schema option key.
	 *
	 * Uses per-site option (not site_option) because each site has its own tables
	 * with unique prefixes (wp_2_supercharger_*, wp_3_supercharger_*, etc.) in multisite.
	 */
	private const SCHEMA_OPTION_KEY = 'supercharger_db_schema_version';

	/**
	 * Initialize database schema.
	 *
	 * Creates or updates tables for the current site.
	 * In multisite, each site has its own set of tables.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function init(): bool {
		$current_version = get_option( self::SCHEMA_OPTION_KEY, '' );

		// Fresh installation.
		if ( empty( $current_version ) ) {
			return $this->create_tables();
		}

		// Check if update is needed.
		if ( version_compare( $current_version, self::SCHEMA_VERSION, '<' ) ) {
			return $this->update_schema( $current_version, self::SCHEMA_VERSION );
		}

		return true;
	}

	/**
	 * Create all required database tables.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function create_tables(): bool {
		$success = true;

		// Create vectors table.
		if ( ! $this->create_vectors_table() ) {
			$success = false;
		}

		// Create options table.
		if ( ! $this->create_options_table() ) {
			$success = false;
		}

		// Create logs table.
		if ( ! $this->create_logs_table() ) {
			$success = false;
		}

		// Create statistics table.
		if ( ! $this->create_statistics_table() ) {
			$success = false;
		}

		// Create cache table.
		if ( ! $this->create_cache_table() ) {
			$success = false;
		}

		// Update schema version on success.
		if ( $success ) {
			update_option( self::SCHEMA_OPTION_KEY, self::SCHEMA_VERSION );
		}

		return $success;
	}

	/**
	 * Drop all plugin tables.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function drop_tables(): bool {
		$tables = array(
			$this->get_vectors_table_name(),
			$this->get_options_table_name(),
			$this->get_logs_table_name(),
			$this->get_statistics_table_name(),
			$this->get_cache_table_name(),
		);

		$success = true;

		foreach ( $tables as $table ) {
			$result = supercharger_db()->wpdb()->query( "DROP TABLE IF EXISTS `{$table}`" );
			if ( false === $result ) {
				$success = false;
			}
		}

		// Remove schema version option.
		delete_option( self::SCHEMA_OPTION_KEY );

		return $success;
	}

	/**
	 * Update database schema from one version to another.
	 *
	 * @param string $from_version Current version.
	 * @param string $to_version Target version.
	 * @return bool True on success, false on failure.
	 */
	private function update_schema( string $from_version, string $to_version ): bool {
		// For now, just recreate tables since this is v1.0.0.
		// In future versions, add specific migration logic here.

		$success = $this->create_tables();

		if ( $success ) {
			update_option( self::SCHEMA_OPTION_KEY, $to_version );
		}

		return $success;
	}

	/**
	 * Run dbDelta() for a single CREATE TABLE statement.
	 *
	 * @param string $sql CREATE TABLE statement.
	 * @return array<string, string> dbDelta() result messages.
	 */
	private function db_delta( string $sql ): array {
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		return dbDelta( $sql );
	}

	/**
	 * Create options table for storing plugin/module/extension options.
	 *
	 * @return bool True on success, false on failure.
	 */
	private function create_options_table(): bool {
		$table_name = $this->get_options_table_name();

		$sql = "CREATE TABLE `{$table_name}` (
			`option_id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			`option_type` varchar(20) NOT NULL DEFAULT 'plugin',
			`option_filter` varchar(100) NOT NULL DEFAULT '',
			`option_name` varchar(191) NOT NULL,
			`option_value` longtext,
			`autoload` enum('yes','no') NOT NULL DEFAULT 'yes',
			`created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
			`updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (`option_id`),
			UNIQUE KEY `unique_option` (`option_type`, `option_filter`, `option_name`),
			KEY `idx_type_filter` (`option_type`, `option_filter`),
			KEY `idx_autoload` (`autoload`)
		) {$this->get_charset_collate()};";

		$result = $this->db_delta( $sql );

		return ! empty( $result );
	}

	/**
	 * Create vectors table for storing embeddings.
	 *
	 * @return bool True on success, false on failure.
	 */
	private function create_vectors_table(): bool {
		$table_name = $this->get_vectors_table_name();

		$sql = "CREATE TABLE `{$table_name}` (
			`id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
			`post_id` BIGINT UNSIGNED NOT NULL,
			`post_type` VARCHAR(20) NOT NULL DEFAULT 'post',
			`content_hash` VARCHAR(64) NOT NULL,
			`embedding` LONGTEXT NOT NULL,
			`model` VARCHAR(50) NOT NULL DEFAULT 'text-embedding-3-large',
			`language` VARCHAR(10) NOT NULL DEFAULT 'en',
			`chunk_index` TINYINT UNSIGNED NOT NULL DEFAULT 0,
			`total_chunks` TINYINT UNSIGNED NOT NULL DEFAULT 1,
			`token_count` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			`indexed_at` DATETIME NOT NULL,
			`updated_at` DATETIME NOT NULL,
			INDEX `idx_post_id` (`post_id`),
			INDEX `idx_post_type` (`post_type`),
			INDEX `idx_content_hash` (`content_hash`),
			INDEX `idx_language` (`language`),
			INDEX `idx_indexed_at` (`indexed_at`),
			INDEX `idx_post_chunk` (`post_id`, `chunk_index`),
			UNIQUE KEY `unique_post_chunk` (`post_id`, `chunk_index`)
		) {$this->get_charset_collate()};";

		$result = $this->db_delta( $sql );

		return ! empty( $result );
	}

	/**
	 * Create logs table for storing log entries.
	 *
	 * @return bool True on success, false on failure.
	 */
	private function create_logs_table(): bool {
		$table_name = $this->get_logs_table_name();

		$sql = "CREATE TABLE `{$table_name}` (
			`id` bigint unsigned NOT NULL AUTO_INCREMENT,
			`timestamp` datetime NOT NULL,
			`level` varchar(20) NOT NULL,
			`component` varchar(50) NOT NULL,
			`module` varchar(50) DEFAULT NULL,
			`operation` varchar(100) DEFAULT NULL,
			`message` text NOT NULL,
			`context` longtext,
			`user_id` bigint unsigned DEFAULT NULL,
			`ip_address` varchar(45) DEFAULT NULL,
			`request_id` varchar(32) DEFAULT NULL,
			PRIMARY KEY (`id`),
			KEY `idx_timestamp` (`timestamp`),
			KEY `idx_level` (`level`),
			KEY `idx_component` (`component`),
			KEY `idx_module` (`module`),
			KEY `idx_user_id` (`user_id`),
			KEY `idx_request_id` (`request_id`)
		) {$this->get_charset_collate()};";

		$result = $this->db_delta( $sql );

		return ! empty( $result );
	}

	/**
	 * Create cache table for storing cache entries with TTL.
	 *
	 * @return bool True on success, false on failure.
	 */
	private function create_cache_table(): bool {
		$table_name = $this->get_cache_table_name();

		$sql = "CREATE TABLE `{$table_name}` (
			`cache_key` varchar(255) NOT NULL,
			`cache_group` varchar(50) NOT NULL DEFAULT 'default',
			`cache_value` longtext NOT NULL,
			`expires_at` datetime NOT NULL,
			`created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (`cache_key`, `cache_group`),
			KEY `idx_group` (`cache_group`),
			KEY `idx_expires` (`expires_at`),
			KEY `idx_group_expires` (`cache_group`, `expires_at`)
		) {$this->get_charset_collate()};";

		$result = $this->db_delta( $sql );

		return ! empty( $result );
	}

	/**
	 * Create statistics table for aggregated module data.
	 *
	 * @return bool True on success, false on failure.
	 */
	private function create_statistics_table(): bool {
		$table_name = $this->get_statistics_table_name();

		$sql = "CREATE TABLE `{$table_name}` (
			`id` bigint unsigned NOT NULL AUTO_INCREMENT,
			`module_slug` varchar(50) NOT NULL,
			`stat_type` varchar(50) NOT NULL,
			`stat_key` varchar(100) NOT NULL,
			`stat_value` bigint NOT NULL DEFAULT 0,
			`additional_data` longtext,
			`date_created` date NOT NULL,
			`last_updated` datetime NOT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `unique_module_stat` (`module_slug`, `stat_type`, `stat_key`, `date_created`),
			KEY `idx_module_slug` (`module_slug`),
			KEY `idx_stat_type` (`stat_type`),
			KEY `idx_date_created` (`date_created`),
			KEY `idx_module_date` (`module_slug`, `date_created`)
		) {$this->get_charset_collate()};";

		$result = $this->db_delta( $sql );

		return ! empty( $result );
	}

	/**
	 * Get vectors table name.
	 *
	 * @return string Table name with prefix.
	 */
	public function get_vectors_table_name(): string {
		return supercharger_db()->wpdb()->prefix . 'supercharger_vectors';
	}

	/**
	 * Get options table name.
	 *
	 * @return string Table name with prefix.
	 */
	public function get_options_table_name(): string {
		return supercharger_db()->wpdb()->prefix . 'supercharger_options';
	}

	/**
	 * Get logs table name.
	 *
	 * @return string Table name with prefix.
	 */
	public function get_logs_table_name(): string {
		return supercharger_db()->wpdb()->prefix . 'supercharger_logs';
	}

	/**
	 * Get cache table name.
	 *
	 * @return string Table name with prefix.
	 */
	public function get_cache_table_name(): string {
		return supercharger_db()->wpdb()->prefix . 'supercharger_cache';
	}

	/**
	 * Get statistics table name.
	 *
	 * @return string Table name with prefix.
	 */
	public function get_statistics_table_name(): string {
		return supercharger_db()->wpdb()->prefix . 'supercharger_statistics';
	}

	/**
	 * Get current schema version.
	 *
	 * @return string Schema version.
	 */
	public function get_schema_version(): string {
		return self::SCHEMA_VERSION;
	}

	/**
	 * Get installed schema version.
	 *
	 * @return string Installed schema version or empty string.
	 */
	public function get_installed_version(): string {
		return get_option( self::SCHEMA_OPTION_KEY, '' );
	}

	/**
	 * Check if tables exist.
	 *
	 * @return bool True if all tables exist, false otherwise.
	 */
	public function tables_exist(): bool {
		$tables = array(
			$this->get_vectors_table_name(),
			$this->get_options_table_name(),
			$this->get_logs_table_name(),
			$this->get_statistics_table_name(),
		);

		foreach ( $tables as $table_name ) {
			$result = supercharger_db()->wpdb()->get_var(
				supercharger_db()->wpdb()->prepare(
					'SHOW TABLES LIKE %s',
					$table_name
				)
			);

			if ( $result !== $table_name ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Get database charset and collation.
	 *
	 * @return string Charset and collation string.
	 */
	private function get_charset_collate(): string {
		return supercharger_db()->wpdb()->get_charset_collate();
	}

	/**
	 * Get table status information.
	 *
	 * @return array<string, array<string, mixed>> Table status information.
	 */
	public function get_table_status(): array {
		$tables = array(
			'vectors'    => $this->get_vectors_table_name(),
			'options'    => $this->get_options_table_name(),
			'logs'       => $this->get_logs_table_name(),
			'statistics' => $this->get_statistics_table_name(),
			'cache'      => $this->get_cache_table_name(),
		);

		$status = array();

		foreach ( $tables as $key => $table_name ) {
			$result = supercharger_db()->wpdb()->get_row(
				supercharger_db()->wpdb()->prepare(
					'SHOW TABLE STATUS LIKE %s',
					$table_name
				),
				ARRAY_A
			);

			$status[ $key ] = $result ? $result : array();
		}

		return $status;
	}

	/**
	 * Optimize all plugin tables.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function optimize_tables(): bool {
		$tables = array(
			$this->get_vectors_table_name(),
			$this->get_options_table_name(),
			$this->get_logs_table_name(),
			$this->get_statistics_table_name(),
			$this->get_cache_table_name(),
		);

		$success = true;

		foreach ( $tables as $table ) {
			$result = supercharger_db()->wpdb()->query( "OPTIMIZE TABLE `{$table}`" );
			if ( false === $result ) {
				$success = false;
			}
		}

		return $success;
	}
}
