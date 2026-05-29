<?php
/**
 * Activity Logger
 *
 * Simple universal logger for tracking user-facing activities.
 *
 * @package Supercharger\Core\Utils
 */

declare(strict_types=1);

namespace Supercharger\Core\Utils;

/**
 * Activity Logger class
 *
 * Stores recent activities in WordPress options for display in UI.
 */
class Activity_Logger {

	/**
	 * Option key for storing activities.
	 */
	private const OPTION_KEY = 'supercharger_recent_activities';

	/**
	 * Maximum number of activities to keep.
	 */
	private const MAX_ACTIVITIES = 50;

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Private constructor for singleton pattern.
	 */
	private function __construct() {}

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
	 * Log an activity.
	 *
	 * @param string               $type    Activity type (e.g., 'indexing', 'content_generation').
	 * @param string               $message Activity message.
	 * @param string               $status  Status: 'success', 'error', 'info', 'warning'.
	 * @param array<string, mixed> $data    Optional additional data.
	 * @return void
	 */
	public function log( string $type, string $message, string $status = 'info', array $data = array() ): void {
		$activities = supercharger_get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $activities ) ) {
			$activities = array();
		}

		// Add new activity at the beginning.
		array_unshift(
			$activities,
			array(
				'type'      => $type,
				'message'   => $message,
				'status'    => $status,
				'data'      => $data,
				'timestamp' => current_time( 'mysql' ),
				'unix_time' => time(),
			)
		);

		// Keep only the most recent activities.
		$activities = array_slice( $activities, 0, self::MAX_ACTIVITIES );

		supercharger_update_option( self::OPTION_KEY, $activities, false );
	}

	/**
	 * Get recent activities.
	 *
	 * @param int         $limit Optional limit. Default 20.
	 * @param string|null $type  Optional filter by type.
	 * @return array<array<string, mixed>>
	 */
	public function get_activities( int $limit = 20, ?string $type = null ): array {
		$activities = supercharger_get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $activities ) ) {
			return array();
		}

		// Filter by type if specified.
		if ( null !== $type ) {
			$activities = array_filter(
				$activities,
				function ( $activity ) use ( $type ) {
					return isset( $activity['type'] ) && $activity['type'] === $type;
				}
			);
		}

		// Apply limit.
		$activities = array_slice( $activities, 0, $limit );

		return array_values( $activities );
	}

	/**
	 * Clear all activities.
	 *
	 * @param string|null $type Optional type to clear. If null, clears all.
	 * @return void
	 */
	public function clear( ?string $type = null ): void {
		if ( null === $type ) {
			supercharger_delete_option( self::OPTION_KEY );
			return;
		}

		$activities = supercharger_get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $activities ) ) {
			return;
		}

		// Remove activities of specified type.
		$activities = array_filter(
			$activities,
			function ( $activity ) use ( $type ) {
				return ! isset( $activity['type'] ) || $activity['type'] !== $type;
			}
		);

		supercharger_update_option( self::OPTION_KEY, array_values( $activities ), false );
	}

	/**
	 * Get activities count.
	 *
	 * @param string|null $type Optional filter by type.
	 * @return int
	 */
	public function count( ?string $type = null ): int {
		return count( $this->get_activities( 9999, $type ) );
	}
}
