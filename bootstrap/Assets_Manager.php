<?php
/**
 * Assets Manager for Supercharger
 *
 * Handles frontend and admin asset enqueuing, including CSS variables and Google Fonts.
 *
 * @package Supercharger\Bootstrap
 */

declare(strict_types=1);

namespace Supercharger\Bootstrap;

use Supercharger\Core\Managers\Style_Output_Manager;
use Supercharger\Core\Utils\Color_Utils;

/**
 * Assets Manager class - singleton pattern for managing plugin assets
 */
class Assets_Manager {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Plugin URL.
	 *
	 * @var string
	 */
	private string $plugin_url;

	/**
	 * Plugin directory path.
	 *
	 * @var string
	 */
	private string $plugin_dir;

	/**
	 * Module registry reference.
	 *
	 * @var Module_Registry|null
	 */
	private ?Module_Registry $module_registry = null;

	/**
	 * Cached Style Output Manager instance.
	 *
	 * @var Style_Output_Manager|null
	 */
	private ?Style_Output_Manager $style_output_manager = null;

	/**
	 * Web-safe fonts that don't need Google Fonts.
	 *
	 * @var array
	 */
	private const WEB_SAFE_FONTS = array(
		'Arial',
		'Helvetica',
		'Georgia',
		'Times New Roman',
		'Courier New',
		'Verdana',
		'Trebuchet MS',
		'Palatino',
		'inherit',
		'system-ui',
		'-apple-system',
		'BlinkMacSystemFont',
	);

	/**
	 * Private constructor for singleton pattern.
	 */
	private function __construct() {
		$plugin = Plugin::instance();

		$this->plugin_url = $plugin->get_plugin_url();
		$this->plugin_dir = $plugin->get_plugin_dir();

		$this->module_registry      = Module_Registry::instance();
		$this->style_output_manager = Style_Output_Manager::instance();
	}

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
	 * Enqueue frontend scripts and styles.
	 *
	 * @return void
	 */
	public function enqueue_frontend_assets(): void {
		$this->enqueue_main_styles();
		$this->enqueue_module_styles();
		$this->enqueue_module_scripts();
		$this->output_generated_styles();
		$this->enqueue_stats_script();
	}

	/**
	 * Enqueue main CSS file.
	 *
	 * @return void
	 */
	private function enqueue_main_styles(): void {
		$css_file = SUPERCHARGER_DEV_MODE ? 'main.css' : 'main.min.css';

		wp_enqueue_style(
			'supercharger-main',
			$this->plugin_url . 'assets/dist/css/' . $css_file,
			array(),
			SUPERCHARGER_VERSION,
			'all'
		);
	}

	/**
	 * Enqueue stats tracking JavaScript.
	 *
	 * @return void
	 */
	private function enqueue_stats_script(): void {
		$js_file = SUPERCHARGER_DEV_MODE ? 'stats.js' : 'stats.min.js';

		wp_enqueue_script(
			'supercharger-stats',
			$this->plugin_url . 'assets/dist/js/' . $js_file,
			array(),
			SUPERCHARGER_VERSION,
			true
		);

		// Localize stats config.
		wp_localize_script(
			'supercharger-stats',
			'superchargerStats',
			array(
				'apiUrl' => rest_url( 'supercharger/v1' ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
			)
		);
	}

	/**
	 * Output generated CSS variables and enqueue fonts collected from field definitions.
	 * Only handles plugin-level styles now; module styles are handled in enqueue_module_styles.
	 */
	private function output_generated_styles(): void {
		$style_output = $this->style_output_manager ?? Style_Output_Manager::instance();

		// Generate only plugin-level styles (not module styles).
		$plugin_css = $style_output->generate_plugin_styles_only();

		if ( ! empty( $plugin_css['css'] ) ) {
			call_user_func( 'wp_add_inline_style', 'supercharger-main', supercharger_sanitize_inline_css( $plugin_css['css'] ) );
		}

		if ( empty( $plugin_css['fonts'] ) ) {
			return;
		}

		foreach ( $plugin_css['fonts'] as $font_family ) {
			$this->enqueue_google_font( $font_family );
		}
	}

	/**
	 * Enqueue compiled CSS for enabled modules automatically.
	 * Enqueues all module-*.css files for block-level preset support.
	 * Or enqueues combined modules.css if combine_module_assets is enabled.
	 */
	private function enqueue_module_styles(): void {
		$registry      = $this->module_registry ?? Module_Registry::instance();
		$modules       = $registry->get_module_instances();
		$style_manager = $this->style_output_manager ?? Style_Output_Manager::instance();

		if ( empty( $modules ) ) {
			return;
		}

		// Check if combined assets should be used.
		$use_combined = (bool) supercharger_get_setting( 'combine_module_assets', true );

		if ( $use_combined ) {
			// Enqueue combined modules.css file.
			$this->enqueue_combined_module_styles( $modules, $style_manager );
		} else {
			// Enqueue individual module files.
			$this->enqueue_individual_module_styles( $modules, $style_manager );
		}
	}

	/**
	 * Enqueue combined preset-specific CSS files (modules-inherit.css, modules-standard.css)
	 *
	 * @param array                $modules Array of module instances.
	 * @param Style_Output_Manager $style_manager Style output manager instance.
	 * @return void
	 */
	private function enqueue_combined_module_styles( array $modules, Style_Output_Manager $style_manager ): void {
		$enabled_presets = supercharger_get_enabled_presets();

		if ( empty( $enabled_presets ) ) {
			return;
		}

		// Enqueue combined structure first (only once, before all presets).
		$this->enqueue_combined_module_structure();

		// Enqueue each preset's combined CSS file.
		foreach ( $enabled_presets as $preset ) {
			$css_file_suffix = SUPERCHARGER_DEV_MODE ? '.css' : '.min.css';
			$css_file        = "modules-{$preset}{$css_file_suffix}";
			$css_path        = $this->plugin_dir . 'assets/dist/css/' . $css_file;

			// Skip if file doesn't exist (fallback to individual will happen later).
			if ( ! file_exists( $css_path ) ) {
				$this->enqueue_individual_module_styles( $modules, $style_manager );
				return;
			}

			wp_enqueue_style(
				"supercharger-modules-{$preset}",
				$this->plugin_url . 'assets/dist/css/' . $css_file,
				array( 'supercharger-main', 'supercharger-modules-structure' ),
				SUPERCHARGER_VERSION,
				'all'
			);
		}

		// Collect inline styles from all enabled modules.
		$combined_inline_css = '';
		$all_fonts           = array();

		foreach ( $modules as $slug => $module ) {
			if ( ! $module->is_enabled() ) {
				continue;
			}

			$module_path   = $module->get_path();
			$module_styles = $style_manager->generate_module_styles_for_module( $slug, $module_path );

			if ( ! empty( $module_styles['css'] ) ) {
				$combined_inline_css .= $module_styles['css'] . "\n";
			}

			if ( ! empty( $module_styles['fonts'] ) ) {
				$all_fonts = array_merge( $all_fonts, $module_styles['fonts'] );
			}
		}

		// Add combined inline styles to the last preset handle.
		if ( ! empty( $combined_inline_css ) && ! empty( $enabled_presets ) ) {
			$last_preset = end( $enabled_presets );
			call_user_func( 'wp_add_inline_style', "supercharger-modules-{$last_preset}", supercharger_sanitize_inline_css( $combined_inline_css ) );
		}

		// Enqueue fonts.
		if ( ! empty( $all_fonts ) ) {
			$all_fonts = array_unique( $all_fonts );
			foreach ( $all_fonts as $font_family ) {
				$this->enqueue_google_font( $font_family );
			}
		}
	}

	/**
	 * Enqueue combined module structure CSS file (modules-structure.css).
	 * Only enqueues if at least one preset is enabled.
	 *
	 * @return void
	 */
	private function enqueue_combined_module_structure(): void {
		$css_file_suffix = SUPERCHARGER_DEV_MODE ? '.css' : '.min.css';
		$css_file        = "modules-structure{$css_file_suffix}";
		$css_path        = $this->plugin_dir . 'assets/dist/css/' . $css_file;

		// Check if combined structure file exists.
		if ( ! file_exists( $css_path ) ) {
			return;
		}

		wp_enqueue_style(
			'supercharger-modules-structure',
			$this->plugin_url . 'assets/dist/css/' . $css_file,
			array( 'supercharger-main' ),
			SUPERCHARGER_VERSION,
			'all'
		);
	}

	/**
	 * Enqueue individual module CSS files (only enabled presets)
	 *
	 * @param array                $modules Array of module instances.
	 * @param Style_Output_Manager $style_manager Style output manager instance.
	 * @return void
	 */
	private function enqueue_individual_module_styles( array $modules, Style_Output_Manager $style_manager ): void {
		$enabled_presets = supercharger_get_enabled_presets();

		// Track if we need to enqueue structure.
		$has_enabled_modules = false;

		foreach ( $modules as $slug => $module ) {
			if ( ! $module->is_enabled() ) {
				continue;
			}

			$has_enabled_modules = true;
			$module_path         = $module->get_path();
			$css_dir             = trailingslashit( $module_path ) . 'assets/css/';

			if ( ! is_dir( $css_dir ) ) {
				continue;
			}

			// Enqueue module-structure.css first if it exists.
			$structure_file = $css_dir . 'module-structure.css';
			if ( file_exists( $structure_file ) ) {
				$structure_file_to_use = $structure_file;

				// Use minified version if not in dev mode.
				if ( ! SUPERCHARGER_DEV_MODE ) {
					$minified_file = str_replace( '.css', '.min.css', $structure_file );
					if ( file_exists( $minified_file ) ) {
						$structure_file_to_use = $minified_file;
					}
				}

				$handle = sprintf( 'supercharger-module-%s-structure', $slug );

				$this->enqueue_module_file_style( $handle, $structure_file_to_use, array( 'supercharger-main' ) );
			}

			$last_handle = '';

			// Enqueue only enabled preset files.
			foreach ( $enabled_presets as $preset ) {
				$css_filename = "module-{$preset}.css";
				$css_file     = $css_dir . $css_filename;

				if ( ! file_exists( $css_file ) ) {
					continue;
				}

				$css_file_to_use = $css_file;

				// Use minified version if not in dev mode.
				if ( ! SUPERCHARGER_DEV_MODE ) {
					$minified_file = str_replace( '.css', '.min.css', $css_file );
					if ( file_exists( $minified_file ) ) {
						$css_file_to_use = $minified_file;
					}
				}

				$handle       = sprintf( 'supercharger-module-%s-%s', $slug, $preset );
				$dependencies = array( 'supercharger-main' );

				// Add structure as dependency if it exists.
				if ( file_exists( $css_dir . 'module-structure.css' ) ) {
					$dependencies[] = sprintf( 'supercharger-module-%s-structure', $slug );
				}

				$this->enqueue_module_file_style( $handle, $css_file_to_use, $dependencies );

				$last_handle = $handle;
			}

			// Generate and attach inline styles to the last enqueued handle.
			if ( ! empty( $last_handle ) ) {
				$module_styles = $style_manager->generate_module_styles_for_module( $slug, $module_path );

				if ( ! empty( $module_styles['css'] ) ) {
					call_user_func( 'wp_add_inline_style', $last_handle, supercharger_sanitize_inline_css( $module_styles['css'] ) );
				}

				if ( ! empty( $module_styles['fonts'] ) ) {
					foreach ( $module_styles['fonts'] as $font_family ) {
						$this->enqueue_google_font( $font_family );
					}
				}
			}
		}
	}

	/**
	 * Enqueue compiled JavaScript for enabled modules automatically.
	 * Enqueues combined modules.js if combine_module_assets is enabled.
	 */
	private function enqueue_module_scripts(): void {
		$registry = $this->module_registry ?? Module_Registry::instance();
		$modules  = $registry->get_module_instances();

		if ( empty( $modules ) ) {
			return;
		}

		// Check if combined assets should be used.
		$use_combined = (bool) supercharger_get_setting( 'combine_module_assets', true );

		if ( $use_combined ) {
			// Enqueue combined modules.js file.
			$this->enqueue_combined_module_scripts();
		} else {
			// Enqueue individual module files.
			$this->enqueue_individual_module_scripts( $modules );
		}
	}

	/**
	 * Enqueue combined modules.js file
	 *
	 * @return void
	 */
	private function enqueue_combined_module_scripts(): void {
		$js_file = SUPERCHARGER_DEV_MODE ? 'modules.js' : 'modules.min.js';
		$js_path = $this->plugin_dir . 'assets/dist/js/' . $js_file;

		// Check if combined file exists.
		if ( ! file_exists( $js_path ) ) {
			// Fallback to individual files if combined doesn't exist.
			$registry = $this->module_registry ?? Module_Registry::instance();
			$modules  = $registry->get_module_instances();
			$this->enqueue_individual_module_scripts( $modules );
			return;
		}

		wp_enqueue_script(
			'supercharger-modules-combined',
			$this->plugin_url . 'assets/dist/js/' . $js_file,
			array(),
			SUPERCHARGER_VERSION,
			true
		);
	}

	/**
	 * Enqueue individual module JavaScript files
	 *
	 * @param array $modules Array of module instances.
	 * @return void
	 */
	private function enqueue_individual_module_scripts( array $modules ): void {
		foreach ( $modules as $slug => $module ) {
			if ( ! $module->is_enabled() ) {
				continue;
			}

			$module_path = $module->get_path();
			$js_dir      = trailingslashit( $module_path ) . 'assets/js/';

			if ( ! is_dir( $js_dir ) ) {
				continue;
			}

			// Look for module.js or module.min.js.
			$js_file = SUPERCHARGER_DEV_MODE ? 'module.js' : 'module.min.js';
			$js_path = $js_dir . $js_file;

			// Fallback to non-minified if minified doesn't exist.
			if ( ! file_exists( $js_path ) && ! SUPERCHARGER_DEV_MODE ) {
				$js_path = $js_dir . 'module.js';
			}

			if ( file_exists( $js_path ) ) {
				$module_handle = sprintf( 'supercharger-module-%s', $slug );
				$this->enqueue_module_file_script( $module_handle, $js_path, array() );
			}
		}
	}

	/**
	 * Public helper for modules to enqueue their styles via plugin utilities.
	 *
	 * @param string $handle        Style handle.
	 * @param string $relative_path Path relative to plugin root.
	 * @param array  $deps          Optional dependencies.
	 * @param string $media         Media attribute.
	 */
	public function enqueue_module_style( string $handle, string $relative_path, array $deps = array(), string $media = 'all' ): void {
		$this->enqueue_module_file_style( $handle, $this->plugin_dir . ltrim( $relative_path, '/' ), $deps, $media );
	}

	/**
	 * Public helper for modules to enqueue their scripts via plugin utilities.
	 *
	 * @param string $handle        Script handle.
	 * @param string $relative_path Path relative to plugin root.
	 * @param array  $deps          Optional dependencies.
	 * @param bool   $in_footer     Whether to enqueue in footer.
	 */
	public function enqueue_module_script( string $handle, string $relative_path, array $deps = array(), bool $in_footer = true ): void {
		$this->enqueue_module_file_script( $handle, $this->plugin_dir . ltrim( $relative_path, '/' ), $deps, $in_footer );
	}

	/**
	 * Enqueue a module's CSS file, given its full path in this plugin or in Supercharger Pro.
	 *
	 * @param string $handle    Style handle.
	 * @param string $file_path Full path of the file.
	 * @param array  $deps      Optional dependencies.
	 * @param string $media     Media attribute.
	 */
	private function enqueue_module_file_style( string $handle, string $file_path, array $deps = array(), string $media = 'all' ): void {
		$file_path = wp_normalize_path( $file_path );
		$style_url = $this->get_module_file_url( $file_path );

		if ( null === $style_url || ! file_exists( $file_path ) ) {
			return;
		}

		wp_enqueue_style(
			$handle,
			$style_url,
			$deps,
			(string) filemtime( $file_path ),
			$media
		);
	}

	/**
	 * Enqueue a module's JavaScript file, given its full path in this plugin or in Supercharger Pro.
	 *
	 * @param string $handle    Script handle.
	 * @param string $file_path Full path of the file.
	 * @param array  $deps      Optional dependencies.
	 * @param bool   $in_footer Whether to enqueue in footer.
	 */
	private function enqueue_module_file_script( string $handle, string $file_path, array $deps = array(), bool $in_footer = true ): void {
		$file_path  = wp_normalize_path( $file_path );
		$script_url = $this->get_module_file_url( $file_path );

		if ( null === $script_url || ! file_exists( $file_path ) ) {
			return;
		}

		wp_enqueue_script(
			$handle,
			$script_url,
			$deps,
			(string) filemtime( $file_path ),
			$in_footer
		);
	}

	/**
	 * Get the URL of a module file from its full path.
	 *
	 * Module files live in this plugin or, for the Pro modules, in the Supercharger Pro
	 * plugin, which has a folder and URL of its own.
	 *
	 * @param string $file_path Full, normalized path of the file.
	 * @return string|null The file's URL, or null when it is in neither plugin.
	 */
	private function get_module_file_url( string $file_path ): ?string {
		$roots = array( $this->plugin_dir => $this->plugin_url );

		if ( defined( 'SUPERCHARGER_PRO_DIR' ) && defined( 'SUPERCHARGER_PRO_URL' ) ) {
			$roots[ SUPERCHARGER_PRO_DIR ] = SUPERCHARGER_PRO_URL;
		}

		foreach ( $roots as $root_dir => $root_url ) {
			$root_dir = trailingslashit( wp_normalize_path( $root_dir ) );

			if ( str_starts_with( $file_path, $root_dir ) ) {
				return trailingslashit( $root_url ) . substr( $file_path, strlen( $root_dir ) );
			}
		}

		return null;
	}

	/**
	 * Enqueue Google Font if needed.
	 *
	 * @param string $font_family Font family string.
	 * @return void
	 */
	private function enqueue_google_font( string $font_family ): void {
		// Extract font name from font stack (e.g., "Roboto", sans-serif -> Roboto).
		preg_match( '/["\']?([^"\']+)["\']?/', $font_family, $matches );
		$font_name = $matches[1] ?? '';

		if ( empty( $font_name ) || $this->is_web_safe_font( $font_name ) ) {
			return;
		}

		// Enqueue Google Font.
		$font_slug = sanitize_title( $font_name );
		$font_url  = $this->get_google_font_url( $font_name );

		wp_enqueue_style(
			'supercharger-google-font-' . $font_slug,
			$font_url,
			array(),
			SUPERCHARGER_VERSION
		);
	}

	/**
	 * Check if font is web-safe (doesn't need Google Fonts).
	 *
	 * @param string $font_name Font name.
	 * @return bool True if web-safe font.
	 */
	private function is_web_safe_font( string $font_name ): bool {
		return in_array( trim( $font_name ), self::WEB_SAFE_FONTS, true );
	}

	/**
	 * Get Google Fonts URL for a font family.
	 *
	 * @param string $font_name Font family name.
	 * @return string Google Fonts URL.
	 */
	private function get_google_font_url( string $font_name ): string {
		return sprintf(
			'https://fonts.googleapis.com/css2?family=%s:wght@400;500;600;700&display=swap',
			str_replace( ' ', '+', $font_name )
		);
	}

	/**
	 * Enqueue assets for block editor iframe.
	 *
	 * Called from Block_Assets via enqueue_block_assets hook which runs inside the iframe.
	 * Uses wp_enqueue_style() to inject styles into the block editor iframe.
	 * Mirrors the exact same loading order as frontend (enqueue_frontend_assets).
	 *
	 * @return void
	 */
	public function enqueue_editor_iframe_assets(): void {
		// Use same methods as frontend for identical CSS loading order.
		$this->enqueue_main_styles();
		$this->enqueue_module_styles();
		$this->output_generated_styles();
	}

	/**
	 * Get inline CSS for editor.
	 *
	 * Generates CSS variables and other dynamic styles for use in editor.
	 *
	 * @return string CSS string.
	 */
	public function get_editor_inline_styles(): string {
		$style_output = $this->style_output_manager ?? Style_Output_Manager::instance();
		$registry     = $this->module_registry ?? Module_Registry::instance();
		$modules      = $registry->get_module_instances();

		$css = '';

		// Get plugin-level styles.
		$plugin_css = $style_output->generate_plugin_styles_only();
		if ( ! empty( $plugin_css['css'] ) ) {
			$css .= $plugin_css['css'] . "\n";
		}

		// Get module-level styles.
		foreach ( $modules as $slug => $module ) {
			if ( ! $module->is_enabled() ) {
				continue;
			}

			$module_path   = $module->get_path();
			$module_styles = $style_output->generate_module_styles_for_module( $slug, $module_path );

			if ( ! empty( $module_styles['css'] ) ) {
				$css .= $module_styles['css'] . "\n";
			}
		}

		return $css;
	}
}
