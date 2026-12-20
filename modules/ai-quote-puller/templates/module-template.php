<?php
/**
 * Quote Widget Template
 *
 * @package Supercharger\Modules\AiQuotePuller
 *
 * @var array $context Module context.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Render the widget in an isolated function scope: the template is
// included from a render method, so wrapping the body in a closure
// keeps its working variables out of the global namespace and lets
// static analysis see them as locals rather than plugin globals.
( static function ( array $context ): void {
	$settings = $context['settings'] ?? array();
	$design   = $context['design'] ?? array();
	$quote    = $context['quote'] ?? '';

	if ( empty( $quote ) ) {
		return;
	}

	$widget_class = 'supercharger-module ai-quote-puller ' . esc_attr( $context['class'] ?? '' );
	if ( ! empty( $design['enable_alignwide'] ) ) {
		$widget_class .= ' alignwide';
	}
	?>
	<div class="<?php echo esc_attr( $widget_class ); ?>" <?php echo wp_kses_data( $context['attrs'] ?? '' ); ?>>
		<div class="ai-quote-puller__inner">

			<div class="ai-quote-puller__blockquote">
				<span class="ai-quote-puller__icon" aria-hidden="true">
					<svg width="32" height="31" viewBox="0 0 32 31" fill="none" xmlns="http://www.w3.org/2000/svg">
						<g fill="url(#quoteGradient)">
							<path d="M0 30.6L4.89567e-07 25C1.53333 24.8 2.86667 24.1667 4 23.1C5.06667 22.0333 5.9 20.6667 6.5 19C7.03333 17.4 7.3 15.6667 7.3 13.8L0.500001 13.8L0.500003 0L14.5 1.22392e-06L14.5 12.5C14.5 16.5 13.8333 19.7667 12.5 22.3C11.1 24.8333 9.3 26.7667 7.1 28.1C4.9 29.4333 2.53333 30.2667 0 30.6Z"/>
							<path d="M17.5 30.6V25C19.0333 24.8 20.3667 24.1667 21.5 23.1C22.5667 22.0333 23.4 20.6667 24 19C24.5333 17.4 24.8 15.6667 24.8 13.8L18 13.8V0L32 1.22392e-06V12.5C32 16.5 31.3333 19.7667 30 22.3C28.6 24.8333 26.8 26.7667 24.6 28.1C22.4 29.4333 20.0333 30.2667 17.5 30.6Z"/>
						</g>
						<defs>
							<linearGradient id="quoteGradient" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="32" y2="31">
								<stop offset="0" stop-color="var(--sc-quote-icon-gradient-start)" />
								<stop offset="1" stop-color="var(--sc-quote-icon-gradient-end)" />
							</linearGradient>
						</defs>
					</svg>
				</span>
				<span class="ai-quote-puller__text">
					<?php echo esc_html( $quote ); ?>
				</span>
			</div>

			<?php if ( $design['show_ai_badge'] ) { ?>
				<?php
				$design['ai_badge_type']          = 'inside';
				$design['ai_badge_type_embedded'] = 'inside';

				supercharger_render_ai_generated_badge( $design );
				?>
			<?php } ?>

		</div>
	</div>
	<?php
} )( $context ?? array() );
