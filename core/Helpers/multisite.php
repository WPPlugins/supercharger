<?php
/**
 * Multisite helper functions for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check if running in multisite environment.
 *
 * @return bool
 */
function supercharger_is_multisite(): bool {
	return is_multisite();
}

/**
 * Get current blog ID.
 *
 * Returns 1 for single-site installations.
 *
 * @return int
 */
function supercharger_get_blog_id(): int {
	return supercharger_is_multisite() ? get_current_blog_id() : 1;
}

/**
 * Get site-specific cron hook name.
 *
 * Appends blog ID suffix in multisite environment to prevent conflicts.
 *
 * @param string $hook Base hook name.
 * @return string Site-specific hook name.
 */
function supercharger_get_cron_hook( string $hook ): string {
	if ( ! supercharger_is_multisite() ) {
		return $hook;
	}

	return $hook . '_blog_' . supercharger_get_blog_id();
}

/**
 * Check if plugin is network activated.
 *
 * @return bool
 */
function supercharger_is_network_activated(): bool {
	if ( ! supercharger_is_multisite() ) {
		return false;
	}

	if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	return is_plugin_active_for_network( SUPERCHARGER_PLUGIN_BASENAME );
}

/**
 * Get all site IDs in the network.
 *
 * @param int $limit Maximum number of sites to return. 0 for unlimited.
 * @return array<int> Array of blog IDs.
 */
function supercharger_get_network_site_ids( int $limit = 0 ): array {
	if ( ! supercharger_is_multisite() ) {
		return array( 1 );
	}

	$args = array(
		'fields' => 'ids',
		'number' => $limit > 0 ? $limit : 0,
	);

	return get_sites( $args );
}

/**
 * Execute callback for each site in network.
 *
 * Automatically handles switch_to_blog/restore_current_blog.
 *
 * @param callable $callback Callback to execute for each site. Receives blog_id as argument.
 * @param int      $limit    Maximum number of sites to process. 0 for unlimited.
 * @return array<int, mixed> Results keyed by blog_id.
 */
function supercharger_foreach_site( callable $callback, int $limit = 0 ): array {
	$results  = array();
	$site_ids = supercharger_get_network_site_ids( $limit );

	foreach ( $site_ids as $blog_id ) {
		if ( supercharger_is_multisite() ) {
			switch_to_blog( $blog_id );
		}

		$results[ $blog_id ] = $callback( $blog_id );

		if ( supercharger_is_multisite() ) {
			restore_current_blog();
		}
	}

	return $results;
}
