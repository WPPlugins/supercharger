<?php
/**
 * Block Assets Manager
 *
 * Handles registration of block category and enqueuing of block assets.
 *
 * @package Supercharger\Core\Admin
 */

declare(strict_types=1);

namespace Supercharger\Core\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Gutenberg block assets and category registration
 */
class Block_Assets {

	/**
	 * Script handle for block assets.
	 */
	private const HANDLE = 'supercharger-blocks';

	/**
	 * Block category slug.
	 */
	public const CATEGORY_SLUG = 'supercharger-modules';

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
		add_filter( 'block_categories_all', array( $this, 'register_block_category' ), 10, 2 );
		add_action( 'init', array( $this, 'register_block_script' ), 5 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_block_icon_styles' ) );

		// Enqueue CSS in block editor iframe (enqueue_block_assets runs in iframe context).
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_editor_iframe_styles' ) );
	}

	/**
	 * Register block script early so blocks can reference it.
	 *
	 * @return void
	 */
	public function register_block_script(): void {
		$asset_file = SUPERCHARGER_PLUGIN_DIR . 'assets/build/blocks/index.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_register_script(
			self::HANDLE,
			SUPERCHARGER_PLUGIN_URL . 'assets/build/blocks/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		// Add inline script with module data BEFORE the main script.
		// This ensures superchargerBlocks is available when registerBlockType runs.
		$inline_data = array(
			'apiNamespace' => 'supercharger/v1',
			'pluginUrl'    => SUPERCHARGER_PLUGIN_URL,
			'modules'      => $this->get_all_modules_data(),
		);

		wp_add_inline_script(
			self::HANDLE,
			'window.superchargerBlocks = ' . wp_json_encode( $inline_data ) . ';',
			'before'
		);
	}

	/**
	 * Get all modules data for blocks (includes icons).
	 *
	 * Called during init, so we get all registered modules regardless of enabled state.
	 *
	 * @return array
	 */
	private function get_all_modules_data(): array {
		$modules_data = array();
		$registry     = supercharger_plugin()->modules();

		foreach ( $registry->get_module_instances() as $slug => $module ) {
			$modules_data[ $slug ] = array(
				'title'   => $module->get_title(),
				'enabled' => $module->is_enabled(),
				'icon'    => $module->get_icon(),
			);
		}

		return $modules_data;
	}

	/**
	 * Register SUPERCHARGER block category.
	 *
	 * @param array                    $categories Array of block categories.
	 * @param \WP_Block_Editor_Context $context    Block editor context.
	 * @return array
	 */
	public function register_block_category( array $categories, \WP_Block_Editor_Context $context ): array {
		// Add SUPERCHARGER category at the beginning.
		array_unshift(
			$categories,
			array(
				'slug'  => self::CATEGORY_SLUG,
				'title' => __( 'Supercharger', 'supercharger' ),
				'icon'  => 'superhero-alt',
			)
		);

		return $categories;
	}

	/**
	 * Enqueue block editor assets.
	 *
	 * This method handles scripts and localization for the block editor UI (outside iframe).
	 * CSS is loaded via enqueue_block_assets hook in enqueue_editor_iframe_styles().
	 *
	 * @return void
	 */
	public function enqueue_block_assets(): void {
		// Check if we should load blocks.
		if ( ! $this->should_load_assets() ) {
			return;
		}

		// Check if script was registered.
		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}

		// Enqueue the pre-registered script (inline data already added in register_block_script).
		wp_enqueue_script( self::HANDLE );

		// Set script translations.
		wp_set_script_translations(
			self::HANDLE,
			'supercharger',
			SUPERCHARGER_PLUGIN_DIR . 'languages/json'
		);
	}

	/**
	 * Enqueue block icon styles in admin.
	 *
	 * Gutenberg's default CSS sets fill: currentColor on block icons,
	 * which overrides our stroke-based SVG icons. This CSS resets that.
	 *
	 * @return void
	 */
	public function enqueue_block_icon_styles(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}

		$css = '
			.supercharger-block-icon svg {
				fill: none !important;
			}
		';

		wp_register_style( 'supercharger-block-icons', false, array(), SUPERCHARGER_VERSION );
		wp_enqueue_style( 'supercharger-block-icons' );
		call_user_func( 'wp_add_inline_style', 'supercharger-block-icons', supercharger_sanitize_inline_css( $css ) );
	}

	/**
	 * Check if block assets should be loaded.
	 *
	 * @return bool
	 */
	private function should_load_assets(): bool {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base ) {
			return false;
		}

		$post_type     = $screen->post_type ?? 'post';
		$allowed_types = supercharger_get_setting( 'content_types', array( 'post' ) );

		return in_array( $post_type, $allowed_types, true );
	}

	/**
	 * Enqueue styles for block editor iframe.
	 *
	 * This hook runs in both frontend and editor iframe context.
	 * We only enqueue in admin context to avoid duplication with frontend styles.
	 * Mirrors the exact same loading order as frontend (Assets_Manager::enqueue_frontend_assets).
	 *
	 * @return void
	 */
	public function enqueue_editor_iframe_styles(): void {
		// Only run in admin (editor) context - frontend has its own enqueue via wp_enqueue_scripts.
		if ( ! is_admin() ) {
			return;
		}

		// Delegate to Assets Manager to ensure identical loading as frontend.
		supercharger_plugin()->assets()->enqueue_editor_iframe_assets();
	}
}
