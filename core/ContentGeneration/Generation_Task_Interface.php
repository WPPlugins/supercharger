<?php
/**
 * Generation Task Interface
 *
 * Defines the contract for content generation tasks.
 *
 * @package Supercharger\Core\ContentGeneration
 * @since 1.0.0
 */

declare(strict_types=1);

namespace Supercharger\Core\ContentGeneration;

use WP_Post;

/**
 * Interface Generation_Task_Interface
 *
 * Defines methods that all generation tasks must implement.
 */
interface Generation_Task_Interface {
	/**
	 * Get the unique identifier for this task.
	 *
	 * @return string The task ID.
	 */
	public function get_id(): string;

	/**
	 * Get the human-readable title for this task.
	 *
	 * @return string The task title.
	 */
	public function get_title(): string;

	/**
	 * Get the description of what this task does.
	 *
	 * @return string The task description.
	 */
	public function get_description(): string;

	/**
	 * Build the prompt to send to the AI API based on post content.
	 *
	 * @param WP_Post $post The WordPress post object.
	 * @return string The generated prompt.
	 */
	public function build_prompt( WP_Post $post ): string;

	/**
	 * Process the response from the AI API and store the result.
	 *
	 * @param int    $post_id  The post ID.
	 * @param string $response The AI response to process.
	 * @return bool True on success, false on failure.
	 */
	public function process_response( int $post_id, string $response ): bool;

	/**
	 * Get the stored generated content for a post.
	 *
	 * @param int $post_id The post ID.
	 * @return string|null The stored content or null if not found.
	 */
	public function get_stored_content( int $post_id ): ?string;

	/**
	 * Check if content needs to be generated or regenerated for a post.
	 *
	 * @param int $post_id The post ID.
	 * @return bool True if generation is needed, false otherwise.
	 */
	public function needs_generation( int $post_id ): bool;

	/**
	 * Get a hash representing the current state of the task configuration.
	 * Used to detect when content should be regenerated due to config changes.
	 *
	 * @param int $post_id The post ID.
	 * @return string The hash string.
	 */
	public function get_task_hash( int $post_id ): string;
}
