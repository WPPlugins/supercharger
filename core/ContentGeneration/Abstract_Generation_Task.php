<?php
/**
 * Abstract Generation Task
 *
 * Base class for all content generation tasks.
 *
 * @package Supercharger\Core\ContentGeneration
 * @since 1.0.0
 */

declare(strict_types=1);

namespace Supercharger\Core\ContentGeneration;

use WP_Post;

use Supercharger\Core\Utils\Content_Utils;

/**
 * Abstract class Abstract_Generation_Task
 *
 * Provides base functionality for all generation tasks.
 */
abstract class Abstract_Generation_Task implements Generation_Task_Interface {
	/**
	 * The module slug this task belongs to.
	 *
	 * @var string
	 */
	protected string $module_slug;

	/**
	 * The unique task identifier.
	 *
	 * @var string
	 */
	protected string $task_id;

	/**
	 * Task configuration array.
	 *
	 * @var array<string, mixed>
	 */
	protected array $config;

	/**
	 * Constructor.
	 *
	 * @param string               $module_slug The module slug.
	 * @param string               $task_id     The task ID.
	 * @param array<string, mixed> $config      Task configuration.
	 */
	public function __construct( string $module_slug, string $task_id, array $config ) {
		$this->module_slug = $module_slug;
		$this->task_id     = $task_id;
		$this->config      = $config;
	}

	/**
	 * Get the task ID.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return $this->task_id;
	}

	/**
	 * Get the module slug.
	 *
	 * @return string
	 */
	public function get_module_slug(): string {
		return $this->module_slug;
	}

	/**
	 * Get the task title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return $this->config['title'] ?? ucwords( str_replace( array( '_', '-' ), ' ', $this->task_id ) );
	}

	/**
	 * Get the task description.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return $this->config['description'] ?? '';
	}

	/**
	 * Get the task configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function get_config(): array {
		return $this->config;
	}

	/**
	 * Get a specific config value.
	 *
	 * @param string $key     The config key.
	 * @param mixed  $default Default value if key not found.
	 * @return mixed
	 */
	public function get_config_value( string $key, $default = null ) {
		return $this->config[ $key ] ?? $default;
	}

	/**
	 * Get the meta key for storing generated content.
	 *
	 * @return string
	 */
	protected function get_content_meta_key(): string {
		return "_supercharger_{$this->module_slug}_{$this->task_id}_content";
	}

	/**
	 * Get the meta key for storing the task hash.
	 *
	 * @return string
	 */
	protected function get_hash_meta_key(): string {
		return "_supercharger_{$this->module_slug}_{$this->task_id}_hash";
	}

	/**
	 * Get the meta key for storing generation timestamp.
	 *
	 * @return string
	 */
	protected function get_timestamp_meta_key(): string {
		return "_supercharger_{$this->module_slug}_{$this->task_id}_timestamp";
	}

	/**
	 * Get the meta key for storing task status.
	 *
	 * @return string
	 */
	protected function get_status_meta_key(): string {
		return "_supercharger_{$this->module_slug}_{$this->task_id}_status";
	}

	/**
	 * Get the meta key for storing skip reason.
	 *
	 * @return string
	 */
	protected function get_skip_reason_meta_key(): string {
		return "_supercharger_{$this->module_slug}_{$this->task_id}_skip_reason";
	}

	/**
	 * Get the meta key for storing skip timestamp.
	 *
	 * @return string
	 */
	protected function get_skip_timestamp_meta_key(): string {
		return "_supercharger_{$this->module_slug}_{$this->task_id}_skip_timestamp";
	}

	/**
	 * Get the meta key for storing override content.
	 *
	 * @return string
	 */
	protected function get_override_meta_key(): string {
		return "_supercharger_{$this->module_slug}_{$this->task_id}_override";
	}

	/**
	 * Get the meta key for override enabled flag.
	 *
	 * @return string
	 */
	protected function get_use_override_meta_key(): string {
		return "_supercharger_{$this->module_slug}_{$this->task_id}_use_override";
	}

	// =========================================================================
	// CONTENT OVERRIDE METHODS
	// =========================================================================

	/**
	 * Check if this task supports content override.
	 *
	 * @return bool
	 */
	public function supports_override(): bool {
		return (bool) $this->get_config_value( 'supports_override', false );
	}

	/**
	 * Get the override field type.
	 *
	 * @return string 'text', 'textarea', or 'repeater'
	 */
	public function get_override_field_type(): string {
		return $this->get_config_value( 'override_field_type', 'textarea' );
	}

	/**
	 * Get the override field configuration.
	 *
	 * @return array<string, mixed>
	 */
	public function get_override_field_config(): array {
		return $this->get_config_value( 'override_field_config', array() );
	}

	/**
	 * Check if override is enabled for a post.
	 *
	 * @param int $post_id The post ID.
	 * @return bool
	 */
	public function has_override_enabled( int $post_id ): bool {
		if ( ! $this->supports_override() ) {
			return false;
		}

		return (bool) get_post_meta( $post_id, $this->get_use_override_meta_key(), true );
	}

	/**
	 * Get override content for a post.
	 *
	 * @param int $post_id The post ID.
	 * @return string|null
	 */
	public function get_override_content( int $post_id ): ?string {
		if ( ! $this->supports_override() ) {
			return null;
		}

		$content = get_post_meta( $post_id, $this->get_override_meta_key(), true );
		return ! empty( $content ) ? $content : null;
	}

	/**
	 * Save override content for a post.
	 *
	 * @param int    $post_id The post ID.
	 * @param string $content The override content.
	 * @return bool
	 */
	public function save_override_content( int $post_id, string $content ): bool {
		if ( ! $this->supports_override() ) {
			return false;
		}

		return (bool) update_post_meta( $post_id, $this->get_override_meta_key(), $content );
	}

	/**
	 * Set whether to use override for a post.
	 *
	 * @param int  $post_id The post ID.
	 * @param bool $enabled Whether to use override.
	 * @return bool
	 */
	public function set_use_override( int $post_id, bool $enabled ): bool {
		if ( ! $this->supports_override() ) {
			return false;
		}

		if ( $enabled ) {
			return (bool) update_post_meta( $post_id, $this->get_use_override_meta_key(), '1' );
		}

		return delete_post_meta( $post_id, $this->get_use_override_meta_key() );
	}

	/**
	 * Delete override data for a post.
	 *
	 * @param int $post_id The post ID.
	 * @return void
	 */
	public function delete_override( int $post_id ): void {
		delete_post_meta( $post_id, $this->get_override_meta_key() );
		delete_post_meta( $post_id, $this->get_use_override_meta_key() );
	}

	/**
	 * Get stored content for a post.
	 *
	 * If override is enabled and has content, returns override content.
	 * Otherwise returns AI-generated content.
	 *
	 * @param int $post_id The post ID.
	 * @return string|null
	 */
	public function get_stored_content( int $post_id ): ?string {
		// Check override first.
		if ( $this->has_override_enabled( $post_id ) ) {
			$override = $this->get_override_content( $post_id );
			if ( ! empty( $override ) ) {
				return $override;
			}
		}

		$content = get_post_meta( $post_id, $this->get_content_meta_key(), true );
		return ! empty( $content ) ? $content : null;
	}

	/**
	 * Get AI-generated content only (ignoring override).
	 *
	 * @param int $post_id The post ID.
	 * @return string|null
	 */
	public function get_ai_content( int $post_id ): ?string {
		$content = get_post_meta( $post_id, $this->get_content_meta_key(), true );
		return ! empty( $content ) ? $content : null;
	}

	/**
	 * Save generated content to post meta.
	 *
	 * @param int    $post_id The post ID.
	 * @param string $content The content to save.
	 * @return bool
	 */
	protected function save_content( int $post_id, string $content ): bool {
		$content_key = $this->get_content_meta_key();
		$result      = update_post_meta( $post_id, $content_key, $content );

		// update_post_meta returns false if the value is the same, or meta_id if updated/added.
		// For our purposes, we should verify the content was actually saved.
		if ( false === $result ) {
			// Check if the content is already the same (not an error).
			$existing_content = get_post_meta( $post_id, $content_key, true );
			if ( $existing_content === $content ) {
				// Content is the same, treat as success.
				supercharger_log_debug(
					"Content already exists and is identical for task {$this->module_slug}/{$this->task_id} on post {$post_id}",
					'generation_task',
					null,
					'save_content',
					array(
						'post_id'     => $post_id,
						'module_slug' => $this->module_slug,
						'task_id'     => $this->task_id,
					)
				);
				$result = true;
			} else {
				supercharger_log_error(
					"Failed to save content for task {$this->module_slug}/{$this->task_id} on post {$post_id}",
					'generation_task',
					null,
					'save_content',
					array(
						'post_id'     => $post_id,
						'module_slug' => $this->module_slug,
						'task_id'     => $this->task_id,
					)
				);
				return false;
			}
		} else {
			supercharger_log_success(
				"Content saved successfully for task {$this->module_slug}/{$this->task_id} on post {$post_id}",
				'generation_task',
				null,
				'save_content',
				array(
					'post_id'     => $post_id,
					'module_slug' => $this->module_slug,
					'task_id'     => $this->task_id,
				)
			);
		}

		// Update timestamp, hash, and mark as generated.
		update_post_meta( $post_id, $this->get_timestamp_meta_key(), time() );
		update_post_meta( $post_id, $this->get_hash_meta_key(), $this->get_task_hash( $post_id ) );

		$this->mark_as_generated( $post_id );

		return true;
	}

	/**
	 * Save custom metadata for this task.
	 *
	 * @param int    $post_id The post ID.
	 * @param string $key     The meta key suffix.
	 * @param mixed  $value   The value to save.
	 * @return bool
	 */
	protected function save_metadata( int $post_id, string $key, $value ): bool {
		$meta_key = "_supercharger_{$this->module_slug}_{$this->task_id}_{$key}";
		return (bool) update_post_meta( $post_id, $meta_key, $value );
	}

	/**
	 * Get custom metadata for this task.
	 *
	 * @param int    $post_id The post ID.
	 * @param string $key     The meta key suffix.
	 * @param mixed  $default Default value if not found.
	 * @return mixed
	 */
	protected function get_metadata( int $post_id, string $key, $default = null ) {
		$meta_key = "_supercharger_{$this->module_slug}_{$this->task_id}_{$key}";
		$value    = get_post_meta( $post_id, $meta_key, true );
		return ! empty( $value ) ? $value : $default;
	}

	/**
	 * Get task hash for tracking changes.
	 *
	 * @param int $post_id The post ID.
	 * @return string
	 */
	public function get_task_hash( int $post_id ): string {
		$hash_data = array(
			'module_slug'        => $this->module_slug,
			'task_id'            => $this->task_id,
			'hash_includes_deps' => $this->get_hash_bind_settings(),
		);

		// Allow tasks to include post content in hash if needed.
		if ( $this->get_config_value( 'hash_includes_content', true ) ) {
			$post = get_post( $post_id );
			if ( $post ) {
				$hash_data['content'] = Content_Utils::normalize_for_hash( $post->post_content );
			}
		}

		return md5( wp_json_encode( $hash_data ) );
	}

	/**
	 * Get normalized content for a post.
	 *
	 * Used for content comparison with threshold.
	 *
	 * @param int $post_id The post ID.
	 * @return string Normalized content.
	 */
	public function get_normalized_content( int $post_id ): string {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return '';
		}

		return Content_Utils::normalize_for_hash( $post->post_content );
	}

	/**
	 * Get settings that should be included in task hash.
	 *
	 * @return array<string, mixed>
	 */
	public function get_hash_bind_settings(): array {
		$module_dir = SUPERCHARGER_PLUGIN_DIR . 'modules/' . $this->module_slug;

		$interface_manager = \Supercharger\Core\Managers\Universal_Interface_Manager::instance();

		return $interface_manager->get_hash_bind_settings( $this->module_slug, $module_dir );
	}

	/**
	 * Check if content needs generation.
	 *
	 * Excludes tasks that are marked as skipped or have override enabled.
	 *
	 * @param int $post_id The post ID.
	 * @return bool
	 */
	public function needs_generation( int $post_id ): bool {
		// Check if override is enabled - skip generation.
		if ( $this->has_override_enabled( $post_id ) ) {
			return false;
		}

		// Check if post is excluded from generation.
		if ( $this->is_post_excluded_from_generation( $post_id ) ) {
			return false;
		}

		// Check if task is marked as skipped.
		$status = get_post_meta( $post_id, $this->get_status_meta_key(), true );
		if ( 'skipped' === $status ) {
			return false;
		}

		// Check if AI content exists (not override).
		$content = $this->get_ai_content( $post_id );
		if ( empty( $content ) ) {
			return true;
		}

		// Check if hash has changed.
		$stored_hash  = get_post_meta( $post_id, $this->get_hash_meta_key(), true );
		$current_hash = $this->get_task_hash( $post_id );

		if ( $stored_hash !== $current_hash ) {
			supercharger_log_debug(
				"Task {$this->module_slug}/{$this->task_id} needs generation for post {$post_id}: hash changed (stored: {$stored_hash}, current: {$current_hash})",
				'generation_task',
				null,
				'needs_generation',
				array(
					'post_id'      => $post_id,
					'module_slug'  => $this->module_slug,
					'task_id'      => $this->task_id,
					'stored_hash'  => $stored_hash,
					'current_hash' => $current_hash,
				)
			);
			return true;
		}

		return false;
	}

	/**
	 * Check if post is excluded from generation.
	 *
	 * @param int $post_id The post ID.
	 * @return bool
	 */
	protected function is_post_excluded_from_generation( int $post_id ): bool {
		return (bool) get_post_meta( $post_id, '_supercharger_post_excluded_generation', true );
	}

	/**
	 * Mark task as skipped.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $reason  Skip reason.
	 * @return void
	 */
	public function mark_as_skipped( int $post_id, string $reason ): void {
		update_post_meta( $post_id, $this->get_status_meta_key(), 'skipped' );
		update_post_meta( $post_id, $this->get_skip_reason_meta_key(), $reason );
		update_post_meta( $post_id, $this->get_skip_timestamp_meta_key(), time() );
	}

	/**
	 * Mark task as generated.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function mark_as_generated( int $post_id ): void {
		update_post_meta( $post_id, $this->get_status_meta_key(), 'generated' );
		delete_post_meta( $post_id, $this->get_skip_reason_meta_key() );
		delete_post_meta( $post_id, $this->get_skip_timestamp_meta_key() );
	}

	/**
	 * Clear skip flags for this task.
	 *
	 * Called when post is updated, allowing it to be reprocessed.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function clear_skip_flags( int $post_id ): void {
		delete_post_meta( $post_id, $this->get_status_meta_key() );
		delete_post_meta( $post_id, $this->get_skip_reason_meta_key() );
		delete_post_meta( $post_id, $this->get_skip_timestamp_meta_key() );
	}

	/**
	 * Process the AI response and store the content.
	 *
	 * @param int    $post_id  The post ID.
	 * @param string $response The AI response.
	 * @return bool
	 */
	public function process_response( int $post_id, string $response ): bool {
		// Default implementation just saves the response as-is.
		// Child classes can override this for custom processing.
		$processed_content = $this->process_ai_response( $response );

		if ( empty( $processed_content ) ) {
			supercharger_log_error(
				"Empty content after processing response for task {$this->module_slug}/{$this->task_id} on post {$post_id}",
				'generation_task',
				null,
				'process_response',
				array(
					'post_id'     => $post_id,
					'module_slug' => $this->module_slug,
					'task_id'     => $this->task_id,
				)
			);
			return false;
		}

		supercharger_log_debug(
			"Processing response for task {$this->module_slug}/{$this->task_id} on post {$post_id}, content length: " . strlen( $processed_content ),
			'generation_task',
			null,
			'process_response',
			array(
				'post_id'        => $post_id,
				'module_slug'    => $this->module_slug,
				'task_id'        => $this->task_id,
				'content_length' => strlen( $processed_content ),
			)
		);

		return $this->save_content( $post_id, $processed_content );
	}

	/**
	 * Process AI response content.
	 * Override this method in child classes for custom processing.
	 *
	 * @param string $response The raw AI response.
	 * @return string The processed content.
	 */
	protected function process_ai_response( string $response ): string {
		return trim( $response );
	}

	/**
	 * Build the prompt for the AI API.
	 * Must be implemented by child classes.
	 *
	 * @param WP_Post $post The post object.
	 * @return string
	 */
	abstract public function build_prompt( WP_Post $post ): string;

	/**
	 * Get dummy response for dry run mode.
	 *
	 * This method allows tasks to provide custom dummy responses for testing.
	 * Tasks can specify a 'dummy_response' in their config as:
	 * - A callable (e.g., array($this, 'build_dummy_summary'))
	 * - A string (static dummy response)
	 * - null (uses default format)
	 *
	 * @param WP_Post $post The post object.
	 * @return string The dummy response content.
	 */
	public function get_dummy_response( WP_Post $post ): string {
		$dummy_config = $this->get_config_value( 'dummy_response', null );

		// If callable, execute it with post parameter.
		if ( is_callable( $dummy_config ) ) {
			return (string) call_user_func( $dummy_config, $post );
		}

		// If string, return as-is.
		if ( is_string( $dummy_config ) && ! empty( $dummy_config ) ) {
			return $dummy_config;
		}

		// Default format: realistic dummy response.
		return sprintf(
			'This is a dummy %s response for dry run mode. Post: "%s" (ID: %d). In production, this would contain the actual generated content for the %s task.',
			$this->get_title(),
			$post->post_title,
			$post->ID,
			$this->task_id
		);
	}
}
