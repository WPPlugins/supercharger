<?php
/**
 * Anthropic (Claude) client. Normalizes the /v1/messages response to the
 * OpenAI chat-completion shape consumers expect.
 *
 * @package Supercharger\Core\AI
 */

declare(strict_types=1);

namespace Supercharger\Core\AI;

use WP_Error;

/**
 * Anthropic Claude provider client.
 *
 * Sends requests to the /v1/messages endpoint and normalizes the response
 * into the OpenAI chat-completion shape that all consumers expect.
 */
final class Anthropic_Client extends Abstract_AI_Client {

	/**
	 * Anthropic messages API endpoint.
	 */
	private const ENDPOINT = 'https://api.anthropic.com/v1/messages';

	/**
	 * Anthropic API version header value.
	 */
	private const VERSION = '2023-06-01';

	/**
	 * Per-model output token caps (Anthropic rejects max_tokens above these).
	 */
	private const MAX_OUTPUT_TOKENS = array(
		'claude-haiku-4-5'  => 64000,
		'claude-sonnet-4-6' => 64000,
	);

	/**
	 * Fallback output cap for unknown models.
	 */
	private const DEFAULT_MAX_OUTPUT = 64000;

	/**
	 * Settings key for the Anthropic API key.
	 *
	 * @return string
	 */
	protected function get_api_key_setting(): string {
		return 'api_anthropic_key';
	}

	/**
	 * Provider machine id.
	 *
	 * @return string
	 */
	public function get_provider_id(): string {
		return 'anthropic';
	}

	/**
	 * Human-readable provider name.
	 *
	 * @return string
	 */
	public function get_provider_name(): string {
		return 'Anthropic';
	}

	/**
	 * Active default model from settings.
	 *
	 * @return string
	 */
	public function get_default_model(): string {
		$m = supercharger_get_setting( 'api_anthropic_model', 'claude-haiku-4-5' );
		return is_string( $m ) && '' !== $m ? $m : 'claude-haiku-4-5';
	}

	/**
	 * Capabilities advertised by this provider.
	 *
	 * @return array<string>
	 */
	public function get_capabilities(): array {
		return array( 'chat_completion' );
	}

	/**
	 * Request headers for Anthropic API.
	 *
	 * @return array<string, string>
	 */
	protected function get_request_headers(): array {
		return array(
			'x-api-key'         => (string) $this->api_key,
			'anthropic-version' => self::VERSION,
			'Content-Type'      => 'application/json',
		);
	}

	/**
	 * Anthropic does not support embeddings.
	 *
	 * @param string               $content Content to embed.
	 * @param array<string, mixed> $options Options.
	 * @return array<float>|WP_Error Always returns WP_Error.
	 */
	public function make_embedding( string $content, array $options = array() ): array|WP_Error {
		return new WP_Error( 'embeddings_unsupported', __( 'Anthropic does not support embeddings. Configure an OpenAI key for indexing.', 'supercharger' ) );
	}

	/**
	 * Send a chat completion request to Anthropic and return the normalized response.
	 *
	 * System messages are extracted to the top-level `system` parameter.
	 * An assistant prefill of `{` is appended to force JSON object output.
	 * The response is normalized to the OpenAI chat-completion shape.
	 *
	 * @param array<array<string, string>> $messages Messages.
	 * @param array<string, mixed>         $options  Options (model, tasks, post, ...).
	 * @return array<string, mixed>|WP_Error
	 */
	public function make_chat_completion( array $messages, array $options = array() ): array|WP_Error {
		if ( empty( $this->api_key ) ) {
			return new WP_Error( 'no_api_key', __( 'Anthropic API key is not configured', 'supercharger' ) );
		}

		$model    = $options['model'] ?? $this->get_default_model();
		$messages = $this->truncate_messages_to_token_limit( $messages, $model );

		$input_tokens = array_sum( array_map( fn( $m ) => $this->estimate_token_count( $m['content'] ), $messages ) );
		$max_output   = $this->estimate_max_output_tokens( $model, $input_tokens, $options );

		$limit_check = $this->check_daily_limits( 'chat', $input_tokens + $max_output, $model );
		if ( is_wp_error( $limit_check ) ) {
			return $limit_check;
		}

		if ( supercharger_get_setting( 'api_dry_run_mode', false ) ) {
			return $this->generate_dummy_chat_response( $messages, $options );
		}

		// Split system messages out; Anthropic takes a top-level `system` string.
		$system = '';
		$turns  = array();
		foreach ( $messages as $m ) {
			if ( 'system' === ( $m['role'] ?? '' ) ) {
				$system .= ( '' === $system ? '' : "\n" ) . ( $m['content'] ?? '' );
			} else {
				$turns[] = array(
					'role'    => $m['role'],
					'content' => $m['content'],
				);
			}
		}

		// Prefill assistant with "{" to force a JSON object continuation.
		$turns[] = array(
			'role'    => 'assistant',
			'content' => '{',
		);

		// Anthropic rejects max_tokens above the model's output cap; clamp to it.
		$output_cap = self::MAX_OUTPUT_TOKENS[ $model ] ?? self::DEFAULT_MAX_OUTPUT;

		$params = array(
			'model'      => $model,
			'max_tokens' => min( max( 1024, $max_output ), $output_cap ),
			'messages'   => $turns,
		);

		if ( '' !== $system ) {
			$params['system'] = $system;
		}

		/**
		 * Filter Anthropic params before sending. The second argument is the
		 * transformed turns array (system extracted, prefill appended), matching
		 * what is in $params['messages'].
		 */
		$params = apply_filters( 'supercharger_anthropic_chat_params', $params, $turns, $options );

		$token_count = $this->estimate_messages_token_count( $messages );
		$this->apply_rate_limiting();

		$raw = $this->make_api_request( self::ENDPOINT, $params, $token_count );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}

		return $this->normalize_response( $raw, $model, $token_count );
	}

	/**
	 * Return a curated model list (Anthropic has no public models list endpoint we use).
	 *
	 * @return array<array<string, string>>|WP_Error
	 */
	public function get_models(): array|WP_Error {
		return array(
			array( 'id' => 'claude-haiku-4-5' ),
			array( 'id' => 'claude-sonnet-4-6' ),
		);
	}

	/**
	 * Context-window token limit for a Claude model.
	 *
	 * @param string $model Model id.
	 * @return int
	 */
	public function get_model_token_limit( string $model ): int {
		$limits = array(
			'claude-haiku-4-5'  => 200000,
			'claude-sonnet-4-6' => 1000000,
		);
		return $limits[ $model ] ?? 200000;
	}

	/**
	 * Calculate estimated cost (USD) for a request.
	 *
	 * Pricing is blended input/output per 1K tokens. Verify against provider
	 * docs before release.
	 *
	 * @param string $type   Request type ('chat' or 'embedding').
	 * @param int    $tokens Token count.
	 * @param string $model  Model id.
	 * @return float Estimated cost in USD.
	 */
	public function calculate_cost( string $type, int $tokens, string $model ): float {
		// USD per 1K tokens (blended input/output; May 2026 pricing).
		$pricing      = array(
			'claude-haiku-4-5'  => 0.003,
			'claude-sonnet-4-6' => 0.009,
		);
		$price_per_1k = $pricing[ $model ] ?? 0.003;
		return ( $tokens / 1000 ) * $price_per_1k;
	}

	/**
	 * Convert Anthropic's /v1/messages response to the OpenAI chat-completion shape.
	 *
	 * Because we prefilled the assistant turn with `{`, Anthropic returns only the
	 * continuation. Re-prepend `{` to reconstruct the full JSON object.
	 *
	 * @param array<string, mixed> $raw         Anthropic native response.
	 * @param string               $model       Model id.
	 * @param int                  $token_count Estimated tokens (fallback when usage absent).
	 * @return array<string, mixed> OpenAI-shaped chat completion.
	 */
	private function normalize_response( array $raw, string $model, int $token_count ): array {
		$text = '';
		foreach ( $raw['content'] ?? array() as $block ) {
			if ( 'text' === ( $block['type'] ?? '' ) ) {
				$text .= $block['text'] ?? '';
			}
		}

		// We prefilled "{", so re-prepend it to rebuild valid JSON.
		$content = '{' . $text;

		$input  = (int) ( $raw['usage']['input_tokens'] ?? 0 );
		$output = (int) ( $raw['usage']['output_tokens'] ?? 0 );
		$total  = ( $input + $output ) > 0 ? $input + $output : $token_count;

		$this->track_usage( 'chat', $total, $model, $token_count );

		return array(
			'id'      => $raw['id'] ?? ( 'msg-' . wp_generate_uuid4() ),
			'object'  => 'chat.completion',
			'created' => time(),
			'model'   => $model,
			'choices' => array(
				array(
					'index'         => 0,
					'message'       => array(
						'role'    => 'assistant',
						'content' => $content,
					),
					'finish_reason' => $raw['stop_reason'] ?? 'stop',
				),
			),
			'usage'   => array(
				'prompt_tokens'     => $input,
				'completion_tokens' => $output,
				'total_tokens'      => $total,
			),
		);
	}
}
