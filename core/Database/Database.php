<?php
/**
 * Database Manager for Supercharger
 *
 * @package Supercharger\Core\Database
 */

declare(strict_types=1);

namespace Supercharger\Core\Database;

use Supercharger\Core\Managers\Cache_Manager;

/**
 * Main Database class that manages database interactions.
 */
class Database {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Vector Store instance.
	 *
	 * @var Vector_Store|null
	 */
	private ?Vector_Store $vector_store = null;

	/**
	 * Options Store instance.
	 *
	 * @var Options_Store|null
	 */
	private ?Options_Store $options_store = null;

	/**
	 * Statistics Store instance.
	 *
	 * @var Statistics_Store|null
	 */
	private ?Statistics_Store $statistics_store = null;

	/**
	 * Cache Manager instance.
	 *
	 * @var Cache_Manager|null
	 */
	private ?Cache_Manager $cache_manager = null;

	/**
	 * WordPress database instance.
	 *
	 * @var \wpdb
	 */
	private \wpdb $wpdb;

	/**
	 * Private constructor for singleton pattern.
	 *
	 * @param \wpdb|null $wpdb WordPress database instance.
	 */
	private function __construct( ?\wpdb $wpdb = null ) {
		$this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
	}

	/**
	 * Get singleton instance.
	 *
	 * @param \wpdb|null $wpdb WordPress database instance.
	 * @return self
	 */
	public static function instance( ?\wpdb $wpdb = null ): self {
		if ( null === self::$instance ) {
			self::$instance = new self( $wpdb );
		}
		return self::$instance;
	}

	/**
	 * Get WordPress database instance.
	 *
	 * @return \wpdb
	 */
	public function wpdb(): \wpdb {
		return $this->wpdb;
	}

	/**
	 * Initialize database components.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function init(): bool {
		try {
			// Initialize schema and create/update tables.
			$schema_initialized = supercharger_schema()->init();

			if ( ! $schema_initialized ) {
				return false;
			}

			/**
			 * Fires after database initialization.
			 *
			 * @param Database $database Database instance.
			 */
			do_action( 'supercharger_database_initialized', $this );

			return true;
		} catch ( \Exception $e ) {
			supercharger_log_error( 'SUPERCHARGER Database initialization error: ' . $e->getMessage() );
			return false;
		}
	}

	/**
	 * Get Vector Store instance.
	 *
	 * @return Vector_Store
	 */
	public function vector_store(): Vector_Store {
		if ( null === $this->vector_store ) {
			$this->vector_store = new Vector_Store();
		}
		return $this->vector_store;
	}

	/**
	 * Get Options Store instance.
	 *
	 * @return Options_Store
	 */
	public function options(): Options_Store {
		if ( null === $this->options_store ) {
			$this->options_store = new Options_Store();
		}
		return $this->options_store;
	}

	/**
	 * Get Statistics Store instance.
	 *
	 * @return Statistics_Store
	 */
	public function module_statistics(): Statistics_Store {
		if ( null === $this->statistics_store ) {
			$this->statistics_store = new Statistics_Store();
			$this->statistics_store->set_cache_manager( $this->cache_manager() );
		}
		return $this->statistics_store;
	}

	/**
	 * Check database health and connectivity.
	 *
	 * @return array<string, mixed> Health check results.
	 */
	public function health_check(): array {
		$results = array(
			'database_accessible' => false,
			'tables_exist'        => false,
			'schema_version'      => null,
			'table_status'        => array(),
			'errors'              => array(),
		);

		try {
			// Check database connectivity.
			$version = $this->wpdb->get_var( 'SELECT VERSION()' );
			if ( $version ) {
				$results['database_accessible'] = true;
			}

			// Check if tables exist.
			if ( supercharger_schema()->tables_exist() ) {
				$results['tables_exist'] = true;
			}

			// Get schema version.
			$results['schema_version'] = supercharger_schema()->get_installed_version();

			// Get table status.
			$results['table_status'] = supercharger_schema()->get_table_status();

		} catch ( \Exception $e ) {
			$results['errors'][] = $e->getMessage();
		}

		return $results;
	}

	/**
	 * Cleanup database (remove old/orphaned records).
	 *
	 * @param int $days_old Remove records older than this many days.
	 * @return array<string, mixed> Cleanup results.
	 */
	public function cleanup( int $days_old = 30 ): array {
		$results = array(
			'vectors_deleted' => 0,
			'errors'          => array(),
		);

		try {
			$results['vectors_deleted'] = $this->vector_store()->cleanup_vectors( $days_old );
		} catch ( \Exception $e ) {
			$results['errors'][] = $e->getMessage();
		}

		return $results;
	}

	/**
	 * Optimize database tables.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function optimize(): bool {
		try {
			return supercharger_schema()->optimize_tables();
		} catch ( \Exception $e ) {
			supercharger_log_error( 'SUPERCHARGER Database optimization error: ' . $e->getMessage() );
			return false;
		}
	}

	/**
	 * Reset database (drop all tables and recreate).
	 *
	 * WARNING: This will delete all data!
	 *
	 * @return bool True on success, false on failure.
	 */
	public function reset(): bool {
		try {
			// Drop tables.
			if ( ! supercharger_schema()->drop_tables() ) {
				return false;
			}

			// Recreate tables.
			return supercharger_schema()->create_tables();
		} catch ( \Exception $e ) {
			supercharger_log_error( 'SUPERCHARGER Database reset error: ' . $e->getMessage() );
			return false;
		}
	}

	/**
	 * Get WordPress database instance.
	 *
	 * @return \wpdb
	 */
	public function get_wpdb(): \wpdb {
		return $this->wpdb;
	}

	/**
	 * Get or create Cache Manager instance.
	 *
	 * @return Cache_Manager
	 */
	public function cache_manager(): Cache_Manager {
		if ( null === $this->cache_manager ) {
			$this->cache_manager = Cache_Manager::instance();
		}
		return $this->cache_manager;
	}
}
