<?php
/**
 * Post meta display helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_meta_icon_allowed_tags' ) ) {
	/**
	 * Allow-list of SVG tags / attributes for the meta icons.
	 *
	 * Covers the geometry / styling attributes used by Supercharger's
	 * built-in icons and by anything third-party additions might add
	 * through the `supercharger_meta_icons` filter. Anything outside the
	 * allow-list is stripped.
	 *
	 * @return array<string, array<string, true>>
	 */
	function supercharger_meta_icon_allowed_tags(): array {
		static $allowed = null;

		if ( null !== $allowed ) {
			return $allowed;
		}

		$shared_attrs = array(
			'class'           => true,
			'fill'            => true,
			'fill-rule'       => true,
			'clip-rule'       => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'transform'       => true,
			'd'               => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
			'rx'              => true,
			'ry'              => true,
			'x'               => true,
			'y'               => true,
			'x1'              => true,
			'x2'              => true,
			'y1'              => true,
			'y2'              => true,
			'width'           => true,
			'height'          => true,
			'points'          => true,
			'viewBox'         => true,
			'xmlns'           => true,
			'xmlns:xlink'     => true,
			'aria-hidden'     => true,
			'role'            => true,
			'focusable'       => true,
		);

		$allowed = array(
			'svg'      => $shared_attrs,
			'g'        => $shared_attrs,
			'path'     => $shared_attrs,
			'circle'   => $shared_attrs,
			'rect'     => $shared_attrs,
			'line'     => $shared_attrs,
			'polyline' => $shared_attrs,
			'polygon'  => $shared_attrs,
			'ellipse'  => $shared_attrs,
			'defs'     => $shared_attrs,
			'use'      => $shared_attrs,
			'title'    => $shared_attrs,
		);

		return $allowed;
	}
}

if ( ! function_exists( 'supercharger_get_meta_date' ) ) {
	/**
	 * Get formatted date for a post based on display settings.
	 *
	 * @param int|WP_Post $post          Post ID or object.
	 * @param string      $date_type     Type of date: 'published' or 'modified'.
	 * @param string      $date_format   Format: 'default', 'relative', 'short', 'long', 'numeric', 'custom'.
	 * @param string      $custom_format Custom PHP date format string.
	 * @return string Formatted date string.
	 */
	function supercharger_get_meta_date( $post, string $date_type = 'published', string $date_format = 'default', string $custom_format = '' ): string {
		$post = get_post( $post );

		if ( ! $post ) {
			return '';
		}

		$timestamp = 'modified' === $date_type
			? strtotime( $post->post_modified )
			: strtotime( $post->post_date );

		switch ( $date_format ) {
			case 'relative':
				return human_time_diff( $timestamp, time() ) . ' ' . __( 'ago', 'supercharger' );

			case 'short':
				return date_i18n( 'M j', $timestamp );

			case 'long':
				return date_i18n( 'F j, Y', $timestamp );

			case 'numeric':
				return date_i18n( 'm/d/Y', $timestamp );

			case 'custom':
				$format = ! empty( $custom_format ) ? $custom_format : 'F j, Y';
				return date_i18n( $format, $timestamp );

			case 'default':
			default:
				return date_i18n( get_option( 'date_format' ), $timestamp );
		}
	}
}

if ( ! function_exists( 'supercharger_get_meta_datetime' ) ) {
	/**
	 * Get datetime attribute value for a post.
	 *
	 * @param int|WP_Post $post      Post ID or object.
	 * @param string      $date_type Type of date: 'published' or 'modified'.
	 * @return string ISO 8601 datetime string.
	 */
	function supercharger_get_meta_datetime( $post, string $date_type = 'published' ): string {
		$post = get_post( $post );

		if ( ! $post ) {
			return '';
		}

		return 'modified' === $date_type
			? get_the_modified_date( 'c', $post )
			: get_the_date( 'c', $post );
	}
}

if ( ! function_exists( 'supercharger_get_meta_reading_time' ) ) {
	/**
	 * Calculate estimated reading time for a post.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @param int         $wpm  Words per minute (default: 200).
	 * @return int Reading time in minutes (minimum 1).
	 */
	function supercharger_get_meta_reading_time( $post, int $wpm = 200 ): int {
		$post = get_post( $post );

		if ( ! $post ) {
			return 1;
		}

		$wpm = (int) apply_filters( 'supercharger_meta_reading_time_wpm', $wpm, $post );
		if ( $wpm <= 0 ) {
			$wpm = 200;
		}

		$content = (string) $post->post_content;

		$plain_text = wp_strip_all_tags( $content );

		// Count CJK characters separately (they are not separated by spaces) and approximate two chars per word.
		$cjk_count   = (int) preg_match_all( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $plain_text );
		$latin_text  = preg_replace( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', ' ', $plain_text );
		$latin_words = (int) preg_match_all( '/[\p{L}\p{N}\']+/u', (string) $latin_text );

		$word_count = $latin_words + ( $cjk_count > 0 ? (int) ceil( $cjk_count / 2 ) : 0 );
		$word_count = (int) apply_filters( 'supercharger_meta_reading_time_word_count', $word_count, $post, $plain_text );

		if ( $word_count <= 0 ) {
			$word_count = str_word_count( $plain_text );
		}

		return max( 1, (int) ceil( $word_count / $wpm ) );
	}
}

if ( ! function_exists( 'supercharger_get_meta_icon' ) ) {
	/**
	 * Get SVG icon markup for meta information.
	 *
	 * @param string $icon_name Icon name (user, folder, tag, comment, clock).
	 * @param int    $size      Icon size in pixels (default: 14).
	 * @return string SVG markup.
	 */
	function supercharger_get_meta_icon( string $icon_name, int $size = 14 ): string {
		$icons = array(
			'user'    => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
			'folder'  => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>',
			'tag'     => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>',
			'comment' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
			'clock'   => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
		);

		$icons = apply_filters( 'supercharger_meta_icons', $icons );

		if ( ! isset( $icons[ $icon_name ] ) ) {
			return '';
		}

		// Add size attributes to SVG.
		return str_replace(
			'<svg ',
			sprintf( '<svg width="%d" height="%d" ', $size, $size ),
			$icons[ $icon_name ]
		);
	}
}

if ( ! function_exists( 'supercharger_render_meta_author' ) ) {
	/**
	 * Render author meta item.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @param array       $args Optional arguments.
	 * @return void
	 */
	function supercharger_render_meta_author( $post = null, array $args = array() ): void {
		if ( ! $post ) {
			$post = get_post( get_the_ID() );
		}

		if ( ! $post ) {
			return;
		}

		$defaults = array(
			'show_icon' => true,
			'icon_size' => 14,
		);

		$args = wp_parse_args( $args, $defaults );

		$author_name = get_the_author_meta( 'display_name', $post->post_author );

		if ( empty( $author_name ) ) {
			return;
		}

		$author_url = get_author_posts_url( $post->post_author );
		?>
		<span class="supercharger-post-meta__item supercharger-post-meta__item--author">
			<object>
				<a href="<?php echo esc_url( $author_url ); ?>" class="supercharger-post-meta__link" rel="author">
					<?php if ( $args['show_icon'] ) { ?>
						<span class="supercharger-post-meta__icon" aria-hidden="true">
							<?php
							call_user_func( 'printf', '%s', supercharger_get_meta_icon( 'user', $args['icon_size'] ) );
							?>
						</span>
					<?php } ?>
					<span class="supercharger-post-meta__value">
						<?php echo esc_html( $author_name ); ?>
					</span>
				</a>
			</object>
		</span>
		<?php
	}
}

if ( ! function_exists( 'supercharger_render_meta_categories' ) ) {
	/**
	 * Render categories meta item.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @param array       $args Optional arguments.
	 * @return void
	 */
	function supercharger_render_meta_categories( $post = null, array $args = array() ): void {
		if ( ! $post ) {
			$post = get_post( get_the_ID() );
		}

		if ( ! $post ) {
			return;
		}

		$defaults = array(
			'show_icon' => true,
			'icon_size' => 14,
			'limit'     => 2,
		);

		$args = wp_parse_args( $args, $defaults );

		$categories = get_the_category( $post->ID );

		if ( empty( $categories ) ) {
			return;
		}

		$limited_categories = array_slice( $categories, 0, $args['limit'] );
		$remaining_count    = count( $categories ) - $args['limit'];
		?>
		<span class="supercharger-post-meta__item supercharger-post-meta__item--categories">
			<?php if ( $args['show_icon'] ) { ?>
				<span class="supercharger-post-meta__icon" aria-hidden="true">
					<?php
					call_user_func( 'printf', '%s', supercharger_get_meta_icon( 'folder', $args['icon_size'] ) );
					?>
				</span>
			<?php } ?>
			<span class="supercharger-post-meta__value">
				<object>
					<?php
					foreach ( $limited_categories as $index => $category ) {
						if ( $index > 0 ) {
							echo ', ';
						}
						?>
						<a href="<?php echo esc_url( get_category_link( $category->term_id ) ); ?>" class="supercharger-post-meta__link" rel="category tag">
							<?php echo esc_html( $category->name ); ?>
						</a>
						<?php
					}
					if ( $remaining_count > 0 ) {
						echo ' +' . esc_html( $remaining_count );
					}
					?>
				</object>
			</span>
		</span>
		<?php
	}
}

if ( ! function_exists( 'supercharger_render_meta_tags' ) ) {
	/**
	 * Render tags meta item.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @param array       $args Optional arguments.
	 * @return void
	 */
	function supercharger_render_meta_tags( $post = null, array $args = array() ): void {
		if ( ! $post ) {
			$post = get_post( get_the_ID() );
		}

		if ( ! $post ) {
			return;
		}

		$defaults = array(
			'show_icon' => true,
			'icon_size' => 14,
			'limit'     => 2,
		);

		$args = wp_parse_args( $args, $defaults );

		$tags = get_the_tags( $post->ID );

		if ( empty( $tags ) || is_wp_error( $tags ) ) {
			return;
		}

		$limited_tags    = array_slice( $tags, 0, $args['limit'] );
		$remaining_count = count( $tags ) - $args['limit'];
		?>
		<span class="supercharger-post-meta__item supercharger-post-meta__item--tags">
			<?php if ( $args['show_icon'] ) { ?>
				<span class="supercharger-post-meta__icon" aria-hidden="true">
					<?php
					call_user_func( 'printf', '%s', supercharger_get_meta_icon( 'tag', $args['icon_size'] ) );
					?>
				</span>
			<?php } ?>
			<span class="supercharger-post-meta__value">
				<object>
					<?php
					foreach ( $limited_tags as $index => $tag ) {
						if ( $index > 0 ) {
							echo ', ';
						}
						?>
						<a href="<?php echo esc_url( get_tag_link( $tag->term_id ) ); ?>" class="supercharger-post-meta__link" rel="tag">
							<?php echo esc_html( $tag->name ); ?>
						</a>
						<?php
					}
					if ( $remaining_count > 0 ) {
						echo ' +' . esc_html( $remaining_count );
					}
					?>
				</object>
			</span>
		</span>
		<?php
	}
}

if ( ! function_exists( 'supercharger_render_meta_comments' ) ) {
	/**
	 * Render comments count meta item.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @param array       $args Optional arguments.
	 * @return void
	 */
	function supercharger_render_meta_comments( $post = null, array $args = array() ): void {
		if ( ! $post ) {
			$post = get_post( get_the_ID() );
		}

		if ( ! $post ) {
			return;
		}

		$defaults = array(
			'show_icon' => true,
			'icon_size' => 16,
		);

		$args = wp_parse_args( $args, $defaults );

		$comment_count = get_comments_number( $post->ID );
		$comments_link = get_comments_link( $post->ID );
		?>
		<span class="supercharger-post-meta__item supercharger-post-meta__item--comments">
			<object>
				<a href="<?php echo esc_url( $comments_link ); ?>" class="supercharger-post-meta__link" rel="comments">
					<?php if ( $args['show_icon'] ) { ?>
						<span class="supercharger-post-meta__icon" aria-hidden="true">
							<?php
							call_user_func( 'printf', '%s', supercharger_get_meta_icon( 'comment', $args['icon_size'] ) );
							?>
						</span>
					<?php } ?>
					<span class="supercharger-post-meta__value">
						<?php echo esc_html( $comment_count ); ?>
					</span>
				</a>
			</object>
		</span>
		<?php
	}
}

if ( ! function_exists( 'supercharger_render_meta_reading_time' ) ) {
	/**
	 * Render reading time meta item.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @param array       $args Optional arguments.
	 * @return void
	 */
	function supercharger_render_meta_reading_time( $post = null, array $args = array() ): void {
		if ( ! $post ) {
			$post = get_post( get_the_ID() );
		}

		if ( ! $post ) {
			return;
		}

		$defaults = array(
			'show_icon' => true,
			'icon_size' => 14,
		);

		$args = wp_parse_args( $args, $defaults );

		$reading_time = supercharger_get_meta_reading_time( $post );
		?>
		<span class="supercharger-post-meta__item supercharger-post-meta__item--reading-time">
			<object>
				<?php if ( $args['show_icon'] ) { ?>
					<span class="supercharger-post-meta__icon" aria-hidden="true">
						<?php
						call_user_func( 'printf', '%s', supercharger_get_meta_icon( 'clock', $args['icon_size'] ) );
						?>
					</span>
				<?php } ?>
				<span class="supercharger-post-meta__value">
					<?php
					/* translators: %d: reading time in minutes */
					printf( esc_html( _n( '%d min', '%d min', $reading_time, 'supercharger' ) ), esc_html( $reading_time ) );
					?>
				</span>
			</object>
		</span>
		<?php
	}
}

if ( ! function_exists( 'supercharger_render_meta_date_time' ) ) {
	/**
	 * Render date/time meta item.
	 *
	 * @param int|WP_Post $post Post ID or object.
	 * @param array       $args Optional arguments.
	 * @return void
	 */
	function supercharger_render_meta_date_time( $post = null, array $args = array() ): void {
		if ( ! $post ) {
			$post = get_post( get_the_ID() );
		}

		if ( ! $post ) {
			return;
		}

		$defaults = array(
			'date_type'     => 'published',
			'date_format'   => 'default',
			'custom_format' => '',
		);

		$args = wp_parse_args( $args, $defaults );

		$datetime = supercharger_get_meta_datetime( $post, $args['date_type'] );
		$date     = supercharger_get_meta_date( $post, $args['date_type'], $args['date_format'], $args['custom_format'] );
		?>
		<span class="supercharger-post-meta__item supercharger-post-meta__item--date" datetime="<?php echo esc_attr( $datetime ); ?>">
			<?php echo esc_html( $date ); ?>
		</span>
		<?php
	}
}

if ( ! function_exists( 'supercharger_render_similarity_badge' ) ) {
	/**
	 * Render similarity score badge.
	 *
	 * @param float $similarity Similarity score (0-1).
	 * @param array $args       Optional arguments.
	 * @return void
	 */
	function supercharger_render_similarity_badge( float $similarity, array $args = array() ): void {
		$defaults = array(
			'style' => 'default',
		);

		$args = wp_parse_args( $args, $defaults );

		$similarity_percent = round( $similarity * 100, 1 );

		$badge_class = 'supercharger-post-meta__badge';
		if ( ! empty( $args['style'] ) && 'default' !== $args['style'] ) {
			$badge_class .= ' supercharger-post-meta__badge--' . esc_attr( $args['style'] );
		}
		?>
		<span class="<?php echo esc_attr( $badge_class ); ?>" aria-label="<?php esc_attr_e( 'Similarity score', 'supercharger' ); ?>">
			<?php
			/* translators: %s: similarity percentage */
			printf( esc_html__( '%s%% match', 'supercharger' ), esc_html( $similarity_percent ) );
			?>
		</span>
		<?php
	}
}

if ( ! function_exists( 'supercharger_render_ai_generated_badge' ) ) {
	/**
	 * Render AI-generated content badge.
	 *
	 * @param array $design Design settings array.
	 * @return void
	 */
	function supercharger_render_ai_generated_badge( array $design ): void {
		$badge_class = 'supercharger-ai-badge';

		if ( 'embedded' !== $design['style_preset'] && $design['show_ai_badge'] && ! empty( $design['ai_badge_type'] ) ) {
			$badge_class .= ' supercharger-ai-badge-' . esc_attr( $design['ai_badge_type'] );
		} elseif ( 'embedded' === $design['style_preset'] && $design['show_ai_badge'] && ! empty( $design['ai_badge_type_embedded'] ) ) {
			$badge_class .= ' supercharger-ai-badge-' . esc_attr( $design['ai_badge_type_embedded'] );
		}
		?>
		<span class="<?php echo esc_attr( $badge_class ); ?>" aria-label="<?php esc_attr_e( 'AI-generated content', 'supercharger' ); ?>">
			<svg width="12" height="12" viewBox="0 0 12 12" fill="none" xmlns="http://www.w3.org/2000/svg">
				<path d="M7.13095 2.57875C7.73995 2.57875 8.23363 2.08506 8.23363 1.47607H8.74256C8.74256 2.08506 9.23624 2.57875 9.84524 2.57875V3.08768C9.23624 3.08768 8.74256 3.58137 8.74256 4.19036H8.23363C8.23363 3.58137 7.73995 3.08768 7.13095 3.08768V2.57875ZM1.25 5.5475C2.74906 5.5475 3.96429 4.33228 3.96429 2.83322L4.86905 2.83322C4.86905 4.33228 6.08428 5.5475 7.58333 5.5475V6.45226C6.08428 6.45226 4.86905 7.6675 4.86905 9.16655H3.96429C3.96429 7.6675 2.74906 6.45226 1.25 6.45226L1.25 5.5475ZM3.00343 5.99988C3.59658 6.32904 4.08753 6.81996 4.41667 7.41312C4.74581 6.81996 5.23676 6.32904 5.8299 5.99988C5.23676 5.67073 4.74581 5.17981 4.41667 4.58665C4.08753 5.17981 3.59658 5.67073 3.00343 5.99988ZM8.60119 6.90465C8.60119 7.71662 7.94293 8.37488 7.13095 8.37488V9.05346C7.94293 9.05346 8.60119 9.71171 8.60119 10.5237H9.27976C9.27976 9.71171 9.93802 9.05346 10.75 9.05346V8.37488C9.93802 8.37488 9.27976 7.71662 9.27976 6.90465H8.60119Z" fill="currentColor"/>
			</svg>

			<?php if ( ! empty( $design['ai_badge_text'] ) ) { ?>
				<span class="supercharger-ai-badge__text">
					<?php echo esc_html( $design['ai_badge_text'] ); ?>
				</span>
			<?php } ?>
		</span>
		<?php
	}
}
