<?php
/**
 * Interface configuration for AI Quote Puller module
 *
 * @package Supercharger\Modules\AiQuotePuller
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'tabs'   => array(
		'welcome'       => array(
			'id'                     => 'welcome',
			'label'                  => __( 'Welcome', 'supercharger' ),
			'description'            => __( 'Overview, metrics, and quick utilities for this module', 'supercharger' ),
			'has_interactive_fields' => false,
		),
		'settings'      => array(
			'id'                     => 'settings',
			'label'                  => __( 'Settings', 'supercharger' ),
			'description'            => __( 'Configure behavior, targeting, and core options', 'supercharger' ),
			'has_interactive_fields' => true,
		),
		'design'        => array(
			'id'                     => 'design',
			'label'                  => __( 'Design', 'supercharger' ),
			'description'            => __( 'Customize layout, spacing, and visual styling', 'supercharger' ),
			'has_interactive_fields' => true,
			'preview'                => array( 'real', 'design' ),
		),
		'documentation' => array(
			'id'                     => 'documentation',
			'label'                  => __( 'Documentation', 'supercharger' ),
			'description'            => __( 'Access usage guides, tips, and FAQs', 'supercharger' ),
			'has_interactive_fields' => false,
		),
		'integration'   => array(
			'id'                     => 'integration',
			'label'                  => __( 'Integration', 'supercharger' ),
			'description'            => __( 'Find developer hooks, code samples, and APIs', 'supercharger' ),
			'has_interactive_fields' => false,
		),
	),
	'fields' => array(
		// Welcome tab fields.
		'module_stats'            => array(
			'type' => 'module_stats',
			'tab'  => 'welcome',
		),
		'welcome_title'           => array(
			'type'  => 'title',
			'title' => __( 'Utilities', 'supercharger' ),
			'tab'   => 'welcome',
		),
		'welcome_utils'           => array(
			'type'             => 'utilities',
			'utilities_config' => array( 'generation' ),
			'tab'              => 'welcome',
		),

		'settings_general_start'  => array(
			'type'  => 'fieldset_start',
			'title' => __( 'General Settings', 'supercharger' ),
			'tab'   => 'settings',
		),
		'enable_auto_insert'      => array(
			'type'    => 'switch',
			'title'   => __( 'Auto-Insert Quote', 'supercharger' ),
			'help'    => __( 'Automatically insert pull quote in post content', 'supercharger' ),
			'default' => true,
			'tab'     => 'settings',
		),
		'post_types'              => array(
			'type'              => 'checkboxes',
			'title'             => __( 'Post Types', 'supercharger' ),
			'help'              => __( 'Select post types where this module will be displayed', 'supercharger' ),
			'default'           => array( 'post' ),
			'choices'           => supercharger_get_post_types(),
			'sanitize_callback' => function ( $value ) {
				return is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : array();
			},
			'conditional_logic' => array(
				array(
					'setting'  => 'enable_auto_insert',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'settings',
		),
		'use_smart_insertion'     => array(
			'type'              => 'switch',
			'title'             => __( 'Smart Insertion', 'supercharger' ),
			'help'              => __( 'Use AI to determine the best paragraph for inserting the pull quote. When disabled, uses the fixed paragraph number below.', 'supercharger' ),
			'default'           => true,
			'hash_bind'         => true,
			'conditional_logic' => array(
				array(
					'setting'  => 'enable_auto_insert',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'settings',
		),
		'insert_after_paragraph'  => array(
			'type'              => 'number',
			'title'             => __( 'Insert After Paragraph', 'supercharger' ),
			'help'              => __( 'Insert quote after this paragraph number', 'supercharger' ),
			'default'           => 2,
			'attributes'        => array(
				'min'  => 1,
				'max'  => 20,
				'step' => 1,
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'enable_auto_insert',
					'operator' => '==',
					'value'    => true,
				),
				array(
					'setting'  => 'use_smart_insertion',
					'operator' => '!=',
					'value'    => true,
				),
			),
			'tab'               => 'settings',
		),
		'settings_general_end'    => array(
			'type' => 'fieldset_end',
			'tab'  => 'settings',
		),

		// Design tab - Style Preset section.
		'design_preset_start'     => array(
			'type'  => 'fieldset_start',
			'title' => __( 'Style', 'supercharger' ),
			'tab'   => 'design',
		),
		'style_preset'            => supercharger_get_style_preset_field(),
		'dark_mode'               => supercharger_get_dark_mode_field(),
		'enable_alignwide'        => array(
			'type'    => 'switch',
			'title'   => __( 'Enable Wide Alignment', 'supercharger' ),
			'help'    => __( 'Allows widget to appear wider than regular content blocks.', 'supercharger' ),
			'default' => false,
			'tab'     => 'design',
		),
		'design_preset_end'       => array(
			'type' => 'fieldset_end',
			'tab'  => 'design',
		),

		// Settings tab - AI Badge Settings section.
		'settings_ai_badge_start' => array(
			'type'  => 'fieldset_start',
			'title' => __( 'AI Badge Settings', 'supercharger' ),
			'tab'   => 'design',
		),
		'show_ai_badge'           => array(
			'type'    => 'switch',
			'title'   => __( 'Show AI Badge', 'supercharger' ),
			'help'    => __( 'Display AI-generated content indicator', 'supercharger' ),
			'default' => false,
			'tab'     => 'design',
		),
		'ai_badge_text'           => array(
			'type'              => 'text',
			'title'             => __( 'AI Badge Text', 'supercharger' ),
			'help'              => __( 'Leave blank to display only badge icon', 'supercharger' ),
			'default'           => __( 'AI-generated', 'supercharger' ),
			'conditional_logic' => array(
				array(
					'setting'  => 'show_ai_badge',
					'operator' => '!=',
					'value'    => false,
				),
			),
			'tab'               => 'design',
		),
		'settings_i_badge_end'    => array(
			'type' => 'fieldset_end',
			'tab'  => 'design',
		),

		// Design tab - Typography section.
		'design_typography_start' => array(
			'type'              => 'fieldset_start',
			'title'             => __( 'Typography', 'supercharger' ),
			'help'              => __( 'Configure fonts and text sizes', 'supercharger' ),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'attributes'        => array(
				'collapsible'      => true,
				'defaultCollapsed' => true,
			),
			'tab'               => 'design',
		),
		'quote_typography'        => array(
			'type'              => 'typography',
			'title'             => __( 'Quote Text', 'supercharger' ),
			'help'              => __( 'Typography for the pull quote text', 'supercharger' ),
			'default'           => array(),
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output_all'        => array(
				'selector' => '{{module_selector}} .ai-quote-puller__text',
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'design_typography_end'   => array(
			'type'              => 'fieldset_end',
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),

		// Design tab - Colors section.
		'design_colors_start'     => array(
			'type'              => 'fieldset_start',
			'title'             => __( 'Colors', 'supercharger' ),
			'help'              => __( 'Customize color scheme', 'supercharger' ),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'attributes'        => array(
				'collapsible'      => true,
				'defaultCollapsed' => true,
			),
			'tab'               => 'design',
		),
		'background_color'        => array(
			'type'              => 'color',
			'title'             => __( 'Background Color', 'supercharger' ),
			'help'              => __( 'Background color for the quote block', 'supercharger' ),
			'default'           => '#f8fafc',
			'default_dark'      => '#222',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-quote-bg',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'text_color'              => array(
			'type'              => 'color',
			'title'             => __( 'Text Color', 'supercharger' ),
			'help'              => __( 'Color for the quote text', 'supercharger' ),
			'default'           => '#000',
			'default_dark'      => '#fff',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-quote-text-color',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'icon_color_start'        => array(
			'type'              => 'color',
			'title'             => __( 'Icon Gradient Start', 'supercharger' ),
			'help'              => __( 'Starting color for the icon gradient', 'supercharger' ),
			'default'           => '#6c79ff',
			'default_dark'      => '#6c79ff',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-quote-icon-color-start',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'icon_color_end'          => array(
			'type'              => 'color',
			'title'             => __( 'Icon Gradient End', 'supercharger' ),
			'help'              => __( 'Ending color for the icon gradient', 'supercharger' ),
			'default'           => '#efa2ff',
			'default_dark'      => '#efa2ff',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-quote-icon-color-end',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'design_colors_end'       => array(
			'type'              => 'fieldset_end',
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),

		// Design tab - Spacing section.
		'design_spacing_start'    => array(
			'type'              => 'fieldset_start',
			'title'             => __( 'Spacing & Layout', 'supercharger' ),
			'help'              => __( 'Adjust spacing and padding', 'supercharger' ),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'attributes'        => array(
				'collapsible'      => true,
				'defaultCollapsed' => true,
			),
			'tab'               => 'design',
		),
		'widget_margin_block'     => array(
			'type'              => 'dimension',
			'title'             => __( 'Vertical Margin', 'supercharger' ),
			'help'              => __( 'Adjust the top and bottom margins of the widget container', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '2.5rem',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-quote-margin',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'container_padding'       => array(
			'type'              => 'dimension',
			'title'             => __( 'Padding', 'supercharger' ),
			'help'              => __( 'Adjust the inner padding of the quote block', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '2.5rem',
			'attributes'        => array(
				'allow_shorthand' => true,
				'allow_global'    => true,
				'global_default'  => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}} .ai-quote-puller__inner',
					'variable' => '--sc-quote-padding',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'container_max_width'     => array(
			'type'              => 'dimension',
			'title'             => __( 'Content Max Width', 'supercharger' ),
			'help'              => __( 'Set the maximum width of the widget content', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '100%',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-quote-max-width',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'container_gap'           => array(
			'type'              => 'dimension',
			'title'             => __( 'Container Gap', 'supercharger' ),
			'help'              => __( 'Set the gap between icon and the quote', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '1rem',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-quote-icon-gap',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'design_spacing_end'      => array(
			'type'              => 'fieldset_end',
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),

		// Design tab - Borders & Effects section.
		'design_visual_start'     => array(
			'type'              => 'fieldset_start',
			'title'             => __( 'Borders & Effects', 'supercharger' ),
			'help'              => __( 'Configure borders and visual effects', 'supercharger' ),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'attributes'        => array(
				'collapsible'      => true,
				'defaultCollapsed' => true,
			),
			'tab'               => 'design',
		),
		'enable_widget_border'    => array(
			'type'              => 'switch',
			'title'             => __( 'Enable Widget Border', 'supercharger' ),
			'default'           => false,
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'outline',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'embedded',
				),
			),
			'tab'               => 'design',
		),
		'border_width'            => array(
			'type'              => 'dimension',
			'title'             => __( 'Border Width', 'supercharger' ),
			'help'              => __( 'Border width for the widget container', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '0px',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-quote-border-width',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'outline',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'embedded',
				),
				array(
					'setting'  => 'enable_widget_border',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'design',
		),
		'border_color'            => array(
			'type'              => 'color',
			'title'             => __( 'Border Color', 'supercharger' ),
			'help'              => __( 'Border color for the widget container', 'supercharger' ),
			'default'           => 'transparent',
			'default_dark'      => 'transparent',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-quote-border-color',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'embedded',
				),
				array(
					'setting'  => 'enable_widget_border',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'design',
		),
		'border_radius'           => array(
			'type'              => 'dimension',
			'title'             => __( 'Border Radius', 'supercharger' ),
			'help'              => __( 'Corner roundness for the quote block', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-quote-border-radius',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'shadow_section_divider'  => array(
			'type'              => 'divider',
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'outline',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'flat',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'embedded',
				),
			),
			'tab'               => 'design',
		),
		'enable_widget_shadow'    => array(
			'type'              => 'switch',
			'title'             => __( 'Enable Widget Shadow', 'supercharger' ),
			'default'           => false,
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'outline',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'flat',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'embedded',
				),
			),
			'tab'               => 'design',
		),
		'shadow_color'            => array(
			'type'              => 'color',
			'title'             => __( 'Shadow Color', 'supercharger' ),
			'help'              => __( 'Shadow color for the widget container', 'supercharger' ),
			'default'           => '',
			'default_dark'      => '',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-quote-shadow-color',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'outline',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'flat',
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'embedded',
				),
				array(
					'setting'  => 'enable_widget_shadow',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'design',
		),
		'design_visual_end'       => array(
			'type'              => 'fieldset_end',
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),

		'documentation_content'   => array(
			'type'          => 'markdown',
			'markdown_file' => 'documentation.md',
			'tab'           => 'documentation',
		),
		'integration_content'     => array(
			'type'          => 'markdown',
			'markdown_file' => 'integration.md',
			'tab'           => 'integration',
		),
	),
);
