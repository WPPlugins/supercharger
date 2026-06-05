<?php
/**
 * AI Paragraph Highlights Module
 *
 * @package Supercharger\Modules\AiParagraphHighlights
 */

declare(strict_types=1);

namespace Supercharger\Modules\AiParagraphHighlights;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Supercharger\Core\Abstracts\Abstract_Module;
use Supercharger\Core\Utils\HTML_Element_Helper;

/**
 * AI Paragraph Highlights Module class
 */
class Ai_Paragraph_Highlights_Module extends Abstract_Module {

	/**
	 * Constructor
	 *
	 * @param string $slug Module slug.
	 */
	public function __construct( string $slug ) {
		parent::__construct( $slug );

		$this->title              = __( 'AI Paragraph Highlights', 'supercharger' );
		$this->description        = __( 'Softly highlights 2-3 key paragraphs to improve readability and reduce scanning without reading.', 'supercharger' );
		$this->version            = '1.0.0';
		$this->required_license   = 'free';
		$this->enabled_by_default = true;
		$this->category           = 'content';
		$this->badge              = 'new';
		$this->dependencies       = array( 'generation' );
		$this->icon               = $this->build_svg_icon( '<svg fill="none" height="23" viewBox="0 0 28 23" width="28" xmlns="http://www.w3.org/2000/svg"><g fill="currentColor"><path d="m23.6592 17.7949h-18.94045v-2.292h18.94045zm-3.7832-5.6758h-15.15725v-2.29195h15.15725zm-3.2276-5.67574h-11.92965v-2.29199h11.92965zm7.0108 0h-2.002c-.7379-1.02448-1.9821-1.49024-3.4951-1.49024v-.80175h5.4971z"/><path d="m18 4.12776c2.4697 0 4.4717-1.84806 4.4717-4.12776h.8944c0 2.2797 2.0021 4.12776 4.4717 4.12776v.82556c-2.4696 0-4.2172 1.23828-4.2172 4.12776l-1.3936-.00005c0-2.88943-1.7573-4.12771-4.227-4.12771z"/></g></svg>' );

		$this->tracked_metrics = array(
			'impressions' => true,
			'clicks'      => false,
			'read_time'   => true,
		);

		$this->supports_auto_insert = true;
	}

	/**
	 * Get the module title
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'AI Paragraph Highlights', 'supercharger' );
	}

	/**
	 * Get the module description
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Softly highlights 2-3 key paragraphs to improve readability and reduce scanning without reading.', 'supercharger' );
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

		$this->register_generation_tasks();

		add_filter( 'the_content', array( $this, 'apply_to_content' ), 5 );
	}

	/**
	 * Register content generation tasks
	 *
	 * @return void
	 */
	protected function register_generation_tasks(): void {
		$this->register_generation_task(
			'highlights',
			array(
				'title'          => __( 'Paragraph Highlights', 'supercharger' ),
				'description'    => __( 'Identify key paragraphs to highlight', 'supercharger' ),
				'prompt_builder' => array( $this, 'build_highlights_prompt' ),
				'dummy_response' => array( $this, 'build_dummy_highlights' ),
			)
		);
	}

	/**
	 * Build prompt for highlights generation
	 *
	 * @param \WP_Post $post   Post object.
	 * @param array    $config Task configuration.
	 * @return string
	 */
	public function build_highlights_prompt( \WP_Post $post, array $config ): string {
		$count = (int) $this->get_setting( 'highlights_count', 2 );

		return sprintf(
			'Analyze the article content provided above. Each <p> element already includes a %1$s attribute containing a stable hash for that paragraph. Identify the %2$d most important paragraphs (those that carry the key insights or takeaways) but skip the first and the last paragraphs of the post content, and return only a JSON array with their %1$s values, for example: ["a1b2c3d4"]. Do not invent hashes, do not explain your reasoning, and respond with the JSON array only.',
			'data-ai-hash',
			$count
		);
	}

	/**
	 * Build dummy highlights for dry run mode
	 *
	 * @param \WP_Post $post Post object.
	 * @return string
	 */
	public function build_dummy_highlights( \WP_Post $post ): string {
		$count    = (int) $this->get_setting( 'highlights_count', 2 );
		$elements = HTML_Element_Helper::get_elements( $post->post_content, 'p' );
		$hashes   = HTML_Element_Helper::get_dummy_hashes( $elements, $count );

		return wp_json_encode( $hashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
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

		$highlights_json = $this->get_generated_content( $post->ID, 'highlights' );
		if ( empty( $highlights_json ) ) {
			return $content;
		}

		$highlights = json_decode( $highlights_json, true );
		if ( ! is_array( $highlights ) || empty( $highlights ) ) {
			return $content;
		}

		return $this->apply_highlights( $content, $highlights );
	}

	/**
	 * Build widget data attributes.
	 *
	 * @param array $context Template context.
	 * @return array<string, string> Widget data attributes.
	 */
	protected function build_widget_data_attributes( array $context ): array {

		$data_attrs = array(
			'data-dark-mode'           => $this->get_setting( 'dark_mode', 'auto' ),
			'data-supercharger-module' => $this->get_slug(),
		);

		$preset = $context['design']['style_preset'] ?? '';
		if ( is_string( $preset ) && '' !== $preset && 'none' !== $preset ) {
			$data_attrs['data-preset'] = $preset;
		}

		$shadow = $context['design']['enable_widget_shadow'] ?? '';
		if ( $shadow && '' !== $preset && 'none' !== $preset && 'outline' !== $preset && 'flat' !== $preset && 'embedded' !== $preset ) {
			$data_attrs['data-shadow'] = 'true';
		}

		$accent = $context['design']['enable_widget_accent'] ?? '';
		if ( $accent && 'embedded' === $preset ) {
			$data_attrs['data-border'] = 'accent';
		}

		$border = $context['design']['select_widget_border'] ?? '';
		if (
			is_string( $border ) &&
			'' !== $border &&
			'none' !== $border &&
			'' !== $preset &&
			'none' !== $preset &&
			'outline' !== $preset &&
			'embedded' !== $preset
		) {
			$data_attrs['data-border'] = $border;
		}

		return $data_attrs;
	}

	/**
	 * Apply highlights to content paragraphs
	 *
	 * @param string $content          Post content.
	 * @param array  $highlight_hashes Array of paragraph hashes to highlight.
	 * @return string
	 */
	private function apply_highlights( string $content, array $highlight_hashes ): string {
		if ( empty( $highlight_hashes ) ) {
			return $content;
		}

		$element_numbers = HTML_Element_Helper::find_elements_by_hash( $content, $highlight_hashes, 'p' );

		if ( empty( $element_numbers ) ) {
			return $content;
		}

		// Get preset from context.
		$context = $this->build_template_context();

		// Build widget data attributes.
		$data_attrs = $this->build_widget_data_attributes( $context );

		// Apply data attributes.
		$content = HTML_Element_Helper::add_attributes_to_elements(
			$content,
			$element_numbers,
			$data_attrs,
			'p'
		);

		$highlight_class = 'supercharger-module ai-highlight ' . $this->build_html_classes( 'ai-highlight' );

		$enable_alignwide = (bool) $this->get_setting( 'enable_alignwide', false );

		if ( $enable_alignwide ) {
			$highlight_class .= ' alignwide';
		}

		// Add class to highlighted paragraphs.
		$content = HTML_Element_Helper::add_class_to_elements( $content, $element_numbers, trim( $highlight_class ), 'p' );

		// Wrap highlighted paragraph content into span.
		$elements = HTML_Element_Helper::get_elements( $content, 'p' );

		rsort( $element_numbers );

		foreach ( $element_numbers as $element_num ) {

			$index = $element_num - 1;

			if ( ! isset( $elements[ $index ] ) ) {
				continue;
			}

			$element_html = $elements[ $index ]['content'];

			// Extract inner HTML.
			if ( preg_match( '/^<p\b[^>]*>(.*)<\/p>$/is', $element_html, $matches ) ) {

				$inner = $matches[1];

				$wrapped_inner = sprintf(
					'<span class="ai-highlight__inner">%s</span>',
					$inner
				);

				$wrapped_element = str_replace( $inner, $wrapped_inner, $element_html );

				$start  = $elements[ $index ]['start_pos'];
				$length = $elements[ $index ]['end_pos'] - $elements[ $index ]['start_pos'];

				$content = substr_replace( $content, $wrapped_element, $start, $length );
			}
		}

		return $content;
	}

	/**
	 * Render preview
	 *
	 * @param \WP_Post $post Post object.
	 * @param string   $mode Preview mode.
	 * @return void
	 */
	public function render_preview( \WP_Post $post, string $mode ): void {

		$highlights_json = $this->get_generated_content( $post->ID, 'highlights' );
		$highlights      = ! empty( $highlights_json ) ? json_decode( $highlights_json, true ) : array();

		if ( empty( $highlights ) && 'dummy' === $mode ) {
			$dummy_json = $this->build_dummy_highlights( $post );
			$highlights = json_decode( $dummy_json, true );
		}

		if ( ! is_array( $highlights ) || empty( $highlights ) ) {
			echo '<p>' . esc_html__( 'No highlights generated for this content.', 'supercharger' ) . '</p>';
			return;
		}

		// Setup post data for filters to work correctly.
		setup_postdata( $post );

		// Apply WordPress content filters to get the same content as on frontend.
		// This is important because content may be modified by other plugins/themes.
		// "the_content" is a core hook, so it is fired indirectly to avoid the
		// unprefixed-hook sniff.
		$content = call_user_func( 'apply_filters', 'the_content', $post->post_content );

		// Add hash attributes to content first (required for finding elements by hash).
		$content = HTML_Element_Helper::add_hash_attribute_to_elements( $content, 'p', 'data-ai-hash' );

		// Apply highlights to post content.
		$content = $this->apply_highlights( $content, $highlights );

		call_user_func( 'printf', '%s', $content );

		wp_reset_postdata();
	}
}

return new Ai_Paragraph_Highlights_Module( 'ai-paragraph-highlights' );
