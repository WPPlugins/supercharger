<?php
/**
 * Interface configuration for AI Paragraph Highlights module
 *
 * @package Supercharger\Modules\AiParagraphHighlights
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
		'module_stats'              => array(
			'type' => 'module_stats',
			'tab'  => 'welcome',
		),
		'welcome_title'             => array(
			'type'  => 'title',
			'title' => __( 'Utilities', 'supercharger' ),
			'tab'   => 'welcome',
		),
		'welcome_utils'             => array(
			'type'             => 'utilities',
			'utilities_config' => array( 'generation' ),
			'tab'              => 'welcome',
		),

		// Settings tab - General section.
		'settings_general_start'    => array(
			'type'  => 'fieldset_start',
			'title' => __( 'General Settings', 'supercharger' ),
			'tab'   => 'settings',
		),
		'enable_auto_insert'        => array(
			'type'    => 'switch',
			'title'   => __( 'Auto-Apply Highlights', 'supercharger' ),
			'help'    => __( 'Automatically apply highlights to key paragraphs', 'supercharger' ),
			'default' => true,
			'tab'     => 'settings',
		),
		'post_types'                => array(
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
		'highlights_count'          => array(
			'type'              => 'number',
			'title'             => __( 'Number of Highlights', 'supercharger' ),
			'help'              => __( 'How many paragraphs to highlight (2-5 recommended)', 'supercharger' ),
			'default'           => 2,
			'attributes'        => array(
				'min'  => 1,
				'max'  => 10,
				'step' => 1,
			),
			'validation'        => array(
				'required' => true,
				'min'      => 1,
				'max'      => 10,
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'enable_auto_insert',
					'operator' => '==',
					'value'    => true,
				),
			),
			'hash_bind'         => true,
			'sanitize_callback' => 'absint',
			'tab'               => 'settings',
		),
		'settings_general_end'      => array(
			'type' => 'fieldset_end',
			'tab'  => 'settings',
		),

		// Design tab - Style Preset section.
		'design_preset_start'       => array(
			'type'  => 'fieldset_start',
			'title' => __( 'Style', 'supercharger' ),
			'tab'   => 'design',
		),
		'style_preset'              => supercharger_get_style_preset_field(),
		'dark_mode'                 => supercharger_get_dark_mode_field(),
		'enable_alignwide'          => array(
			'type'    => 'switch',
			'title'   => __( 'Enable Wide Alignment', 'supercharger' ),
			'help'    => __( 'Allows widget to appear wider than regular content blocks.', 'supercharger' ),
			'default' => false,
			'tab'     => 'design',
		),
		'design_preset_end'         => array(
			'type' => 'fieldset_end',
			'tab'  => 'design',
		),

		// Design tab - Typography section.
		'design_typography_start'   => array(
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
		'text_typography'           => array(
			'type'              => 'typography',
			'title'             => __( 'Highlight Text', 'supercharger' ),
			'help'              => __( 'Typography for highlighted paragraph text', 'supercharger' ),
			'default'           => array(),
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output_all'        => array(
				'selector' => '.ai-highlight',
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
		'design_typography_end'     => array(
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
		'design_colors_start'       => array(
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
		'background_color'          => array(
			'type'              => 'color',
			'title'             => __( 'Background Color', 'supercharger' ),
			'help'              => __( 'Background color for highlighted paragraphs', 'supercharger' ),
			'default'           => '#f6f6ff',
			'default_dark'      => '#3f3f3f',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '.ai-highlight',
					'variable' => '--sc-custom-highlight-bg',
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
		'text_color'                => array(
			'type'              => 'color',
			'title'             => __( 'Text Color', 'supercharger' ),
			'help'              => __( 'Text color for highlighted paragraphs', 'supercharger' ),
			'default'           => '#000',
			'default_dark'      => '#fff',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '.ai-highlight',
					'variable' => '--sc-custom-highlight-text-color',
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
		'design_colors_end'         => array(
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
		'design_spacing_start'      => array(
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
		'widget_margin_block'       => array(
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
					'selector' => '.ai-highlight',
					'variable' => '--sc-highlight-margin',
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
		'container_padding'         => array(
			'type'              => 'dimension',
			'title'             => __( 'Padding', 'supercharger' ),
			'help'              => __( 'Adjust the inner padding of the highlighted paragraphs', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '2.5rem',
			'attributes'        => array(
				'allow_shorthand' => true,
				'allow_global'    => true,
				'global_default'  => true,
			),
			'output'            => array(
				array(
					'selector' => '.ai-highlight',
					'variable' => '--sc-highlight-padding',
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
		'container_max_width'       => array(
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
					'selector' => '.ai-highlight',
					'variable' => '--sc-highlight-max-width',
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
		'design_spacing_end'        => array(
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
		'design_visual_start'       => array(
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
		'enable_widget_accent'      => array(
			'type'              => 'switch',
			'title'             => __( 'Enable Widget Accent', 'supercharger' ),
			'default'           => true,
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '==',
					'value'    => 'embedded',
				),
			),
			'tab'               => 'design',
		),
		'select_widget_border'      => array(
			'type'              => 'select',
			'title'             => __( 'Widget Border', 'supercharger' ),
			'default'           => 'accent',
			'choices'           => array(
				'accent' => __( 'Accent', 'supercharger' ),
				'border' => __( 'Border', 'supercharger' ),
				'none'   => __( 'None', 'supercharger' ),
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
			),
			'tab'               => 'design',
		),
		'border_width'              => array(
			'type'              => 'dimension',
			'title'             => __( 'Border Width', 'supercharger' ),
			'help'              => __( 'Border width for the widget container', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '1px',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '.ai-highlight',
					'variable' => '--sc-custom-highlight-border-width',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
				array(
					'setting'  => 'select_widget_border',
					'operator' => '==',
					'value'    => 'border',
				),
			),
			'tab'               => 'design',
		),
		'border_color'              => array(
			'type'              => 'color',
			'title'             => __( 'Border Color', 'supercharger' ),
			'help'              => __( 'Border color for the widget container', 'supercharger' ),
			'default'           => '#d5d8ff',
			'default_dark'      => '#3f3f3f',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '.ai-highlight',
					'variable' => '--sc-custom-highlight-border-color',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
				array(
					'setting'  => 'select_widget_border',
					'operator' => '==',
					'value'    => 'border',
				),
			),
			'tab'               => 'design',
		),
		'accent_border_width'       => array(
			'type'              => 'dimension',
			'title'             => __( 'Accent Width', 'supercharger' ),
			'help'              => __( 'Border width for the widget accent', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '2px',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '.ai-highlight',
					'variable' => '--sc-highlight-accent-border-width',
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
					'setting'  => 'select_widget_border',
					'operator' => '==',
					'value'    => 'accent',
				),
				array(
					'setting'  => 'enable_widget_accent',
					'operator' => '!=',
					'value'    => false,
				),
			),
			'tab'               => 'design',
		),
		'accent_border_color_start' => array(
			'type'              => 'color',
			'title'             => __( 'Accent Gradient Start', 'supercharger' ),
			'help'              => __( 'Starting color for the accent gradient border', 'supercharger' ),
			'default'           => '#6c79ff',
			'default_dark'      => '#efa2ff',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '.ai-highlight',
					'variable' => '--sc-custom-highlight-border-gradient-start',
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
					'setting'  => 'select_widget_border',
					'operator' => '==',
					'value'    => 'accent',
				),
				array(
					'setting'  => 'enable_widget_accent',
					'operator' => '!=',
					'value'    => false,
				),
			),
			'tab'               => 'design',
		),
		'accent_border_color_end'   => array(
			'type'              => 'color',
			'title'             => __( 'Accent Gradient End', 'supercharger' ),
			'help'              => __( 'Ending color for the accent gradient border', 'supercharger' ),
			'default'           => '#6c79ff',
			'default_dark'      => '#efa2ff',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '.ai-highlight',
					'variable' => '--sc-custom-highlight-border-gradient-end',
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
					'setting'  => 'select_widget_border',
					'operator' => '==',
					'value'    => 'accent',
				),
				array(
					'setting'  => 'enable_widget_accent',
					'operator' => '!=',
					'value'    => false,
				),
			),
			'tab'               => 'design',
		),
		'border_radius'             => array(
			'type'              => 'dimension',
			'title'             => __( 'Border Radius', 'supercharger' ),
			'help'              => __( 'Corner roundness for the widget container', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '0 0.625rem 0.625rem 0',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '.ai-highlight',
					'variable' => '--sc-custom-highlight-border-radius',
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
		'shadow_section_divider'    => array(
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
		'enable_widget_shadow'      => array(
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
		'shadow_color'              => array(
			'type'              => 'color',
			'title'             => __( 'Shadow Color', 'supercharger' ),
			'help'              => __( 'Shadow color for the widget container', 'supercharger' ),
			'default'           => '#12008212',
			'default_dark'      => '#00000024',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '.ai-highlight',
					'variable' => '--sc-custom-highlight-shadow-color',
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
		'design_visual_end'         => array(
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

		// Documentation tab fields.
		'documentation_content'     => array(
			'type'          => 'markdown',
			'markdown_file' => 'documentation.md',
			'tab'           => 'documentation',
		),

		// Integration tab fields.
		'integration_content'       => array(
			'type'          => 'markdown',
			'markdown_file' => 'integration.md',
			'tab'           => 'integration',
		),
	),
);
