<?php
/**
 * Editor Assets Manager
 *
 * Handles enqueuing of Gutenberg editor assets for post sidebar.
 *
 * @package Supercharger\Core\Admin
 */

declare(strict_types=1);

namespace Supercharger\Core\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages editor-specific assets for Gutenberg sidebar panel
 */
class Editor_Assets {

	/**
	 * Script handle for editor assets.
	 */
	private const HANDLE = 'supercharger-post-sidebar';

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
	 * Private constructor for singleton.
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
	}

	/**
	 * Enqueue editor assets.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		// Check if metabox is enabled.
		if ( ! supercharger_get_setting( 'admin_show_metabox', true ) ) {
			return;
		}

		// Check post type.
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}

		$post_type          = $screen->post_type ?? 'post';
		$allowed_types      = supercharger_get_setting( 'content_types', array( 'post' ) );
		$override_enabled   = supercharger_get_setting( 'admin_enable_override', true );
		$override_collapsed = supercharger_get_setting( 'admin_override_collapsed', true );

		if ( ! in_array( $post_type, $allowed_types, true ) ) {
			return;
		}

		// Get asset file.
		$asset_file = SUPERCHARGER_PLUGIN_DIR . 'assets/build/editor/index.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		// Enqueue script.
		wp_enqueue_script(
			self::HANDLE,
			SUPERCHARGER_PLUGIN_URL . 'assets/build/editor/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		// Enqueue styles if exists.
		$style_file = SUPERCHARGER_PLUGIN_DIR . 'assets/build/editor/index.css';
		if ( file_exists( $style_file ) ) {
			wp_enqueue_style(
				self::HANDLE,
				SUPERCHARGER_PLUGIN_URL . 'assets/build/editor/index.css',
				array(),
				$asset['version']
			);
		}

		// Localize script data.
		wp_localize_script(
			self::HANDLE,
			'superchargerEditor',
			array(
				'apiNamespace'       => 'supercharger/v1',
				'nonce'              => wp_create_nonce( 'wp_rest' ),
				'enableOverride'     => $override_enabled,
				'overrideCollapsed'  => $override_collapsed,
				'postType'           => $post_type,
				'metaboxPostTypes'   => $allowed_types,
				'pluginUrl'          => SUPERCHARGER_PLUGIN_URL,
				'statusIcons'        => Status_Icons::get_localize_data(),
			)
		);

		// Set script translations.
		wp_set_script_translations(
			self::HANDLE,
			'supercharger',
			SUPERCHARGER_PLUGIN_DIR . 'languages/json'
		);
	}

	/**
	 * Check if editor assets should be loaded.
	 *
	 * @return bool
	 */
	public function should_load_assets(): bool {
		if ( ! supercharger_get_setting( 'admin_show_metabox', true ) ) {
			return false;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base ) {
			return false;
		}

		$post_type     = $screen->post_type ?? 'post';
		$allowed_types = supercharger_get_setting( 'content_types', array( 'post' ) );

		return in_array( $post_type, $allowed_types, true );
	}
}
