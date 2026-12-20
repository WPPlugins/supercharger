<?php
/**
 * Interface configuration for AI Recommendations module
 *
 * This file defines the settings fields and tabs for the module interface.
 * It will be automatically loaded by the Universal Settings Manager.
 *
 * @package Supercharger\Modules\AiRecommendations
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
		'module_stats'               => array(
			'type' => 'module_stats',
			'tab'  => 'welcome',
		),
		'welcome_title'              => array(
			'type'  => 'title',
			'title' => __( 'Utilities', 'supercharger' ),
			'tab'   => 'welcome',
		),
		'welcome_utils'              => array(
			'type'             => 'utilities',
			'utilities_config' => array( 'indexing' ),
			'tab'              => 'welcome',
		),

		// Settings tab - General section.
		'settings_general_start'     => array(
			'type'  => 'fieldset_start',
			'title' => __( 'General Settings', 'supercharger' ),
			'tab'   => 'settings',
		),
		'enable_auto_insert'         => array(
			'type'    => 'switch',
			'title'   => __( 'Auto-Insert Recommendations', 'supercharger' ),
			'help'    => __( 'Automatically insert recommendations into post content', 'supercharger' ),
			'default' => true,
			'tab'     => 'settings',
		),
		'post_types'                 => array(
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
		'auto_insert_position'       => array(
			'type'              => 'select',
			'title'             => __( 'Auto-Insert Position', 'supercharger' ),
			'help'              => __( 'Where to insert recommendations in content', 'supercharger' ),
			'default'           => 'after_content',
			'choices'           => array(
				'before_content' => __( 'Before Content', 'supercharger' ),
				'after_content'  => __( 'After Content', 'supercharger' ),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'enable_auto_insert',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'settings',
		),
		'settings_general_end'       => array(
			'type' => 'fieldset_end',
			'tab'  => 'settings',
		),

		// Settings tab - Performance section.
		'settings_performance_start' => array(
			'type'  => 'fieldset_start',
			'title' => __( 'Performance Settings', 'supercharger' ),
			'tab'   => 'settings',
		),
		'cache_recommendations'      => array(
			'type'    => 'switch',
			'title'   => __( 'Enable Caching', 'supercharger' ),
			'help'    => __( 'Cache recommendations to improve performance', 'supercharger' ),
			'default' => false,
			'tab'     => 'settings',
		),
		'cache_duration'             => array(
			'type'              => 'number',
			'title'             => __( 'Cache Duration (minutes)', 'supercharger' ),
			'help'              => __( 'How long to cache recommendations before refreshing', 'supercharger' ),
			'default'           => 60,
			'attributes'        => array(
				'min'  => 5,
				'max'  => 1440,
				'step' => 5,
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'cache_recommendations',
					'operator' => '==',
					'value'    => true,
				),
			),
			'sanitize_callback' => 'absint',
			'tab'               => 'settings',
		),
		'settings_performance_end'   => array(
			'type' => 'fieldset_end',
			'tab'  => 'settings',
		),

		// Settings tab - Filter section.
		'settings_filter_start'      => array(
			'type'  => 'fieldset_start',
			'title' => __( 'Filter Settings', 'supercharger' ),
			'tab'   => 'settings',
		),
		'min_similarity_threshold'   => array(
			'type'              => 'range',
			'title'             => __( 'Minimum Similarity Threshold', 'supercharger' ),
			'help'              => __( 'Minimum similarity score (0.0 to 1.0). Lower values show more recommendations but with lower relevance.', 'supercharger' ),
			'default'           => 0.25,
			'attributes'        => array(
				'min'  => 0.0,
				'max'  => 1.0,
				'step' => 0.05,
			),
			'sanitize_callback' => 'floatval',
			'tab'               => 'settings',
		),
		'exclude_terms'              => array(
			'type'              => 'text',
			'title'             => __( 'Exclude Terms', 'supercharger' ),
			'help'              => __( 'Comma-separated term IDs to exclude from recommendations (works with any taxonomy)', 'supercharger' ),
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
			'tab'               => 'settings',
		),
		'avoid_duplicate_posts'      => array(
			'type'    => 'switch',
			'title'   => __( 'Avoid Duplicate Posts', 'supercharger' ),
			'help'    => __( 'Prevent showing posts that were already displayed by other modules on the current page', 'supercharger' ),
			'default' => false,
			'tab'     => 'settings',
		),
		'exclude_posts'              => array(
			'type'              => 'text',
			'title'             => __( 'Exclude Posts', 'supercharger' ),
			'help'              => __( 'Comma-separated post IDs to exclude from recommendations', 'supercharger' ),
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
			'tab'               => 'settings',
		),
		'results_offset'             => array(
			'type'              => 'number',
			'title'             => __( 'Results Offset', 'supercharger' ),
			'help'              => __( 'Skip the first N results (useful for pagination or variety)', 'supercharger' ),
			'default'           => 0,
			'attributes'        => array(
				'min'  => 0,
				'max'  => 100,
				'step' => 1,
			),
			'sanitize_callback' => 'absint',
			'tab'               => 'settings',
		),
		'filter_by_time_frame'       => array(
			'type'              => 'text',
			'title'             => __( 'Filter by Time Frame', 'supercharger' ),
			'help'              => __( 'Show only posts from a specific time period. Examples: "2 months", "14 days", "1 year"', 'supercharger' ),
			'default'           => '',
			'placeholder'       => __( 'e.g., 2 months', 'supercharger' ),
			'sanitize_callback' => 'sanitize_text_field',
			'tab'               => 'settings',
		),
		'settings_filter_end'        => array(
			'type' => 'fieldset_end',
			'tab'  => 'settings',
		),

		// Design tab - Style Preset section.
		'design_preset_start'        => array(
			'type'  => 'fieldset_start',
			'title' => __( 'Style', 'supercharger' ),
			'tab'   => 'design',
		),
		'style_preset'               => supercharger_get_style_preset_field(),
		'dark_mode'                  => supercharger_get_dark_mode_field(),
		'enable_alignwide'           => array(
			'type'    => 'switch',
			'title'   => __( 'Enable Wide Alignment', 'supercharger' ),
			'help'    => __( 'Allows widget to appear wider than regular content blocks.', 'supercharger' ),
			'default' => false,
			'tab'     => 'design',
		),
		'design_preset_end'          => array(
			'type' => 'fieldset_end',
			'tab'  => 'design',
		),

		// Design tab - Display section.
		'settings_display_start'     => array(
			'type'  => 'fieldset_start',
			'title' => __( 'Display Settings', 'supercharger' ),
			'tab'   => 'design',
		),
		'widget_title'               => array(
			'type'    => 'text',
			'title'   => __( 'Widget Title', 'supercharger' ),
			'help'    => __( 'Title displayed above recommendations', 'supercharger' ),
			'default' => __( 'Related Posts', 'supercharger' ),
			'tab'     => 'design',
		),
		'widget_title_tag'           => array(
			'type'              => 'select',
			'title'             => __( 'Widget Title Tag', 'supercharger' ),
			'help'              => __( 'Select the HTML tag used for the widget heading. Choose a heading level that fits your page structure.', 'supercharger' ),
			'default'           => 'h2',
			'choices'           => array(
				'h2'  => __( 'H2', 'supercharger' ),
				'h3'  => __( 'H3', 'supercharger' ),
				'h4'  => __( 'H4', 'supercharger' ),
				'h5'  => __( 'H5', 'supercharger' ),
				'h6'  => __( 'H6', 'supercharger' ),
				'div' => __( 'div', 'supercharger' ),
				'p'   => __( 'p', 'supercharger' ),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'widget_title',
					'operator' => '!=',
					'value'    => '',
				),
			),
			'tab'               => 'design',
		),
		'default_limit'              => array(
			'type'              => 'number',
			'title'             => __( 'Number of Recommendations', 'supercharger' ),
			'help'              => __( 'How many recommendations to show (3-6 recommended)', 'supercharger' ),
			'default'           => 2,
			'attributes'        => array(
				'min'  => 1,
				'max'  => 20,
				'step' => 1,
			),
			'validation'        => array(
				'required' => true,
				'min'      => 1,
				'max'      => 20,
			),
			'sanitize_callback' => 'absint',
			'tab'               => 'design',
		),
		'default_layout'             => array(
			'type'    => 'select',
			'title'   => __( 'Layout Style', 'supercharger' ),
			'help'    => __( 'How to display recommendations', 'supercharger' ),
			'default' => 'list',
			'choices' => array(
				'list' => __( 'List Layout', 'supercharger' ),
				'grid' => __( 'Grid Layout', 'supercharger' ),
			),
			'tab'     => 'design',
		),
		'show_thumbnail'             => array(
			'type'    => 'switch',
			'title'   => __( 'Show Thumbnail', 'supercharger' ),
			'help'    => __( 'Display post thumbnails in recommendations', 'supercharger' ),
			'default' => true,
			'tab'     => 'design',
		),
		'thumbnail_orientation'      => array(
			'type'              => 'select',
			'title'             => __( 'Thumbnail Orientation', 'supercharger' ),
			'help'              => __( 'Select the orientation of post thumbnails', 'supercharger' ),
			'default'           => '16/9',
			'choices'           => array(
				'1/1'  => __( 'Square', 'supercharger' ),
				'4/3'  => __( 'Landscape 4:3', 'supercharger' ),
				'3/2'  => __( 'Landscape 3:2', 'supercharger' ),
				'16/9' => __( 'Landscape 16:9', 'supercharger' ),
				'21/9' => __( 'Landscape 21:9', 'supercharger' ),
				'3/4'  => __( 'Portrait 3:4', 'supercharger' ),
				'2/3'  => __( 'Portrait 2:3', 'supercharger' ),
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-rec-thumbnail-ratio',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'show_thumbnail',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'design',
		),
		'thumbnail_size'             => array(
			'type'              => 'select',
			'title'             => __( 'Thumbnail Size', 'supercharger' ),
			'help'              => __( 'Select the size of post thumbnails', 'supercharger' ),
			'default'           => 'medium',
			'choices'           => array(
				'thumbnail'    => __( 'Thumbnail (150px)', 'supercharger' ),
				'medium'       => __( 'Medium (300px)', 'supercharger' ),
				'medium_large' => __( 'Medium Large (768px)', 'supercharger' ),
				'large'        => __( 'Large (1024px)', 'supercharger' ),
				'full'         => __( 'Full Size', 'supercharger' ),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'show_thumbnail',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'design',
		),
		'show_date'                  => array(
			'type'    => 'switch',
			'title'   => __( 'Show Date', 'supercharger' ),
			'help'    => __( 'Display post date in recommendations', 'supercharger' ),
			'default' => true,
			'tab'     => 'design',
		),
		'date_type'                  => array(
			'type'              => 'select',
			'title'             => __( 'Date Type', 'supercharger' ),
			'help'              => __( 'Choose which date to display', 'supercharger' ),
			'default'           => 'published',
			'choices'           => array(
				'published' => __( 'Publication Date', 'supercharger' ),
				'modified'  => __( 'Last Modified Date', 'supercharger' ),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'show_date',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'design',
		),
		'date_format'                => array(
			'type'              => 'select',
			'title'             => __( 'Date Format', 'supercharger' ),
			'help'              => __( 'Choose how to display the date', 'supercharger' ),
			'default'           => 'default',
			'choices'           => array(
				'default'  => __( 'WordPress Default', 'supercharger' ),
				'relative' => __( 'Relative (e.g., 2 days ago)', 'supercharger' ),
				'short'    => __( 'Short (e.g., Jan 15)', 'supercharger' ),
				'long'     => __( 'Long (e.g., January 15, 2024)', 'supercharger' ),
				'numeric'  => __( 'Numeric (e.g., 01/15/2024)', 'supercharger' ),
				'custom'   => __( 'Custom Format', 'supercharger' ),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'show_date',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'design',
		),
		'date_format_custom'         => array(
			'type'              => 'text',
			'title'             => __( 'Custom Date Format', 'supercharger' ),
			'help'              => sprintf(
				/* translators: %s: link to PHP date format documentation */
				__( 'Enter a custom PHP date format. <a href="%s" target="_blank">See format reference</a>', 'supercharger' ),
				'https://www.php.net/manual/en/datetime.format.php'
			),
			'default'           => 'F j, Y',
			'attributes'        => array(
				'placeholder' => 'F j, Y',
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'show_date',
					'operator' => '==',
					'value'    => true,
				),
				array(
					'setting'  => 'date_format',
					'operator' => '==',
					'value'    => 'custom',
				),
			),
			'sanitize_callback' => 'sanitize_text_field',
			'tab'               => 'design',
		),
		'show_similarity_score'      => array(
			'type'    => 'switch',
			'title'   => __( 'Show Similarity Score', 'supercharger' ),
			'help'    => __( 'Display similarity percentage for each recommendation', 'supercharger' ),
			'default' => true,
			'tab'     => 'design',
		),
		'show_excerpt'               => array(
			'type'    => 'switch',
			'title'   => __( 'Show Excerpts', 'supercharger' ),
			'help'    => __( 'Display post excerpts in recommendations', 'supercharger' ),
			'default' => true,
			'tab'     => 'design',
		),
		'excerpt_length'             => array(
			'type'              => 'number',
			'title'             => __( 'Excerpt Length (words)', 'supercharger' ),
			'help'              => __( 'Maximum number of words in excerpt', 'supercharger' ),
			'default'           => 25,
			'attributes'        => array(
				'min'  => 10,
				'max'  => 100,
				'step' => 5,
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'show_excerpt',
					'operator' => '==',
					'value'    => true,
				),
			),
			'sanitize_callback' => 'absint',
			'tab'               => 'design',
		),
		'meta_fields'                => array(
			'type'              => 'checkboxes',
			'title'             => __( 'Additional Meta Fields', 'supercharger' ),
			'help'              => __( 'Select which additional meta information to display for each recommendation', 'supercharger' ),
			'default'           => array(),
			'choices'           => array(
				'author'        => __( 'Author', 'supercharger' ),
				'categories'    => __( 'Categories', 'supercharger' ),
				'tags'          => __( 'Tags', 'supercharger' ),
				'comment_count' => __( 'Comment Count', 'supercharger' ),
				'reading_time'  => __( 'Reading Time', 'supercharger' ),
			),
			'sanitize_callback' => function ( $value ) {
				if ( ! is_array( $value ) ) {
					return array();
				}
				$allowed = array( 'author', 'categories', 'tags', 'comment_count', 'reading_time' );
				return array_values( array_intersect( $value, $allowed ) );
			},
			'tab'               => 'design',
		),
		'design_display_end'         => array(
			'type' => 'fieldset_end',
			'tab'  => 'design',
		),

		// Settings tab - AI Badge Settings section.
		'settings_ai_badge_start'    => array(
			'type'  => 'fieldset_start',
			'title' => __( 'AI Badge Settings', 'supercharger' ),
			'tab'   => 'design',
		),
		'show_ai_badge'              => array(
			'type'    => 'switch',
			'title'   => __( 'Show AI Badge', 'supercharger' ),
			'help'    => __( 'Display AI-generated content indicator', 'supercharger' ),
			'default' => false,
			'tab'     => 'design',
		),
		'ai_badge_type'              => array(
			'type'              => 'select',
			'title'             => __( 'AI Badge', 'supercharger' ),
			'help'              => __( 'Display AI-generated content indicator', 'supercharger' ),
			'default'           => 'outside',
			'choices'           => array(
				'outside' => __( 'Badge', 'supercharger' ),
				'inside'  => __( 'Label', 'supercharger' ),
				'header'  => __( 'Header', 'supercharger' ),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'show_ai_badge',
					'operator' => '!=',
					'value'    => false,
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'embedded',
				),
			),
			'tab'               => 'design',
		),
		'ai_badge_type_embedded'     => array(
			'type'              => 'select',
			'title'             => __( 'AI Badge', 'supercharger' ),
			'help'              => __( 'Display AI-generated content indicator', 'supercharger' ),
			'default'           => 'header',
			'choices'           => array(
				'inside' => __( 'Label', 'supercharger' ),
				'header' => __( 'Header', 'supercharger' ),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'show_ai_badge',
					'operator' => '!=',
					'value'    => false,
				),
				array(
					'setting'  => 'style_preset',
					'operator' => '==',
					'value'    => 'embedded',
				),
			),
			'tab'               => 'design',
		),
		'ai_badge_text'              => array(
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
		'settings_i_badge_end'       => array(
			'type' => 'fieldset_end',
			'tab'  => 'design',
		),

		// Design tab - Typography section.
		'design_typography_start'    => array(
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
		'heading_typography'         => array(
			'type'              => 'typography',
			'title'             => __( 'Widget Heading', 'supercharger' ),
			'help'              => __( 'Typography for the main widget heading', 'supercharger' ),
			'default'           => array(),
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output_all'        => array(
				'selector' => '{{module_selector}} .ai-recommendations__heading',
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
		'title_typography'           => array(
			'type'              => 'typography',
			'title'             => __( 'Post Title', 'supercharger' ),
			'help'              => __( 'Typography for recommendation post titles', 'supercharger' ),
			'default'           => array(),
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output_all'        => array(
				'selector' => '{{module_selector}} .ai-recommendations__title',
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
		'excerpt_typography'         => array(
			'type'              => 'typography',
			'title'             => __( 'Post Excerpt', 'supercharger' ),
			'help'              => __( 'Typography for recommendation post excerpts', 'supercharger' ),
			'default'           => array(),
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output_all'        => array(
				'selector' => '{{module_selector}} .ai-recommendations__excerpt',
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
				array(
					'setting'  => 'show_excerpt',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'design',
		),
		'design_typography_end'      => array(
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
		'design_colors_start'        => array(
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
		'background_color'           => array(
			'type'              => 'color',
			'title'             => __( 'Background Color', 'supercharger' ),
			'help'              => __( 'Background color for the widget container', 'supercharger' ),
			'default'           => '#f8fafc',
			'default_dark'      => '#222',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-rec-bg',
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
		'heading_color'              => array(
			'type'              => 'color',
			'title'             => __( 'Widget Heading Color', 'supercharger' ),
			'help'              => __( 'Color for the main widget heading', 'supercharger' ),
			'default'           => '#000',
			'default_dark'      => '#fff',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-rec-heading-color',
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
		'title_color_divider'        => array(
			'type'              => 'divider',
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'title_color'                => array(
			'type'              => 'color',
			'title'             => __( 'Post Title Color', 'supercharger' ),
			'help'              => __( 'Color for recommendation post titles', 'supercharger' ),
			'default'           => '#000',
			'default_dark'      => '#fff',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-rec-title-color',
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
		'title_hover_color'          => array(
			'type'              => 'color',
			'title'             => __( 'Link Hover Color', 'supercharger' ),
			'help'              => __( 'Color for links on hover', 'supercharger' ),
			'default'           => '#5338ff',
			'default_dark'      => '#5338ff',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-rec-title-hover-color',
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
		'excerpt_color'              => array(
			'type'              => 'color',
			'title'             => __( 'Excerpt Color', 'supercharger' ),
			'help'              => __( 'Color for card descriptions', 'supercharger' ),
			'default'           => '#5c5c5c',
			'default_dark'      => '#cbcbcb',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-rec-text-color',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
				array(
					'setting'  => 'show_excerpt',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'design',
		),
		'card_background_divider'    => array(
			'type'              => 'divider',
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'card_background'            => array(
			'type'              => 'color',
			'title'             => __( 'Card Background', 'supercharger' ),
			'help'              => __( 'Background color for recommendation cards', 'supercharger' ),
			'default'           => '#ffffff',
			'default_dark'      => '#222',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-rec-card-bg',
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
		'design_colors_end'          => array(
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
		'design_spacing_start'       => array(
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
		'widget_margin_block'        => array(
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
					'variable' => '--sc-rec-margin',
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
		'container_padding'          => array(
			'type'              => 'dimension',
			'title'             => __( 'Padding', 'supercharger' ),
			'help'              => __( 'Adjust the inner padding of the widget container', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '1rem',
			'attributes'        => array(
				'allow_shorthand' => true,
				'allow_global'    => true,
				'global_default'  => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}} .ai-recommendations__inner',
					'variable' => '--sc-rec-padding',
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
		'container_max_width'        => array(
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
					'variable' => '--sc-rec-max-width',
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
		'container_gap'              => array(
			'type'              => 'dimension',
			'title'             => __( 'Container Gap', 'supercharger' ),
			'help'              => __( 'Set the gap between heading and content', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '1rem',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-rec-gap',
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
		'item_gap_divider'           => array(
			'type'              => 'divider',
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'item_gap'                   => array(
			'type'              => 'dimension',
			'title'             => __( 'Item Gap', 'supercharger' ),
			'help'              => __( 'Gap between recommendation items', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '0.75rem',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-rec-item-gap',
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
		'card_padding'               => array(
			'type'              => 'dimension',
			'title'             => __( 'Card Padding', 'supercharger' ),
			'help'              => __( 'Inner padding for each card', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '0',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-rec-card-padding',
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
		'design_spacing_end'         => array(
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

		// Design tab - Meta Information section.
		'design_meta_start'          => array(
			'type'              => 'fieldset_start',
			'title'             => __( 'Meta Information', 'supercharger' ),
			'help'              => __( 'Customize appearance of post meta', 'supercharger' ),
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
		'meta_typography'            => array(
			'type'              => 'typography',
			'title'             => __( 'Meta Typography', 'supercharger' ),
			'help'              => __( 'Typography for recommendation post meta information', 'supercharger' ),
			'default'           => array(),
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output_all'        => array(
				'selector' => '{{module_selector}} .supercharger-post-meta__taxonomies, {{module_selector}} .supercharger-post-meta',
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
		'meta_color'                 => array(
			'type'              => 'color',
			'title'             => __( 'Meta Text Color', 'supercharger' ),
			'help'              => __( 'Color for meta information text', 'supercharger' ),
			'default'           => '#6a6a6ab',
			'default_dark'      => '#cbcbcb',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--supercharger-custom-post-meta-color',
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
		'meta_icon_color'            => array(
			'type'              => 'color',
			'title'             => __( 'Meta Icon Color', 'supercharger' ),
			'help'              => __( 'Color for meta icons (leave empty to inherit from text)', 'supercharger' ),
			'default'           => '',
			'default_dark'      => '',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--supercharger-custom-post-meta-icon-color',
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
		'meta_link_hover_color'      => array(
			'type'              => 'color',
			'title'             => __( 'Meta Link Hover Color', 'supercharger' ),
			'help'              => __( 'Color for meta links hover', 'supercharger' ),
			'default'           => '#5338ff',
			'default_dark'      => '#5338ff',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--supercharger-custom-post-meta-link-hover-color',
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
		'badge_background_color'     => array(
			'type'              => 'color',
			'title'             => __( 'Similarity Badge Background', 'supercharger' ),
			'help'              => __( 'Background color for similarity score badge', 'supercharger' ),
			'default'           => '#f3f2ff',
			'default_dark'      => '#3a3a3a',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--supercharger-custom-post-meta-badge-bg',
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
		'badge_color'                => array(
			'type'              => 'color',
			'title'             => __( 'Similarity Badge Text Color', 'supercharger' ),
			'help'              => __( 'Text color for similarity score badge', 'supercharger' ),
			'default'           => '#5338ff',
			'default_dark'      => '#cbcbcb',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--supercharger-custom-post-meta-badge-color',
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
		'design_meta_end'            => array(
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

		// Design tab - Borders & Shadows section.
		'design_visual_start'        => array(
			'type'              => 'fieldset_start',
			'title'             => __( 'Borders & Effects', 'supercharger' ),
			'help'              => __( 'Configure borders, shadows, effects', 'supercharger' ),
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
		'enable_widget_border'       => array(
			'type'              => 'switch',
			'title'             => __( 'Enable Widget Border', 'supercharger' ),
			'default'           => true,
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
		'border_width'               => array(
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
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-rec-border-width',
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
		'border_color'               => array(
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
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-rec-border-color',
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
		'border_radius'              => array(
			'type'              => 'dimension',
			'title'             => __( 'Border Radius', 'supercharger' ),
			'help'              => __( 'Corner roundness for the widget container', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '10px',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-rec-border-radius',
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
		'shadow_section_divider'     => array(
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
		'enable_widget_shadow'       => array(
			'type'              => 'switch',
			'title'             => __( 'Enable Widget Shadow', 'supercharger' ),
			'default'           => true,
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
		'shadow_color'               => array(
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
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-rec-shadow-color',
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
		'card_border_divider'        => array(
			'type'              => 'divider',
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
			),
			'tab'               => 'design',
		),
		'card_border_width'          => array(
			'type'              => 'dimension',
			'title'             => __( 'Card Border Width', 'supercharger' ),
			'help'              => __( 'Border width for the cards', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '1px',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-rec-card-border-width',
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
		'card_border_color'          => array(
			'type'              => 'color',
			'title'             => __( 'Card Border Color', 'supercharger' ),
			'help'              => __( 'Border color for the cards', 'supercharger' ),
			'default'           => '#d5d8ff',
			'default_dark'      => '#3f3f3f',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-rec-card-border-color',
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
		'card_border_radius'         => array(
			'type'              => 'dimension',
			'title'             => __( 'Card Border Radius', 'supercharger' ),
			'help'              => __( 'Corner roundness for cards', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '0px',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-custom-rec-card-border-radius',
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
		'thumbnail_radius'           => array(
			'type'              => 'dimension',
			'title'             => __( 'Thumbnail Border Radius', 'supercharger' ),
			'help'              => __( 'Corner roundness for thumbnails', 'supercharger' ),
			'default'           => '',
			'placeholder'       => '0.5rem',
			'attributes'        => array(
				'allow_global'   => true,
				'global_default' => true,
			),
			'output'            => array(
				array(
					'selector' => '{{module_selector}}',
					'variable' => '--sc-rec-thumb-radius',
				),
			),
			'conditional_logic' => array(
				array(
					'setting'  => 'style_preset',
					'operator' => '!=',
					'value'    => 'none',
				),
				array(
					'setting'  => 'show_thumbnail',
					'operator' => '==',
					'value'    => true,
				),
			),
			'tab'               => 'design',
		),
		'design_visual_end'          => array(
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
		'documentation_content'      => array(
			'type'          => 'markdown',
			'markdown_file' => 'documentation.md',
			'tab'           => 'documentation',
		),

		// Integration tab fields.
		'integration_content'        => array(
			'type'          => 'markdown',
			'markdown_file' => 'integration.md',
			'tab'           => 'integration',
		),
	),
);
