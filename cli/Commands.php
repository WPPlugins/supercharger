<?php
/**
 * CLI Commands for Supercharger
 *
 * @package Supercharger\CLI
 */

declare(strict_types=1);

namespace Supercharger\CLI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_CLI;
use Supercharger\Bootstrap\Plugin;

/**
 * Supercharger CLI commands.
 */
class Commands {

	/**
	 * Initialize database schema.
	 *
	 * ## EXAMPLES
	 *
	 *     wp supercharger db init
	 *
	 * @when after_wp_load
	 */
	public function db_init(): void {
		$plugin = Plugin::instance();

		WP_CLI::log( 'Initializing Supercharger database schema...' );

		$success = $plugin->database()->init();

		if ( $success ) {
			WP_CLI::success( 'Database schema initialized successfully.' );
		} else {
			WP_CLI::error( 'Failed to initialize database schema.' );
		}
	}

	/**
	 * Check database health.
	 *
	 * ## EXAMPLES
	 *
	 *     wp supercharger db health
	 *
	 * @when after_wp_load
	 */
	public function db_health(): void {
		$plugin = Plugin::instance();

		WP_CLI::log( 'Checking Supercharger database health...' );

		$health = $plugin->database()->health_check();

		WP_CLI::log( '=== Database Health Check ===' );
		WP_CLI::log( sprintf( 'Database Accessible: %s', $health['database_accessible'] ? 'Yes' : 'No' ) );
		WP_CLI::log( sprintf( 'Tables Exist: %s', $health['tables_exist'] ? 'Yes' : 'No' ) );
		WP_CLI::log( sprintf( 'Schema Version: %s', $health['schema_version'] ?? 'Not installed' ) );

		if ( ! empty( $health['errors'] ) ) {
			WP_CLI::warning( 'Errors found:' );
			foreach ( $health['errors'] as $error ) {
				WP_CLI::log( "  - {$error}" );
			}
		}

		if ( $health['database_accessible'] && $health['tables_exist'] ) {
			WP_CLI::success( 'Database is healthy.' );
		} else {
			WP_CLI::error( 'Database health check failed.' );
		}
	}
}

// Register CLI commands if WP-CLI is available.
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'supercharger db init', array( Commands::class, 'db_init' ) );
	WP_CLI::add_command( 'supercharger db health', array( Commands::class, 'db_health' ) );

}
