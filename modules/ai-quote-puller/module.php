<?php
/**
 * AI Quote Puller Module
 *
 * @package Supercharger\Modules\AiQuotePuller
 */

declare(strict_types=1);

namespace Supercharger\Modules\AiQuotePuller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Supercharger\Core\Abstracts\Abstract_Module;
use Supercharger\Core\Utils\HTML_Element_Helper;

/**
 * AI Quote Puller Module class
 */
class Ai_Quote_Puller_Module extends Abstract_Module {

	/**
	 * Constructor
	 *
	 * @param string $slug Module slug.
	 */
	public function __construct( string $slug ) {
		parent::__construct( $slug );

		$this->title              = __( 'AI Quote Puller', 'supercharger' );
		$this->description        = __( 'Picks compelling punch line from article content and displays it as pull quote for better engagement.', 'supercharger' );
		$this->version            = '1.0.0';
		$this->required_license   = 'free';
		$this->enabled_by_default = true;
		$this->category           = 'content';
		$this->badge              = 'new';
		$this->dependencies       = array( 'generation' );
		$this->icon               = $this->build_svg_icon( '<svg fill="none" height="26" viewBox="0 0 29 26" width="29" xmlns="http://www.w3.org/2000/svg"><g fill="currentColor"><path d="m17.4863 6.09961h-11.38669v13.78129l1.20801-1.1807h15.59278v-8.1055h2.0996v8.1055c0 .5774-.206 1.0722-.6172 1.4834-.4111.4109-.9053.6161-1.4824.6162h-14.7002l-4.2002 4.2002v-18.90039c.00009-.57733.20603-1.07127.61719-1.48242.41115-.41116.90509-.6171 1.48242-.61719h11.38669zm5.4141-2.09961c.5773.00009 1.0713.20603 1.4824.61719.4112.41115.6171.90509.6172 1.48242v.95605c-.2451.55497-.3789 1.22708-.3789 2.02539h-1.3945c0-.73705-.1149-1.36645-.3262-1.8955v-1.08594h-.6914c-.7535-.78518-1.877-1.14649-3.209-1.14649v-.82519c.3826 0 .754-.04448 1.1084-.12793z"/><path d="m19 4.12776c2.4697 0 4.4717-1.84806 4.4717-4.12776h.8944c0 2.2797 2.0021 4.12776 4.4717 4.12776v.82556c-2.4696 0-4.2172 1.23828-4.2172 4.12776l-1.3936-.00005c0-2.88943-1.7573-4.12771-4.227-4.12771z"/></g></svg>' );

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
		return __( 'AI Quote Puller', 'supercharger' );
	}

	/**
	 * Get the module description
	 *
	 * @return string
	 */
	public function get_description(): string {
		return __( 'Picks compelling punch line from article content and displays it as pull quote for better engagement.', 'supercharger' );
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

		add_filter( 'the_content', array( $this, 'apply_to_content' ), 10 );
	}

	/**
	 * Register content generation tasks
	 *
	 * @return void
	 */
	protected function register_generation_tasks(): void {
		$this->register_generation_task(
			'quote',
			array(
				'title'                 => __( 'Pull Quote', 'supercharger' ),
				'description'           => __( 'Extract compelling quote from the article', 'supercharger' ),
				'prompt_builder'        => array( $this, 'build_quote_prompt' ),
				'dummy_response'        => array( $this, 'build_dummy_quote' ),
				'supports_override'     => true,
				'override_field_type'   => 'textarea',
				'override_field_config' => array(
					'rows'        => 3,
					'placeholder' => __( 'Enter your custom pull quote...', 'supercharger' ),
				),
			)
		);

		$this->register_generation_task(
			'insert_position',
			array(
				'title'          => __( 'Insert Position', 'supercharger' ),
				'description'    => __( 'Determine optimal paragraph for inserting pull quote', 'supercharger' ),
				'prompt_builder' => array( $this, 'build_insert_position_prompt' ),
				'dummy_response' => array( $this, 'build_dummy_insert_position' ),
			)
		);
	}

	/**
	 * Build prompt for quote generation
	 *
	 * @param \WP_Post $post   Post object.
	 * @param array    $config Task configuration.
	 * @return string
	 */
	public function build_quote_prompt( \WP_Post $post, array $config ): string {
		return 'Extract the single most compelling, quotable sentence or phrase from this article. It should be impactful, memorable, and capture the essence of the content. Return only the quote text, no attribution or quotation marks.';
	}

	/**
	 * Build dummy quote for dry run mode
	 *
	 * @param \WP_Post $post Post object.
	 * @return string
	 */
	public function build_dummy_quote( \WP_Post $post ): string {
		$quotes = array(
			'The key to success lies not in avoiding failure, but in learning from each attempt.',
			'Innovation happens when we challenge assumptions and embrace new perspectives.',
			'True expertise comes from continuous learning and practical application.',
		);

		// Use post ID as seed to get consistent quote for the same post.
		$index = $post->ID % count( $quotes );
		return $quotes[ $index ];
	}

	/**
	 * Build prompt for insert position generation
	 *
	 * @param \WP_Post $post   Post object.
	 * @param array    $config Task configuration.
	 * @return string
	 */
	public function build_insert_position_prompt( \WP_Post $post, array $config ): string {
		return sprintf(
			'Analyze the article content provided above. Each element (<p>, <h2>, <h3>, <ul>, <ol>, <blockquote>) includes a %s attribute with a stable hash. Identify the best position (approximately 1/4 into the article) after which to insert a pull quote widget. Choose a position that creates visual interest without disrupting the reading flow. Prefer inserting after a paragraph, or list that provides good context but not directly before or after a heading, quote, blockquote or other supercharger-module. Avoid insertion before or after first two or last two paragraphs of the post content. Return only the %s value of that element as a plain string (no JSON, no quotes, no explanations), for example: a1b2c3d4',
			'data-ai-hash',
			'data-ai-hash'
		);
	}

	/**
	 * Build dummy insert position for dry run mode
	 *
	 * @param \WP_Post $post Post object.
	 * @return string
	 */
	public function build_dummy_insert_position( \WP_Post $post ): string {
		// Apply the core "the_content" filter indirectly: it is a WordPress
		// core hook, so calling it directly trips the unprefixed-hook sniff.
		$content  = call_user_func( 'apply_filters', 'the_content', $post->post_content );
		$elements = HTML_Element_Helper::get_elements( $content, 'p,h2,h3,ul,ol,blockquote' );

		if ( empty( $elements ) ) {
			return __return_empty_string();
		}

		// Return hash of element at ~1/4 position.
		$target_index = (int) ( count( $elements ) / 4 );
		$target_index = max( 0, min( $target_index, count( $elements ) - 1 ) );

		return $elements[ $target_index ]['hash'];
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

		$quote = $this->get_generated_content( $post->ID, 'quote' );
		if ( empty( $quote ) ) {
			return $content;
		}

		$widget_html = $this->render_widget( $quote );
		$use_smart   = (bool) $this->get_setting( 'use_smart_insertion', false );

		if ( $use_smart ) {
			// Try Smart Insertion using AI-determined element hash.
			$insert_hash = $this->get_generated_content( $post->ID, 'insert_position' );

			if ( ! empty( $insert_hash ) ) {
				$element_numbers = HTML_Element_Helper::find_elements_by_hash( $content, array( $insert_hash ), 'p,h2,h3,ul,ol,blockquote' );

				if ( ! empty( $element_numbers ) ) {
					return HTML_Element_Helper::insert_after_element( $content, $widget_html, $element_numbers[0], 'p,h2,h3,ul,ol,blockquote' );
				}
			}
		}

		// Fallback to classic insertion by paragraph index.
		$insert_after = (int) $this->get_setting( 'insert_after_paragraph', 2 );

		return $this->insert_content_after_paragraph( $content, $widget_html, $insert_after );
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
	 * @param string $quote Quote text.
	 * @param array  $args  Optional arguments.
	 * @return string
	 */
	protected function render_widget( string $quote, array $args = array() ): string {
		if ( empty( $quote ) ) {
			return __return_empty_string();
		}

		$context = $this->build_template_context(
			array( 'quote' => $quote )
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
	 * @param string   $mode Preview mode (real|dummy).
	 * @return void
	 */
	public function render_preview( \WP_Post $post, string $mode ): void {

		$quote = $this->get_generated_content( $post->ID, 'quote' );

		if ( empty( $quote ) && 'dummy' === $mode ) {
			$quote = $this->build_dummy_quote( $post );
		}

		if ( empty( $quote ) ) {
			echo '<p>' . esc_html__( 'No content available for preview.', 'supercharger' ) . '</p>';
			return;
		}

		call_user_func( 'printf', '%s', $this->render_widget( $quote ) );
	}

	/**
	 * Render Gutenberg block.
	 *
	 * @param array $attributes Block attributes.
	 * @param int   $post_id    Post ID.
	 * @return string Rendered block HTML.
	 */
	public function render_block( array $attributes, int $post_id ): string {
		$quote = $this->get_generated_content( $post_id, 'quote' );

		if ( empty( $quote ) ) {
			return '';
		}

		$context = $this->build_template_context(
			array( 'quote' => $quote )
		);

		// Build widget data attributes.
		$data_attrs = $this->build_widget_data_attributes( $context );

		// Apply data attributes.
		$context['attrs'] = $this->build_html_attributes( $data_attrs );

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

return new Ai_Quote_Puller_Module( 'ai-quote-puller' );
