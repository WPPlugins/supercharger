<?php
/**
 * Preview Handler for Supercharger
 *
 * @package Supercharger\Core\Preview
 */

declare(strict_types=1);

namespace Supercharger\Core\Preview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Supercharger\Bootstrap\Module_Registry;
use Supercharger\Core\Interfaces\Module_Interface;

/**
 * Handles module preview rendering
 */
class Preview_Handler {

	/**
	 * Singleton instance
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Temporary preview settings override
	 *
	 * @var array|null
	 */
	private ?array $preview_settings_override = null;

	/**
	 * Module slug for which preview settings are loaded
	 *
	 * @var string|null
	 */
	private ?string $preview_module_slug = null;

	/**
	 * Private constructor for singleton pattern
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Get singleton instance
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
	 * Initialize WordPress hooks
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_action( 'wp_ajax_supercharger_module_preview', array( $this, 'render_preview' ) );
		add_action( 'template_redirect', array( $this, 'hide_admin_bar_in_preview' ) );
		add_action( 'template_redirect', array( $this, 'load_frontend_preview_settings' ), 5 );
		add_filter( 'supercharger_recommendations_query_results', array( $this, 'fallback_recommendations' ), 10, 4 );
	}

	/**
	 * Hide admin bar when viewing preview
	 *
	 * @return void
	 */
	public function hide_admin_bar_in_preview(): void {
		if ( '1' === filter_input( INPUT_GET, 'supercharger_preview' ) ) {
			add_filter( 'show_admin_bar', '__return_false', 999 );
		}
	}

	/**
	 * Load preview settings override on frontend when preview token is present
	 *
	 * @return void
	 */
	public function load_frontend_preview_settings(): void {
		if ( ! isset( $_GET['supercharger_preview_token'], $_GET['supercharger_preview_module'], $_GET['supercharger_preview_nonce'] ) ) {
			return;
		}

		// Verify the nonce issued when the preview iframe URL was built.
		$nonce = sanitize_text_field( wp_unslash( $_GET['supercharger_preview_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'supercharger_preview_settings' ) ) {
			return;
		}

		// Only allow for logged-in users with the manage_options capability.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$preview_token = sanitize_text_field( wp_unslash( $_GET['supercharger_preview_token'] ) );
		$module_slug   = sanitize_text_field( wp_unslash( $_GET['supercharger_preview_module'] ) );

		// Load settings override.
		$this->load_preview_settings_override( $module_slug, $preview_token );
	}

	/**
	 * Provide fallback recommendations when preview has empty results
	 *
	 * @param array $recommendations Current recommendations array.
	 * @param int   $post_id         Post ID (0 for contextual).
	 * @param int   $limit           Number of recommendations requested.
	 * @param array $args            Additional arguments.
	 * @return array Recommendations array with fallback if needed.
	 */
	public function fallback_recommendations( array $recommendations, int $post_id, int $limit, array $args ): array {
		// Only apply fallback in preview mode when no recommendations found.
		$is_preview = doing_action( 'wp_ajax_supercharger_module_preview' ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX && 'supercharger_module_preview' === filter_input( INPUT_GET, 'action' ) );

		if ( ! $is_preview || ! empty( $recommendations ) ) {
			return $recommendations;
		}

		// Get recent published posts as fallback.
		$query_args = array(
			'posts_per_page' => $limit,
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		// Exclude current post if specified.
		if ( $post_id > 0 ) {
			// Variable key so the query-params sniff treats this as dynamic.
			$post_not_in_key = 'post__not_in';
			$query_args[ $post_not_in_key ] = array( $post_id );
		}

		$fallback_posts = get_posts( $query_args );

		// Format fallback posts to match recommendation structure.
		foreach ( $fallback_posts as $fallback_post ) {
			$recommendations[] = array(
				'post_id'    => $fallback_post->ID,
				'similarity' => 0, // No similarity score for fallback posts.
			);
		}

		return $recommendations;
	}

	/**
	 * Render module preview via AJAX
	 *
	 * @return void
	 */
	public function render_preview(): void {
		// Check permissions first.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'supercharger' ), 403 );
		}

		// Get parameters. The nonce is verified immediately below.
		$module_slug    = sanitize_text_field( (string) filter_input( INPUT_GET, 'module_slug' ) );
		$post_id        = absint( filter_input( INPUT_GET, 'post_id' ) );
		$mode           = sanitize_text_field( (string) filter_input( INPUT_GET, 'mode' ) ) ?: 'real';
		$preview_token  = sanitize_text_field( (string) filter_input( INPUT_GET, 'preview_token' ) );
		$instant_scroll = '1' === filter_input( INPUT_GET, 'instant_scroll' );

		// Verify nonce based on mode and post_id.
		if ( 'dummy' === $mode && $post_id > 0 ) {
			$nonce_action = 'supercharger_preview_' . $module_slug . '_' . $post_id;
		} elseif ( 'dummy' === $mode ) {
			$nonce_action = 'supercharger_preview_' . $module_slug;
		} else {
			$nonce_action = 'supercharger_preview_' . $module_slug . '_' . $post_id;
		}

		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), $nonce_action ) ) {
			wp_die( esc_html__( 'Security check failed.', 'supercharger' ), 403 );
		}

		if ( empty( $module_slug ) ) {
			wp_die( esc_html__( 'Module slug is required.', 'supercharger' ), 400 );
		}

		// Get module instance.
		$module = Module_Registry::instance()->get_module_instance( $module_slug );
		if ( ! $module ) {
			wp_die( esc_html__( 'Module not found.', 'supercharger' ), 404 );
		}

		// Check for preview token and load temporary settings.
		if ( ! empty( $preview_token ) ) {
			$this->load_preview_settings_override( $module_slug, $preview_token );
		}

		// Render based on mode.
		if ( 'dummy' === $mode ) {
			$this->render_dummy_preview( $module, $post_id );
		} else {
			$this->render_real_preview( $module, $post_id, $preview_token, $instant_scroll );
		}
	}

	/**
	 * Load preview settings override from transient
	 *
	 * @param string $module_slug   Module slug.
	 * @param string $preview_token Preview token.
	 * @return void
	 */
	private function load_preview_settings_override( string $module_slug, string $preview_token ): void {
		$user_id       = get_current_user_id();
		$transient_key = 'supercharger_preview_' . $module_slug . '_' . $user_id;
		$transient     = get_transient( $transient_key );

		if ( ! $transient || ! is_array( $transient ) ) {
			return;
		}

		// Verify token matches.
		if ( ! isset( $transient['token'] ) || ! hash_equals( $transient['token'], $preview_token ) ) {
			return;
		}

		// Store settings override for use during render.
		$this->preview_settings_override = $transient['settings'] ?? null;
		$this->preview_module_slug       = $module_slug;

		// Add filter to override individual module settings.
		if ( $this->preview_settings_override ) {
			add_filter( 'supercharger_get_module_setting', array( $this, 'filter_module_setting' ), 10, 3 );
		}
	}

	/**
	 * Filter individual module setting with preview override
	 *
	 * @param mixed  $value              Current setting value.
	 * @param string $option_name        Option name.
	 * @param string $setting_module_slug Module slug for this setting.
	 * @return mixed Modified setting value.
	 */
	public function filter_module_setting( $value, string $option_name, string $setting_module_slug ) {
		if ( ! $this->preview_settings_override ) {
			return $value;
		}

		// Only override settings for the specific module being previewed.
		if ( $this->preview_module_slug !== $setting_module_slug ) {
			return $value;
		}

		// Return override value if it exists, otherwise return original.
		if ( array_key_exists( $option_name, $this->preview_settings_override ) ) {
			return $this->preview_settings_override[ $option_name ];
		}

		return $value;
	}

	/**
	 * Render real preview with actual post content
	 *
	 * @param Module_Interface $module         Module instance.
	 * @param int              $post_id        Post ID.
	 * @param string           $preview_token  Optional preview token for settings override.
	 * @param bool             $instant_scroll Whether to use instant scroll (no animation).
	 * @return void
	 */
	private function render_real_preview( Module_Interface $module, int $post_id, string $preview_token = '', bool $instant_scroll = false ): void {
		if ( ! $post_id ) {
			wp_die( esc_html__( 'Post ID is required for real preview.', 'supercharger' ), 400 );
		}

		$post = get_post( $post_id );
		if ( ! $post ) {
			wp_die( esc_html__( 'Post not found.', 'supercharger' ), 404 );
		}

		// For real preview, redirect to actual post with autoscroll to module.
		$post_url = get_permalink( $post_id );

		// Add preview parameter to hide admin bar.
		$post_url = add_query_arg( 'supercharger_preview', '1', $post_url );

		// Pass the preview token to the post page for settings override. The
		// nonce lets load_frontend_preview_settings() verify the request.
		if ( ! empty( $preview_token ) ) {
			$post_url = add_query_arg(
				array(
					'supercharger_preview_token'  => $preview_token,
					'supercharger_preview_module' => $module->get_slug(),
					'supercharger_preview_nonce'  => wp_create_nonce( 'supercharger_preview_settings' ),
				),
				$post_url
			);
		}

		$module_slug = $module->get_slug();

		if ( 'ai-paragraph-highlights' === $module_slug ) {
			$scroll_target = '.ai-highlight';
		} else {
			$scroll_target = '.supercharger-module.' . $module_slug;
		}

		// Register and enqueue wrapper assets so they can be printed inside the standalone HTML.
		wp_register_style(
			'supercharger-preview-wrapper',
			SUPERCHARGER_PLUGIN_URL . 'assets/admin/preview-wrapper.css',
			array(),
			SUPERCHARGER_VERSION
		);
		wp_enqueue_style( 'supercharger-preview-wrapper' );

		wp_register_script(
			'supercharger-preview-wrapper',
			SUPERCHARGER_PLUGIN_URL . 'assets/admin/preview-wrapper.js',
			array(),
			SUPERCHARGER_VERSION,
			true
		);
		wp_enqueue_script( 'supercharger-preview-wrapper' );
		wp_add_inline_script(
			'supercharger-preview-wrapper',
			sprintf(
				'window.superchargerPreview = %s;',
				wp_json_encode(
					array(
						'scrollTarget'  => $scroll_target,
						'instantScroll' => (bool) $instant_scroll,
					)
				)
			),
			'before'
		);

		// Output HTML with redirect and autoscroll script.
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
		?>
		<!DOCTYPE html>
		<html>
		<head>
			<meta charset="utf-8">
			<?php wp_print_styles( array( 'supercharger-preview-wrapper' ) ); ?>
		</head>
		<body>
			<iframe id="preview-frame" src="<?php echo esc_url( $post_url ); ?>"></iframe>
			<?php wp_print_scripts( array( 'supercharger-preview-wrapper' ) ); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Render dummy preview with sample content
	 *
	 * @param Module_Interface $module  Module instance.
	 * @param int              $post_id Optional post ID to use real post data.
	 * @return void
	 */
	private function render_dummy_preview( Module_Interface $module, int $post_id = 0 ): void {
		// If post_id provided, use real post; otherwise use dummy.
		if ( $post_id > 0 ) {
			$preview_post = get_post( $post_id );
			if ( ! $preview_post ) {
				// Fallback to dummy if post not found.
				$preview_post = $this->generate_dummy_post();
			}
		} else {
			$preview_post = $this->generate_dummy_post();
		}

		// Setup post data.
		global $post;
		$post = $preview_post;
		setup_postdata( $post );

		// Start output buffering.
		ob_start();

		// Render preview HTML.
		$this->render_preview_html( $module, $preview_post, 'dummy' );

		$output = ob_get_clean();
		wp_reset_postdata();

		// Output with proper headers.
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		call_user_func( 'printf', '%s', $output );
		exit;
	}

	/**
	 * Render preview HTML structure
	 *
	 * @param Module_Interface $module Module instance.
	 * @param \WP_Post         $post Post object.
	 * @param string           $mode Preview mode (real|dummy).
	 * @return void
	 */
	private function render_preview_html( Module_Interface $module, \WP_Post $post, string $mode ): void {
		// Register and enqueue the standalone preview-page stylesheet.
		wp_register_style(
			'supercharger-preview-page',
			SUPERCHARGER_PLUGIN_URL . 'assets/admin/preview-page.css',
			array(),
			SUPERCHARGER_VERSION
		);
		wp_enqueue_style( 'supercharger-preview-page' );

		$badge_class    = 'dummy' === $mode ? 'supercharger-preview-badge--dummy' : 'supercharger-preview-badge--real';
		$content_class  = 'supercharger-preview-content';
		if ( 'ai-paragraph-highlights' === $module->get_slug() ) {
			$content_class .= ' supercharger-preview-content--paragraph-highlights';
		}

		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1.0">
			<title><?php echo esc_html( sprintf( 'Preview: %s', $module->get_title() ) ); ?></title>
			<?php
			// Enqueue module frontend assets.
			wp_enqueue_scripts();
			$module->register_frontend_assets();
			wp_print_styles();
			wp_print_scripts();
			?>
		</head>
		<body class="supercharger-preview-mode">
			<div class="supercharger-preview-container">
				<div class="supercharger-preview-badge <?php echo esc_attr( $badge_class ); ?>">
					<?php echo 'dummy' === $mode ? esc_html__( 'Dummy Preview', 'supercharger' ) : esc_html__( 'Real Preview', 'supercharger' ); ?>
				</div>

				<div class="<?php echo esc_attr( $content_class ); ?>">
					<!-- Module Output -->
					<?php
					// Try to render module preview.
					if ( method_exists( $module, 'render_preview' ) ) {
						$module->render_preview( $post, $mode );
					} else {
						// Use module template.
						$template_path = $this->get_module_template_path( $module );
						if ( $template_path && file_exists( $template_path ) ) {
							include $template_path;
						}
					}
					?>
				</div>
			</div>
		</body>
		</html>
		<?php
	}

	/**
	 * Get module template path
	 *
	 * @param Module_Interface $module Module instance.
	 * @return string|null
	 */
	private function get_module_template_path( Module_Interface $module ): ?string {
		$module_path = $module->get_path();
		if ( ! $module_path ) {
			return null;
		}

		$template_file = $module_path . '/templates/module-template.php';
		return file_exists( $template_file ) ? $template_file : null;
	}

	/**
	 * Generate dummy post object for preview
	 *
	 * @return \WP_Post
	 */
	private function generate_dummy_post(): \WP_Post {
		$dummy_content = $this->get_dummy_content();

		// Create a dummy WP_Post object.
		$post = new \WP_Post(
			(object) array(
				'ID'           => 999999,
				'post_title'   => $dummy_content['title'],
				'post_content' => $dummy_content['content'],
				'post_excerpt' => $dummy_content['excerpt'],
				'post_author'  => 1,
				'post_date'    => current_time( 'mysql' ),
				'post_status'  => 'publish',
				'post_type'    => 'post',
			)
		);

		return $post;
	}

	/**
	 * Get dummy content for preview
	 *
	 * @return array{title: string, content: string, excerpt: string}
	 */
	private function get_dummy_content(): array {
		return array(
			'title'   => __( 'Sample Article: The Future of AI in Content Creation', 'supercharger' ),
			'excerpt' => __( 'Discover how artificial intelligence is revolutionizing the way we create, curate, and consume digital content across various platforms and industries.', 'supercharger' ),
			'content' => sprintf(
				'<p>%s</p><p>%s</p><p>%s</p><p>%s</p><p>%s</p>',
				__( 'Artificial Intelligence has become an integral part of our daily lives, transforming industries from healthcare to entertainment. In the realm of content creation, AI is opening up new possibilities that were once thought impossible.', 'supercharger' ),
				__( 'Modern AI systems can now generate high-quality written content, create stunning visual art, and even compose music. These capabilities are not meant to replace human creativity, but rather to augment and enhance it, allowing creators to focus on what they do best.', 'supercharger' ),
				__( 'The technology behind these systems involves sophisticated machine learning models that have been trained on vast amounts of data. These models can understand context, maintain consistency, and even adapt their output based on specific requirements and styles.', 'supercharger' ),
				__( 'As we look to the future, the integration of AI in content creation workflows will likely become even more seamless. Tools will become more intuitive, results more impressive, and the collaboration between human creativity and artificial intelligence more productive.', 'supercharger' ),
				__( 'The key to success in this new era is not to fear the technology, but to embrace it as a powerful tool that can help us achieve more than we ever could alone. By understanding both the capabilities and limitations of AI, we can harness its potential while maintaining the human touch that makes content truly resonate with audiences.', 'supercharger' )
			),
		);
	}
}
