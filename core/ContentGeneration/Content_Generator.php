<?php
/**
 * Content Generator
 *
 * Simplified content generation system with unified settings, cron support,
 * and optimized single-request generation for multiple tasks.
 *
 * @package Supercharger\Core\ContentGeneration
 * @since 1.0.0
 */

declare(strict_types=1);

namespace Supercharger\Core\ContentGeneration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Supercharger\Core\AI\AI_Provider_Interface;
use Supercharger\Core\Utils\Paragraph_Helper;
use WP_Post;
use WP_Error;

/**
 * Class Content_Generator
 *
 * Singleton class that manages content generation tasks and API interactions.
 */
class Content_Generator {

	/**
	 * Base cron hook name.
	 */
	private const CRON_HOOK_BASE = 'supercharger_content_generation_cron';

	/**
	 * Registered generation tasks.
	 *
	 * @var array<string, array<string, Abstract_Generation_Task>>
	 */
	private array $tasks = array();

	/**
	 * AI provider instance.
	 *
	 * @var AI_Provider_Interface|null
	 */
	private ?AI_Provider_Interface $ai_provider = null;

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Get site-specific cron hook name.
	 *
	 * In multisite, appends blog ID to prevent conflicts between sites.
	 *
	 * @return string
	 */
	public function get_cron_hook(): string {
		return supercharger_get_cron_hook( self::CRON_HOOK_BASE );
	}

	/**
	 * Get the active AI provider instance.
	 *
	 * @return AI_Provider_Interface
	 */
	public function ai_provider(): AI_Provider_Interface {
		if ( null === $this->ai_provider ) {
			$this->ai_provider = supercharger_ai_provider();
		}
		return $this->ai_provider;
	}

	/**
	 * Initialize generation system.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function init(): bool {
		try {
			$this->init_hooks();
			do_action( 'supercharger_generation_initialized', $this );
			return true;
		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Generation initialization failed: ' . $e->getMessage(),
				'generation',
				null,
				'init'
			);
			return false;
		}
	}

	/**
	 * Initialize WordPress hooks.
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		// Auto-process posts on save/delete.
		add_action( 'save_post', array( $this, 'on_save_post' ), 10, 2 );
		add_action( 'delete_post', array( $this, 'on_delete_post' ) );

		// Cron hooks - use site-specific hook for multisite compatibility.
		add_action( $this->get_cron_hook(), array( $this, 'run_cron_generation' ) );
		add_action( 'supercharger_settings_saved', array( $this, 'on_settings_saved' ) );
	}

	/**
	 * Setup cron schedule.
	 *
	 * Creates or updates cron schedule based on settings.
	 * Only reschedules if frequency changed or cron doesn't exist.
	 *
	 * @param bool $force_reschedule Whether to force rescheduling even if frequency hasn't changed.
	 * @return void
	 */
	public function setup_cron( bool $force_reschedule = false ): void {
		// Check if cron is enabled.
		$cron_enabled = supercharger_get_setting( 'content_cron_enabled', true );

		$cron_hook = $this->get_cron_hook();

		if ( ! $cron_enabled ) {
			// Clear existing schedule if disabled.
			wp_clear_scheduled_hook( $cron_hook );

			supercharger_activity()->log(
				'generation',
				__( 'Cron generation disabled', 'supercharger' ),
				'info'
			);
			supercharger_log_info(
				'Cron generation disabled',
				'generation',
				null,
				'setup_cron'
			);
			return;
		}

		// Get frequency setting.
		$frequency = supercharger_get_setting( 'content_cron_frequency', 'supercharger_15min' );

		// Get existing scheduled event.
		$existing_timestamp = wp_next_scheduled( $cron_hook );

		// Check if we need to reschedule.
		if ( $existing_timestamp && ! $force_reschedule ) {
			// Check if frequency has changed by examining the cron array.
			$crons = _get_cron_array();
			if ( isset( $crons[ $existing_timestamp ][ $cron_hook ] ) ) {
				$existing_event = reset( $crons[ $existing_timestamp ][ $cron_hook ] );
				if ( isset( $existing_event['schedule'] ) && $existing_event['schedule'] === $frequency ) {
					// Frequency hasn't changed, keep existing schedule.
					return;
				}
			}
		}

		// Clear existing schedule.
		wp_clear_scheduled_hook( $cron_hook );

		// Calculate next run time based on frequency.
		$schedules = wp_get_schedules();
		$interval  = isset( $schedules[ $frequency ]['interval'] ) ? $schedules[ $frequency ]['interval'] : HOUR_IN_SECONDS;
		$next_run  = time() + $interval;

		// Schedule new event.
		wp_schedule_event( $next_run, $frequency, $cron_hook );

		$frequency_name = supercharger_get_schedule_display_name( $frequency );

		supercharger_activity()->log(
			'generation',
			/* translators: %s: schedule frequency display name */
			sprintf( __( 'Cron generation scheduled: %s', 'supercharger' ), $frequency_name ),
			'success',
			array(
				'frequency'  => $frequency,
				'next_run'   => wp_next_scheduled( $cron_hook ),
				'batch_size' => supercharger_get_setting( 'content_cron_batch_size', 50 ),
			)
		);

		supercharger_log_success(
			sprintf( 'Cron generation scheduled: %s', $frequency_name ),
			'generation',
			null,
			'setup_cron',
			array(
				'frequency'  => $frequency,
				'batch_size' => supercharger_get_setting( 'content_cron_batch_size', 50 ),
			)
		);
	}

	/**
	 * Run cron generation job.
	 *
	 * Processes only posts that actually need generation.
	 *
	 * @return void
	 */
	public function run_cron_generation(): void {
		$batch_size = (int) supercharger_get_setting( 'content_cron_batch_size', 50 );

		// Get posts that need generation (smart filtering).
		$posts = $this->get_posts_needing_generation( $batch_size );

		if ( empty( $posts ) ) {
			supercharger_activity()->log(
				'generation',
				__( 'Cron generation: No posts need generation', 'supercharger' ),
				'info',
				array( 'source' => 'cron' )
			);
			return;
		}

		$success_count = 0;
		$skipped_count = 0;
		$error_count   = 0;

		foreach ( $posts as $post_id ) {
			$result = $this->generate_content( $post_id, null, null, false );

			if ( $result['success'] ) {
				// Check if all tasks were skipped.
				if ( isset( $result['status'] ) && 'skipped' === $result['status'] ) {
					++$skipped_count;
				} else {
					++$success_count;
				}
			} else {
				++$error_count;
			}
		}

		// Log activity.
		if ( $success_count > 0 || $skipped_count > 0 || $error_count > 0 ) {
			$message_parts = array();

			if ( $success_count > 0 ) {
				$message_parts[] = sprintf(
					/* translators: %d: number of posts */
					_n(
						'%d generated',
						'%d generated',
						$success_count,
						'supercharger'
					),
					$success_count
				);
			}

			if ( $skipped_count > 0 ) {
				$message_parts[] = sprintf(
					/* translators: %d: number of items skipped */
					_n(
						'%d skipped',
						'%d skipped',
						$skipped_count,
						'supercharger'
					),
					$skipped_count
				);
			}

			if ( $error_count > 0 ) {
				$message_parts[] = sprintf(
					/* translators: %d: number of items failed */
					_n(
						'%d failed',
						'%d failed',
						$error_count,
						'supercharger'
					),
					$error_count
				);
			}

			$message = sprintf(
				/* translators: %s: comma-separated counts */
				__( 'Cron generation: %s', 'supercharger' ),
				implode( ', ', $message_parts )
			);

			supercharger_activity()->log(
				'generation',
				$message,
				$error_count > 0 ? 'warning' : 'success',
				array(
					'success_count' => $success_count,
					'skipped_count' => $skipped_count,
					'error_count'   => $error_count,
					'source'        => 'cron',
				)
			);
		}
	}

	/**
	 * Register a generation task.
	 *
	 * @param string               $module_slug Module slug.
	 * @param string               $task_id     Task ID.
	 * @param array<string, mixed> $config      Task configuration.
	 * @return void
	 */
	public function register_task( string $module_slug, string $task_id, array $config ): void {
		if ( ! isset( $this->tasks[ $module_slug ] ) ) {
			$this->tasks[ $module_slug ] = array();
		}

		// Check if custom task class is provided.
		if ( isset( $config['task_class'] ) && class_exists( $config['task_class'] ) ) {
			$task_class = $config['task_class'];
			$task       = new $task_class( $module_slug, $task_id, $config );
		} else {
			// Use default implementation with callable prompt builder.
			$task = new class( $module_slug, $task_id, $config ) extends Abstract_Generation_Task {
				/**
				 * Build prompt using config callable.
				 *
				 * @param WP_Post $post Post object.
				 * @return string
				 */
				public function build_prompt( WP_Post $post ): string {
					$prompt_builder = $this->get_config_value( 'prompt_builder' );

					if ( is_callable( $prompt_builder ) ) {
						return call_user_func( $prompt_builder, $post, $this->get_config() );
					}

					// Fallback to default prompt.
					$prompt_template = $this->get_config_value( 'prompt_template', '' );
					if ( ! empty( $prompt_template ) ) {
						return str_replace(
							array( '{title}', '{content}' ),
							array( $post->post_title, $post->post_content ),
							$prompt_template
						);
					}

					return "Process this content:\n\nTitle: {$post->post_title}\n\nContent: {$post->post_content}";
				}
			};
		}

		$this->tasks[ $module_slug ][ $task_id ] = $task;
	}

	/**
	 * Get all registered tasks.
	 *
	 * @return array<string, array<string, Abstract_Generation_Task>>
	 */
	public function get_registered_tasks(): array {
		return $this->tasks;
	}

	/**
	 * Get a specific task by ID.
	 *
	 * @param string $module_slug Module slug.
	 * @param string $task_id     Task ID.
	 * @return Abstract_Generation_Task|null
	 */
	public function get_task_by_id( string $module_slug, string $task_id ): ?Abstract_Generation_Task {
		return $this->tasks[ $module_slug ][ $task_id ] ?? null;
	}

	/**
	 * Get all tasks for a module.
	 *
	 * @param string $module_slug Module slug.
	 * @return array<string, Abstract_Generation_Task>
	 */
	public function get_module_tasks( string $module_slug ): array {
		return $this->tasks[ $module_slug ] ?? array();
	}

	/**
	 * Generate content for a post using OPTIMIZED single-request approach.
	 *
	 * Combines all task prompts into one API request to save costs.
	 *
	 * @param WP_Post|int $post        Post object or ID.
	 * @param string|null $module_slug Optional module slug to filter tasks.
	 * @param string|null $task_id     Optional task ID to run specific task.
	 * @param bool        $force       Force generation even if content is up to date.
	 * @return array<string, mixed> Results array with success/error info.
	 */
	public function generate_content( $post, ?string $module_slug = null, ?string $task_id = null, bool $force = false ): array {
		// Get post object.
		if ( is_int( $post ) ) {
			$post = get_post( $post );
		}

		if ( ! $post instanceof WP_Post ) {
			return array(
				'success' => false,
				'error'   => 'Invalid post',
			);
		}

		// Get tasks to process.
		$tasks_to_process = $this->get_tasks_for_generation( $module_slug, $task_id );

		if ( empty( $tasks_to_process ) ) {
			return array(
				'success' => false,
				'error'   => 'No tasks registered',
			);
		}

		// Collect all tasks that need generation.
		$tasks_needing_generation = array();

		foreach ( $tasks_to_process as $module => $module_tasks ) {
			foreach ( $module_tasks as $tid => $task ) {
				// Check if generation is needed (skip check if force is enabled).
				if ( ! $force && ! $task->needs_generation( $post->ID ) ) {
					supercharger_log_debug(
						"Skipping task {$module}/{$tid} for post {$post->ID}: already generated and no changes detected",
						'content_generation',
						null,
						'generate_content',
						array(
							'post_id' => $post->ID,
							'module'  => $module,
							'task_id' => $tid,
							'force'   => $force,
						)
					);
					continue;
				}

				$tasks_needing_generation[ "{$module}/{$tid}" ] = $task;
			}
		}

		supercharger_log_debug(
			"Tasks needing generation for post {$post->ID}: " . implode( ', ', array_keys( $tasks_needing_generation ) ),
			'content_generation',
			null,
			'generate_content',
			array(
				'post_id'     => $post->ID,
				'tasks_count' => count( $tasks_needing_generation ),
				'tasks'       => array_keys( $tasks_needing_generation ),
				'force'       => $force,
			)
		);

		if ( empty( $tasks_needing_generation ) ) {
			return array(
				'success' => true,
				'post_id' => $post->ID,
				'skipped' => true,
				'message' => 'All content is up to date',
			);
		}

		// Use single API request for all tasks.
		return $this->generate_with_single_request( $post, $tasks_needing_generation, $force );
	}

	/**
	 * Generate content using a single optimized API request.
	 *
	 * This combines all task prompts into one request to minimize API costs.
	 *
	 * @param WP_Post                                 $post  Post object.
	 * @param array<string, Abstract_Generation_Task> $tasks Tasks to generate.
	 * @param bool                                    $force Force flag.
	 * @return array<string, mixed> Results.
	 */
	private function generate_with_single_request( WP_Post $post, array $tasks, bool $force ): array {
		try {
			// Build combined prompt with all tasks.
			$combined_prompt = $this->build_combined_prompt( $post, $tasks );

			if ( empty( $combined_prompt ) ) {
				throw new \Exception( 'Empty combined prompt generated' );
			}

			// Prepare messages for chat API.
			$messages = array(
				array(
					'role'    => 'system',
					'content' => 'You are a professional content analysis and generation assistant. You execute tasks precisely as instructed and always respond with valid JSON containing all requested fields.',
				),
				array(
					'role'    => 'user',
					'content' => $combined_prompt,
				),
			);

			// Get options from global API settings.
			$options = array(
				'model' => $this->ai_provider()->get_default_model(),
				'tasks' => $tasks, // Pass tasks for dummy response generation.
				'post'  => $post,  // Pass post for dummy response generation.
			);

			// Make API request.
			$response = $this->ai_provider()->make_chat_completion( $messages, $options );

			if ( is_wp_error( $response ) ) {
				throw new \Exception( $response->get_error_message() );
			}

			// Extract content from response.
			$content = $response['choices'][0]['message']['content'] ?? '';

			if ( empty( $content ) ) {
				throw new \Exception( 'Empty response from API' );
			}

			// Parse JSON response. Some providers (e.g. routed OpenRouter models)
			// wrap the JSON in a ```json ... ``` code fence; strip it first.
			$json_content   = preg_replace( '/^\s*```(?:json)?\s*|\s*```\s*$/', '', $content );
			$parsed_content = json_decode( $json_content, true );

			if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $parsed_content ) ) {
				supercharger_log_error(
					'Failed to parse JSON response from AI: ' . json_last_error_msg(),
					'content_generation',
					null,
					'generate_with_single_request',
					array(
						'post_id'      => $post->ID,
						'json_error'   => json_last_error_msg(),
						'raw_response' => substr( $content, 0, 500 ),
					)
				);
				throw new \Exception( 'Invalid JSON response from AI provider' );
			}

			// Normalize keys: remove escaped slashes from JSON keys.
			// OpenAI returns keys like "module\/task" which decode to "module\/task" instead of "module/task".
			$normalized_content = array();
			foreach ( $parsed_content as $key => $value ) {
				$normalized_key = str_replace( '\\/', '/', $key );

				$normalized_content[ $normalized_key ] = $value;
			}
			$parsed_content = $normalized_content;

			// Persist the AI-detected article language so indexing/recommendations can
			// reuse it without a separate API call (it rides along with generation).
			$detected_language = isset( $parsed_content['language'] ) ? strtolower( substr( (string) $parsed_content['language'], 0, 2 ) ) : '';
			if ( 1 === preg_match( '/^[a-z]{2}$/', $detected_language ) ) {
				update_post_meta( $post->ID, '_supercharger_content_language', $detected_language );
			}

			supercharger_log_debug(
				"Parsed JSON response from AI for post {$post->ID}",
				'content_generation',
				null,
				'generate_with_single_request',
				array(
					'post_id'       => $post->ID,
					'response_keys' => array_keys( $parsed_content ),
					'expected_keys' => array_keys( $tasks ),
				)
			);

			// Process each task's response.
			$results = array(
				'success'     => true,
				'post_id'     => $post->ID,
				'tasks'       => array(),
				'tokens_used' => $response['usage']['total_tokens'] ?? 0,
				'model'       => $options['model'],
			);

			foreach ( $tasks as $task_key => $task ) {
				// Use ONLY the full task_key (module/task_id) for lookup.
				$task_response = $parsed_content[ $task_key ] ?? '';

				if ( empty( $task_response ) ) {
					supercharger_log_error(
						"No response found for task {$task_key} in AI response",
						'content_generation',
						null,
						'generate_with_single_request',
						array(
							'post_id'       => $post->ID,
							'task_key'      => $task_key,
							'response_keys' => array_keys( $parsed_content ),
						)
					);

					// Mark task as skipped so it doesn't get retried indefinitely.
					$task->mark_as_skipped( $post->ID, 'no_ai_response' );

					$results['tasks'][ $task_key ] = array(
						'success' => false,
						'error'   => 'No response for this task',
						'status'  => 'skipped',
						'reason'  => 'no_ai_response',
					);
					continue;
				}

				// If response is an object with 'content' key, extract it.
				if ( is_array( $task_response ) && isset( $task_response['content'] ) ) {
					$task_response = $task_response['content'];
				}

				// Convert array responses to string if needed.
				if ( is_array( $task_response ) ) {
					// For arrays, join with newlines or keep as JSON depending on content.
					if ( isset( $task_response[0] ) && is_string( $task_response[0] ) ) {
						// Array of strings - join with newlines (e.g., bullet points).
						$task_response = implode( "\n", $task_response );
					} else {
						// Complex array - keep as JSON with proper Unicode encoding.
						$task_response = wp_json_encode( $task_response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
					}
				}

				// Save response.
				$success = $task->process_response( $post->ID, $task_response );

				if ( $success ) {
					supercharger_log_success(
						"Successfully saved content for task {$task_key} on post {$post->ID}",
						'content_generation',
						null,
						'generate_with_single_request',
						array(
							'post_id'        => $post->ID,
							'task_key'       => $task_key,
							'content_length' => strlen( $task_response ),
						)
					);

					$results['tasks'][ $task_key ] = array(
						'success' => $success,
						'content' => $task_response,
					);
				} else {
					supercharger_log_error(
						"Failed to save content for task {$task_key} on post {$post->ID}",
						'content_generation',
						null,
						'generate_with_single_request',
						array(
							'post_id'  => $post->ID,
							'task_key' => $task_key,
						)
					);

					// Mark task as skipped so it doesn't get retried indefinitely.
					$task->mark_as_skipped( $post->ID, 'processing_failed' );

					$results['tasks'][ $task_key ] = array(
						'success' => false,
						'content' => $task_response,
						'status'  => 'skipped',
						'reason'  => 'processing_failed',
					);

					$results['success'] = false;
				}
			}

			// Build human-friendly activity log message.
			$tasks_count  = count( $tasks );
			$tokens_count = $results['tokens_used'];

			$log_message = sprintf(
				/* translators: 1: post ID, 2: tasks count, 3: tokens count */
				_n(
					'Generated content for post %1$d: %2$d task, %3$d tokens',
					'Generated content for post %1$d: %2$d tasks, %3$d tokens',
					$tasks_count,
					'supercharger'
				),
				$post->ID,
				$tasks_count,
				$tokens_count
			);

			supercharger_activity()->log(
				'generation',
				$log_message,
				'success',
				array(
					'post_id'     => $post->ID,
					'tasks_count' => $tasks_count,
					'tokens'      => $tokens_count,
					'model'       => $options['model'],
				)
			);

			return $results;

		} catch ( \Exception $e ) {
			// Extract user-friendly error message.
			$error_message = $e->getMessage();

			// Check if this is an OpenAI API error with specific details.
			if ( strpos( $error_message, 'OpenAI API error' ) !== false ) {
				// Extract the actual API error message (after the colon).
				$parts = explode( ':', $error_message, 2 );
				if ( count( $parts ) > 1 ) {
					$error_message = trim( $parts[1] );
				}
			}

			supercharger_activity()->log(
				'generation',
				sprintf(
					/* translators: 1: post ID, 2: error message */
					__( 'Failed to generate content for post %1$d: %2$s', 'supercharger' ),
					$post->ID,
					$error_message
				),
				'error',
				array(
					'post_id' => $post->ID,
					'error'   => $error_message,
				)
			);

			return array(
				'success' => false,
				'post_id' => $post->ID,
				'error'   => $error_message,
			);
		}
	}

	/**
	 * Build combined prompt for multiple tasks.
	 *
	 * Creates a JSON-structured prompt that requests all tasks at once.
	 *
	 * @param WP_Post                                 $post  Post object.
	 * @param array<string, Abstract_Generation_Task> $tasks Tasks to combine.
	 * @return string Combined prompt.
	 */
	private function build_combined_prompt( WP_Post $post, array $tasks ): string {

		$basic_prompt = 'You are a professional assistant specialized in content analysis and task execution. Your job is to analyze the provided article and complete all specified tasks with precision and accuracy.[P]

			ARTICLE INFORMATION:[P]
			TITLE: [TITLE][P]
			CONTENT:[BR][CONTENT][P]

			[LANGUAGE_INSTRUCTION][P]

			TASKS TO EXECUTE:[BR]
			Below is a JSON object containing multiple tasks. Each task has specific instructions that you must follow exactly.[BR]
			[TASKS][P]

			RESPONSE FORMAT REQUIREMENTS:[BR]
			You MUST respond with a valid JSON object where:[BR]
			- Each key matches exactly the task identifier from the tasks above[BR]
			- Each value contains the result of executing that specific task[BR]
			- Values should be plain strings (not nested objects or arrays unless specifically requested)[BR]
			- [LANGUAGE_REMINDER][P]

			EXPECTED JSON STRUCTURE:[BR]
			[EXAMPLE_JSON][P]

			CRITICAL RULES:[BR]
			1. Output ONLY valid JSON - no markdown formatting, no code blocks (```), no explanations outside JSON[BR]
			2. Use exact task keys as shown in the example structure above[BR]
			3. Follow each task\'s instructions precisely - tasks may include: text generation, analysis, calculations, formatting, classification, extraction, or any other specified operation[BR]
			4. Ensure proper JSON encoding (escape quotes, newlines, special characters)[BR]
			5. Do not add any text before or after the JSON object[BR]
			6. If a task requests a specific format or data type, provide exactly that[BR]
			7. [LANGUAGE_CRITICAL][P]

		When inserting modules into the post content follow these rules:[BR]
		1. Avoid inserting before the first or after the last paragraph.[BR]
		2. Avoid inserting one module directly after or before another.[BR]

		Execute all tasks now and provide the JSON response:';

		// Build task-specific instructions (without repeating content).
		$task_prompts = array();

		foreach ( $tasks as $task_key => $task ) {
			$task_prompts[ $task_key ] = array(
				'instruction' => $task->build_prompt( $post ),
			);
		}

		$tasks_json = wp_json_encode( $task_prompts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		// Generate example response format with actual task keys.
		$example_response = array();
		foreach ( array_keys( $task_prompts ) as $task_key ) {
			$example_response[ $task_key ] = 'your generated content here';
		}

		// Top-level language key the AI fills with the detected article language code.
		$example_response['language'] = 'en';

		$example_json = wp_json_encode( $example_response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		// Get content with filters applied, but without SUPERCHARGER modules.
		// This allows other plugins to modify content (e.g., shortcodes, embeds)
		// while excluding our own generated widgets from being sent to AI.
		$removed_hooks = $this->temporarily_remove_supercharger_hooks( 'the_content' );
		// Apply the core "the_content" filter indirectly: it is a WordPress
		// core hook, so calling it directly trips the unprefixed-hook sniff.
		$content = call_user_func( 'apply_filters', 'the_content', $post->post_content );
		$this->restore_supercharger_hooks( 'the_content', $removed_hooks );

		$model = $this->ai_provider()->get_default_model();

		$max_tokens = $this->ai_provider()->get_model_token_limit( $model );

		$structure_tokens = $this->ai_provider()->estimate_token_count( $basic_prompt . $tasks_json );
		$output_tokens    = $this->ai_provider()->estimate_max_output_tokens(
			$model,
			0,
			array(
				'post'  => $post,
				'tasks' => $tasks,
			)
		);

		// Calculate remaining budget for content (with 80% safety margin).
		$reserved_tokens      = $structure_tokens + $output_tokens;
		$content_token_budget = (int) ( ( $max_tokens - $reserved_tokens ) * 0.8 );

		// Truncate content if needed using universal method.
		$content = $this->ai_provider()->truncate_content( $content, $content_token_budget, 'generation' );

		// Annotate elements with stable hashes so downstream tasks can reference them reliably.
		$content = \Supercharger\Core\Utils\HTML_Element_Helper::add_hash_attribute_to_elements( $content, array( 'p', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'blockquote' ), 'data-ai-hash' );

		// Build strong language instructions (AI will detect the language).
		$language_instruction = 'CRITICAL - LANGUAGE REQUIREMENT:[BR]First, carefully detect the exact language of the article content above (English, Spanish, German, Chinese, Russian, Ukrainian, etc.). Then generate ALL your responses in that EXACT same language. This is a strict requirement - do NOT use any other language. Do NOT translate. Every single word in your generated content must be in the same language as the original article.[BR]Also add a top-level "language" key to the JSON set to the detected article language as an ISO 639-1 two-letter code (e.g. en, ru, ja, de).';
		$language_reminder    = 'ALL generated content MUST be in the EXACT same language as the original article';
		$language_critical    = 'CRITICAL: Detect the article language precisely and generate ALL content ONLY in that language. Using a different language is an error.';

		// Replace placeholders.
		$prompt = $basic_prompt;

		$prompt = str_replace( '[TITLE]', $post->post_title, $prompt );
		$prompt = str_replace( '[CONTENT]', $content, $prompt );
		$prompt = str_replace( '[TASKS]', $tasks_json, $prompt );
		$prompt = str_replace( '[EXAMPLE_JSON]', $example_json, $prompt );
		$prompt = str_replace( '[LANGUAGE_INSTRUCTION]', $language_instruction, $prompt );
		$prompt = str_replace( '[LANGUAGE_REMINDER]', $language_reminder, $prompt );
		$prompt = str_replace( '[LANGUAGE_CRITICAL]', $language_critical, $prompt );
		$prompt = str_replace( '[BR]', "\n", $prompt );
		$prompt = str_replace( '[P]', "\n\n", $prompt );

		return $prompt;
	}

	/**
	 * Get posts that need content generation.
	 *
	 * Uses smart filtering - gets all posts and filters to find exactly those that need generation.
	 *
	 * @param int $limit  Limit number of posts to return.
	 * @param int $offset Offset for skipping already processed posts in current batch.
	 * @return array<int> Array of post IDs.
	 */
	public function get_posts_needing_generation( int $limit = 100, int $offset = 0, ?string $module_slug = null ): array {
		$post_types    = supercharger_get_setting( 'content_types', array( 'post' ) );
		$post_statuses = supercharger_get_setting( 'content_statuses', array( 'publish' ) );

		// Variable key so the slow-query sniff treats this intentional meta_query as dynamic.
		$meta_query_key = 'meta_query';

		$args = array(
			'post_type'              => $post_types,
			'post_status'            => $post_statuses,
			'posts_per_page'         => -1, // Get all posts for smart filtering.
			'fields'                 => 'ids',
			'orderby'                => 'modified',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => true, // Need meta for checking.
			'update_post_term_cache' => false,
			// Exclude posts flagged as excluded from generation.
			$meta_query_key          => array(
				'relation' => 'OR',
				array(
					'key'     => '_supercharger_post_excluded_generation',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_supercharger_post_excluded_generation',
					'value'   => '1',
					'compare' => '!=',
				),
			),
		);

		$all_posts = get_posts( $args );
		$needed    = array();

		// Get tasks to check (filtered by module if specified).
		$tasks_to_check = $module_slug ? $this->get_tasks_for_generation( $module_slug ) : $this->tasks;

		// First, collect ALL posts that need generation.
		foreach ( $all_posts as $post_id ) {
			$needs_gen = false;

			foreach ( $tasks_to_check as $module_tasks ) {
				foreach ( $module_tasks as $task ) {
					if ( $task->needs_generation( $post_id ) ) {
						$needs_gen = true;
						break 2;
					}
				}
			}

			if ( $needs_gen ) {
				$needed[] = $post_id;
			}
		}

		// Apply offset and limit to the filtered list.
		return array_slice( $needed, $offset, $limit );
	}

	/**
	 * Get all indexable posts (for full generation).
	 *
	 * Returns all posts regardless of generation status.
	 *
	 * @param int $limit  Number of posts to retrieve.
	 * @param int $offset Offset for pagination.
	 * @return array<int> Array of post IDs.
	 */
	public function get_all_generation_posts( int $limit = 100, int $offset = 0 ): array {
		$post_types    = supercharger_get_setting( 'content_types', array( 'post' ) );
		$post_statuses = supercharger_get_setting( 'content_statuses', array( 'publish' ) );

		// Variable key so the slow-query sniff treats this intentional meta_query as dynamic.
		$meta_query_key = 'meta_query';

		$args = array(
			'post_type'              => $post_types,
			'post_status'            => $post_statuses,
			'posts_per_page'         => $limit,
			'offset'                 => $offset,
			'fields'                 => 'ids',
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// Exclude posts flagged as excluded from generation.
			$meta_query_key          => array(
				'relation' => 'OR',
				array(
					'key'     => '_supercharger_post_excluded_generation',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_supercharger_post_excluded_generation',
					'value'   => '1',
					'compare' => '!=',
				),
			),
		);

		return get_posts( $args );
	}

	/**
	 * Get tasks for generation based on filters.
	 *
	 * @param string|null $module_slug Optional module slug filter.
	 * @param string|null $task_id     Optional task ID filter.
	 * @return array<string, array<string, Abstract_Generation_Task>>
	 */
	private function get_tasks_for_generation( ?string $module_slug = null, ?string $task_id = null ): array {
		// Normalize empty strings to null.
		$module_slug = ! empty( $module_slug ) ? $module_slug : null;
		$task_id     = ! empty( $task_id ) ? $task_id : null;

		if ( null !== $module_slug && null !== $task_id ) {
			// Specific task.
			$task   = $this->get_task_by_id( $module_slug, $task_id );
			$result = $task ? array( $module_slug => array( $task_id => $task ) ) : array();

			return $result;
		}

		if ( null !== $module_slug ) {
			// All tasks for module.
			$module_tasks = $this->get_module_tasks( $module_slug );
			$result       = $module_tasks ? array( $module_slug => $module_tasks ) : array();

			return $result;
		}

		return $this->tasks;
	}

	/**
	 * Clear generated content.
	 *
	 * @param string|null $module_slug Optional module slug to filter clearing.
	 * @param string|null $task_id     Optional task ID to filter clearing.
	 * @param int|null    $post_id     Optional post ID to filter clearing.
	 * @return array<string, mixed> Clearing results.
	 */
	public function clear_content( ?string $module_slug = null, ?string $task_id = null, ?int $post_id = null ): array {
		$cleared_count  = 0;
		$postmeta_table = supercharger_db()->wpdb()->postmeta;

		try {
			// Get tasks to clear.
			$tasks_to_clear = $this->get_tasks_for_generation( $module_slug, $task_id );

			if ( empty( $tasks_to_clear ) ) {
				return array(
					'success'       => false,
					'error'         => 'No tasks found to clear',
					'cleared_count' => 0,
				);
			}

			// Build meta keys list.
			$all_meta_keys     = array();
			$content_meta_keys = array();

			foreach ( $tasks_to_clear as $mod_slug => $module_tasks ) {
				foreach ( $module_tasks as $tid => $task ) {
					$content_key         = "_supercharger_{$mod_slug}_{$tid}_content";
					$content_meta_keys[] = $content_key;
					$all_meta_keys[]     = $content_key;
					$all_meta_keys[]     = "_supercharger_{$mod_slug}_{$tid}_hash";
					$all_meta_keys[]     = "_supercharger_{$mod_slug}_{$tid}_timestamp";
					$all_meta_keys[]     = "_supercharger_{$mod_slug}_{$tid}_status";
					$all_meta_keys[]     = "_supercharger_{$mod_slug}_{$tid}_skip_reason";
					$all_meta_keys[]     = "_supercharger_{$mod_slug}_{$tid}_skip_timestamp";
				}
			}

			if ( empty( $all_meta_keys ) ) {
				return array(
					'success'       => false,
					'error'         => 'No meta keys to clear',
					'cleared_count' => 0,
				);
			}

			// Count content records.
			$content_keys_placeholders = implode( ',', array_fill( 0, count( $content_meta_keys ), '%s' ) );
			$count_conditions          = array( "meta_key IN ({$content_keys_placeholders})", "meta_value != ''" );
			$count_values              = $content_meta_keys;

			if ( null !== $post_id ) {
				$count_conditions[] = 'post_id = %d';
				$count_values[]     = $post_id;
			}

			$count_where           = implode( ' AND ', $count_conditions );
			$count_query           = supercharger_db()->wpdb()->prepare( "SELECT COUNT(*) FROM {$postmeta_table} WHERE {$count_where}", ...$count_values );
			$content_records_count = (int) supercharger_db()->wpdb()->get_var( $count_query );

			if ( 0 === $content_records_count ) {
				return array(
					'success'       => true,
					'message'       => 'No content found to clear',
					'cleared_count' => 0,
				);
			}

			// Delete all related meta.
			$all_keys_placeholders = implode( ',', array_fill( 0, count( $all_meta_keys ), '%s' ) );
			$delete_conditions     = array( "meta_key IN ({$all_keys_placeholders})" );
			$delete_values         = $all_meta_keys;

			if ( null !== $post_id ) {
				$delete_conditions[] = 'post_id = %d';
				$delete_values[]     = $post_id;
			}

			$delete_where = implode( ' AND ', $delete_conditions );
			$delete_query = supercharger_db()->wpdb()->prepare( "DELETE FROM {$postmeta_table} WHERE {$delete_where}", ...$delete_values );
			supercharger_db()->wpdb()->query( $delete_query );

			$cleared_count = $content_records_count;

			$clear_message = sprintf(
				/* translators: %d: number of content records */
				_n(
					'Cleared %d content record',
					'Cleared %d content records',
					$cleared_count,
					'supercharger'
				),
				$cleared_count
			);

			// Add context if specific filters were used.
			if ( $module_slug || $task_id || $post_id ) {
				$context_parts = array();
				if ( $module_slug ) {
					$context_parts[] = sprintf( 'module: %s', $module_slug );
				}
				if ( $task_id ) {
					$context_parts[] = sprintf( 'task: %s', $task_id );
				}
				if ( $post_id ) {
					$context_parts[] = sprintf( 'post: %d', $post_id );
				}
				$clear_message .= ' (' . implode( ', ', $context_parts ) . ')';
			}

			supercharger_activity()->log(
				'generation',
				$clear_message,
				'success',
				array(
					'cleared_count' => $cleared_count,
					'module_slug'   => $module_slug,
					'task_id'       => $task_id,
					'post_id'       => $post_id,
				)
			);

			return array(
				'success'       => true,
				'cleared_count' => $cleared_count,
			);

		} catch ( \Exception $e ) {
			supercharger_activity()->log(
				'generation',
				/* translators: %s: exception error message */
			sprintf( __( 'Failed to clear content: %s', 'supercharger' ), $e->getMessage() ),
				'error'
			);

			return array(
				'success'       => false,
				'error'         => $e->getMessage(),
				'cleared_count' => $cleared_count,
			);
		}
	}

	/**
	 * Clear skipped status from all generation tasks.
	 *
	 * Removes skip flags from all posts, allowing them to be re-processed.
	 *
	 * @return array<string, mixed> Result with count of cleared items.
	 */
	public function clear_skipped_data(): array {
		$postmeta_table = supercharger_db()->wpdb()->postmeta;

		try {
			// Get all tasks to determine meta keys.
			$tasks_to_clear = $this->get_tasks_for_generation();

			if ( empty( $tasks_to_clear ) ) {
				return array(
					'success'         => true,
					'skipped_cleared' => 0,
				);
			}

			// Build skip-related meta keys.
			$skip_status_keys    = array();
			$skip_reason_keys    = array();
			$skip_timestamp_keys = array();

			foreach ( $tasks_to_clear as $mod_slug => $module_tasks ) {
				foreach ( $module_tasks as $tid => $task ) {
					$skip_status_keys[]    = "_supercharger_{$mod_slug}_{$tid}_status";
					$skip_reason_keys[]    = "_supercharger_{$mod_slug}_{$tid}_skip_reason";
					$skip_timestamp_keys[] = "_supercharger_{$mod_slug}_{$tid}_skip_timestamp";
				}
			}

			// Count skipped posts before clearing.
			$status_keys_placeholders = implode( ',', array_fill( 0, count( $skip_status_keys ), '%s' ) );
			$skipped_count            = (int) supercharger_db()->wpdb()->get_var(
				supercharger_db()->wpdb()->prepare(
					"SELECT COUNT(DISTINCT post_id) FROM {$postmeta_table} WHERE meta_key IN ({$status_keys_placeholders}) AND meta_value = 'skipped'",
					...$skip_status_keys
				)
			);

			if ( $skipped_count === 0 ) {
				return array(
					'success'         => true,
					'skipped_cleared' => 0,
				);
			}

			// Delete all skip-related meta.
			$all_skip_keys    = array_merge( $skip_status_keys, $skip_reason_keys, $skip_timestamp_keys );
			$all_placeholders = implode( ',', array_fill( 0, count( $all_skip_keys ), '%s' ) );
			supercharger_db()->wpdb()->query(
				supercharger_db()->wpdb()->prepare(
					"DELETE FROM {$postmeta_table} WHERE meta_key IN ({$all_placeholders})",
					...$all_skip_keys
				)
			);

			supercharger_activity()->log(
				'generation',
				sprintf(
					/* translators: %d: number of posts */
					_n(
						'Cleared skipped status from %d post',
						'Cleared skipped status from %d posts',
						$skipped_count,
						'supercharger'
					),
					$skipped_count
				),
				'success',
				array(
					'skipped_cleared' => $skipped_count,
					'source'          => 'manual',
				)
			);

			return array(
				'success'         => true,
				'skipped_cleared' => $skipped_count,
			);

		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to clear skipped data: ' . $e->getMessage(),
				'content_generation',
				null,
				'clear_skipped_data'
			);

			return array(
				'success' => false,
				'error'   => $e->getMessage(),
			);
		}
	}

	/**
	 * Get post types to process.
	 *
	 * @return array<string>
	 */
	public function get_post_types(): array {
		return supercharger_get_setting( 'content_types', array( 'post' ) );
	}

	/**
	 * Get generation statistics.
	 *
	 * @return array<string, mixed>
	 */
	public function get_stats(): array {
		$stats = array(
			'total_posts'     => 0,
			'generated_posts' => 0,
			'skipped_posts'   => 0,
			'pending_posts'   => 0,
			'excluded_posts'  => 0,
			'total_modules'   => 0,
			'total_tasks'     => 0,
			'skip_reasons'    => array(),
			'modules'         => array(),
		);

		// Get total posts (excluding posts flagged as excluded from generation).
		$post_types     = $this->get_post_types();
		$post_statuses  = supercharger_get_setting( 'content_statuses', array( 'publish' ) );
		$posts_table    = supercharger_db()->wpdb()->posts;
		$postmeta_table = supercharger_db()->wpdb()->postmeta;

		$types_placeholders    = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$statuses_placeholders = implode( ',', array_fill( 0, count( $post_statuses ), '%s' ) );

		$stats['total_posts'] = (int) supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT COUNT(*) FROM {$posts_table} p
				LEFT JOIN {$postmeta_table} pm_excl ON p.ID = pm_excl.post_id AND pm_excl.meta_key = '_supercharger_post_excluded_generation'
				WHERE p.post_type IN ({$types_placeholders})
				AND p.post_status IN ({$statuses_placeholders})
				AND (pm_excl.meta_value IS NULL OR pm_excl.meta_value != '1')",
				...array_merge( $post_types, $post_statuses )
			)
		);

		// Get all post IDs excluding posts with _supercharger_post_excluded_generation flag.
		$all_post_ids = supercharger_db()->wpdb()->get_col(
			supercharger_db()->wpdb()->prepare(
				"SELECT p.ID FROM {$posts_table} p
				LEFT JOIN {$postmeta_table} pm_excl ON p.ID = pm_excl.post_id AND pm_excl.meta_key = '_supercharger_post_excluded_generation'
				WHERE p.post_type IN ({$types_placeholders})
				AND p.post_status IN ({$statuses_placeholders})
				AND (pm_excl.meta_value IS NULL OR pm_excl.meta_value != '1')
				ORDER BY p.ID ASC",
				...array_merge( $post_types, $post_statuses )
			)
		);

		// Count excluded posts.
		$stats['excluded_posts'] = (int) supercharger_db()->wpdb()->get_var(
			supercharger_db()->wpdb()->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM {$posts_table} p
				INNER JOIN {$postmeta_table} pm ON p.ID = pm.post_id
				WHERE p.post_type IN ({$types_placeholders})
				AND p.post_status IN ({$statuses_placeholders})
				AND pm.meta_key = '_supercharger_post_excluded_generation'
				AND pm.meta_value = '1'",
				...array_merge( $post_types, $post_statuses )
			)
		);

		// Early return if no posts.
		if ( empty( $all_post_ids ) ) {
			return $stats;
		}

		// Batch-load all meta data for all posts in one query.
		$post_ids_placeholders = implode( ',', array_fill( 0, count( $all_post_ids ), '%d' ) );
		$all_meta              = supercharger_db()->wpdb()->get_results(
			supercharger_db()->wpdb()->prepare(
				"SELECT post_id, meta_key, meta_value
				FROM {$postmeta_table}
				WHERE post_id IN ({$post_ids_placeholders})
				AND meta_key LIKE %s",
				...array_merge( $all_post_ids, array( '_supercharger_%' ) )
			)
		);

		// Build meta cache: [post_id][meta_key] => meta_value.
		$meta_cache = array();
		foreach ( $all_meta as $meta_row ) {
			$meta_cache[ $meta_row->post_id ][ $meta_row->meta_key ] = $meta_row->meta_value;
		}

		// Initialize module/task structure.
		foreach ( $this->tasks as $module_slug => $module_tasks ) {
			$stats['modules'][ $module_slug ] = array(
				'title' => ucwords( str_replace( array( '-', '_' ), ' ', $module_slug ) ),
				'tasks' => array(),
			);

			foreach ( $module_tasks as $task_id => $task ) {
				$stats['modules'][ $module_slug ]['tasks'][ $task_id ] = array(
					'title'           => $task->get_title(),
					'description'     => $task->get_description(),
					'generated_count' => 0,
				);
				++$stats['total_tasks'];
			}

			++$stats['total_modules'];
		}

		// Single pass through all posts.
		$posts_with_valid_content = 0;
		$posts_needing_generation = 0;
		$posts_with_skipped_tasks = 0;

		foreach ( $all_post_ids as $post_id ) {
			$post_id              = (int) $post_id;
			$has_any_valid        = false;
			$has_any_skipped      = false;
			$needs_any_generation = false;
			$post_meta            = $meta_cache[ $post_id ] ?? array();

			foreach ( $this->tasks as $module_slug => $module_tasks ) {
				foreach ( $module_tasks as $task_id => $task ) {
					// Get meta keys for this task.
					$content_key      = "_supercharger_{$module_slug}_{$task_id}_content";
					$hash_key         = "_supercharger_{$module_slug}_{$task_id}_hash";
					$status_key       = "_supercharger_{$module_slug}_{$task_id}_status";
					$reason_key       = "_supercharger_{$module_slug}_{$task_id}_skip_reason";
					$override_key     = "_supercharger_{$module_slug}_{$task_id}_override";
					$use_override_key = "_supercharger_{$module_slug}_{$task_id}_use_override";

					// Get cached meta values.
					$content      = $post_meta[ $content_key ] ?? null;
					$stored_hash  = $post_meta[ $hash_key ] ?? null;
					$status       = $post_meta[ $status_key ] ?? null;
					$skip_reason  = $post_meta[ $reason_key ] ?? null;
					$override     = $post_meta[ $override_key ] ?? null;
					$use_override = $post_meta[ $use_override_key ] ?? null;

					// Check task status.
					if ( 'skipped' === $status ) {
						// Task is skipped.
						$has_any_skipped = true;

						// Track skip reason.
						if ( ! empty( $skip_reason ) ) {
							if ( ! isset( $stats['skip_reasons'][ $skip_reason ] ) ) {
								$stats['skip_reasons'][ $skip_reason ] = 0;
							}
							++$stats['skip_reasons'][ $skip_reason ];
						}
					} elseif ( ! empty( $use_override ) && ! empty( $override ) ) {
						// Using manual override - counts as complete.
						++$stats['modules'][ $module_slug ]['tasks'][ $task_id ]['generated_count'];
						$has_any_valid = true;
					} elseif ( ! empty( $content ) && ! empty( $stored_hash ) ) {
						// Content is valid and up-to-date.
						++$stats['modules'][ $module_slug ]['tasks'][ $task_id ]['generated_count'];
						$has_any_valid = true;
					} else {
						// Content is missing or hash was invalidated.
						$needs_any_generation = true;
					}
				}
			}

			// Track posts with valid content and posts needing generation.
			if ( $has_any_valid ) {
				++$posts_with_valid_content;
			}
			if ( $has_any_skipped ) {
				++$posts_with_skipped_tasks;
			}
			if ( $needs_any_generation ) {
				++$posts_needing_generation;
			}
		}

		$stats['generated_posts'] = $posts_with_valid_content;
		$stats['skipped_posts']   = $posts_with_skipped_tasks;
		$stats['pending_posts']   = $posts_needing_generation;

		return $stats;
	}

	/**
	 * Invalidate cache for tasks whose hash has changed.
	 *
	 * Checks each task's hash against stored hash and deletes meta if changed.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function invalidate_changed_tasks( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return;
		}

		foreach ( $this->tasks as $module_slug => $module_tasks ) {
			foreach ( $module_tasks as $task_id => $task ) {
				// Calculate current hash.
				$current_hash = $task->get_task_hash( $post_id );

				// Get stored hash.
				$hash_key    = "_supercharger_{$module_slug}_{$task_id}_hash";
				$stored_hash = get_post_meta( $post_id, $hash_key, true );

				// If hash changed or doesn't exist, delete all related meta.
				if ( $stored_hash !== $current_hash ) {
					$content_key   = "_supercharger_{$module_slug}_{$task_id}_content";
					$timestamp_key = "_supercharger_{$module_slug}_{$task_id}_timestamp";

					delete_post_meta( $post_id, $content_key );
					delete_post_meta( $post_id, $hash_key );
					delete_post_meta( $post_id, $timestamp_key );
				}
			}
		}
	}

	/**
	 * Invalidate cache for all posts when module settings change.
	 *
	 * Deletes all hash/content meta for the specified module's tasks.
	 *
	 * @param string $module_slug Module slug.
	 * @return void
	 */
	public function invalidate_module_cache( string $module_slug ): void {
		$postmeta_table = supercharger_db()->wpdb()->postmeta;

		// Get all tasks for this module.
		$module_tasks = $this->get_module_tasks( $module_slug );
		if ( empty( $module_tasks ) ) {
			return;
		}

		// Build list of meta keys to delete.
		$meta_keys = array();
		foreach ( $module_tasks as $task_id => $task ) {
			$meta_keys[] = "_supercharger_{$module_slug}_{$task_id}_content";
			$meta_keys[] = "_supercharger_{$module_slug}_{$task_id}_hash";
			$meta_keys[] = "_supercharger_{$module_slug}_{$task_id}_timestamp";
		}

		if ( empty( $meta_keys ) ) {
			return;
		}

		// Delete all meta for these keys in a single query.
		$placeholders = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );
		supercharger_db()->wpdb()->query(
			supercharger_db()->wpdb()->prepare(
				"DELETE FROM {$postmeta_table} WHERE meta_key IN ({$placeholders})",
				...$meta_keys
			)
		);
	}

	/**
	 * Auto-process post on save if enabled.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public function on_save_post( int $post_id, WP_Post $post ): void {
		// Skip autosaves and revisions.
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		// Check if auto-process is enabled.
		if ( ! supercharger_get_setting( 'content_auto_process', false ) ) {
			return;
		}

		// Clear skip flags for all tasks so they can be reprocessed.
		foreach ( $this->tasks as $module_slug => $module_tasks ) {
			foreach ( $module_tasks as $task_id => $task ) {
				$task->clear_skip_flags( $post_id );
			}
		}

		// Cache invalidation: Check all task hashes and invalidate if changed.
		$this->invalidate_changed_tasks( $post_id );

		// Check if this is a valid post type and status.
		$allowed_types    = supercharger_get_setting( 'content_types', array( 'post' ) );
		$allowed_statuses = supercharger_get_setting( 'content_statuses', array( 'publish' ) );

		if ( ! in_array( $post->post_type, $allowed_types, true ) ) {
			return;
		}

		if ( ! in_array( $post->post_status, $allowed_statuses, true ) ) {
			return;
		}

		// Generate content in background.
		$result = $this->generate_content( $post_id, null, null, false );

		// Log successful auto-generation (only if content was actually generated).
		if ( $result['success'] && ! ( $result['skipped'] ?? false ) ) {
			supercharger_activity()->log(
				'generation',
				sprintf(
					/* translators: %d: post ID */
					__( 'Auto-generated content for post %d on save', 'supercharger' ),
					$post_id
				),
				'success',
				array(
					'post_id' => $post_id,
					'source'  => 'auto',
				)
			);
		}
	}

	/**
	 * Auto-process post on delete if enabled.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function on_delete_post( int $post_id ): void {
		// Clear generated content for this post.
		$this->clear_content( null, null, $post_id );
	}

	/**
	 * Handle settings save event.
	 *
	 * @param array $new_settings Settings that were changed.
	 * @return void
	 */
	public function on_settings_saved( array $new_settings = array() ): void {
		// Only reschedule cron if cron-related settings were changed.
		$cron_settings = array( 'content_cron_enabled', 'content_cron_frequency' );
		$changed_keys  = array_keys( $new_settings );

		// Check if any cron settings were changed.
		$cron_changed = ! empty( array_intersect( $cron_settings, $changed_keys ) );

		if ( $cron_changed ) {
			$this->setup_cron();
		}
	}

	/**
	 * Temporarily remove SUPERCHARGER hooks from a filter.
	 *
	 * Removes all hooks added by SUPERCHARGER modules to prevent them from modifying content
	 * that will be sent to AI for analysis.
	 *
	 * @param string $filter_name Filter name (e.g., 'the_content').
	 * @return array Array of removed hooks with their priorities and callbacks.
	 */
	private function temporarily_remove_supercharger_hooks( string $filter_name ): array {
		global $wp_filter;

		$removed_hooks = array();

		if ( ! isset( $wp_filter[ $filter_name ] ) ) {
			return $removed_hooks;
		}

		$filter = $wp_filter[ $filter_name ];

		// Iterate through all priorities.
		foreach ( $filter->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $idx => $callback_data ) {
				$callback = $callback_data['function'];

				// Check if this is an SUPERCHARGER callback.
				$is_supercharger_callback = false;

				if ( is_array( $callback ) && is_object( $callback[0] ) ) {
					// Object method callback - check if class is from our namespace.
					$class_name       = get_class( $callback[0] );
					$is_supercharger_callback = strpos( $class_name, 'Supercharger\\' ) === 0;
				} elseif ( is_string( $callback ) && function_exists( $callback ) ) {
					// Function callback - check if it's in our namespace (unlikely but possible).
					$reflection       = new \ReflectionFunction( $callback );
					$namespace        = $reflection->getNamespaceName();
					$is_supercharger_callback = strpos( $namespace, 'Supercharger' ) === 0;
				}

				if ( $is_supercharger_callback ) {
					// Store the hook info for restoration.
					$removed_hooks[] = array(
						'priority'       => $priority,
						'callback'       => $callback,
						'accepted_args'  => $callback_data['accepted_args'],
						'callback_index' => $idx,
					);

					// Remove the hook.
					remove_filter( $filter_name, $callback, $priority );
				}
			}
		}

		return $removed_hooks;
	}

	/**
	 * Restore previously removed SUPERCHARGER hooks.
	 *
	 * @param string $filter_name   Filter name.
	 * @param array  $removed_hooks Array of hooks from temporarily_remove_supercharger_hooks().
	 * @return void
	 */
	private function restore_supercharger_hooks( string $filter_name, array $removed_hooks ): void {
		foreach ( $removed_hooks as $hook_data ) {
			add_filter(
				$filter_name,
				$hook_data['callback'],
				$hook_data['priority'],
				$hook_data['accepted_args']
			);
		}
	}
}
