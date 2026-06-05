<?php
/**
 * AI Recommendations Module
 *
 * @package Supercharger\Modules\AiRecommendations
 */

declare(strict_types=1);

namespace Supercharger\Modules\AiRecommendations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Supercharger\Core\Abstracts\Abstract_Module;

/**
 * AI Recommendations Module class
 */
class Ai_Recommendations_Module extends Abstract_Module {

	/**
	 * REST Controller instance
	 *
	 * @var Rest_Controller
	 */
	private $rest_controller;

	/**
	 * Constructor
	 *
	 * @param string $slug Module slug.
	 */
	public function __construct( string $slug ) {
		parent::__construct( $slug );

		$this->title              = __( 'AI Recommendations', 'supercharger' );
		$this->description        = __( 'Suggests 3-6 related items by meaning rather than tags, improving content discovery engagement.', 'supercharger' );
		$this->version            = '1.0.1';
		$this->required_license   = 'free';
		$this->enabled_by_default = true;
		$this->entry_front        = null;
		$this->entry_admin        = null;
		$this->rest_namespace     = 'supercharger/v1';
		$this->category           = 'content';
		$this->dependencies       = array();
		$this->icon               = $this->build_svg_icon( '<svg fill="none" height="26" viewBox="0 0 30 26" width="30" xmlns="http://www.w3.org/2000/svg"><g fill="currentColor"><path d="m17.1191 6.16699c.1111.11109.2021.2618.2735.45215.0714.19048.1074.37325.1074.54785v.33301l-1.0479 4.1426h6.1436c.5077.0001.9522.1905 1.333.5713.381.3809.5713.826.5713 1.334v1.9042c0 .1112-.0161.2305-.0479.3575-.0317.1269-.0629.2463-.0947.3574l-2.8574 6.7139c-.1428.3173-.3807.5873-.7139.8095s-.6828.333-1.0478.333h-15.2383v-12.3808h4.76172l6.66698-6.66604zm-10.7148 7.38091v8.5712h2.85742v-8.5712zm4.7627-1.0958v9.667h8.5713l2.8574-6.667v-1.9042h-8.5723l1.2862-5.23833z"/><path d="m20 4.12776c2.4697 0 4.4717-1.84806 4.4717-4.12776h.8944c0 2.2797 2.0021 4.12776 4.4717 4.12776v.82556c-2.4696 0-4.2172 1.23828-4.2172 4.12776l-1.3936-.00005c0-2.88943-1.7573-4.12771-4.227-4.12771z"/></g></svg>' );

		$this->supports_auto_insert = true;
	}

	/**
	 * Get the module title
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'AI Recommendations', 'supercharger' );
	}

	/**
	 * Get the module description
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Suggests 3-6 related items by meaning rather than tags, improving content discovery engagement.', 'supercharger' );
	}

	/**
	 * Register WordPress hooks for the module
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		require_once __DIR__ . '/functions.php';

		add_filter( 'the_content', array( $this, 'apply_to_content' ), 10 );
	}

	/**
	 * Apply module functionality to content
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function apply_to_content( string $content ): string {
		if ( ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		global $post;
		if ( ! $post ) {
			return $content;
		}

		if ( ! supercharger_auto_insert_allowed( $this->slug, $post->ID ) ) {
			return $content;
		}

		$allowed_post_types = (array) $this->get_setting( 'post_types', array( 'post' ) );
		if ( ! in_array( get_post_type(), $allowed_post_types, true ) ) {
			return $content;
		}

		$limit           = (int) $this->get_setting( 'default_limit', 3 );
		$recommendations = $this->get_module_data( $post->ID, $limit );

		if ( empty( $recommendations ) ) {
			return $content;
		}

		$position    = $this->get_setting( 'auto_insert_position', 'after_content' );
		$widget_html = $this->render_widget( $recommendations );

		if ( 'before_content' === $position ) {
			return $widget_html . $content;
		}

		return $content . $widget_html;
	}

	/**
	 * Get module data
	 *
	 * @param int   $post_id Post ID.
	 * @param int   $limit   Number of items.
	 * @param array $args    Optional arguments.
	 * @return array
	 */
	public function get_module_data( int $post_id, int $limit = 5, array $args = array() ): array {
		// Disable cache in preview mode.
		$is_preview    = doing_action( 'wp_ajax_supercharger_module_preview' );
		$cache_enabled = ! $is_preview && (bool) $this->get_setting( 'cache_recommendations', false );

		// Build cache key with URL context and settings that affect results.
		$affecting_settings = array(
			'min_similarity_threshold' => $this->get_setting( 'min_similarity_threshold' ),
			'exclude_terms'            => $this->get_setting( 'exclude_terms' ),
			'exclude_posts'            => $this->get_setting( 'exclude_posts' ),
			'avoid_duplicate_posts'    => $this->get_setting( 'avoid_duplicate_posts' ),
			'results_offset'           => $this->get_setting( 'results_offset' ),
			'filter_by_time_frame'     => $this->get_setting( 'filter_by_time_frame' ),
		);

		$cache_key = supercharger_get_cache_key(
			'recommendations',
			array(
				'post_id' => $post_id,
				'limit'   => $limit,
			),
			$affecting_settings
		);

		if ( $cache_enabled ) {
			$cached = supercharger_cache()->get( $cache_key, $this->slug );
			if ( false !== $cached && is_array( $cached ) ) {
				return $cached;
			}
		}

		$recommendations = $this->format_module_data( $post_id, $limit, $args );

		if ( $cache_enabled && ! empty( $recommendations ) ) {
			$cache_duration = (int) $this->get_setting( 'cache_duration', 60 );
			supercharger_cache()->set( $cache_key, $recommendations, $this->slug, $cache_duration * MINUTE_IN_SECONDS );
		}

		return $recommendations;
	}

	/**
	 * Format module data
	 *
	 * @param int   $post_id Post ID.
	 * @param int   $limit   Number of items.
	 * @param array $args    Optional arguments.
	 * @return array
	 */
	private function format_module_data( int $post_id, int $limit, array $args = array() ): array {
		$recommendations = $this->get_similar_posts( $post_id, $limit, $args );

		if ( ! is_array( $recommendations ) ) {
			$recommendations = array();
		}

		// Apply filters to allow modifications or fallback logic.
		$recommendations = apply_filters( 'supercharger_recommendations_query_results', $recommendations, $post_id, $limit, $args );

		return $recommendations;
	}

	/**
	 * Build widget data attributes.
	 *
	 * @param array $context Template context.
	 * @return array<string, string> Widget data attributes.
	 */
	protected function build_widget_data_attributes( array $context ): array {

		$data_attrs = array(
			'data-dark-mode' => $this->get_setting( 'dark_mode', 'auto' ),
			'aria-label'     => $this->title,
		);

		$preset = $context['design']['style_preset'] ?? '';
		if ( is_string( $preset ) && '' !== $preset && 'none' !== $preset ) {
			$data_attrs['data-preset'] = $preset;
		}

		$shadow = $context['design']['enable_widget_shadow'] ?? '';
		if ( $shadow && '' !== $preset && 'none' !== $preset && 'outline' !== $preset && 'flat' !== $preset && 'embedded' !== $preset ) {
			$data_attrs['data-shadow'] = 'true';
		}

		$border = $context['design']['enable_widget_border'] ?? '';
		if ( $border && '' !== $preset && 'none' !== $preset && 'embedded' !== $preset ) {
			$data_attrs['data-border'] = 'true';
		}

		return $data_attrs;
	}

	/**
	 * Render widget HTML
	 *
	 * @param array $recommendations Recommendations array.
	 * @param array $args            Optional arguments.
	 * @return string
	 */
	protected function render_widget( array $recommendations, array $args = array() ): string {
		if ( empty( $recommendations ) ) {
			return __return_empty_string();
		}

		$context = $this->build_template_context(
			array( 'recommendations' => $recommendations )
		);

		// Build widget data attributes.
		$data_attrs = $this->build_widget_data_attributes( $context );

		// Apply data attributes.
		$context['attrs'] = $this->build_html_attributes( $data_attrs );

		// Merge with any additional args.
		$context = array_merge( $context, $args );

		$context = apply_filters( 'supercharger_render_widget_context', $context, $this->slug );

		$template_path = $this->get_template_path( 'module-template.php' );

		ob_start();

		if ( file_exists( $template_path ) ) {
			include $template_path;
		}

		return ob_get_clean();
	}

	/**
	 * Render preview
	 *
	 * @param \WP_Post $post Post object.
	 * @param string   $mode Preview mode.
	 * @return void
	 */
	public function render_preview( \WP_Post $post, string $mode ): void {
		$limit = (int) $this->get_setting( 'default_limit', 5 );

		$recommendations = $this->get_module_data( $post->ID, $limit );

		if ( empty( $recommendations ) ) {
			echo '<p>' . esc_html__( 'No content available for preview.', 'supercharger' ) . '</p>';
			return;
		}

		call_user_func( 'printf', '%s', $this->render_widget( $recommendations ) );
	}

	/**
	 * Render Gutenberg block.
	 *
	 * @param array $attributes Block attributes.
	 * @param int   $post_id    Post ID.
	 * @return string Rendered block HTML.
	 */
	public function render_block( array $attributes, int $post_id ): string {
		// Get limit from block attributes or fall back to module setting.
		if ( isset( $attributes['limit'] ) && $attributes['limit'] > 0 ) {
			$limit = (int) $attributes['limit'];
		} else {
			$limit = (int) $this->get_setting( 'default_limit', 5 );
		}

		// Get recommendations data.
		$recommendations = $this->get_module_data( $post_id, $limit );

		if ( empty( $recommendations ) ) {
			return '';
		}

		// Build context with block attribute overrides.
		$context = $this->build_template_context(
			array( 'recommendations' => $recommendations )
		);

		// Override widget title if set in block.
		if ( ! empty( $attributes['widgetTitle'] ) ) {
			$context['design']['widget_title'] = $attributes['widgetTitle'];
		}

		// Override layout if set in block.
		if ( ! empty( $attributes['layout'] ) ) {
			$context['design']['default_layout'] = $attributes['layout'];
		}

		// Build widget data attributes.
		$data_attrs = $this->build_widget_data_attributes( $context );

		// Apply data attributes.
		$context['attrs'] = $this->build_html_attributes( $data_attrs );

		// Add block-specific class.
		$context['class'] .= ' is-block';

		$context = apply_filters( 'supercharger_render_widget_context', $context, $this->slug );

		$template_path = $this->get_template_path( 'module-template.php' );

		ob_start();

		if ( file_exists( $template_path ) ) {
			include $template_path;
		}

		return ob_get_clean();
	}
}

return new Ai_Recommendations_Module( 'ai-recommendations' );
