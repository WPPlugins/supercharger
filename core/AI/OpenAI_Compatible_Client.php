<?php
/**
 * Base client for OpenAI-compatible providers (OpenAI, DeepSeek, OpenRouter).
 *
 * @package Supercharger\Core\AI
 */

declare(strict_types=1);

namespace Supercharger\Core\AI;

use WP_Error;

/**
 * Abstract base for providers that speak the OpenAI wire format.
 */
abstract class OpenAI_Compatible_Client extends Abstract_AI_Client {

	/**
	 * Full chat completions URL.
	 *
	 * @return string
	 */
	abstract protected function get_chat_endpoint(): string;

	/**
	 * Full embeddings URL.
	 *
	 * @return string
	 */
	abstract protected function get_embeddings_endpoint(): string;

	/**
	 * Full models URL.
	 *
	 * @return string
	 */
	abstract protected function get_models_endpoint(): string;

	/**
	 * Embedding model setting resolver.
	 *
	 * @return string
	 */
	abstract public function get_default_embedding_model(): string;

	/**
	 * Hook to mutate chat params per provider (reasoning, response_format, ...).
	 * Default: no change.
	 *
	 * @param array<string, mixed> $params  Request params.
	 * @param string               $model   Model id.
	 * @param array<string, mixed> $options Caller options.
	 * @return array<string, mixed>
	 */
	protected function prepare_chat_params( array $params, string $model, array $options ): array {
		return $params;
	}

	/**
	 * Request headers for OpenAI-compatible API calls.
	 *
	 * @return array<string, string>
	 */
	protected function get_request_headers(): array {
		return array(
			'Authorization' => 'Bearer ' . $this->api_key,
			'Content-Type'  => 'application/json',
		);
	}

	/**
	 * Make embeddings for content.
	 *
	 * @param string               $content Content to embed.
	 * @param array<string, mixed> $options Additional options.
	 * @return array<float>|WP_Error Embedding vector or error.
	 */
	public function make_embedding( string $content, array $options = array() ): array|WP_Error {
		if ( empty( $this->api_key ) ) {
			return new WP_Error( 'no_api_key', __( 'API key is not configured', 'supercharger' ) );
		}

		$model       = $options['model'] ?? $this->get_default_embedding_model();
		$max_tokens  = $this->get_model_token_limit( $model );
		$content     = $this->truncate_content_to_tokens( $content, $max_tokens );
		$token_count = $this->estimate_token_count( $content );

		$limit_check = $this->check_daily_limits( 'embedding', $token_count, $model );
		if ( is_wp_error( $limit_check ) ) {
			return $limit_check;
		}

		if ( supercharger_get_setting( 'api_dry_run_mode', false ) ) {
			return $this->generate_dummy_embedding( $content, $options );
		}

		$params = array(
			'input' => $content,
			'model' => $model,
		);

		/**
		 * Filter API request parameters before sending to the embeddings endpoint.
		 * Provider-namespaced: for OpenAI (id='openai') resolves to supercharger_openai_embedding_params.
		 *
		 * @param array  $params  API request parameters (input, model).
		 * @param string $content Content to embed.
		 * @param array  $options Original options passed to make_embedding.
		 */
		$params = apply_filters( "supercharger_{$this->get_provider_id()}_embedding_params", $params, $content, $options );

		$this->apply_rate_limiting();
		$response = $this->make_api_request( $this->get_embeddings_endpoint(), $params, $token_count );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		if ( ! isset( $response['data'][0]['embedding'] ) ) {
			return new WP_Error( 'invalid_response', __( 'Invalid API response structure', 'supercharger' ) );
		}

		$actual_tokens = $response['usage']['total_tokens'] ?? $token_count;
		$this->track_usage( 'embedding', $actual_tokens, $model, $token_count );

		supercharger_log_success(
			sprintf(
				'Successfully generated embedding: %d dimensions, %d tokens, model: %s',
				count( $response['data'][0]['embedding'] ),
				$token_count,
				$model
			),
			$this->get_provider_id() . '_client',
			null,
			'generate_embedding'
		);

		return $response['data'][0]['embedding'];
	}

	/**
	 * Make chat completion.
	 *
	 * @param array<array<string, string>> $messages Chat messages.
	 * @param array<string, mixed>         $options  Additional options.
	 * @return array<string, mixed>|WP_Error Response or error.
	 */
	public function make_chat_completion( array $messages, array $options = array() ): array|WP_Error {
		if ( empty( $this->api_key ) ) {
			return new WP_Error( 'no_api_key', __( 'API key is not configured', 'supercharger' ) );
		}

		$model    = $options['model'] ?? $this->get_default_model();
		$messages = $this->truncate_messages_to_token_limit( $messages, $model );

		$input_tokens           = array_sum( array_map( fn( $m ) => $this->estimate_token_count( $m['content'] ), $messages ) );
		$estimated_max_output   = $this->estimate_max_output_tokens( $model, $input_tokens, $options );
		$total_estimated_tokens = $input_tokens + $estimated_max_output;

		$limit_check = $this->check_daily_limits( 'chat', $total_estimated_tokens, $model );
		if ( is_wp_error( $limit_check ) ) {
			return $limit_check;
		}

		if ( supercharger_get_setting( 'api_dry_run_mode', false ) ) {
			return $this->generate_dummy_chat_response( $messages, $options );
		}

		$params = array(
			'model'    => $model,
			'messages' => $messages,
		);
		$params = $this->prepare_chat_params( $params, $model, $options );

		/**
		 * Filter API request parameters before sending to the chat completions endpoint.
		 * Provider-namespaced: for OpenAI (id='openai') resolves to supercharger_openai_chat_params.
		 *
		 * @param array $params   API request parameters (model, messages).
		 * @param array $messages Chat messages.
		 * @param array $options  Original options passed to make_chat_completion.
		 */
		$params = apply_filters( "supercharger_{$this->get_provider_id()}_chat_params", $params, $messages, $options );

		$token_count = $this->estimate_messages_token_count( $messages );
		$this->apply_rate_limiting();
		$response = $this->make_api_request( $this->get_chat_endpoint(), $params, $token_count );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$actual_tokens = $response['usage']['total_tokens'] ?? $token_count;
		$this->track_usage( 'chat', $actual_tokens, $model, $token_count );

		return $response;
	}

	/**
	 * Get available models.
	 *
	 * @return array<array<string, mixed>>|WP_Error Models list or error.
	 */
	public function get_models(): array|WP_Error {
		if ( empty( $this->api_key ) ) {
			return new WP_Error( 'no_api_key', __( 'API key is not configured', 'supercharger' ) );
		}

		$timeout  = (int) supercharger_get_setting( 'api_timeout', 120 );
		$response = wp_remote_get(
			$this->get_models_endpoint(),
			array(
				'headers' => $this->get_request_headers(),
				'timeout' => $timeout,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! isset( $data['data'] ) ) {
			return new WP_Error( 'invalid_response', __( 'Invalid models response', 'supercharger' ) );
		}

		return $data['data'];
	}
}
