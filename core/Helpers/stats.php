<?php
/**
 * Statistics helper functions for Supercharger
 *
 * Simple, lightweight stats tracking for module engagement.
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Format a number for plain-text output (e.g. JSON API responses rendered in React).
 *
 * number_format_i18n() uses &nbsp; as the thousands separator for some locales
 * (Russian, French…). That HTML entity renders literally in React plain-text nodes.
 * This wrapper replaces it with a regular space so numbers display correctly.
 *
 * @param float $number   The number to format.
 * @param int   $decimals Optional. Number of decimal places. Default 0.
 * @return string Formatted number safe for plain-text contexts.
 */
function supercharger_format_number( float $number, int $decimals = 0 ): string {
	return str_replace( '&nbsp;', ' ', number_format_i18n( $number, $decimals ) );
}

/**
 * Track a stats event (impression, click).
 *
 * @param string $module_slug  Module slug (e.g., 'ai-recommendations').
 * @param string $action       Action type: 'impression' or 'click'.
 * @param int    $increment    Increment value (default: 1).
 * @param string $visitor_hash Optional visitor hash for unique visitor tracking.
 * @return bool True on success.
 */
function supercharger_track_stat( string $module_slug, string $action, int $increment = 1, string $visitor_hash = '' ): bool {
	if ( empty( $module_slug ) || ! in_array( $action, array( 'impression', 'click' ), true ) ) {
		return false;
	}

	$stats_store = supercharger_db()->module_statistics();

	// Track the main stat.
	$result = $stats_store->increment_statistic(
		$module_slug,
		'engagement',
		$action,
		$increment
	);

	// Track unique visitor if hash provided (for impressions only).
	if ( $result && ! empty( $visitor_hash ) && 'impression' === $action ) {
		$stats_store->track_unique_visitor( $module_slug, $visitor_hash );
	}

	return $result;
}

/**
 * Track read time for a module.
 *
 * @param string $module_slug Module slug (e.g., 'ai-content-summarizer').
 * @param int    $duration    Read time duration in seconds.
 * @return bool True on success.
 */
function supercharger_track_read_time( string $module_slug, int $duration ): bool {
	if ( empty( $module_slug ) || $duration < 1 ) {
		return false;
	}

	$stats_store = supercharger_db()->module_statistics();

	return $stats_store->track_read_time( $module_slug, $duration );
}

/**
 * Get read time statistics for a module.
 *
 * @param string $module_slug Module slug.
 * @param string $date_from   Start date (Y-m-d format).
 * @param string $date_to     End date (Y-m-d format).
 * @return array{total_seconds: int, sessions: int, avg_seconds: int}
 */
function supercharger_get_read_time_stats( string $module_slug, string $date_from = '', string $date_to = '' ): array {
	$stats_store = supercharger_db()->module_statistics();

	return $stats_store->get_read_time_stats( $module_slug, $date_from, $date_to );
}

/**
 * Get stats for a specific module.
 *
 * @param string $module_slug Module slug.
 * @param string $date_from   Start date (Y-m-d format).
 * @param string $date_to     End date (Y-m-d format).
 * @return array{impressions: int, unique_visitors: int, clicks: int, ctr: float}
 */
function supercharger_get_module_stats( string $module_slug, string $date_from = '', string $date_to = '' ): array {
	$stats_store = supercharger_db()->module_statistics();

	$impressions     = $stats_store->get_aggregated_value( $module_slug, 'engagement', 'impression', $date_from, $date_to );
	$unique_visitors = $stats_store->get_aggregated_value( $module_slug, 'engagement', 'unique_visitors', $date_from, $date_to );
	$clicks          = $stats_store->get_aggregated_value( $module_slug, 'engagement', 'click', $date_from, $date_to );

	$ctr = $impressions > 0 ? ( $clicks / $impressions ) * 100 : 0.0;

	return array(
		'impressions'     => (int) $impressions,
		'unique_visitors' => (int) $unique_visitors,
		'clicks'          => (int) $clicks,
		'ctr'             => round( $ctr, 2 ),
	);
}

/**
 * Get list of module slugs that are active and accessible by current license.
 *
 * @return array<string> List of accessible module slugs.
 */
function supercharger_get_accessible_module_slugs(): array {
	$modules    = supercharger_plugin()->modules()->get_module_instances();
	$accessible = array();

	foreach ( $modules as $slug => $module ) {
		if ( ! $module->is_enabled() ) {
			continue;
		}

		if ( ! $module->has_required_license() ) {
			continue;
		}

		$accessible[] = $slug;
	}

	return $accessible;
}

/**
 * Get overall stats for all modules.
 *
 * Only counts stats from modules that are:
 * - Enabled (active)
 * - Accessible by current license (free users only see free module stats)
 *
 * @param string $date_from Start date (Y-m-d format).
 * @param string $date_to   End date (Y-m-d format).
 * @return array{impressions: int, unique_visitors: int, clicks: int, ctr: float, avg_read_time: int, total_read_time: int, read_sessions: int, active_modules: int}
 */
function supercharger_get_overall_stats( string $date_from = '', string $date_to = '' ): array {
	$accessible_slugs = supercharger_get_accessible_module_slugs();

	// If no accessible modules, return zeros.
	if ( empty( $accessible_slugs ) ) {
		return array(
			'impressions'     => 0,
			'unique_visitors' => 0,
			'clicks'          => 0,
			'ctr'             => 0.0,
			'avg_read_time'   => 0,
			'total_read_time' => 0,
			'read_sessions'   => 0,
			'active_modules'  => 0,
		);
	}

	// Get stats by module and filter to accessible ones.
	$stats_by_module = supercharger_get_stats_by_module( $date_from, $date_to );
	$stats_store     = supercharger_db()->module_statistics();
	$modules         = supercharger_plugin()->modules()->get_module_instances();

	$impressions         = 0;
	$unique_visitors     = 0;
	$clicks              = 0;
	$active_count        = 0;
	$total_read_seconds  = 0;
	$total_read_sessions = 0;

	foreach ( $accessible_slugs as $slug ) {
		if ( isset( $stats_by_module[ $slug ] ) ) {
			$module_stats = $stats_by_module[ $slug ];

			// Only count module as active if it has any impressions.
			if ( $module_stats['impressions'] > 0 ) {
				++$active_count;
			}

			$impressions += $module_stats['impressions'];
			$clicks      += $module_stats['clicks'];
		}

		// Get unique visitors separately since it's not in stats_by_module.
		$unique_visitors += $stats_store->get_aggregated_value( $slug, 'engagement', 'unique_visitors', $date_from, $date_to );

		// Get read time stats for modules that track it.
		if ( isset( $modules[ $slug ] ) ) {
			$tracked_metrics = $modules[ $slug ]->get_tracked_metrics();
			if ( $tracked_metrics['read_time'] ?? false ) {
				$read_time_stats      = supercharger_get_read_time_stats( $slug, $date_from, $date_to );
				$total_read_seconds  += $read_time_stats['total_seconds'];
				$total_read_sessions += $read_time_stats['sessions'];
			}
		}
	}

	$ctr           = $impressions > 0 ? ( $clicks / $impressions ) * 100 : 0.0;
	$avg_read_time = $total_read_sessions > 0 ? (int) round( $total_read_seconds / $total_read_sessions ) : 0;

	return array(
		'impressions'     => (int) $impressions,
		'unique_visitors' => (int) $unique_visitors,
		'clicks'          => (int) $clicks,
		'ctr'             => round( $ctr, 2 ),
		'avg_read_time'   => $avg_read_time,
		'total_read_time' => (int) $total_read_seconds,
		'read_sessions'   => (int) $total_read_sessions,
		'active_modules'  => (int) $active_count,
	);
}

/**
 * Get stats breakdown by module.
 *
 * @param string $date_from Start date (Y-m-d format).
 * @param string $date_to   End date (Y-m-d format).
 * @return array<string, array{impressions: int, clicks: int, ctr: float}>
 */
function supercharger_get_stats_by_module( string $date_from = '', string $date_to = '' ): array {
	$stats_store = supercharger_db()->module_statistics();

	return $stats_store->get_stats_by_module( 'engagement', $date_from, $date_to );
}

/**
 * Get stats time series for charting.
 *
 * @param string $module_slug Module slug or empty for all modules.
 * @param string $date_from   Start date (Y-m-d format).
 * @param string $date_to     End date (Y-m-d format).
 * @return array<string, array{impressions: int, clicks: int}>
 */
function supercharger_get_stats_time_series( string $module_slug = '', string $date_from = '', string $date_to = '' ): array {
	$stats_store = supercharger_db()->module_statistics();

	return $stats_store->get_time_series( $module_slug, 'engagement', $date_from, $date_to );
}

/**
 * Get favorited modules for dashboard display.
 *
 * Returns only user-selected favorites (PRO feature).
 * Empty array means no favorites selected.
 *
 * @return array<string> List of module slugs marked as favorites.
 */
function supercharger_get_favorite_modules(): array {
	$favorites = get_option( 'supercharger_stats_favorites', array() );
	return array_values( array_filter( (array) $favorites ) );
}

/**
 * Check if user has any manually selected favorites.
 *
 * @return bool True if user has selected favorites.
 */
function supercharger_has_user_favorites(): bool {
	$favorites = get_option( 'supercharger_stats_favorites', null );
	return null !== $favorites && ! empty( $favorites );
}

/**
 * Get default modules for dashboard display (3 free + 3 pro).
 *
 * Used when user has no favorites selected.
 *
 * @return array<string> List of module slugs.
 */
function supercharger_get_default_dashboard_modules(): array {
	$modules     = supercharger_plugin()->modules()->get_module_instances();
	$module_list = array();

	foreach ( $modules as $slug => $module ) {
		$module_list[] = array(
			'slug'    => $slug,
			'title'   => $module->get_title(),
			'license' => $module->get_required_license(),
		);
	}

	// Sort: free first, then pro, then enterprise (alphabetically within each tier).
	usort(
		$module_list,
		function ( $a, $b ) {
			$priority_map = array(
				'free'       => 1,
				'pro'        => 2,
				'enterprise' => 3,
			);

			$priority_a = $priority_map[ $a['license'] ] ?? 2;
			$priority_b = $priority_map[ $b['license'] ] ?? 2;

			if ( $priority_a !== $priority_b ) {
				return $priority_a <=> $priority_b;
			}

			return strcasecmp( $a['title'], $b['title'] );
		}
	);

	// Take 3 free + 3 pro modules.
	$free_modules = array();
	$pro_modules  = array();

	foreach ( $module_list as $module ) {
		if ( 'free' === $module['license'] && count( $free_modules ) < 3 ) {
			$free_modules[] = $module['slug'];
		} elseif ( 'pro' === $module['license'] && count( $pro_modules ) < 3 ) {
			$pro_modules[] = $module['slug'];
		}

		if ( count( $free_modules ) >= 3 && count( $pro_modules ) >= 3 ) {
			break;
		}
	}

	return array_merge( $free_modules, $pro_modules );
}

/**
 * Set favorited modules for dashboard display.
 *
 * @param array<string> $module_slugs List of module slugs.
 * @return bool True on success.
 */
function supercharger_set_favorite_modules( array $module_slugs ): bool {
	$sanitized = array_map( 'sanitize_text_field', $module_slugs );
	return update_option( 'supercharger_stats_favorites', $sanitized );
}

/**
 * Toggle a module's favorite status.
 *
 * @param string $module_slug Module slug to toggle.
 * @return bool New favorite status (true if now favorite, false if removed).
 */
function supercharger_toggle_favorite_module( string $module_slug ): bool {
	$favorites = supercharger_get_favorite_modules();
	$index     = array_search( $module_slug, $favorites, true );

	if ( false !== $index ) {
		unset( $favorites[ $index ] );
		$is_favorite = false;
	} else {
		$favorites[] = $module_slug;
		$is_favorite = true;
	}

	supercharger_set_favorite_modules( $favorites );
	return $is_favorite;
}

/**
 * Get date range based on period string.
 *
 * @param string $period Period: 'today', '7d', '30d', 'all'.
 * @return array{from: string, to: string}
 */
function supercharger_get_date_range( string $period ): array {
	$today = current_time( 'Y-m-d' );

	switch ( $period ) {
		case 'today':
			return array(
				'from' => $today,
				'to'   => $today,
			);

		case '7d':
			return array(
				'from' => gmdate( 'Y-m-d', strtotime( '-6 days' ) ),
				'to'   => $today,
			);

		case '30d':
			return array(
				'from' => gmdate( 'Y-m-d', strtotime( '-29 days' ) ),
				'to'   => $today,
			);

		case 'all':
		default:
			return array(
				'from' => '',
				'to'   => '',
			);
	}
}

/**
 * Get previous period date range for comparison.
 *
 * @param string $period Period: 'today', '7d', '30d', 'all'.
 * @return array{from: string, to: string}
 */
function supercharger_get_previous_date_range( string $period ): array {
	switch ( $period ) {
		case 'today':
			$yesterday = gmdate( 'Y-m-d', strtotime( '-1 day' ) );
			return array(
				'from' => $yesterday,
				'to'   => $yesterday,
			);

		case '7d':
			return array(
				'from' => gmdate( 'Y-m-d', strtotime( '-13 days' ) ),
				'to'   => gmdate( 'Y-m-d', strtotime( '-7 days' ) ),
			);

		case '30d':
			return array(
				'from' => gmdate( 'Y-m-d', strtotime( '-59 days' ) ),
				'to'   => gmdate( 'Y-m-d', strtotime( '-30 days' ) ),
			);

		case 'all':
		default:
			// For 'all', no previous period comparison.
			return array(
				'from' => '',
				'to'   => '',
			);
	}
}

/**
 * Generate insights for stats display.
 *
 * Analyzes statistics data and generates localized headline and advice.
 *
 * @param array      $stats          Current period stats.
 * @param array|null $previous_stats Previous period stats for comparison.
 * @param array|null $changes        Calculated changes between periods.
 * @param array      $modules        Module stats data with CTR info.
 * @param string     $period         Period identifier: 'today', '7d', '30d', 'all'.
 * @return array{sentiment: string, headline: string, advice: string}
 */
function supercharger_generate_insights( array $stats, ?array $previous_stats, ?array $changes, array $modules, string $period ): array {
	// Thresholds.
	$significant_change_threshold = 15;
	$underperforming_ctr          = 1.5;
	$min_impressions_for_ctr      = 50;
	$not_enough_data_threshold    = 20;

	// Extract stats.
	$impressions    = (int) ( $stats['impressions'] ?? 0 );
	$visitors       = (int) ( $stats['unique_visitors'] ?? 0 );
	$clicks         = (int) ( $stats['clicks'] ?? 0 );
	$ctr            = (float) ( $stats['ctr'] ?? 0 );
	$avg_read_time  = (int) ( $stats['avg_read_time'] ?? 0 );
	$prev_ctr       = (float) ( $previous_stats['ctr'] ?? 0 );
	$prev_visitors  = (int) ( $previous_stats['unique_visitors'] ?? 0 );
	$prev_read_time = (int) ( $previous_stats['avg_read_time'] ?? 0 );

	// Get period label for headlines.
	$period_label = supercharger_get_insight_period_label( $period );

	// Determine sentiment and key metric.
	$sentiment  = 'neutral';
	$key_metric = null;
	$key_change = null;

	// Special case: all-time mode.
	if ( 'all' === $period ) {
		return supercharger_generate_alltime_insight( $stats, $modules );
	}

	// Special case: empty data.
	if ( 0 === $impressions ) {
		return supercharger_generate_empty_insight( $period );
	}

	// Special case: not enough data.
	if ( $impressions < $not_enough_data_threshold ) {
		// For "today" period, consider time of day.
		if ( 'today' === $period ) {
			$current_hour = (int) wp_date( 'G' ); // 0-23 hour in site timezone.

			if ( $current_hour >= 18 ) {
				// Evening (6 PM+): low traffic is notable.
				return array(
					'sentiment' => 'attention',
					'headline'  => __( 'Quiet day so far', 'supercharger' ),
					'advice'    => __( 'Fewer visitors today than usual. Traffic naturally varies — tomorrow may bring more engagement.', 'supercharger' ),
				);
			}
			// Morning/afternoon: still gathering data is fine.
			return array(
				'sentiment' => 'neutral',
				'headline'  => __( 'Gathering insights — check back later', 'supercharger' ),
				'advice'    => __( 'Not enough traffic data yet for meaningful trends. Stats will update throughout the day.', 'supercharger' ),
			);
		}

		// For other periods (7d, 30d): not enough data is concerning.
		return array(
			'sentiment' => 'neutral',
			'headline'  => __( 'Limited activity this period', 'supercharger' ),
			'advice'    => __( 'Not enough traffic data for meaningful trends. Continue monitoring as visitors engage with your content.', 'supercharger' ),
		);
	}

	// Analyze changes to determine sentiment and key metric.
	if ( $changes ) {
		$metrics_priority = array( 'impressions', 'ctr', 'unique_visitors', 'avg_read_time' );

		foreach ( $metrics_priority as $metric ) {
			if ( ! isset( $changes[ $metric ] ) ) {
				continue;
			}

			$change = $changes[ $metric ];
			$value  = (float) ( $change['value'] ?? 0 );
			$dir    = $change['direction'] ?? 'neutral';

			if ( $value >= $significant_change_threshold && 'neutral' !== $dir ) {
				$key_metric = $metric;
				$key_change = $change;
				$sentiment  = 'up' === $dir ? 'positive' : 'attention';
				break;
			}
		}
	}

	// Generate headline based on sentiment and key metric.
	$headline = supercharger_generate_insight_headline( $sentiment, $key_metric, $key_change, $stats, $period_label );

	// Generate advice based on context.
	$advice = supercharger_generate_insight_advice( $sentiment, $key_metric, $stats, $previous_stats, $changes, $modules, $period );

	return array(
		'sentiment' => $sentiment,
		'headline'  => $headline,
		'advice'    => $advice,
	);
}

/**
 * Get period label for insight headlines.
 *
 * @param string $period Period identifier.
 * @return string Localized period label.
 */
function supercharger_get_insight_period_label( string $period ): string {
	$labels = array(
		'today' => __( 'today', 'supercharger' ),
		'7d'    => __( 'this week', 'supercharger' ),
		'30d'   => __( 'this month', 'supercharger' ),
		'all'   => '',
	);
	return $labels[ $period ] ?? '';
}

/**
 * Generate insight for all-time mode.
 *
 * @param array $stats   Stats data.
 * @param array $modules Module stats.
 * @return array Insight data.
 */
function supercharger_generate_alltime_insight( array $stats, array $modules ): array {
	$impressions = (int) ( $stats['impressions'] ?? 0 );
	$visitors    = (int) ( $stats['unique_visitors'] ?? 0 );
	$clicks      = (int) ( $stats['clicks'] ?? 0 );
	$ctr         = (float) ( $stats['ctr'] ?? 0 );

	// No data — show neutral message (visibility decided by has_any_data flag).
	if ( 0 === $impressions ) {
		return array(
			'sentiment' => 'neutral',
			'headline'  => __( 'No activity recorded yet', 'supercharger' ),
			'advice'    => __( 'Enable AI modules on your posts to start tracking engagement.', 'supercharger' ),
		);
	}

	// Estimate sessions (rough approximation).
	$active_modules    = (int) ( $stats['active_modules'] ?? 1 );
	$sessions_estimate = $active_modules > 0 ? (int) round( $impressions / max( $active_modules, 1 ) ) : $impressions;

	$headline = sprintf(
		/* translators: 1: impressions count, 2: visitors count */
		__( 'Total: %1$s views from %2$s visitors', 'supercharger' ),
		supercharger_format_number( $impressions ),
		supercharger_format_number( $visitors )
	);

	$advice = sprintf(
		/* translators: 1: impressions, 2: clicks, 3: CTR percentage, 4: estimated sessions */
		__( '%1$s total impressions have generated %2$s clicks (%3$s%% CTR). Your AI modules have contributed to deeper site engagement across %4$s user sessions.', 'supercharger' ),
		supercharger_format_number( $impressions ),
		supercharger_format_number( $clicks ),
		supercharger_format_number( $ctr, 1 ),
		supercharger_format_number( $sessions_estimate )
	);

	return array(
		'sentiment' => 'neutral',
		'headline'  => $headline,
		'advice'    => $advice,
	);
}

/**
 * Generate insight for empty data state.
 *
 * @param string $period Period identifier.
 * @return array Insight data.
 */
function supercharger_generate_empty_insight( string $period ): array {
	// Always return neutral sentiment with appropriate message.
	// Banner visibility is controlled by has_any_data flag, not by sentiment.
	if ( 'today' === $period ) {
		return array(
			'sentiment' => 'neutral',
			'headline'  => __( 'No views recorded today yet', 'supercharger' ),
			'advice'    => __( 'Statistics update in real-time as visitors engage with your AI modules throughout the day.', 'supercharger' ),
		);
	}

	if ( '7d' === $period || '30d' === $period ) {
		return array(
			'sentiment' => 'neutral',
			'headline'  => __( 'No activity recorded for this period', 'supercharger' ),
			'advice'    => __( 'Enable AI modules on your posts to start tracking engagement and see how they impact your site.', 'supercharger' ),
		);
	}

	// 'all' period with no data.
	return array(
		'sentiment' => 'neutral',
		'headline'  => __( 'No activity recorded yet', 'supercharger' ),
		'advice'    => __( 'Enable AI modules on your posts to start tracking engagement.', 'supercharger' ),
	);
}

/**
 * Generate headline based on sentiment and key metric.
 *
 * @param string      $sentiment    Sentiment: positive, attention, neutral.
 * @param string|null $key_metric   Key metric that triggered the sentiment.
 * @param array|null  $key_change   Change data for key metric.
 * @param array       $stats        Stats data.
 * @param string      $period_label Localized period label.
 * @return string Localized headline.
 */
function supercharger_generate_insight_headline( string $sentiment, ?string $key_metric, ?array $key_change, array $stats, string $period_label ): string {
	$impressions  = (int) ( $stats['impressions'] ?? 0 );
	$change_label = $key_change['label'] ?? '';

	// Positive headlines.
	if ( 'positive' === $sentiment && $key_metric && $key_change ) {
		switch ( $key_metric ) {
			case 'impressions':
				return sprintf(
					/* translators: 1: change value like +25%, 2: period like "this week" */
					__( 'Growing! Views up %1$s %2$s', 'supercharger' ),
					$change_label,
					$period_label
				);

			case 'ctr':
				return sprintf(
					/* translators: 1: CTR value, 2: period */
					__( 'Engaging! CTR improved to %1$s%% %2$s', 'supercharger' ),
					supercharger_format_number( (float) ( $stats['ctr'] ?? 0 ), 1 ),
					$period_label
				);

			case 'unique_visitors':
				return sprintf(
					/* translators: 1: change value, 2: period */
					__( 'Expanding! %1$s more visitors %2$s', 'supercharger' ),
					$change_label,
					$period_label
				);

			case 'avg_read_time':
				return sprintf(
					/* translators: 1: change value, 2: period */
					__( 'Deeper reading! Time up %1$s %2$s', 'supercharger' ),
					$change_label,
					$period_label
				);
		}
	}

	// Attention headlines.
	if ( 'attention' === $sentiment && $key_metric && $key_change ) {
		switch ( $key_metric ) {
			case 'impressions':
				return sprintf(
					/* translators: 1: change value, 2: period */
					__( 'Slowing down. Views dropped %1$s %2$s', 'supercharger' ),
					$change_label,
					$period_label
				);

			case 'ctr':
				return sprintf(
					/* translators: 1: CTR value, 2: period */
					__( 'Check this. CTR dropped to %1$s%% %2$s', 'supercharger' ),
					supercharger_format_number( (float) ( $stats['ctr'] ?? 0 ), 1 ),
					$period_label
				);

			case 'unique_visitors':
				return sprintf(
					/* translators: 1: change value, 2: period */
					__( 'Fewer visitors. Down %1$s %2$s', 'supercharger' ),
					$change_label,
					$period_label
				);

			case 'avg_read_time':
				return sprintf(
					/* translators: 1: change value, 2: period */
					__( 'Less engagement. Read time down %1$s %2$s', 'supercharger' ),
					$change_label,
					$period_label
				);
		}
	}

	// Neutral headline.
	return sprintf(
		/* translators: 1: impressions count, 2: period */
		__( 'Steady. %1$s views %2$s', 'supercharger' ),
		supercharger_format_number( $impressions ),
		$period_label
	);
}

/**
 * Generate advice based on sentiment and context.
 *
 * @param string      $sentiment      Sentiment: positive, attention, neutral.
 * @param string|null $key_metric     Key metric that triggered the sentiment.
 * @param array       $stats          Current stats.
 * @param array|null  $previous_stats Previous period stats.
 * @param array|null  $changes        Changes data.
 * @param array       $modules        Module stats data.
 * @param string      $period         Period identifier.
 * @return string Localized advice text.
 */
function supercharger_generate_insight_advice( string $sentiment, ?string $key_metric, array $stats, ?array $previous_stats, ?array $changes, array $modules, string $period ): string {
	$impressions   = (int) ( $stats['impressions'] ?? 0 );
	$visitors      = (int) ( $stats['unique_visitors'] ?? 0 );
	$clicks        = (int) ( $stats['clicks'] ?? 0 );
	$ctr           = (float) ( $stats['ctr'] ?? 0 );
	$prev_ctr      = (float) ( $previous_stats['ctr'] ?? 0 );
	$prev_visitors = (int) ( $previous_stats['unique_visitors'] ?? 0 );

	// Find underperforming module.
	$underperforming = supercharger_find_underperforming_module( $modules );

	// Positive advice.
	if ( 'positive' === $sentiment ) {
		// Check for underperforming module first.
		if ( $underperforming ) {
			return sprintf(
				/* translators: 1: module name, 2: impressions, 3: CTR percentage */
				__( 'Good results overall. %1$s has %2$s views but only %3$s%% CTR — try moving it higher on the page or adjusting its display settings.', 'supercharger' ),
				$underperforming['title'],
				supercharger_format_number( $underperforming['impressions'] ),
				supercharger_format_number( $underperforming['ctr'], 1 )
			);
		}

		// Metric-specific advice.
		switch ( $key_metric ) {
			case 'impressions':
				return sprintf(
					/* translators: %s: clicks count */
					__( 'More users are discovering your content. Your AI modules generated %s clicks, helping visitors explore more pages on your site.', 'supercharger' ),
					supercharger_format_number( $clicks )
				);

			case 'ctr':
				return sprintf(
					/* translators: 1: current CTR, 2: previous CTR */
					__( 'Visitors are clicking through more often — %1$s%% now vs %2$s%% before. Your recommendations are becoming more relevant to your audience.', 'supercharger' ),
					supercharger_format_number( $ctr, 1 ),
					supercharger_format_number( $prev_ctr, 1 )
				);

			case 'unique_visitors':
				$new_visitors = max( 0, $visitors - $prev_visitors );
				return sprintf(
					/* translators: %s: new visitors count */
					__( '%s new visitors discovered your AI-enhanced content this period. More exposure means more potential for return visits and engagement.', 'supercharger' ),
					supercharger_format_number( $new_visitors )
				);

			case 'avg_read_time':
				$read_time_diff = supercharger_format_time_diff( (int) ( $stats['avg_read_time'] ?? 0 ), (int) ( $previous_stats['avg_read_time'] ?? 0 ) );
				return sprintf(
					/* translators: %s: time difference like "30 seconds" */
					__( 'Readers are spending %s longer with your content. Navigation modules like Key Moments and Summaries are helping users engage deeper.', 'supercharger' ),
					$read_time_diff
				);
		}

		// Generic positive advice.
		return __( 'All modules are performing well. Your AI-enhanced content is resonating with visitors — keep up the great work!', 'supercharger' );
	}

	// Attention advice.
	if ( 'attention' === $sentiment ) {
		// Check for specific module issue.
		if ( $underperforming ) {
			return sprintf(
				/* translators: 1: module name, 2: impressions, 3: CTR percentage */
				__( '%1$s shows %2$s impressions but only %3$s%% CTR — significantly below average. Review its placement or consider disabling it temporarily.', 'supercharger' ),
				$underperforming['title'],
				supercharger_format_number( $underperforming['impressions'] ),
				supercharger_format_number( $underperforming['ctr'], 1 )
			);
		}

		// Metric-specific advice.
		switch ( $key_metric ) {
			case 'impressions':
				return __( 'Fewer page views this period. Check if your most-viewed posts still have AI modules enabled. Traffic fluctuations can also be seasonal.', 'supercharger' );

			case 'ctr':
				return sprintf(
					/* translators: 1: previous CTR, 2: current CTR */
					__( 'Click-through rate dropped from %1$s%% to %2$s%%. Recommendations may need repositioning — modules placed above the fold typically perform 2-3x better.', 'supercharger' ),
					supercharger_format_number( $prev_ctr, 1 ),
					supercharger_format_number( $ctr, 1 )
				);

			case 'unique_visitors':
				$change_label = $changes['unique_visitors']['label'] ?? '';
				return sprintf(
					/* translators: %s: change value like "-15%" */
					__( 'Visitor count is down %s. This often correlates with search ranking changes or content freshness. Focus optimization efforts on your best-performing pages first.', 'supercharger' ),
					$change_label
				);

			case 'avg_read_time':
				return __( 'Readers are spending less time on pages. Check if Key Moments and Content Summaries are displaying correctly on your most popular content.', 'supercharger' );
		}
	}

	// Neutral advice - depends on performance level.
	$disabled_modules_count = supercharger_count_disabled_modules( $modules );
	$active_modules         = (int) ( $stats['active_modules'] ?? 0 );

	// Good performance: positive message without call to action.
	if ( $impressions >= 100 && $ctr >= 2 ) {
		return sprintf(
			/* translators: 1: impressions, 2: CTR percentage */
			__( 'Consistent performance with %1$s views and %2$s%% CTR. All modules are active — your content strategy is working well.', 'supercharger' ),
			supercharger_format_number( $impressions ),
			supercharger_format_number( $ctr, 1 )
		);
	}

	// Modest results with disabled modules - suggest enabling more.
	if ( $disabled_modules_count > 0 ) {
		return sprintf(
			/* translators: %d: number of disabled modules */
			__( 'Steady results. You have %d modules not yet enabled — activating them could help boost engagement.', 'supercharger' ),
			$disabled_modules_count
		);
	}

	// Modest results, all modules active.
	return sprintf(
		/* translators: %d: number of active modules */
		__( 'Steady results with %d active modules. Traffic naturally fluctuates — continue monitoring trends over time.', 'supercharger' ),
		$active_modules
	);
}

/**
 * Count disabled modules that are accessible by current license.
 *
 * @param array $modules Module stats data.
 * @return int Number of disabled but accessible modules.
 */
function supercharger_count_disabled_modules( array $modules ): int {
	$count = 0;

	foreach ( $modules as $module ) {
		if ( ! empty( $module['accessible'] ) && empty( $module['enabled'] ) ) {
			++$count;
		}
	}

	return $count;
}

/**
 * Find underperforming module from stats.
 *
 * Looks for modules with high impressions but low CTR.
 *
 * @param array $modules Module stats data.
 * @return array|null Underperforming module data or null.
 */
function supercharger_find_underperforming_module( array $modules ): ?array {
	$underperforming_ctr     = 1.5;
	$min_impressions_for_ctr = 50;

	$candidates = array();

	foreach ( $modules as $module ) {
		// Skip modules that don't track clicks.
		$tracked = $module['tracked_metrics'] ?? array();
		if ( empty( $tracked['clicks'] ) ) {
			continue;
		}

		// Skip if not accessible/enabled.
		if ( empty( $module['accessible'] ) || empty( $module['enabled'] ) ) {
			continue;
		}

		$stats       = $module['stats'] ?? $module;
		$impressions = (int) ( $stats['impressions'] ?? 0 );
		$ctr         = (float) ( $stats['ctr'] ?? 0 );

		if ( $impressions >= $min_impressions_for_ctr && $ctr < $underperforming_ctr ) {
			$candidates[] = array(
				'slug'        => $module['slug'] ?? '',
				'title'       => $module['title'] ?? '',
				'impressions' => $impressions,
				'ctr'         => $ctr,
				'score'       => $impressions * ( 1 / max( $ctr, 0.1 ) ),
			);
		}
	}

	if ( empty( $candidates ) ) {
		return null;
	}

	// Return the worst performing one.
	usort(
		$candidates,
		function ( $a, $b ) {
			return $b['score'] <=> $a['score'];
		}
	);

	return $candidates[0];
}

/**
 * Format time difference between two durations.
 *
 * @param int $current  Current duration in seconds.
 * @param int $previous Previous duration in seconds.
 * @return string Formatted time difference.
 */
function supercharger_format_time_diff( int $current, int $previous ): string {
	$diff = abs( $current - $previous );

	if ( $diff < 60 ) {
		return sprintf(
			/* translators: %d: number of seconds */
			_n( '%d second', '%d seconds', $diff, 'supercharger' ),
			$diff
		);
	}

	$minutes = (int) round( $diff / 60 );
	return sprintf(
		/* translators: %d: number of minutes */
		_n( '%d minute', '%d minutes', $minutes, 'supercharger' ),
		$minutes
	);
}
