<?php
/**
 * Settings management class for Supercharger
 *
 * @package Supercharger\Bootstrap
 */

declare(strict_types=1);

namespace Supercharger\Bootstrap;

use Supercharger\Core\Database\Options_Store;
use Supercharger\Core\Utils\Field_Validator;
use Supercharger\Core\Utils\Field_Normalizer;

/**
 * Settings class for managing plugin configuration with full React integration
 */
class Settings {

	/**
	 * Singleton instance
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Options store instance
	 *
	 * @var Options_Store|null
	 */
	private ?Options_Store $options_store = null;

	/**
	 * Field validator instance
	 *
	 * @var Field_Validator|null
	 */
	private ?Field_Validator $field_validator = null;

	/**
	 * Cached field definitions
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private ?array $cached_fields = null;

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
	 * Private constructor for singleton pattern
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Initialize WordPress hooks
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		$this->options_store   = new Options_Store();
		$this->field_validator = new Field_Validator();
	}

	/**
	 * Get field definitions for all tabs
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function fields(): array {
		if ( null !== $this->cached_fields ) {
			return $this->cached_fields;
		}

		$this->cached_fields = array(
			// API Integration tab.
			'api'              => array(
				'title'       => __( 'API Integration', 'supercharger' ),
				'description' => __( 'Configure your AI provider and API settings.', 'supercharger' ),
				'fields'      => array(
					'api_openai_key'       => array(
						'type'              => 'textarea-password',
						'title'             => __( 'OpenAI API Key', 'supercharger' ),
						'placeholder'       => __( 'Enter your OpenAI API Key (sk-...)', 'supercharger' ),
						'help'              => __( 'Your OpenAI API key is used to authenticate requests to OpenAI services.', 'supercharger' ),
						'desc'              => __( 'Get your API key from OpenAI platform settings. Used for chat generation when OpenAI is your provider, and always for semantic indexing (embeddings).', 'supercharger' ),
						'default'           => '',
						'attributes'        => array(
							'rows'        => 3,
							'show_toggle' => true,
						),
						'sanitize_callback' => 'sanitize_text_field',
						'validation'        => array(
							'required' => false,
							'pattern'  => '/^sk-(?:proj-)?[a-zA-Z0-9_-]{20,}$/',
							'message'  => __( 'Please enter a valid OpenAI API key starting with "sk-" or "sk-proj-"', 'supercharger' ),
						),
					),
					'api_embedding_model'  => array(
						'type'              => 'select',
						'title'             => __( 'Embedding Model', 'supercharger' ),
						'help'              => __( 'Embedding model for content vectorization. Embeddings always use OpenAI.', 'supercharger' ),
						'desc'              => __( 'Large is the default for best accuracy. Small is cheaper and uses half the storage. Changing this requires re-indexing existing content.', 'supercharger' ),
						'default'           => 'text-embedding-3-large',
						'choices'           => array(
							'text-embedding-3-large' => esc_html__( 'text-embedding-3-large (Recommended)', 'supercharger' ),
							'text-embedding-3-small' => esc_html__( 'text-embedding-3-small (Lower cost)', 'supercharger' ),
							'text-embedding-ada-002' => esc_html__( 'text-embedding-ada-002 (Legacy)', 'supercharger' ),
						),
						'sanitize_callback' => 'sanitize_text_field',
						'conditional_logic' => array(
							array(
								'setting'  => 'api_openai_key',
								'operator' => '!=',
								'value'    => '',
							),
						),
					),
					'api_provider'         => array(
						'type'              => 'select',
						'title'             => __( 'Generation Provider', 'supercharger' ),
						'help'              => __( 'Provider used for content generation. Embeddings (semantic indexing) always use OpenAI, configured above.', 'supercharger' ),
						'default'           => 'openai',
						'choices'           => array(
							'openai'     => esc_html__( 'OpenAI', 'supercharger' ),
							'anthropic'  => esc_html__( 'Anthropic (Claude)', 'supercharger' ),
							'deepseek'   => esc_html__( 'DeepSeek', 'supercharger' ),
							'openrouter' => esc_html__( 'OpenRouter', 'supercharger' ),
						),
						'sanitize_callback' => 'sanitize_text_field',
					),
					'api_anthropic_key'    => array(
						'type'              => 'textarea-password',
						'title'             => __( 'Anthropic API Key', 'supercharger' ),
						'placeholder'       => __( 'sk-ant-...', 'supercharger' ),
						'help'              => __( 'Used to authenticate requests to Anthropic (Claude).', 'supercharger' ),
						'default'           => '',
						'attributes'        => array(
							'rows'        => 3,
							'show_toggle' => true,
						),
						'sanitize_callback' => 'sanitize_text_field',
						'validation'        => array(
							'required' => false,
							'pattern'  => '/^sk-ant-[a-zA-Z0-9_-]{20,}$/',
							'message'  => __( 'Enter a valid Anthropic key starting with "sk-ant-"', 'supercharger' ),
						),
						'conditional_logic' => array(
							array(
								'setting'  => 'api_provider',
								'operator' => '==',
								'value'    => 'anthropic',
							),
						),
					),
					'api_deepseek_key'     => array(
						'type'              => 'textarea-password',
						'title'             => __( 'DeepSeek API Key', 'supercharger' ),
						'placeholder'       => __( 'sk-...', 'supercharger' ),
						'help'              => __( 'Used to authenticate requests to DeepSeek.', 'supercharger' ),
						'default'           => '',
						'attributes'        => array(
							'rows'        => 3,
							'show_toggle' => true,
						),
						'sanitize_callback' => 'sanitize_text_field',
						'validation'        => array(
							'required' => false,
							'pattern'  => '/^sk-[a-zA-Z0-9_-]{20,}$/',
							'message'  => __( 'Enter a valid DeepSeek key starting with "sk-"', 'supercharger' ),
						),
						'conditional_logic' => array(
							array(
								'setting'  => 'api_provider',
								'operator' => '==',
								'value'    => 'deepseek',
							),
						),
					),
					'api_openrouter_key'   => array(
						'type'              => 'textarea-password',
						'title'             => __( 'OpenRouter API Key', 'supercharger' ),
						'placeholder'       => __( 'sk-or-...', 'supercharger' ),
						'help'              => __( 'Used to authenticate requests to OpenRouter.', 'supercharger' ),
						'default'           => '',
						'attributes'        => array(
							'rows'        => 3,
							'show_toggle' => true,
						),
						'sanitize_callback' => 'sanitize_text_field',
						'validation'        => array(
							'required' => false,
							'pattern'  => '/^sk-or-[a-zA-Z0-9_-]{20,}$/',
							'message'  => __( 'Enter a valid OpenRouter key starting with "sk-or-"', 'supercharger' ),
						),
						'conditional_logic' => array(
							array(
								'setting'  => 'api_provider',
								'operator' => '==',
								'value'    => 'openrouter',
							),
						),
					),
					'api_llm_model'        => array(
						'type'              => 'select',
						'title'             => __( 'OpenAI Model', 'supercharger' ),
						'help'              => __( 'Choose the OpenAI model. Prices: input/output per 1M tokens.', 'supercharger' ),
						'default'           => 'gpt-4.1-mini',
						'choices'           => array(
							// GPT-5.5 / GPT-5.4 Series (Latest).
							'gpt-5.5'      => esc_html__( 'GPT-5.5 ($5/$30)', 'supercharger' ),
							'gpt-5.4'      => esc_html__( 'GPT-5.4 ($2.50/$15)', 'supercharger' ),
							'gpt-5.4-mini' => esc_html__( 'GPT-5.4 Mini ($0.75/$4.50)', 'supercharger' ),
							'gpt-5.4-nano' => esc_html__( 'GPT-5.4 Nano ($0.20/$1.25)', 'supercharger' ),
							// GPT-4.1 Series (Recommended).
							'gpt-4.1'      => esc_html__( 'GPT-4.1 ($2/$8)', 'supercharger' ),
							'gpt-4.1-mini' => esc_html__( 'GPT-4.1 Mini - Recommended ($0.40/$1.60)', 'supercharger' ),
							'gpt-4.1-nano' => esc_html__( 'GPT-4.1 Nano ($0.10/$0.40)', 'supercharger' ),
						),
						'sanitize_callback' => 'sanitize_text_field',
						'conditional_logic' => array(
							array(
								'setting'  => 'api_provider',
								'operator' => '==',
								'value'    => 'openai',
							),
							array(
								'setting'  => 'api_openai_key',
								'operator' => '!=',
								'value'    => '',
							),
						),
					),
					'api_anthropic_model'  => array(
						'type'              => 'select',
						'title'             => __( 'Anthropic Model', 'supercharger' ),
						'help'              => __( 'Choose the Claude model. Prices: input/output per 1M tokens.', 'supercharger' ),
						'default'           => 'claude-haiku-4-5',
						'choices'           => array(
							'claude-haiku-4-5'  => esc_html__( 'Claude Haiku 4.5 ($1/$5)', 'supercharger' ),
							'claude-sonnet-4-6' => esc_html__( 'Claude Sonnet 4.6 ($3/$15)', 'supercharger' ),
						),
						'sanitize_callback' => 'sanitize_text_field',
						'conditional_logic' => array(
							array(
								'setting'  => 'api_provider',
								'operator' => '==',
								'value'    => 'anthropic',
							),
						),
					),
					'api_deepseek_model'   => array(
						'type'              => 'select',
						'title'             => __( 'DeepSeek Model', 'supercharger' ),
						'help'              => __( 'Choose the DeepSeek model. Prices: input/output per 1M tokens.', 'supercharger' ),
						'default'           => 'deepseek-v4-flash',
						'choices'           => array(
							'deepseek-v4-flash' => esc_html__( 'DeepSeek V4 Flash ($0.14/$0.28)', 'supercharger' ),
							'deepseek-v4-pro'   => esc_html__( 'DeepSeek V4 Pro ($1.74/$3.48)', 'supercharger' ),
						),
						'sanitize_callback' => 'sanitize_text_field',
						'conditional_logic' => array(
							array(
								'setting'  => 'api_provider',
								'operator' => '==',
								'value'    => 'deepseek',
							),
						),
					),
					'api_openrouter_model' => array(
						'type'              => 'text',
						'title'             => __( 'OpenRouter Model', 'supercharger' ),
						'help'              => __( 'Model slug, e.g. anthropic/claude-sonnet-4.6 or openai/gpt-4.1-mini. See openrouter.ai/models.', 'supercharger' ),
						'placeholder'       => 'anthropic/claude-sonnet-4.6',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
						'conditional_logic' => array(
							array(
								'setting'  => 'api_provider',
								'operator' => '==',
								'value'    => 'openrouter',
							),
						),
					),
					'api_reasoning_effort' => array(
						'type'              => 'select',
						'title'             => __( 'Reasoning Effort', 'supercharger' ),
						'help'              => __( 'Control reasoning depth. Lower values = faster generation. Disabled by default for maximum speed.', 'supercharger' ),
						'default'           => 'none',
						'choices'           => array(
							'none'   => esc_html__( 'None - Fastest (No reasoning tokens) ⚡', 'supercharger' ),
							'low'    => esc_html__( 'Low - Fast with light reasoning', 'supercharger' ),
							'medium' => esc_html__( 'Medium - Balanced', 'supercharger' ),
							'high'   => esc_html__( 'High - Deep reasoning (Slowest, may timeout) 🐢', 'supercharger' ),
						),
						'sanitize_callback' => 'sanitize_text_field',
						'conditional_logic' => array(
							array(
								'setting'  => 'api_provider',
								'operator' => '==',
								'value'    => 'openai',
							),
							array(
								'setting'  => 'api_openai_key',
								'operator' => '!=',
								'value'    => '',
							),
							array(
								'setting'  => 'api_llm_model',
								'operator' => 'in',
								'value'    => array( 'gpt-5.5', 'gpt-5.4', 'gpt-5.4-mini', 'gpt-5.4-nano', 'gpt-4.1-nano' ),
							),
						),
					),
					'api_daily_limit'      => array(
						'type'              => 'number',
						'title'             => __( 'Daily Spending Limit ($)', 'supercharger' ),
						'help'              => __( 'Maximum daily spending on AI API calls across all providers to prevent unexpected charges.', 'supercharger' ),
						'placeholder'       => '10.00',
						'attributes'        => array(
							'step' => '0.1',
							'min'  => '0.0001',
							'max'  => '1000.00',
						),
						'default'           => 10.0,
						'sanitize_callback' => function ( $value ) {
							$value = (float) $value;
							return max( 0.0001, min( 1000.0, $value ) );
						},
						'validation'        => array(
							'required' => true,
							'min'      => 0.0001,
							'max'      => 1000.0,
							'message'  => __( 'Daily limit must be between $0.0001 and $1000.00', 'supercharger' ),
						),
						// Always visible: the spending limit applies across every provider
						// and the conditional-logic evaluator does not support OR over keys.
					),
					'api_dry_run_mode'     => array(
						'type'              => 'toggle',
						'title'             => __( 'Dry Run Mode', 'supercharger' ),
						'help'              => __( 'Enable to test functionality without making actual API calls or charges.', 'supercharger' ),
						'default'           => false,
						'sanitize_callback' => function ( $value ) {
							return (bool) $value;
						},
					),
				),
			),
			// Content & Indexing tab.
			'content_indexing' => array(
				'title'       => __( 'Content & Indexing', 'supercharger' ),
				'description' => __( 'Configure which content types and statuses are processed for AI indexing and generation.', 'supercharger' ),
				'fields'      => array(
					'content_types_separator' => array(
						'type'  => 'separator',
						'title' => __( 'Content Selection', 'supercharger' ),
					),
					'content_types'           => array(
						'type'              => 'checkboxes',
						'title'             => __( 'Content Types', 'supercharger' ),
						'help'              => __( 'Select which post types should be processed for AI indexing and content generation.', 'supercharger' ),
						'default'           => array( 'post' ),
						'choices'           => supercharger_get_post_types(),
						'sanitize_callback' => array( $this, 'sanitize_array_of_text_fields' ),
					),
					'content_statuses'        => array(
						'type'              => 'checkboxes',
						'title'             => __( 'Post Statuses', 'supercharger' ),
						'help'              => __( 'Select which post statuses should be processed.', 'supercharger' ),
						'default'           => array( 'publish' ),
						'choices'           => array(
							'publish' => esc_html__( 'Published', 'supercharger' ),
							'future'  => esc_html__( 'Scheduled', 'supercharger' ),
							'draft'   => esc_html__( 'Draft', 'supercharger' ),
							'private' => esc_html__( 'Private', 'supercharger' ),
						),
						'sanitize_callback' => array( $this, 'sanitize_array_of_text_fields' ),
					),
					'content_auto_process'    => array(
						'type'              => 'toggle',
						'title'             => __( 'Auto-process on Change', 'supercharger' ),
						'desc'              => __( 'Automatically process content when it is created, updated, or deleted.', 'supercharger' ),
						'default'           => false,
						'sanitize_callback' => function ( $value ) {
							return (bool) $value;
						},
					),
					'content_cron_separator'  => array(
						'type'  => 'separator',
						'title' => __( 'Scheduled Processing', 'supercharger' ),
					),
					'content_cron_enabled'    => array(
						'type'              => 'toggle',
						'title'             => __( 'Enable Scheduled Processing', 'supercharger' ),
						'help'              => __( 'Run automatic content processing on a schedule.', 'supercharger' ),
						'default'           => true,
						'sanitize_callback' => function ( $value ) {
							return (bool) $value;
						},
					),
					'content_cron_frequency'  => array(
						'type'              => 'select',
						'title'             => __( 'Schedule Frequency', 'supercharger' ),
						'help'              => __( 'How often to run the scheduled processing.', 'supercharger' ),
						'default'           => 'supercharger_15min',
						'choices'           => array(
							'supercharger_15min' => esc_html__( 'Every 15 Minutes', 'supercharger' ),
							'supercharger_30min' => esc_html__( 'Every 30 Minutes', 'supercharger' ),
							'supercharger_45min' => esc_html__( 'Every 45 Minutes', 'supercharger' ),
							'hourly'             => esc_html__( 'Hourly', 'supercharger' ),
							'twicedaily'         => esc_html__( 'Twice Daily', 'supercharger' ),
							'daily'              => esc_html__( 'Daily', 'supercharger' ),
							'weekly'             => esc_html__( 'Weekly', 'supercharger' ),
						),
						'sanitize_callback' => 'sanitize_text_field',
						'conditional_logic' => array(
							array(
								'setting'  => 'content_cron_enabled',
								'operator' => '==',
								'value'    => true,
							),
						),
					),
					'content_cron_batch_size' => array(
						'type'              => 'number',
						'title'             => __( 'Batch Size', 'supercharger' ),
						'help'              => __( 'Number of items to process in each batch.', 'supercharger' ),
						'default'           => 50,
						'attributes'        => array(
							'min'  => 1,
							'max'  => 500,
							'step' => 1,
						),
						'sanitize_callback' => function ( $value ) {
							return max( 1, min( 500, (int) $value ) );
						},
						'conditional_logic' => array(
							array(
								'setting'  => 'content_cron_enabled',
								'operator' => '==',
								'value'    => true,
							),
						),
					),
				),
			),
			// Styles tab — global design tokens.
			//
			// Each field writes a CSS custom property onto the shared `.supercharger-module`
			// selector, so every module inherits it. Resolution order (low -> high priority):
			// 1. Built-in default (compiled assets/src/scss/abstracts/_globals.scss)
			// 2. The global value set on this tab
			// 3. A stylized preset reset (e.g. "sharp" zeroes corners) via `[data-preset]`
			// 4. A per-module override from that module's own Design tab (always wins)
			// Values here are the baseline. The default "standard"/"inherit" presets do not
			// reset these tokens, so global values apply as-is; stylized presets (sharp,
			// minimal, flat, outline, embedded) may intentionally override some of them.
			//
			// To add a token: copy one entry below and point `variable` at any `--supercharger-*`
			// property declared in _globals.scss. `dark` is optional and only used by colors.
			'styles'           => array(
				'title'       => __( 'Styles', 'supercharger' ),
				'description' => __( 'Global design tokens shared across all modules. These set the baseline look; a module can still override any value from its own Design tab, and stylized presets (Sharp, Minimal, etc.) may override some tokens by design.', 'supercharger' ),
				'fields'      => array(
					'styles_colors_separator'        => array(
						'type'  => 'separator',
						'title' => __( 'Colors', 'supercharger' ),
					),
					'styles_color_background'        => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-color-background',
							'title'    => __( 'Background', 'supercharger' ),
							'default'  => '#ffffff',
							'dark'     => '#222222',
							'help'     => __( 'Primary background color used across widgets.', 'supercharger' ),
						)
					),
					'styles_color_layout'            => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-color-layout',
							'title'    => __( 'Surface', 'supercharger' ),
							'default'  => '#f6f6ff',
							'dark'     => '#3f3f3f',
							'help'     => __( 'Secondary surface background color.', 'supercharger' ),
						)
					),
					'styles_color_primary'           => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-color-primary',
							'title'    => __( 'Text & Headings', 'supercharger' ),
							'default'  => '#000000',
							'dark'     => '#ffffff',
							'help'     => __( 'Primary text and heading color.', 'supercharger' ),
						)
					),
					'styles_color_secondary'         => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-secondary-color',
							'title'    => __( 'Secondary Text', 'supercharger' ),
							'default'  => '#5c5c5c',
							'dark'     => '#cbcbcb',
							'help'     => __( 'Muted and secondary text color.', 'supercharger' ),
						)
					),
					'styles_color_accent'            => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-accent-color',
							'title'    => __( 'Accent', 'supercharger' ),
							'default'  => '#5338ff',
							'dark'     => '#ffffff',
							'help'     => __( 'Primary accent for highlights and interactive elements.', 'supercharger' ),
						)
					),
					'styles_color_accent_contrast'   => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-accent-contrast-color',
							'title'    => __( 'Accent Contrast', 'supercharger' ),
							'default'  => '#ffffff',
							'dark'     => '#222222',
							'help'     => __( 'Text and icon color shown on top of the accent color.', 'supercharger' ),
						)
					),
					'styles_color_accent_light'      => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-accent-color-light',
							'title'    => __( 'Accent Tint', 'supercharger' ),
							'default'  => '#d5d8ff',
							'dark'     => '#cbcbcb',
							'help'     => __( 'Subtle accent background color.', 'supercharger' ),
						)
					),
					'styles_color_button'            => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-button-color',
							'title'    => __( 'Button Text', 'supercharger' ),
							'default'  => '#5338ff',
							'dark'     => '#5338ff',
							'help'     => __( 'Text color used inside buttons.', 'supercharger' ),
						)
					),
					'styles_color_button_bg'         => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-button-bg',
							'title'    => __( 'Button Background', 'supercharger' ),
							'default'  => '#ffffff',
							'dark'     => '#ffffff',
							'help'     => __( 'Button background color.', 'supercharger' ),
						)
					),
					'styles_color_border'            => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-border-color',
							'title'    => __( 'Border', 'supercharger' ),
							'default'  => '#d5d8ff',
							'dark'     => '#3f3f3f',
							'help'     => __( 'Default border color.', 'supercharger' ),
						)
					),

					'styles_color_gradient_start'    => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-gradient-start-color',
							'title'    => __( 'Accent Gradient Start', 'supercharger' ),
							'default'  => '#6c79ff',
							'dark'     => '#6c79ff',
							'help'     => __( 'Starting color for the main accent gradient.', 'supercharger' ),
						)
					),
					'styles_color_gradient_end'      => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-gradient-end-color',
							'title'    => __( 'Accent Gradient End', 'supercharger' ),
							'default'  => '#efa2ff',
							'dark'     => '#efa2ff',
							'help'     => __( 'Ending color for the main accent gradient.', 'supercharger' ),
						)
					),
					'styles_color_gradient_contrast' => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-gradient-contrast',
							'title'    => __( 'Gradient Contrast', 'supercharger' ),
							'default'  => '#fff',
							'dark'     => '#fff',
							'help'     => __( 'Text and icon color shown on top of the accent gradients.', 'supercharger' ),
						)
					),
					'styles_color_meta_text'         => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-post-meta-color',
							'title'    => __( 'Meta Text Color', 'supercharger' ),
							'default'  => '#6a6a6a',
							'dark'     => '#cbcbcb',
							'help'     => __( 'Default color for meta information text', 'supercharger' ),
						)
					),
					'styles_color_meta_icon'         => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-post-meta-icon-color',
							'title'    => __( 'Meta Icon Color', 'supercharger' ),
							'default'  => '',
							'dark'     => '',
							'help'     => __( 'Default color for meta icons (leave empty to inherit from text)', 'supercharger' ),
						)
					),
					'styles_color_meta_hover'        => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-post-meta-link-hover-color',
							'title'    => __( 'Meta Link Hover Color', 'supercharger' ),
							'default'  => '#5338ff',
							'dark'     => '#5338ff',
							'help'     => __( 'Default color for meta links hover', 'supercharger' ),
						)
					),
					'styles_color_meta_badge_bg'     => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-post-meta-badge-bg',
							'title'    => __( 'Similarity Badge Text Background', 'supercharger' ),
							'default'  => '#f3f2ff',
							'dark'     => '#3a3a3a',
							'help'     => __( 'Default background for similarity score badges.', 'supercharger' ),
						)
					),
					'styles_color_meta_badge'        => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-post-meta-badge-color',
							'title'    => __( 'Similarity Badge Text Color', 'supercharger' ),
							'default'  => '#5338ff',
							'dark'     => '#cbcbcb',
							'help'     => __( 'Default color for similarity score badges.', 'supercharger' ),
						)
					),
					'styles_color_ai_badge_bg'       => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-ai-badge-bg',
							'title'    => __( 'AI Badge Background', 'supercharger' ),
							'default'  => '#f2eaff',
							'dark'     => '#292929',
							'help'     => __( 'Default background for ai-generated badges.', 'supercharger' ),
						)
					),
					'styles_color_ai_badge'          => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-ai-badge-color',
							'title'    => __( 'AI Badge Text', 'supercharger' ),
							'default'  => '#5338ff',
							'dark'     => '#cbcbcb',
							'help'     => __( 'Default color for ai-generated badges.', 'supercharger' ),
						)
					),

					'styles_radius_separator'        => array(
						'type'  => 'separator',
						'title' => __( 'Border Radius', 'supercharger' ),
					),
					'styles_radius_widget'           => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-global-widget-corner',
							'title'    => __( 'Widget Radius', 'supercharger' ),
							'default'  => '10px',
							'help'     => __( 'Corner radius of widget containers.', 'supercharger' ),
						)
					),
					'styles_radius_card'             => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-global-card-corner',
							'title'    => __( 'Card Radius', 'supercharger' ),
							'default'  => '10px',
							'help'     => __( 'Corner radius of cards.', 'supercharger' ),
						)
					),
					'styles_radius_thumbnail'        => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-global-thumbnail-corner',
							'title'    => __( 'Thumbnail Radius', 'supercharger' ),
							'default'  => '6px',
							'help'     => __( 'Corner radius of images and thumbnails.', 'supercharger' ),
						)
					),
					'styles_radius_button'           => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-button-corner',
							'title'    => __( 'Button Radius', 'supercharger' ),
							'default'  => '6px',
							'help'     => __( 'Corner radius of buttons.', 'supercharger' ),
						)
					),

					'styles_spacing_separator'       => array(
						'type'  => 'separator',
						'title' => __( 'Spacing & Layout', 'supercharger' ),
					),
					'styles_spacing_margin'          => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-widget-margin-block',
							'title'    => __( 'Widget Vertical Margin', 'supercharger' ),
							'default'  => '2.5rem',
							'help'     => __( 'Top and bottom margin around widgets.', 'supercharger' ),
						)
					),
					'styles_spacing_padding'         => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-widget-padding',
							'title'    => __( 'Widget Padding', 'supercharger' ),
							'default'  => '2.5rem',
							'help'     => __( 'Inner padding of widgets.', 'supercharger' ),
						)
					),
					'styles_spacing_padding_sm'      => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-widget-padding-sm',
							'title'    => __( 'Widget Padding (Mobile)', 'supercharger' ),
							'default'  => '1.5rem',
							'help'     => __( 'Inner widget padding used on mobile devices.', 'supercharger' ),
						)
					),
					'styles_spacing_max_width'       => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-global-content-max-width',
							'title'    => __( 'Content Max Width', 'supercharger' ),
							'default'  => '638px',
							'help'     => __( 'Maximum width of content inside widgets.', 'supercharger' ),
						)
					),

					'styles_effects_separator'       => array(
						'type'  => 'separator',
						'title' => __( 'Borders & Shadows', 'supercharger' ),
					),
					'styles_border_width'            => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-global-border-width',
							'title'    => __( 'Border Width', 'supercharger' ),
							'default'  => '1px',
							'help'     => __( 'Default border thickness.', 'supercharger' ),
						)
					),
					'styles_shadow_color'            => $this->style_field(
						array(
							'type'     => 'color',
							'variable' => '--supercharger-global-shadow-color',
							'title'    => __( 'Shadow Color', 'supercharger' ),
							'default'  => '#12008212',
							'dark'     => '#00000024',
							'help'     => __( 'Color and opacity of widget shadows.', 'supercharger' ),
						)
					),
					'styles_shadow_blur'             => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-shadow-blur',
							'title'    => __( 'Shadow Blur', 'supercharger' ),
							'default'  => '30px',
							'help'     => __( 'Blur amount of widget shadows.', 'supercharger' ),
						)
					),
					'styles_shadow_offset_h'         => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-shadow-h-offset',
							'title'    => __( 'Shadow Horizontal Offset', 'supercharger' ),
							'default'  => '0',
							'help'     => __( 'Horizontal offset of widget shadows.', 'supercharger' ),
						)
					),
					'styles_shadow_offset_y'         => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-shadow-v-offset',
							'title'    => __( 'Shadow Vertical Offset', 'supercharger' ),
							'default'  => '10px',
							'help'     => __( 'Vertical offset of widget shadows.', 'supercharger' ),
						)
					),
					'styles_shadow_spread'           => $this->style_field(
						array(
							'type'     => 'dimension',
							'variable' => '--supercharger-shadow-spread',
							'title'    => __( 'Shadow Spread', 'supercharger' ),
							'default'  => '0',
							'help'     => __( 'How far widget shadows expand.', 'supercharger' ),
						)
					),
				),
			),
			// Performance tab.
			'performance'      => array(
				'title'       => __( 'Performance', 'supercharger' ),
				'description' => __( 'Configure performance settings to optimize plugin speed, resource usage, and system reliability.', 'supercharger' ),
				'fields'      => array(
					'assets_separator'      => array(
						'type'  => 'separator',
						'title' => __( 'Assets', 'supercharger' ),
					),
					'combine_module_assets' => array(
						'type'              => 'toggle',
						'title'             => __( 'Combine Module Assets', 'supercharger' ),
						'desc'              => __( 'Load all module CSS and JavaScript from single combined files instead of individual module files. Recommended when using many modules (reduces HTTP requests). If you use only a few modules, disable this to load only what you need.', 'supercharger' ),
						'default'           => true,
						'sanitize_callback' => function ( $value ) {
							return (bool) $value;
						},
					),
					'enabled_presets'       => array(
						'type'              => 'checkboxes',
						'title'             => __( 'Enabled Style Presets', 'supercharger' ),
						'help'              => __( 'Select which style presets should be available for modules.', 'supercharger' ),
						'desc'              => __( 'Only enabled presets will be loaded, reducing CSS file size. Users will only see enabled presets in module settings.', 'supercharger' ),
						'default'           => array( 'standard' ),
						'choices'           => $this->get_preset_choices(),
						'sanitize_callback' => array( $this, 'sanitize_array_of_text_fields' ),
					),
					'api_separator'         => array(
						'type'  => 'separator',
						'title' => __( 'API', 'supercharger' ),
					),
					'api_timeout'           => array(
						'type'              => 'number',
						'title'             => __( 'API Timeout (seconds)', 'supercharger' ),
						'help'              => __( 'Timeout for API requests to prevent hanging.', 'supercharger' ),
						'default'           => 120,
						'attributes'        => array(
							'min'  => 5,
							'max'  => 360,
							'step' => 1,
						),
						'sanitize_callback' => function ( $value ) {
							return max( 5, min( 360, (int) $value ) );
						},
					),
					'api_retry_delay'       => array(
						'type'              => 'number',
						'title'             => __( 'API Retry Delay (seconds)', 'supercharger' ),
						'help'              => __( 'Delay before retrying API requests when rate limited (HTTP 429 errors).', 'supercharger' ),
						'default'           => 2,
						'attributes'        => array(
							'min'  => 1,
							'max'  => 60,
							'step' => 1,
						),
						'sanitize_callback' => function ( $value ) {
							return max( 1, min( 60, (int) $value ) );
						},
					),
					'api_rate_limit_delay'  => array(
						'type'              => 'number',
						'title'             => __( 'Rate Limit Delay (seconds)', 'supercharger' ),
						'help'              => __( 'Minimum delay between API requests to prevent exceeding rate limits.', 'supercharger' ),
						'default'           => 0.1,
						'attributes'        => array(
							'min'  => 0.1,
							'max'  => 5.0,
							'step' => 0.1,
						),
						'sanitize_callback' => function ( $value ) {
							return max( 0.1, min( 5.0, (float) $value ) );
						},
					),
				),
			),
			// Caching & Cleanup tab.
			'caching_cleanup'  => array(
				'title'       => __( 'Caching & Cleanup', 'supercharger' ),
				'description' => __( 'Configure caching and automatic data cleanup settings.', 'supercharger' ),
				'fields'      => array(
					'cleanup_management'           => array(
						'type' => 'cleanup_stats',
					),
					'cleanup_separator'            => array(
						'type'  => 'separator',
						'title' => __( 'Automatic Cleanup', 'supercharger' ),
					),
					'cleanup_enabled'              => array(
						'type'              => 'toggle',
						'title'             => __( 'Enable Automatic Cleanup', 'supercharger' ),
						'help'              => __( 'Automatically clean up old statistics data to prevent database bloat.', 'supercharger' ),
						'default'           => true,
						'sanitize_callback' => function ( $value ) {
							return (bool) $value;
						},
					),
					'cleanup_statistics_retention' => array(
						'type'              => 'number',
						'title'             => __( 'Statistics Retention (days)', 'supercharger' ),
						'help'              => __( 'How many days to keep aggregated statistics data before cleanup.', 'supercharger' ),
						'default'           => 90,
						'attributes'        => array(
							'min'  => 7,
							'max'  => 730,
							'step' => 1,
						),
						'sanitize_callback' => function ( $value ) {
							return max( 7, min( 730, (int) $value ) );
						},
						'conditional_logic' => array(
							array(
								'setting'  => 'cleanup_enabled',
								'operator' => '==',
								'value'    => true,
							),
						),
					),
					'cleanup_logs_retention'       => array(
						'type'              => 'number',
						'title'             => __( 'Logs Retention (days)', 'supercharger' ),
						'help'              => __( 'How many days to keep system logs before cleanup.', 'supercharger' ),
						'default'           => 7,
						'attributes'        => array(
							'min'  => 1,
							'max'  => 90,
							'step' => 1,
						),
						'sanitize_callback' => function ( $value ) {
							return max( 1, min( 90, (int) $value ) );
						},
						'conditional_logic' => array(
							array(
								'setting'  => 'cleanup_enabled',
								'operator' => '==',
								'value'    => true,
							),
						),
					),
					'cleanup_cache_retention'      => array(
						'type'              => 'number',
						'title'             => __( 'Expired Cache Retention (days)', 'supercharger' ),
						'help'              => __( 'How many days to keep expired cache entries before automatic removal. Active cache entries are managed by TTL.', 'supercharger' ),
						'default'           => 1,
						'attributes'        => array(
							'min'  => 0,
							'max'  => 30,
							'step' => 1,
						),
						'sanitize_callback' => function ( $value ) {
							return max( 0, min( 30, (int) $value ) );
						},
						'conditional_logic' => array(
							array(
								'setting'  => 'cleanup_enabled',
								'operator' => '==',
								'value'    => true,
							),
						),
					),
				),
			),
			// Admin Interface tab.
			'admin_interface'  => array(
				'title'       => __( 'Admin Interface', 'supercharger' ),
				'description' => __( 'Configure admin interface elements for post management. Post types are determined by Content Types setting in Content Selection.', 'supercharger' ),
				'fields'      => array(
					'admin_column_separator'   => array(
						'type'  => 'separator',
						'title' => __( 'Post List Column', 'supercharger' ),
					),
					'admin_show_status_column' => array(
						'type'              => 'toggle',
						'title'             => __( 'Show SUPERCHARGER Status Column', 'supercharger' ),
						'help'              => __( 'Display SUPERCHARGER indexing and generation status column in post lists for configured content types.', 'supercharger' ),
						'default'           => true,
						'sanitize_callback' => function ( $value ) {
							return (bool) $value;
						},
					),
					'admin_metabox_separator'  => array(
						'type'  => 'separator',
						'title' => __( 'Post Editor', 'supercharger' ),
					),
					'admin_show_metabox'       => array(
						'type'              => 'toggle',
						'title'             => __( 'Show SUPERCHARGER Sidebar', 'supercharger' ),
						'help'              => __( 'Display SUPERCHARGER sidebar panel in post editor (Gutenberg) for configured content types.', 'supercharger' ),
						'default'           => true,
						'sanitize_callback' => function ( $value ) {
							return (bool) $value;
						},
					),
					'admin_override_separator' => array(
						'type'  => 'separator',
						'title' => __( 'Content Override', 'supercharger' ),
					),
					'admin_enable_override'    => array(
						'type'              => 'toggle',
						'title'             => __( 'Enable Content Override', 'supercharger' ),
						'help'              => __( 'Allow manual content override for AI-generated fields in post editor.', 'supercharger' ),
						'default'           => true,
						'sanitize_callback' => function ( $value ) {
							return (bool) $value;
						},
					),
					'admin_override_collapsed' => array(
						'type'              => 'toggle',
						'title'             => __( 'Collapse Override Section', 'supercharger' ),
						'help'              => __( 'Keep the content override section collapsed by default to reduce clutter.', 'supercharger' ),
						'default'           => true,
						'sanitize_callback' => function ( $value ) {
							return (bool) $value;
						},
						'conditional_logic' => array(
							array(
								'setting'  => 'admin_enable_override',
								'operator' => '==',
								'value'    => true,
							),
						),
					),
				),
			),
			// Advanced tab.
			'advanced'         => array(
				'title'       => __( 'Advanced', 'supercharger' ),
				'description' => __( 'Advanced configuration options for developers and power users.', 'supercharger' ),
				'fields'      => array(
					'logging_separator'   => array(
						'type'  => 'separator',
						'title' => __( 'Logging', 'supercharger' ),
					),
					'logging_enabled'     => array(
						'type'              => 'toggle',
						'title'             => __( 'Enable Logging', 'supercharger' ),
						'help'              => __( 'Enable logging system to track plugin activity and errors.', 'supercharger' ),
						'default'           => true,
						'sanitize_callback' => function ( $value ) {
							return (bool) $value;
						},
					),
					'logging_log_level'   => array(
						'type'              => 'select',
						'title'             => __( 'Log Level', 'supercharger' ),
						'help'              => __( 'Minimum level of logs to record. Lower levels include all higher levels.', 'supercharger' ),
						'default'           => 'error',
						'choices'           => array(
							'success' => esc_html__( 'Success (successful operations)', 'supercharger' ),
							'info'    => esc_html__( 'Info (general information)', 'supercharger' ),
							'notice'  => esc_html__( 'Notice (skipped operations, non-critical)', 'supercharger' ),
							'warning' => esc_html__( 'Warning (potential issues)', 'supercharger' ),
							'error'   => esc_html__( 'Error (critical issues only)', 'supercharger' ),
							'system'  => esc_html__( 'System (API calls, internal operations)', 'supercharger' ),
							'debug'   => esc_html__( 'Debug (detailed troubleshooting)', 'supercharger' ),
						),
						'sanitize_callback' => 'sanitize_text_field',
						'conditional_logic' => array(
							array(
								'setting'  => 'logging_enabled',
								'operator' => '==',
								'value'    => true,
							),
						),
					),
					'logging_max_entries' => array(
						'type'              => 'number',
						'title'             => __( 'Max Log Entries', 'supercharger' ),
						'help'              => __( 'Maximum number of log entries to keep in database.', 'supercharger' ),
						'default'           => 10000,
						'attributes'        => array(
							'min'  => 100,
							'max'  => 100000,
							'step' => 100,
						),
						'sanitize_callback' => function ( $value ) {
							return max( 100, min( 100000, (int) $value ) );
						},
						'conditional_logic' => array(
							array(
								'setting'  => 'logging_enabled',
								'operator' => '==',
								'value'    => true,
							),
						),
					),
				),
			),
		);

		return $this->cached_fields;
	}

	/**
	 * Get public field definitions for frontend
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_fields(): array {
		return $this->fields();
	}

	/**
	 * Get all current settings values
	 *
	 * @return array<string, mixed>
	 */
	public function get_all_settings(): array {
		$settings = array();
		$fields   = $this->fields();

		foreach ( $fields as $tab_id => $tab_config ) {
			if ( ! isset( $tab_config['fields'] ) ) {
				continue;
			}

			foreach ( $tab_config['fields'] as $field_key => $field_config ) {
				// Skip visual/display-only elements.
				$skip_types = array( 'separator', 'heading', 'divider', 'title', 'markdown', 'utilities', 'preview', 'module_stats', 'cleanup_stats' );
				if ( in_array( $field_config['type'] ?? '', $skip_types, true ) ) {
					continue;
				}

				// Check if value exists in DB first.
				$stored_value  = $this->options_store->get_option( 'settings', $field_key, null );
				$value_from_db = null !== $stored_value;

				// Use stored value if exists, otherwise use default.
				if ( ! $value_from_db ) {
					$stored_value = $field_config['default'] ?? null;
				}

				$settings[ $field_key ] = $this->normalize_field_value( $stored_value, $field_config, $value_from_db );
			}
		}

		return $settings;
	}

	/**
	 * Normalize stored value for frontend compatibility.
	 *
	 * @param mixed                $value        Stored value.
	 * @param array<string, mixed> $field_config Field configuration.
	 * @param bool                 $from_db      Whether value came from database.
	 * @return mixed
	 */
	private function normalize_field_value( $value, array $field_config, bool $from_db = true ) {
		return Field_Normalizer::normalize_field_value( $value, $field_config, $from_db );
	}

	/**
	 * Update multiple settings at once
	 *
	 * @param array<string, mixed> $new_settings Settings to update.
	 * @return bool True on success, false on failure.
	 */
	public function update_settings( array $new_settings ): bool {
		$fields  = $this->fields();
		$success = true;

		// Validate all fields first.
		$validation_errors = $this->field_validator->validate_multiple_fields( $new_settings, $fields );

		foreach ( $new_settings as $field_key => $value ) {
			// Skip if validation failed for this field.
			if ( isset( $validation_errors[ $field_key ] ) ) {
				continue;
			}

			// Find field configuration.
			$field_config = $this->field_validator->find_field_config_in_tabs( $field_key, $fields );
			if ( null === $field_config ) {
				continue; // Skip unknown fields.
			}

			// Sanitize value.
			$sanitized_value = $this->field_validator->sanitize_field_value( $value, $field_config );

			// Update setting.
			$update_result = $this->options_store->update_option( 'settings', $field_key, $sanitized_value );
			if ( ! $update_result ) {
				$success = false;
			}
		}

		// Clear cached fields to force refresh.
		$this->cached_fields = null;

		return $success;
	}

	/**
	 * Get validation errors from last update
	 *
	 * @return array<string, string>
	 */
	public function get_validation_errors(): array {
		return $this->field_validator->get_validation_errors();
	}

	/**
	 * Sanitize array of text fields
	 *
	 * @param array<string>|string $value Value to sanitize.
	 * @return array<string>
	 */
	public function sanitize_array_of_text_fields( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_map( 'sanitize_text_field', $value );
	}

	/**
	 * Get preset choices for checkboxes field.
	 *
	 * @return array<string, string>
	 */
	private function get_preset_choices(): array {
		$available_presets = supercharger_get_available_presets();
		$choices           = array();

		foreach ( $available_presets as $preset_slug => $preset_config ) {
			$choices[ $preset_slug ] = $preset_config['label'];
		}

		return $choices;
	}

	/**
	 * Build a global style field that outputs a CSS custom property.
	 *
	 * Values are written to the shared `.supercharger-module` selector so every
	 * module inherits them, while a module can still override the same variable
	 * from its own Design tab. When left on the built-in default, no CSS is
	 * emitted and the compiled stylesheet value applies.
	 *
	 * Accepts a single associative array so call sites stay readable:
	 *
	 *     $this->style_field( array(
	 *         'type'     => 'color',
	 *         'variable' => '--supercharger-accent-color',
	 *         'title'    => __( 'Accent', 'supercharger' ),
	 *         'default'  => '#5338ff',
	 *         'dark'     => '#ffffff', // color fields only, optional
	 *         'help'     => __( 'Accent color.', 'supercharger' ),
	 *     ) );
	 *
	 * @param array{type:string,variable:string,title:string,default:string,help?:string,dark?:string} $args Field definition.
	 * @return array<string, mixed>
	 */
	private function style_field( array $args ): array {
		$type    = (string) ( $args['type'] ?? 'dimension' );
		$default = (string) ( $args['default'] ?? '' );

		$field = array(
			'type'        => $type,
			'title'       => $args['title'] ?? '',
			'help'        => $args['help'] ?? '',
			'default'     => $default,
			'placeholder' => $default,
			'attributes'  => array(
				'allow_global'       => true,
				'global_default'     => true,
				'global_label'       => __( 'Use built-in default', 'supercharger' ),
				'global_description' => __( 'Turn this off to set a custom value applied to every module. Modules can still override it in their own Design tab.', 'supercharger' ),
			),
			'output'      => array(
				array(
					'selector' => '.supercharger-module',
					'variable' => (string) ( $args['variable'] ?? '' ),
				),
			),
		);

		if ( 'color' === $type && ! empty( $args['dark'] ) ) {
			$field['default_dark'] = (string) $args['dark'];
		}

		return $field;
	}
}
