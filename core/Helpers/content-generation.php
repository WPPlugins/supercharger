<?php
/**
 * Content generation helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_content_generator' ) ) {
	/**
	 * Get Content Generator instance.
	 *
	 * @return \Supercharger\Core\ContentGeneration\Content_Generator Content Generator instance.
	 */
	function supercharger_content_generator() {
		return \Supercharger\Core\ContentGeneration\Content_Generator::instance();
	}
}

if ( ! function_exists( 'supercharger_register_generation_task' ) ) {
	/**
	 * Register a content generation task.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $task_id     Task ID.
	 * @param array  $config      Task configuration.
	 * @return void
	 */
	function supercharger_register_generation_task( string $module_slug, string $task_id, array $config ): void {
		supercharger_content_generator()->register_task( $module_slug, $task_id, $config );
	}
}

if ( ! function_exists( 'supercharger_generate_content' ) ) {
	/**
	 * Generate content for a post.
	 *
	 * @param int|\WP_Post $post        Post ID or object.
	 * @param string|null  $module_slug Optional module slug to filter tasks.
	 * @param string|null  $task_id     Optional task ID to run specific task.
	 * @param bool         $force       Force generation even if content is up to date.
	 * @return array Generation results.
	 */
	function supercharger_generate_content( $post, ?string $module_slug = null, ?string $task_id = null, bool $force = false ): array {
		return supercharger_content_generator()->generate_content( $post, $module_slug, $task_id, $force );
	}
}

if ( ! function_exists( 'supercharger_get_schedule_display_name' ) ) {
	/**
	 * Get human-readable name for cron schedule frequency.
	 *
	 * @param string $frequency Cron schedule frequency slug (e.g. 'supercharger_15min').
	 * @return string Human-readable frequency name.
	 */
	function supercharger_get_schedule_display_name( string $frequency ): string {
		$schedules = wp_get_schedules();

		if ( isset( $schedules[ $frequency ]['display'] ) ) {
			return $schedules[ $frequency ]['display'];
		}

		return $frequency;
	}
}
