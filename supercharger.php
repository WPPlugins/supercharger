<?php
/**
 * Plugin Name: Supercharger AI
 * Plugin URI: https://wpsupercharger.com
 * Description: Ultimate Engagement Toolkit for WordPress.
 * Version: 1.0.1
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Code Supply Co.
 * Author URI: https://codesupply.co
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: supercharger
 * Domain Path: /languages
 * Network: true
 *
 * @package Supercharger
 */

declare(strict_types=1);

use Supercharger\Bootstrap\Autoloader as SUPERCHARGER_AUTOLOADER;
use Supercharger\Bootstrap\Plugin as SUPERCHARGER_PLUGIN;

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'SUPERCHARGER_PLUGIN_FILE', __FILE__ );
define( 'SUPERCHARGER_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SUPERCHARGER_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'SUPERCHARGER_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'SUPERCHARGER_VERSION', '1.0.1' );
define( 'SUPERCHARGER_TEXT_DOMAIN', 'supercharger' );
define( 'SUPERCHARGER_WP_MIN_VERSION', '6.0' );
define( 'SUPERCHARGER_PHP_MIN_VERSION', '7.4' );

// Can be overridden in wp-config.php.
if ( ! defined( 'SUPERCHARGER_DEV_MODE' ) ) {
	define( 'SUPERCHARGER_DEV_MODE', defined( 'WP_DEBUG' ) && WP_DEBUG );
}

/**
 * Initialize autoloader
 */
function supercharger_init_autoloader(): void {
	require_once SUPERCHARGER_PLUGIN_DIR . 'bootstrap/Autoloader.php';

	// Register the autoloader.
	SUPERCHARGER_AUTOLOADER::register();

	// Load global helper functions.
	require_once SUPERCHARGER_PLUGIN_DIR . 'core/Helpers.php';
}

/**
 * Initialize plugin
 */
function supercharger_init(): void {
	supercharger_init_autoloader();

	$plugin = SUPERCHARGER_PLUGIN::instance( SUPERCHARGER_PLUGIN_FILE );
	$plugin->init();
}

/**
 * Activate plugin for a single site.
 *
 * @return void
 */
function supercharger_activate_single_site(): void {
	$plugin = SUPERCHARGER_PLUGIN::instance( SUPERCHARGER_PLUGIN_FILE );
	$plugin->activate();
}

/**
 * Deactivate plugin for a single site.
 *
 * @return void
 */
function supercharger_deactivate_single_site(): void {
	$plugin = SUPERCHARGER_PLUGIN::instance( SUPERCHARGER_PLUGIN_FILE );
	$plugin->deactivate();
}

/**
 * Plugin activation hook.
 *
 * Handles both single-site and network-wide activation.
 *
 * @param bool $network_wide Whether the plugin is being activated network-wide.
 * @return void
 */
function supercharger_activate( bool $network_wide = false ): void {
	supercharger_init_autoloader();

	if ( is_multisite() && $network_wide ) {
		// Network-wide activation: activate for each site.
		$site_ids = get_sites( array( 'fields' => 'ids' ) );

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			supercharger_activate_single_site();
			restore_current_blog();
		}
	} else {
		// Single site activation.
		supercharger_activate_single_site();
	}
}

/**
 * Plugin deactivation hook.
 *
 * Handles both single-site and network-wide deactivation.
 *
 * @param bool $network_wide Whether the plugin is being deactivated network-wide.
 * @return void
 */
function supercharger_deactivate( bool $network_wide = false ): void {
	supercharger_init_autoloader();

	if ( is_multisite() && $network_wide ) {
		// Network-wide deactivation: deactivate for each site.
		$site_ids = get_sites( array( 'fields' => 'ids' ) );

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			supercharger_deactivate_single_site();
			restore_current_blog();
		}
	} else {
		// Single site deactivation.
		supercharger_deactivate_single_site();
	}
}

/**
 * Handle new site creation in multisite.
 *
 * Automatically activates plugin for new sites when network-activated.
 *
 * @param WP_Site $new_site New site object.
 * @return void
 */
function supercharger_on_new_site( WP_Site $new_site ): void {
	if ( ! is_plugin_active_for_network( SUPERCHARGER_PLUGIN_BASENAME ) ) {
		return;
	}

	supercharger_init_autoloader();

	switch_to_blog( $new_site->blog_id );
	supercharger_activate_single_site();
	restore_current_blog();
}

/**
 * Get plugin instance
 *
 * @return SUPERCHARGER_PLUGIN|null
 */
function supercharger_plugin(): ?SUPERCHARGER_PLUGIN {
	return SUPERCHARGER_PLUGIN::instance( SUPERCHARGER_PLUGIN_FILE );
}

// Initialize plugin.
add_action( 'plugins_loaded', 'supercharger_init', 10 );

// Register activation/deactivation hooks.
register_activation_hook( __FILE__, 'supercharger_activate' );
register_deactivation_hook( __FILE__, 'supercharger_deactivate' );

// Handle new site creation in multisite.
add_action( 'wp_initialize_site', 'supercharger_on_new_site', 200 );
