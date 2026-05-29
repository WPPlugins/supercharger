<?php
/**
 * AI Recommendations Widget Template
 *
 * This template displays the recommendations widget using module-specific BEM classes.
 * Can be overridden by copying it to: wp-content/themes/your-theme/supercharger/recommendations/widget-template.php
 *
 * @package Supercharger\Modules\AiRecommendations
 * @var array $context Module context.
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Render the widget in an isolated function scope: the template is
// included from a render method, so wrapping the body in a closure
// keeps its working variables out of the global namespace and lets
// static analysis see them as locals rather than plugin globals.
( static function ( array $context ): void {

	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

	global $post;

	$settings        = $context['settings'] ?? array();
	$design          = $context['design'] ?? array();
	$recommendations = $context['recommendations'] ?? array();
	$meta_fields     = $design['meta_fields'] ?? array();

	if ( empty( $recommendations ) ) {
		return;
	}

	$widget_class = 'supercharger-module ai-recommendations ' . esc_attr( $context['class'] ?? '' );
	if ( ! empty( $design['enable_alignwide'] ) ) {
		$widget_class .= ' alignwide';
	}

	$widget_title_tag = 'h2';
	if ( ! empty( $design['widget_title_tag'] ) ) {
		$widget_title_tag = $design['widget_title_tag'];
	}
	?>

	<div class="<?php echo esc_attr( $widget_class ); ?>" <?php echo wp_kses_data( $context['attrs'] ?? '' ); ?>>
		<div class="ai-recommendations__inner">

			<?php
			if (
				! empty( $design['widget_title'] ) ||
				( $design['show_ai_badge'] && 'embedded' !== $design['style_preset'] && 'header' === $design['ai_badge_type'] ) ||
				( $design['show_ai_badge'] && 'embedded' === $design['style_preset'] && 'header' === $design['ai_badge_type_embedded'] )
			) {
				?>
				<div class="ai-recommendations__header">
					<?php	if ( ! empty( $design['widget_title'] ) ) { ?>
						<<?php echo esc_attr( $widget_title_tag ); ?> class="ai-recommendations__heading">
							<?php echo esc_html( $design['widget_title'] ?? '' ); ?>
						</<?php echo esc_attr( $widget_title_tag ); ?>>
					<?php } ?>

					<?php
					if (
						( $design['show_ai_badge'] && 'embedded' !== $design['style_preset'] && 'header' === $design['ai_badge_type'] ) ||
						( $design['show_ai_badge'] && 'embedded' === $design['style_preset'] && 'header' === $design['ai_badge_type_embedded'] )
					) {
						?>
						<?php supercharger_render_ai_generated_badge( $design ); ?>
					<?php } ?>
				</div>
			<?php } ?>

			<div class="ai-recommendations__<?php echo esc_attr( ! empty( $design['default_layout'] ) ? $design['default_layout'] : 'list' ); ?>">
				<?php
				foreach ( $recommendations as $recommendation ) {
					if ( ! isset( $recommendation['post_id'] ) || ! $recommendation['post_id'] ) {
						continue;
					}

					$post = get_post( $recommendation['post_id'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

					setup_postdata( $post );
					?>

					<div class="ai-recommendations__item">

						<?php if ( $design['show_thumbnail'] && has_post_thumbnail() ) { ?>
							<a href="<?php the_permalink(); ?>"
								class="ai-recommendations__thumbnail"
								aria-hidden="true"
								tabindex="-1">
								<?php the_post_thumbnail( $design['thumbnail_size'] ?? 'medium' ); ?>
							</a>
						<?php } ?>

						<div class="ai-recommendations__content">
							<h3 class="ai-recommendations__title">
								<a href="<?php the_permalink(); ?>" class="ai-recommendations__link">
									<?php the_title(); ?>
								</a>
							</h3>

							<?php
							$excerpt = supercharger_get_safe_excerpt( $post, $design['excerpt_length'] );
							if ( $design['show_excerpt'] && $excerpt ) {
								?>
								<span class="ai-recommendations__excerpt">
									<?php echo esc_html( $excerpt ); ?>
								</span>
							<?php } ?>

							<?php
							// Check if we have any meta to display.
							$has_taxonomies = in_array( 'categories', $meta_fields, true ) || in_array( 'tags', $meta_fields, true );

							if ( $has_taxonomies ) {
								?>
								<div class="supercharger-post-meta__taxonomies">
									<?php
									if ( in_array( 'categories', $meta_fields, true ) ) {
										supercharger_render_meta_categories();
									}
									if ( in_array( 'tags', $meta_fields, true ) ) {
										supercharger_render_meta_tags();
									}
									?>
								</div>
							<?php } ?>

							<?php
							// Check if this item has any meta to show.
							$item_has_meta = $design['show_similarity_score']
							|| $design['show_date']
							|| in_array( 'author', $meta_fields, true )
							|| in_array( 'comment_count', $meta_fields, true )
							|| in_array( 'reading_time', $meta_fields, true );

							if ( $item_has_meta ) {
								?>
								<div class="supercharger-post-meta">
									<?php
									if ( $design['show_similarity_score'] ) {
										supercharger_render_similarity_badge(
											$recommendation['similarity'] ?? 0,
											array( 'style' => 'default' )
										);
									}

									if ( $design['show_date'] ) {
										supercharger_render_meta_date_time(
											null,
											array(
												'date_type'   => $design['date_type'],
												'date_format' => $design['date_format'],
												'custom_format' => $design['date_format_custom'],
											)
										);
									}

									if ( in_array( 'author', $meta_fields, true ) ) {
										supercharger_render_meta_author();
									}

									if ( in_array( 'comment_count', $meta_fields, true ) ) {
										supercharger_render_meta_comments();
									}

									if ( in_array( 'reading_time', $meta_fields, true ) ) {
										supercharger_render_meta_reading_time();
									}
									?>
								</div>
							<?php } ?>
						</div>
					</div>

					<?php
				}
				wp_reset_postdata();
				?>
			</div>

			<?php
			if (
				( $design['show_ai_badge'] && 'embedded' !== $design['style_preset'] && 'inside' === $design['ai_badge_type'] ) ||
				( $design['show_ai_badge'] && 'embedded' !== $design['style_preset'] && 'outside' === $design['ai_badge_type'] ) ||
				( $design['show_ai_badge'] && 'embedded' === $design['style_preset'] && 'inside' === $design['ai_badge_type_embedded'] )
			) {
				?>
				<?php supercharger_render_ai_generated_badge( $design ); ?>
			<?php } ?>

		</div>
	</div>
	<?php
} )( $context ?? array() );
