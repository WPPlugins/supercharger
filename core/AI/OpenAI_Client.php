<?php
/**
 * OpenAI API Client for Supercharger
 *
 * @package Supercharger\Core\AI
 */

declare(strict_types=1);

namespace Supercharger\Core\AI;

use Exception;
use WP_Error;

/**
 * OpenAI API Client implementing AI_Provider_Interface
 */
class OpenAI_Client implements AI_Provider_Interface {

	/**
	 * API endpoints
	 */
	private const EMBEDDINGS_ENDPOINT = 'https://api.openai.com/v1/embeddings';
	private const CHAT_ENDPOINT       = 'https://api.openai.com/v1/chat/completions';
	private const MODELS_ENDPOINT     = 'https://api.openai.com/v1/models';

	/**
	 * Rate limiting properties
	 *
	 * @var float
	 */
	private static float $last_request_time = 0;

	/**
	 * Daily usage tracking
	 *
	 * @var array<string, mixed>
	 */
	private array $usage_stats = array();

	/**
	 * API key
	 *
	 * @var string|null
	 */
	private ?string $api_key = null;

	/**
	 * Constructor
	 */
	public function __construct() {
		$api_key       = supercharger_get_setting( 'api_openai_key' );
		$this->api_key = is_string( $api_key ) ? $api_key : null;

		$this->load_usage_stats();
	}

	/**
	 * Make embeddings for content
	 *
	 * @param string               $content Content to embed.
	 * @param array<string, mixed> $options Additional options.
	 * @return array<float>|WP_Error Embedding vector or error.
	 */
	public function make_embedding( string $content, array $options = array() ): array|WP_Error {
		// Validate API key.
		if ( empty( $this->api_key ) ) {
			return new WP_Error( 'no_api_key', __( 'OpenAI API key is not configured', 'supercharger' ) );
		}

		// Prepare request parameters.
		$model = $options['model'] ?? supercharger_get_setting( 'api_embedding_model', 'text-embedding-3-small' );

		// Get model token limit and truncate content if needed.
		$max_tokens = $this->get_model_token_limit( $model );
		$content    = $this->truncate_content_to_tokens( $content, $max_tokens );

		// Estimate tokens after truncation.
		$token_count = $this->estimate_token_count( $content );

		// Check daily limits with estimated cost for this request.
		$limit_check = $this->check_daily_limits( 'embedding', $token_count, $model );

		if ( is_wp_error( $limit_check ) ) {
			return $limit_check;
		}

		// Check dry run mode.
		if ( supercharger_get_setting( 'api_dry_run_mode', false ) ) {
			return $this->generate_dummy_embedding( $content, $options );
		}

		$params = array(
			'input' => $content,
			'model' => $model,
		);

		/**
		 * Filter API request parameters before sending to OpenAI embeddings endpoint.
		 *
		 * Allows developers to customize embedding parameters (encoding_format, dimensions, etc.).
		 *
		 * @param array  $params  API request parameters (input, model).
		 * @param string $content Content to embed.
		 * @param array  $options Original options passed to make_embedding.
		 */
		$params = apply_filters( 'supercharger_openai_embedding_params', $params, $content, $options );

		// Apply rate limiting.
		$this->apply_rate_limiting();

		// Make API request.
		$response = $this->make_api_request( self::EMBEDDINGS_ENDPOINT, $params, $token_count );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		// Extract embedding from response.
		if ( ! isset( $response['data'][0]['embedding'] ) ) {
			return new WP_Error( 'invalid_response', __( 'Invalid API response structure', 'supercharger' ) );
		}

		// Track usage with real token count from API response if available.
		$actual_tokens = $response['usage']['total_tokens'] ?? $token_count;
		$this->track_usage( 'embedding', $actual_tokens, $model, $token_count );

		// Log success.
		supercharger_log_success(
			sprintf(
				'Successfully generated embedding: %d dimensions, %d tokens, model: %s',
				count( $response['data'][0]['embedding'] ),
				$token_count,
				$model
			),
			'openai_client',
			null,
			'generate_embedding'
		);

		return $response['data'][0]['embedding'];
	}

	/**
	 * Make chat completion
	 *
	 * @param array<array<string, string>> $messages Chat messages.
	 * @param array<string, mixed>         $options  Additional options.
	 * @return array<string, mixed>|WP_Error Response or error.
	 */
	public function make_chat_completion( array $messages, array $options = array() ): array|WP_Error {
		// Validate API key.
		if ( empty( $this->api_key ) ) {
			return new WP_Error( 'no_api_key', __( 'OpenAI API key is not configured', 'supercharger' ) );
		}

		// Prepare request parameters.
		$model = $options['model'] ?? supercharger_get_setting( 'api_llm_model', 'gpt-4.1-mini' );

		// Truncate messages if they exceed model's token limit.
		$messages = $this->truncate_messages_to_token_limit( $messages, $model );

		// Estimate tokens after truncation.
		$input_tokens = array_sum(
			array_map(
				function ( $message ) {
					return $this->estimate_token_count( $message['content'] );
				},
				$messages
			)
		);

		// Check daily limits with estimated cost for this request.
		// Dynamically estimate max output tokens based on model and context.
		$estimated_max_output   = $this->estimate_max_output_tokens( $model, $input_tokens, $options );
		$total_estimated_tokens = $input_tokens + $estimated_max_output;

		$limit_check = $this->check_daily_limits( 'chat', $total_estimated_tokens, $model );
		if ( is_wp_error( $limit_check ) ) {
			return $limit_check;
		}

		// Check dry run mode.
		if ( supercharger_get_setting( 'api_dry_run_mode', false ) ) {
			return $this->generate_dummy_chat_response( $messages, $options );
		}

		$params = array(
			'model'    => $model,
			'messages' => $messages,
		);

		// Add reasoning effort for GPT-5 and GPT-4.1 nano models that support it.
		$reasoning_models = array( 'gpt-5', 'gpt-5-mini', 'gpt-5-nano', 'gpt-4.1-nano' );
		if ( in_array( $model, $reasoning_models, true ) ) {
			$reasoning_effort = supercharger_get_setting( 'api_reasoning_effort', 'none' );
			if ( 'none' !== $reasoning_effort ) {
				$params['reasoning'] = array( 'effort' => $reasoning_effort );
			}
		}

		/**
		 * Filter API request parameters before sending to OpenAI.
		 *
		 * Allows developers to customize API parameters (temperature, max_tokens, etc.).
		 *
		 * @param array $params   API request parameters (model, messages).
		 * @param array $messages Chat messages.
		 * @param array $options  Original options passed to make_chat_completion.
		 */
		$params = apply_filters( 'supercharger_openai_chat_params', $params, $messages, $options );

		// Estimate token count.
		$token_count = $this->estimate_messages_token_count( $messages );

		// Apply rate limiting.
		$this->apply_rate_limiting();

		// Make API request.
		$response = $this->make_api_request( self::CHAT_ENDPOINT, $params, $token_count );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		// Track usage with real token count from API response if available.
		$actual_tokens = $response['usage']['total_tokens'] ?? $token_count;
		$this->track_usage( 'chat', $actual_tokens, $model, $token_count );

		return $response;
	}

	/**
	 * Get available models
	 *
	 * @return array<array<string, mixed>>|WP_Error Models list or error.
	 */
	public function get_models(): array|WP_Error {
		if ( empty( $this->api_key ) ) {
			return new WP_Error( 'no_api_key', __( 'OpenAI API key is not configured', 'supercharger' ) );
		}

		$timeout = (int) supercharger_get_setting( 'api_timeout', 120 );

		$response = wp_remote_get(
			self::MODELS_ENDPOINT,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->api_key,
					'Content-Type'  => 'application/json',
				),
				'timeout' => $timeout,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! isset( $data['data'] ) ) {
			return new WP_Error( 'invalid_response', __( 'Invalid models response', 'supercharger' ) );
		}

		return $data['data'];
	}

	/**
	 * Get current usage statistics
	 *
	 * @return array<string, mixed> Usage statistics.
	 */
	public function get_usage_stats(): array {
		$today = current_time( 'Y-m-d' );
		return $this->usage_stats[ $today ] ?? array(
			'embedding_tokens'   => 0,
			'chat_tokens'        => 0,
			'embedding_requests' => 0,
			'chat_requests'      => 0,
			'estimated_cost'     => 0.0,
		);
	}

	/**
	 * Reset daily usage (for testing or manual reset)
	 *
	 * @return void
	 */
	public function reset_daily_usage(): void {
		$today                       = current_time( 'Y-m-d' );
		$this->usage_stats[ $today ] = array(
			'embedding_tokens'   => 0,
			'chat_tokens'        => 0,
			'embedding_requests' => 0,
			'chat_requests'      => 0,
			'estimated_cost'     => 0.0,
		);
		$this->save_usage_stats();
	}

	/**
	 * Check if the provider is properly configured
	 *
	 * @return bool True if configured, false otherwise.
	 */
	public function is_configured(): bool {
		return ! empty( $this->api_key );
	}

	/**
	 * Get provider name
	 *
	 * @return string Provider name.
	 */
	public function get_provider_name(): string {
		return 'OpenAI';
	}

	/**
	 * Get supported capabilities
	 *
	 * @return array<string> Capabilities array.
	 */
	public function get_capabilities(): array {
		return array( 'embeddings', 'chat_completion', 'models_list' );
	}

	/**
	 * Estimate token count for content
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
	 * Get accuracy calibration factor based on real API usage data
	 *
	 * @return float Calibration factor (1.0 = perfect accuracy).
	 */
	private function get_accuracy_calibration_factor(): float {
		// Analyze last 7 days of accuracy data.
		$total_estimated = 0;
		$total_actual    = 0;
		$total_samples   = 0;

		foreach ( $this->usage_stats as $date => $stats ) {
			if ( isset( $stats['accuracy_stats'] ) ) {
				$total_estimated += $stats['accuracy_stats']['total_estimated'] ?? 0;
				$total_actual    += $stats['accuracy_stats']['total_actual'] ?? 0;
				$total_samples   += $stats['accuracy_stats']['samples'] ?? 0;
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
	 * Make API request with retry logic
	 *
	 * @param string               $endpoint         API endpoint.
	 * @param array<string, mixed> $params           Request parameters.
	 * @param int                  $estimated_tokens Estimated token count.
	 * @return array<string, mixed>|WP_Error Response or error.
	 */
	private function make_api_request( string $endpoint, array $params, int $estimated_tokens ): array|WP_Error {
		$timeout = (int) supercharger_get_setting( 'api_timeout', 120 );

		$request_args = array(
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->api_key,
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( $params ),
			'timeout' => $timeout,
		);

		$response = wp_remote_post( $endpoint, $request_args );

		if ( is_wp_error( $response ) ) {
			supercharger_log_error( 'WP_Error in API request: ' . $response->get_error_message(), 'openai_client', null, 'make_api_request' );
			return $response;
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		$body          = wp_remote_retrieve_body( $response );

		// Handle rate limiting with retry.
		if ( 429 === $response_code ) {
			supercharger_log_warning( 'Rate limited, waiting and retrying...', 'openai_client', null, 'make_api_request' );

			sleep( (int) supercharger_get_setting( 'api_retry_delay', 2 ) );

			// Retry once.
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

			supercharger_log_error( "API error: $response_code - $error_message", 'openai_client', null, 'make_api_request' );

			return new WP_Error(
				'api_error',
				/* translators: %1$d: HTTP response code, %2$s: error message */
			sprintf( __( 'OpenAI API error (%1$d): %2$s', 'supercharger' ), $response_code, $error_message )
			);
		}

		$data = json_decode( $body, true );
		if ( null === $data ) {
			return new WP_Error( 'invalid_json', __( 'Invalid JSON response from API', 'supercharger' ) );
		}

		return $data;
	}

	/**
	 * Generate dummy embedding for dry run mode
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
	private function generate_dummy_embedding( string $content, array $options ): array {
		$model      = $options['model'] ?? supercharger_get_setting( 'api_embedding_model', 'text-embedding-3-small' );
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
			'the', 'a', 'an', 'is', 'are', 'was', 'were', 'be', 'been', 'being',
			'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'could', 'should',
			'may', 'might', 'must', 'shall', 'can', 'need', 'dare', 'ought', 'used',
			'to', 'of', 'in', 'for', 'on', 'with', 'at', 'by', 'from', 'as', 'into',
			'through', 'during', 'before', 'after', 'above', 'below', 'between',
			'and', 'but', 'or', 'nor', 'so', 'yet', 'both', 'either', 'neither',
			'not', 'only', 'own', 'same', 'than', 'too', 'very', 'just',
			'that', 'this', 'these', 'those', 'it', 'its', 'they', 'their', 'them',
			'he', 'she', 'his', 'her', 'him', 'we', 'our', 'us', 'you', 'your',
			'what', 'which', 'who', 'whom', 'when', 'where', 'why', 'how',
			'all', 'each', 'every', 'any', 'some', 'no', 'more', 'most', 'other',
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
				$dim_index              = hexdec( substr( $hash, $i * 4, 4 ) ) % $dimensions;
				$embedding[ $dim_index ] += log( 1 + $count ) * 0.5; // Log-scaled frequency.
			}
		}

		// Normalize vector.
		$magnitude = sqrt( array_sum( array_map( fn( $x ) => $x * $x, $embedding ) ) );
		return $magnitude > 0 ? array_map( fn( $x ) => $x / $magnitude, $embedding ) : $embedding;
	}

	/**
	 * Generate dummy chat response for dry run mode
	 *
	 * @param array<array<string, string>> $messages Messages.
	 * @param array<string, mixed>         $options  Options.
	 * @return array<string, mixed> Dummy response.
	 */
	private function generate_dummy_chat_response( array $messages, array $options ): array {
		$model = $options['model'] ?? supercharger_get_setting( 'api_llm_model', 'gpt-4.1-mini' );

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
	 * Apply rate limiting delay
	 *
	 * @return void
	 */
	private function apply_rate_limiting(): void {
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
	 * Check daily spending limits
	 *
	 * @param string $type           Request type ('embedding' or 'chat').
	 * @param int    $estimated_tokens Estimated tokens for this request.
	 * @param string $model          Model to be used.
	 * @return true|WP_Error True if within limits, error otherwise.
	 */
	private function check_daily_limits( string $type, int $estimated_tokens = 0, string $model = '' ): true|WP_Error {
		$daily_limit = (float) supercharger_get_setting( 'api_daily_limit', 10.0 );
		$usage       = $this->get_usage_stats();

		// Calculate estimated cost for this request.
		$estimated_cost = 0;
		if ( $estimated_tokens > 0 && ! empty( $model ) ) {
			$estimated_cost = $this->calculate_cost( $type, $estimated_tokens, $model );
		}

		// Check if current usage plus this request would exceed the limit.
		$projected_cost = $usage['estimated_cost'] + $estimated_cost;

		if ( $projected_cost > $daily_limit ) {
			return new WP_Error(
				'daily_limit_exceeded',
				sprintf(
					/* translators: %1$g: daily spending limit, %2$g: current usage, %3$g: projected cost */
					__( 'Daily spending limit of $%1$g would be exceeded. Current usage: $%2$g, projected: $%3$g', 'supercharger' ),
					$daily_limit,
					$usage['estimated_cost'],
					$projected_cost
				)
			);
		}

		return true;
	}

	/**
	 * Track API usage
	 *
	 * @param string $type            Request type.
	 * @param int    $tokens          Actual token count from API.
	 * @param string $model           Model used.
	 * @param int    $estimated_tokens Estimated token count (optional, for accuracy tracking).
	 * @return void
	 */
	private function track_usage( string $type, int $tokens, string $model, int $estimated_tokens = 0 ): void {
		$today = current_time( 'Y-m-d' );

		if ( ! isset( $this->usage_stats[ $today ] ) ) {
			$this->usage_stats[ $today ] = array(
				'embedding_tokens'   => 0,
				'chat_tokens'        => 0,
				'embedding_requests' => 0,
				'chat_requests'      => 0,
				'estimated_cost'     => 0.0,
				'accuracy_stats'     => array(
					'total_estimated' => 0,
					'total_actual'    => 0,
					'samples'         => 0,
				),
			);
		}

		$this->usage_stats[ $today ][ $type . '_tokens' ] += $tokens;
		++$this->usage_stats[ $today ][ $type . '_requests' ];

		// Track accuracy statistics if we have both estimated and actual tokens.
		if ( $estimated_tokens > 0 && $tokens > 0 ) {
			$this->usage_stats[ $today ]['accuracy_stats']['total_estimated'] += $estimated_tokens;
			$this->usage_stats[ $today ]['accuracy_stats']['total_actual']    += $tokens;
			++$this->usage_stats[ $today ]['accuracy_stats']['samples'];
		}

		// Calculate estimated cost.
		$cost = $this->calculate_cost( $type, $tokens, $model );
		$this->usage_stats[ $today ]['estimated_cost'] += $cost;

		$this->save_usage_stats();
	}

	/**
	 * Calculate estimated cost
	 *
	 * @param string $type   Request type.
	 * @param int    $tokens Token count.
	 * @param string $model  Model used.
	 * @return float Estimated cost in USD.
	 */
	public function calculate_cost( string $type, int $tokens, string $model ): float {
			// Real pricing per 1K tokens (as of October 2025).
			$pricing      = array(
				'embedding' => array(
					'text-embedding-3-small' => 0.00002,
					'text-embedding-3-large' => 0.00013,
					'text-embedding-ada-002' => 0.0001,
				),
				'chat'      => array(
					'gpt-5'        => 0.00125,  // $1.25 per 1M input tokens.
					'gpt-5-mini'   => 0.00025,  // $0.25 per 1M input tokens.
					'gpt-5-nano'   => 0.00005,  // $0.05 per 1M input tokens.
					'gpt-4.1'      => 0.002,    // $2.00 per 1M input tokens.
					'gpt-4.1-mini' => 0.0004,   // $0.40 per 1M input tokens.
					'gpt-4.1-nano' => 0.0001,   // $0.10 per 1M input tokens.
					'gpt-4o-mini'  => 0.00015,  // $0.15 per 1M input tokens.
					'o4-mini'      => 0.0011,   // $1.10 per 1M input tokens.
				),
			);
			$price_per_1k = $pricing[ $type ][ $model ] ?? 0.001;

			return ( $tokens / 1000 ) * $price_per_1k;
	}

	/**
	 * Get model token limit
	 *
	 * @param string $model Model name.
	 * @return int Token limit.
	 */
	public function get_model_token_limit( string $model ): int {
		$limits = array(
			'text-embedding-ada-002' => 8191,
			'text-embedding-3-small' => 8191,
			'text-embedding-3-large' => 8191,
			'gpt-5'                  => 400000,
			'gpt-5-mini'             => 400000,
			'gpt-5-nano'             => 400000,
			'gpt-4.1'                => 1047576,
			'gpt-4.1-mini'           => 1047576,
			'gpt-4.1-nano'           => 1047576,
			'gpt-4o-mini'            => 128000,
			'o4-mini'                => 200000,
		);

		return $limits[ $model ] ?? 8191;
	}

	/**
	 * Get model dimensions
	 *
	 * @param string $model Model name.
	 * @return int Dimensions.
	 */
	private function get_model_dimensions( string $model ): int {
		$dimensions = array(
			'text-embedding-ada-002' => 1536,
			'text-embedding-3-small' => 1536,
			'text-embedding-3-large' => 3072,
		);

		return $dimensions[ $model ] ?? 1536;
	}

	/**
	 * Estimate token count for chat messages
	 *
	 * @param array<array<string, string>> $messages Messages array.
	 * @return int Estimated tokens.
	 */
	private function estimate_messages_token_count( array $messages ): int {
		$total_tokens = 3; // Base tokens for message formatting.

		foreach ( $messages as $message ) {
			$total_tokens += 4; // Per message overhead.
			$total_tokens += $this->estimate_token_count( $message['content'] ?? '' );
			$total_tokens += $this->estimate_token_count( $message['role'] ?? '' );
		}

		return $total_tokens + 3; // Assistant reply start.
	}

	/**
	 * Load usage statistics from options
	 *
	 * @return void
	 */
	private function load_usage_stats(): void {
		$this->usage_stats = supercharger_get_option( 'supercharger_openai_usage_stats', array() );

		// Clean old data (keep only last 7 days).
		$cutoff_date      = current_time( 'Y-m-d', true );
		$cutoff_timestamp = strtotime( $cutoff_date . ' -7 days' );

		foreach ( $this->usage_stats as $date => $stats ) {
			if ( strtotime( $date ) < $cutoff_timestamp ) {
				unset( $this->usage_stats[ $date ] );
			}
		}
	}

	/**
	 * Save usage statistics to options
	 *
	 * @return void
	 */
	private function save_usage_stats(): void {
		supercharger_update_option( 'supercharger_openai_usage_stats', $this->usage_stats );
	}

	/**
	 * Estimate maximum output tokens based on model and context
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
	 * Truncate content to fit within token limit (universal method)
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
			'openai_client',
			null,
			'truncate_content'
		);

		return $truncated;
	}

	/**
	 * Truncate content to fit within token limit (legacy wrapper for internal use)
	 *
	 * @param string $content   Content to truncate.
	 * @param int    $max_tokens Maximum tokens allowed.
	 * @return string Truncated content.
	 */
	private function truncate_content_to_tokens( string $content, int $max_tokens ): string {
		return $this->truncate_content( $content, $max_tokens, 'api_request' );
	}

	/**
	 * Truncate messages array to fit within model's token limit
	 *
	 * @param array<array<string, string>> $messages Messages array.
	 * @param string                       $model    Model name.
	 * @return array<array<string, string>> Truncated messages.
	 */
	private function truncate_messages_to_token_limit( array $messages, string $model ): array {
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
}
