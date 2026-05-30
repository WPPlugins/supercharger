<?php
/**
 * Abstract AI client: provider-agnostic logic shared by all providers.
 *
 * @package Supercharger\Core\AI
 */

declare(strict_types=1);

namespace Supercharger\Core\AI;

use WP_Error;

/**
 * Abstract base class implementing provider-agnostic AI client logic.
 */
abstract class Abstract_AI_Client implements AI_Provider_Interface {

	/**
	 * Combined usage option name (all providers share one record).
	 */
	protected const USAGE_OPTION = 'supercharger_ai_usage_stats';

	/**
	 * Rate limiting (shared across all provider instances).
	 *
	 * @var float
	 */
	private static float $last_request_time = 0;

	/**
	 * Daily usage tracking (combined, keyed by date).
	 *
	 * @var array<string, mixed>
	 */
	protected array $usage_stats = array();

	/**
	 * API key.
	 *
	 * @var string|null
	 */
	protected ?string $api_key = null;

	/**
	 * Constructor: resolve the provider key and load usage stats.
	 */
	public function __construct() {
		$key           = supercharger_get_setting( $this->get_api_key_setting() );
		$this->api_key = is_string( $key ) ? $key : null;
		$this->load_usage_stats();
	}

	// ---- Provider contract (implemented by concrete subclasses) -------------

	/**
	 * Settings key that holds this provider's API key.
	 *
	 * @return string
	 */
	abstract protected function get_api_key_setting(): string;

	/**
	 * Short machine id, e.g. 'openai', 'anthropic'. Also used in filter names.
	 *
	 * @return string
	 */
	abstract public function get_provider_id(): string;

	/**
	 * Human-readable provider name.
	 *
	 * @return string
	 */
	abstract public function get_provider_name(): string;

	/**
	 * Active default model id for this provider (from settings).
	 *
	 * @return string
	 */
	abstract public function get_default_model(): string;

	/**
	 * Get a model's max token limit.
	 *
	 * @param string $model Model id.
	 * @return int
	 */
	abstract public function get_model_token_limit( string $model ): int;

	/**
	 * Calculate estimated cost for a request.
	 *
	 * @param string $type   Request type ('chat' or 'embedding').
	 * @param int    $tokens Token count.
	 * @param string $model  Model id.
	 * @return float Estimated cost in USD.
	 */
	abstract public function calculate_cost( string $type, int $tokens, string $model ): float;

	/**
	 * Request headers for make_api_request().
	 *
	 * @return array<string, string>
	 */
	abstract protected function get_request_headers(): array;

	// ---- Shared: moved verbatim from OpenAI_Client ---------------------------

	/**
	 * Check if the provider is properly configured.
	 *
	 * @return bool True if configured, false otherwise.
	 */
	public function is_configured(): bool {
		return ! empty( $this->api_key );
	}

	/**
	 * Estimate token count for content.
	 *
	 * @param string $content Content to estimate.
	 * @return int Estimated tokens.
	 */
	public function estimate_token_count( string $content ): int {
		// Get accuracy calibration factor from real API data.
		$calibration_factor = $this->get_accuracy_calibration_factor();

		// Universal formula: 1 token ≈ 3 bytes (UTF-8).
		// This works consistently across all languages:
		// - Latin (1 byte/char): 4 chars = 4 bytes ≈ 1.3 tokens.
		// - Cyrillic (2 bytes/char): 2 chars = 4 bytes ≈ 1.3 tokens.
		// - CJK (3 bytes/char): 1.3 chars = 4 bytes ≈ 1.3 tokens.
		$byte_count    = strlen( $content );
		$base_estimate = (int) ceil( $byte_count / 3 );

		// Apply calibration factor from real API data (if available).
		return (int) ceil( $base_estimate * $calibration_factor );
	}

	/**
	 * Get accuracy calibration factor based on real API usage data.
	 *
	 * @return float Calibration factor (1.0 = perfect accuracy).
	 */
	private function get_accuracy_calibration_factor(): float {
		// Analyze last 7 days of accuracy data (accuracy_stats is at the day level).
		$total_estimated = 0;
		$total_actual    = 0;
		$total_samples   = 0;

		foreach ( $this->usage_stats as $date => $day ) {
			if ( isset( $day['accuracy_stats'] ) ) {
				$total_estimated += $day['accuracy_stats']['total_estimated'] ?? 0;
				$total_actual    += $day['accuracy_stats']['total_actual'] ?? 0;
				$total_samples   += $day['accuracy_stats']['samples'] ?? 0;
			}
		}

		// If we have enough samples (at least 10), calculate calibration factor.
		if ( $total_samples >= 10 && $total_estimated > 0 ) {
			$calibration = $total_actual / $total_estimated;

			// Limit calibration factor to reasonable range (0.8 - 1.2).
			return max( 0.8, min( 1.2, $calibration ) );
		}

		// Default: no calibration (1.0).
		return 1.0;
	}

	/**
	 * Truncate content to fit within token limit (universal method).
	 *
	 * @param string $content    Content to truncate.
	 * @param int    $max_tokens Maximum tokens allowed.
	 * @param string $context    Context for logging (e.g., 'embedding', 'generation').
	 * @return string Truncated content.
	 */
	public function truncate_content( string $content, int $max_tokens, string $context = 'general' ): string {
		$estimated_tokens = $this->estimate_token_count( $content );

		if ( $estimated_tokens <= $max_tokens ) {
			return $content;
		}

		// Calculate approximate character limit based on token ratio.
		$language   = substr( get_locale(), 0, 2 );
		$multiplier = match ( $language ) {
			'ru', 'uk', 'bg' => 2.5,
			'zh', 'ja', 'ko' => 2.0,
			'ar', 'he'       => 1.8,
			default          => 1.3,
		};

		// Calculate character limit (tokens * 4 / multiplier) with 10% safety margin.
		$char_limit = (int) ( ( $max_tokens * 4 ) / $multiplier * 0.9 );

		if ( mb_strlen( $content ) <= $char_limit ) {
			return $content;
		}

		// Truncate to character limit.
		$truncated = mb_substr( $content, 0, $char_limit );

		// Try to cut at the last complete sentence.
		$last_period = mb_strrpos( $truncated, '.' );
		if ( false !== $last_period && $last_period > $char_limit * 0.8 ) {
			$truncated = mb_substr( $truncated, 0, $last_period + 1 );
		}

		// Log truncation.
		supercharger_log_info(
			sprintf(
				'Content truncated for %s: %d -> %d chars (estimated %d -> %d tokens)',
				$context,
				mb_strlen( $content ),
				mb_strlen( $truncated ),
				$estimated_tokens,
				$this->estimate_token_count( $truncated )
			),
			$this->get_provider_id() . '_client',
			null,
			'truncate_content'
		);

		return $truncated;
	}

	/**
	 * Truncate content to fit within token limit (legacy wrapper for internal use).
	 *
	 * @param string $content    Content to truncate.
	 * @param int    $max_tokens Maximum tokens allowed.
	 * @return string Truncated content.
	 */
	protected function truncate_content_to_tokens( string $content, int $max_tokens ): string {
		return $this->truncate_content( $content, $max_tokens, 'api_request' );
	}

	/**
	 * Truncate messages array to fit within model's token limit.
	 *
	 * @param array<array<string, string>> $messages Messages array.
	 * @param string                       $model    Model name.
	 * @return array<array<string, string>> Truncated messages.
	 */
	protected function truncate_messages_to_token_limit( array $messages, string $model ): array {
		$max_tokens = $this->get_model_token_limit( $model );

		// Reserve some tokens for the response (20% of limit or 4000, whichever is smaller).
		$reserved_for_response = min( (int) ( $max_tokens * 0.2 ), 4000 );
		$available_for_input   = $max_tokens - $reserved_for_response;

		// Calculate total tokens in messages.
		$total_tokens = $this->estimate_messages_token_count( $messages );

		if ( $total_tokens <= $available_for_input ) {
			return $messages; // No truncation needed.
		}

		// Need to truncate. Start from the longest user message.
		$truncated_messages = $messages;

		// Find and truncate user messages until we fit.
		while ( $total_tokens > $available_for_input && ! empty( $truncated_messages ) ) {
			// Find the longest user message.
			$longest_index  = -1;
			$longest_length = 0;

			foreach ( $truncated_messages as $index => $message ) {
				if ( 'user' === ( $message['role'] ?? '' ) ) {
					$length = $this->estimate_token_count( $message['content'] ?? '' );
					if ( $length > $longest_length ) {
						$longest_length = $length;
						$longest_index  = $index;
					}
				}
			}

			if ( -1 === $longest_index ) {
				break; // No user messages to truncate.
			}

			// Truncate this message by 30%.
			$current_content = $truncated_messages[ $longest_index ]['content'] ?? '';
			$new_length      = (int) ( mb_strlen( $current_content ) * 0.7 );

			$truncated_messages[ $longest_index ]['content'] = mb_substr( $current_content, 0, $new_length ) . '...';

			// Recalculate total.
			$total_tokens = $this->estimate_messages_token_count( $truncated_messages );
		}

		return $truncated_messages;
	}

	/**
	 * Estimate token count for chat messages.
	 *
	 * @param array<array<string, string>> $messages Messages array.
	 * @return int Estimated tokens.
	 */
	protected function estimate_messages_token_count( array $messages ): int {
		$total_tokens = 3; // Base tokens for message formatting.

		foreach ( $messages as $message ) {
			$total_tokens += 4; // Per message overhead.
			$total_tokens += $this->estimate_token_count( $message['content'] ?? '' );
			$total_tokens += $this->estimate_token_count( $message['role'] ?? '' );
		}

		return $total_tokens + 3; // Assistant reply start.
	}

	/**
	 * Estimate maximum output tokens based on model and context.
	 *
	 * @param string               $model        Model name.
	 * @param int|string           $input_tokens Number of input tokens, or task type string.
	 * @param array<string, mixed> $options      Request options.
	 * @return int Estimated maximum output tokens.
	 */
	public function estimate_max_output_tokens( string $model, $input_tokens = 0, array $options = array() ): int {
		$input_tokens = (int) $input_tokens;

		// Get model's maximum token limit.
		$model_max = $this->get_model_token_limit( $model );

		// Calculate remaining tokens available for output (with 10% safety margin).
		$available_for_output = $input_tokens > 0 ? (int) ( ( $model_max - $input_tokens ) * 0.9 ) : (int) ( $model_max * 0.9 );

		// If we have tasks in options, calculate limit based on their dummy responses.
		if ( isset( $options['tasks'] ) && isset( $options['post'] ) && is_array( $options['tasks'] ) ) {
			$total_estimated_tokens = 0;

			foreach ( $options['tasks'] as $task ) {
				$dummy_response          = $task->get_dummy_response( $options['post'] );
				$total_estimated_tokens += $this->estimate_token_count( $dummy_response );
			}

			// Add 30% buffer for JSON formatting and variation.
			$task_limit = (int) ( $total_estimated_tokens * 1.3 );

			// Return the minimum of calculated limit, available tokens, and 30% of model max.
			return min( $task_limit, $available_for_output, (int) ( $model_max * 0.3 ) );
		}

		// Return the minimum of task limit and available tokens.
		return min( 4000, $available_for_output, (int) ( $model_max * 0.3 ) );
	}

	/**
	 * Apply rate limiting delay.
	 *
	 * @return void
	 */
	protected function apply_rate_limiting(): void {
		$current_time    = microtime( true );
		$time_since_last = $current_time - self::$last_request_time;
		$min_delay       = (float) supercharger_get_setting( 'api_rate_limit_delay', 0.1 );

		if ( $time_since_last < $min_delay ) {
			$sleep_time = $min_delay - $time_since_last;
			usleep( (int) ( $sleep_time * 1000000 ) );
		}

		self::$last_request_time = microtime( true );
	}

	/**
	 * Generate dummy embedding for dry run mode.
	 *
	 * Uses a simple word-based approach to create semantically meaningful vectors:
	 * - Extracts words from content
	 * - Maps each unique word to a consistent dimension index
	 * - Creates a sparse vector based on word frequencies
	 * - Adds a base component so all vectors have some similarity
	 *
	 * This allows similarity search to work in dry run mode by returning
	 * posts with similar vocabulary.
	 *
	 * @param string               $content Content.
	 * @param array<string, mixed> $options Options.
	 * @return array<float> Dummy embedding.
	 */
	protected function generate_dummy_embedding( string $content, array $options ): array {
		$model      = $options['model'] ?? supercharger_get_setting( 'api_embedding_model', 'text-embedding-3-large' );
		$dimensions = $options['dimensions'] ?? $this->get_model_dimensions( $model );

		// Track usage even in dry run mode for testing limits.
		$token_count = $this->estimate_token_count( $content );

		$this->track_usage( 'embedding', $token_count, $model );

		// Initialize embedding with small base values (gives ~0.3 base similarity).
		$base_value = 0.1;
		$embedding  = array_fill( 0, $dimensions, $base_value );

		// Extract and normalize words.
		$text  = strtolower( wp_strip_all_tags( $content ) );
		$words = preg_split( '/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY );

		if ( empty( $words ) ) {
			// Normalize and return base vector.
			$magnitude = sqrt( array_sum( array_map( fn( $x ) => $x * $x, $embedding ) ) );
			return $magnitude > 0 ? array_map( fn( $x ) => $x / $magnitude, $embedding ) : $embedding;
		}

		// Common stop words to skip.
		$stop_words = array(
			'the',
			'a',
			'an',
			'is',
			'are',
			'was',
			'were',
			'be',
			'been',
			'being',
			'have',
			'has',
			'had',
			'do',
			'does',
			'did',
			'will',
			'would',
			'could',
			'should',
			'may',
			'might',
			'must',
			'shall',
			'can',
			'need',
			'dare',
			'ought',
			'used',
			'to',
			'of',
			'in',
			'for',
			'on',
			'with',
			'at',
			'by',
			'from',
			'as',
			'into',
			'through',
			'during',
			'before',
			'after',
			'above',
			'below',
			'between',
			'and',
			'but',
			'or',
			'nor',
			'so',
			'yet',
			'both',
			'either',
			'neither',
			'not',
			'only',
			'own',
			'same',
			'than',
			'too',
			'very',
			'just',
			'that',
			'this',
			'these',
			'those',
			'it',
			'its',
			'they',
			'their',
			'them',
			'he',
			'she',
			'his',
			'her',
			'him',
			'we',
			'our',
			'us',
			'you',
			'your',
			'what',
			'which',
			'who',
			'whom',
			'when',
			'where',
			'why',
			'how',
			'all',
			'each',
			'every',
			'any',
			'some',
			'no',
			'more',
			'most',
			'other',
		);

		// Count word frequencies (excluding stop words and short words).
		$word_counts = array();
		foreach ( $words as $word ) {
			if ( strlen( $word ) < 3 || in_array( $word, $stop_words, true ) ) {
				continue;
			}
			if ( ! isset( $word_counts[ $word ] ) ) {
				$word_counts[ $word ] = 0;
			}
			++$word_counts[ $word ];
		}

		// Map words to dimensions and add to embedding.
		// Use multiple dimensions per word for better distribution.
		foreach ( $word_counts as $word => $count ) {
			// Generate 3 dimension indices from word hash for better distribution.
			// Cast to string in case word is numeric (e.g., "100" becomes int key in PHP).
			$hash = md5( (string) $word );
			for ( $i = 0; $i < 3; $i++ ) {
				$dim_index                = hexdec( substr( $hash, $i * 4, 4 ) ) % $dimensions;
				$embedding[ $dim_index ] += log( 1 + $count ) * 0.5; // Log-scaled frequency.
			}
		}

		// Normalize vector.
		$magnitude = sqrt( array_sum( array_map( fn( $x ) => $x * $x, $embedding ) ) );
		return $magnitude > 0 ? array_map( fn( $x ) => $x / $magnitude, $embedding ) : $embedding;
	}

	/**
	 * Generate dummy chat response for dry run mode.
	 *
	 * @param array<array<string, string>> $messages Messages.
	 * @param array<string, mixed>         $options  Options.
	 * @return array<string, mixed> Dummy response.
	 */
	protected function generate_dummy_chat_response( array $messages, array $options ): array {
		$model = $options['model'] ?? $this->get_default_model();

		// Track usage even in dry run mode for testing limits.
		$token_count = $this->estimate_messages_token_count( $messages );
		$this->track_usage( 'chat', $token_count, $model );

		// Generate custom dummy responses from tasks.
		if ( isset( $options['tasks'], $options['post'] ) && is_array( $options['tasks'] ) ) {
			$dummy_responses = array();

			foreach ( $options['tasks'] as $task ) {
				$task_key                     = "{$task->get_module_slug()}/{$task->get_id()}";
				$dummy_responses[ $task_key ] = $task->get_dummy_response( $options['post'] );
			}

			$response_content = wp_json_encode( $dummy_responses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );
		} else {
			// Simple fallback for non-task requests.
			$response_content = __( 'This is a dummy response from dry run mode.', 'supercharger' );
		}

		$completion_tokens = $this->estimate_token_count( $response_content );

		return array(
			'id'      => 'chatcmpl-dummy-' . wp_generate_uuid4(),
			'object'  => 'chat.completion',
			'created' => time(),
			'model'   => $model,
			'choices' => array(
				array(
					'index'         => 0,
					'message'       => array(
						'role'    => 'assistant',
						'content' => $response_content,
					),
					'finish_reason' => 'stop',
				),
			),
			'usage'   => array(
				'prompt_tokens'     => $token_count,
				'completion_tokens' => $completion_tokens,
				'total_tokens'      => $token_count + $completion_tokens,
			),
		);
	}

	/**
	 * Get model dimensions (for embeddings).
	 *
	 * @param string $model Model name.
	 * @return int Dimensions.
	 */
	protected function get_model_dimensions( string $model ): int {
		$dimensions = array(
			'text-embedding-ada-002' => 1536,
			'text-embedding-3-small' => 1536,
			'text-embedding-3-large' => 3072,
		);

		return $dimensions[ $model ] ?? 1536;
	}

	// ---- Shared usage + limits -----------------------------------------------

	/**
	 * Return an empty day record.
	 *
	 * @return array<string, mixed>
	 */
	private function empty_day(): array {
		return array(
			'estimated_cost' => 0.0,
			'accuracy_stats' => array(
				'total_estimated' => 0,
				'total_actual'    => 0,
				'samples'         => 0,
			),
			'providers'      => array(),
		);
	}

	/**
	 * Return an empty per-provider record.
	 *
	 * @return array<string, mixed>
	 */
	private function empty_provider(): array {
		return array(
			'embedding_tokens'   => 0,
			'chat_tokens'        => 0,
			'embedding_requests' => 0,
			'chat_requests'      => 0,
			'estimated_cost'     => 0.0,
		);
	}

	/**
	 * Get this provider's usage slice for today (interface method).
	 *
	 * @return array<string, mixed> Usage statistics for this provider today.
	 */
	public function get_usage_stats(): array {
		$today = current_time( 'Y-m-d' );
		$id    = $this->get_provider_id();
		return $this->usage_stats[ $today ]['providers'][ $id ] ?? $this->empty_provider();
	}

	/**
	 * Reset daily usage (for testing or manual reset).
	 *
	 * @return void
	 */
	public function reset_daily_usage(): void {
		$this->load_usage_stats();

		$today = current_time( 'Y-m-d' );
		if ( ! isset( $this->usage_stats[ $today ] ) ) {
			$this->usage_stats[ $today ] = $this->empty_day();
		}

		// Reset only this provider's slice, then recompute the day-level cost from
		// the remaining providers so a reset can't wipe other providers' usage.
		$this->usage_stats[ $today ]['providers'][ $this->get_provider_id() ] = $this->empty_provider();

		$day_cost = 0.0;
		foreach ( $this->usage_stats[ $today ]['providers'] as $provider_stats ) {
			$day_cost += (float) ( $provider_stats['estimated_cost'] ?? 0.0 );
		}
		$this->usage_stats[ $today ]['estimated_cost'] = $day_cost;

		$this->save_usage_stats();
	}

	/**
	 * Check daily spending limits (reads combined day cost across all providers).
	 *
	 * @param string $type             Request type ('embedding' or 'chat').
	 * @param int    $estimated_tokens Estimated tokens for this request.
	 * @param string $model            Model to be used.
	 * @return true|WP_Error True if within limits, error otherwise.
	 */
	protected function check_daily_limits( string $type, int $estimated_tokens = 0, string $model = '' ): true|WP_Error {
		// Re-read so a sibling provider instance's spend in this request is counted.
		$this->load_usage_stats();

		$daily_limit = (float) supercharger_get_setting( 'api_daily_limit', 10.0 );
		$today       = current_time( 'Y-m-d' );
		$current     = (float) ( $this->usage_stats[ $today ]['estimated_cost'] ?? 0.0 );

		$estimated_cost = ( $estimated_tokens > 0 && '' !== $model ) ? $this->calculate_cost( $type, $estimated_tokens, $model ) : 0.0;
		$projected      = $current + $estimated_cost;

		if ( $projected > $daily_limit ) {
			return new WP_Error(
				'daily_limit_exceeded',
				sprintf(
					/* translators: %1$g: limit, %2$g: current, %3$g: projected */
					__( 'Daily spending limit of $%1$g would be exceeded. Current: $%2$g, projected: $%3$g', 'supercharger' ),
					$daily_limit,
					$current,
					$projected
				)
			);
		}

		return true;
	}

	/**
	 * Track API usage in the combined provider store.
	 *
	 * @param string $type             Request type.
	 * @param int    $tokens           Actual token count from API.
	 * @param string $model            Model used.
	 * @param int    $estimated_tokens Estimated token count (optional, for accuracy tracking).
	 * @return void
	 */
	protected function track_usage( string $type, int $tokens, string $model, int $estimated_tokens = 0 ): void {
		// Re-read before mutating so concurrent provider instances in the same
		// request don't clobber each other's increments (last-writer-wins).
		$this->load_usage_stats();

		$today = current_time( 'Y-m-d' );
		$id    = $this->get_provider_id();

		if ( ! isset( $this->usage_stats[ $today ] ) ) {
			$this->usage_stats[ $today ] = $this->empty_day();
		}
		if ( ! isset( $this->usage_stats[ $today ]['providers'][ $id ] ) ) {
			$this->usage_stats[ $today ]['providers'][ $id ] = $this->empty_provider();
		}

		$this->usage_stats[ $today ]['providers'][ $id ][ $type . '_tokens' ]   += $tokens;
		$this->usage_stats[ $today ]['providers'][ $id ][ $type . '_requests' ] += 1;

		if ( $estimated_tokens > 0 && $tokens > 0 ) {
			$this->usage_stats[ $today ]['accuracy_stats']['total_estimated'] += $estimated_tokens;
			$this->usage_stats[ $today ]['accuracy_stats']['total_actual']    += $tokens;
			$this->usage_stats[ $today ]['accuracy_stats']['samples']         += 1;
		}

		$cost = $this->calculate_cost( $type, $tokens, $model );
		$this->usage_stats[ $today ]['providers'][ $id ]['estimated_cost'] += $cost;
		$this->usage_stats[ $today ]['estimated_cost']                     += $cost;

		$this->save_usage_stats();
	}

	/**
	 * Load usage statistics from the combined option.
	 *
	 * @return void
	 */
	protected function load_usage_stats(): void {
		$this->usage_stats = supercharger_get_option( self::USAGE_OPTION, array() );
		$cutoff            = strtotime( current_time( 'Y-m-d', true ) . ' -7 days' );

		foreach ( $this->usage_stats as $date => $unused ) {
			if ( strtotime( $date ) < $cutoff ) {
				unset( $this->usage_stats[ $date ] );
			}
		}
	}

	/**
	 * Save usage statistics to the combined option.
	 *
	 * @return void
	 */
	protected function save_usage_stats(): void {
		supercharger_update_option( self::USAGE_OPTION, $this->usage_stats );
	}

	// ---- Generic HTTP request ------------------------------------------------

	/**
	 * Make an HTTP POST with one 429/529 retry. Generic across providers.
	 *
	 * @param string               $endpoint         Full URL.
	 * @param array<string, mixed> $params           Request body.
	 * @param int                  $estimated_tokens Estimate (unused; kept for signature parity).
	 * @return array<string, mixed>|WP_Error
	 */
	protected function make_api_request( string $endpoint, array $params, int $estimated_tokens = 0 ): array|WP_Error {
		$timeout      = (int) supercharger_get_setting( 'api_timeout', 120 );
		$request_args = array(
			'headers' => $this->get_request_headers(),
			'body'    => wp_json_encode( $params ),
			'timeout' => $timeout,
		);

		$response = wp_remote_post( $endpoint, $request_args );

		if ( is_wp_error( $response ) ) {
			supercharger_log_error( 'WP_Error in API request: ' . $response->get_error_message(), $this->get_provider_id() . '_client', null, 'make_api_request' );
			return $response;
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$body          = wp_remote_retrieve_body( $response );

		if ( 429 === $response_code || 529 === $response_code ) {
			sleep( (int) supercharger_get_setting( 'api_retry_delay', 2 ) );
			$response = wp_remote_post( $endpoint, $request_args );
			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$response_code = wp_remote_retrieve_response_code( $response );
			$body          = wp_remote_retrieve_body( $response );
		}

		if ( 200 !== $response_code ) {
			$error_data    = json_decode( $body, true );
			$error_message = $error_data['error']['message'] ?? "API error with code $response_code";
			supercharger_log_error( "API error: $response_code - $error_message", $this->get_provider_id() . '_client', null, 'make_api_request' );
			return new WP_Error(
				'api_error',
				/* translators: %1$s: provider name, %2$d: HTTP code, %3$s: error message */
				sprintf( __( '%1$s API error (%2$d): %3$s', 'supercharger' ), $this->get_provider_name(), $response_code, $error_message )
			);
		}

		$data = json_decode( $body, true );
		if ( null === $data ) {
			return new WP_Error( 'invalid_json', __( 'Invalid JSON response from API', 'supercharger' ) );
		}
		return $data;
	}
}
