<?php
/**
 * OpenAI API Client for Supercharger
 *
 * @package Supercharger\Core\AI
 */

declare(strict_types=1);

namespace Supercharger\Core\AI;

/**
 * OpenAI API Client extending OpenAI_Compatible_Client.
 */
class OpenAI_Client extends OpenAI_Compatible_Client {

	// ---- Abstract hook implementations --------------------------------------

	/**
	 * Settings key that holds the OpenAI API key.
	 *
	 * @return string
	 */
	protected function get_api_key_setting(): string {
		return 'api_openai_key';
	}

	/**
	 * Short machine id for this provider.
	 *
	 * @return string
	 */
	public function get_provider_id(): string {
		return 'openai';
	}

	/**
	 * Human-readable provider name.
	 *
	 * @return string
	 */
	public function get_provider_name(): string {
		return 'OpenAI';
	}

	/**
	 * Active default model from settings.
	 *
	 * @return string
	 */
	public function get_default_model(): string {
		$model = supercharger_get_setting( 'api_llm_model', 'gpt-4.1-mini' );
		return is_string( $model ) ? $model : 'gpt-4.1-mini';
	}

	// ---- Endpoint getters ---------------------------------------------------

	/**
	 * Chat completions endpoint.
	 *
	 * @return string
	 */
	protected function get_chat_endpoint(): string {
		return 'https://api.openai.com/v1/chat/completions';
	}

	/**
	 * Embeddings endpoint.
	 *
	 * @return string
	 */
	protected function get_embeddings_endpoint(): string {
		return 'https://api.openai.com/v1/embeddings';
	}

	/**
	 * Models endpoint.
	 *
	 * @return string
	 */
	protected function get_models_endpoint(): string {
		return 'https://api.openai.com/v1/models';
	}

	/**
	 * Default embedding model from settings.
	 *
	 * @return string
	 */
	public function get_default_embedding_model(): string {
		$m = supercharger_get_setting( 'api_embedding_model', 'text-embedding-3-large' );
		return is_string( $m ) ? $m : 'text-embedding-3-large';
	}

	// ---- OpenAI-specific provider hooks ------------------------------------

	/**
	 * Add reasoning effort param for models that support it.
	 *
	 * @param array<string, mixed> $params  Request params.
	 * @param string               $model   Model id.
	 * @param array<string, mixed> $options Caller options.
	 * @return array<string, mixed>
	 */
	protected function prepare_chat_params( array $params, string $model, array $options ): array {
		$reasoning_models = array( 'gpt-5.5', 'gpt-5.4', 'gpt-5.4-mini', 'gpt-5.4-nano', 'gpt-4.1-nano' );
		if ( in_array( $model, $reasoning_models, true ) ) {
			$effort = supercharger_get_setting( 'api_reasoning_effort', 'none' );
			if ( 'none' !== $effort ) {
				$params['reasoning'] = array( 'effort' => $effort );
			}
		}
		return $params;
	}

	/**
	 * Get supported capabilities.
	 *
	 * @return array<string> Capabilities array.
	 */
	public function get_capabilities(): array {
		return array( 'embeddings', 'chat_completion', 'models_list' );
	}

	// ---- OpenAI-specific pricing + token limits -----------------------------

	/**
	 * Calculate estimated cost.
	 *
	 * @param string $type   Request type.
	 * @param int    $tokens Token count.
	 * @param string $model  Model used.
	 * @return float Estimated cost in USD.
	 */
	public function calculate_cost( string $type, int $tokens, string $model ): float {
		// Real pricing per 1K tokens (as of May 2026).
		$pricing      = array(
			'embedding' => array(
				'text-embedding-3-small' => 0.00002,
				'text-embedding-3-large' => 0.00013,
				'text-embedding-ada-002' => 0.0001,
			),
			'chat'      => array(
				'gpt-5.5'      => 0.005,    // $5.00 per 1M input tokens.
				'gpt-5.4'      => 0.0025,   // $2.50 per 1M input tokens.
				'gpt-5.4-mini' => 0.00075,  // $0.75 per 1M input tokens.
				'gpt-5.4-nano' => 0.0002,   // $0.20 per 1M input tokens.
				'gpt-4.1'      => 0.002,    // $2.00 per 1M input tokens.
				'gpt-4.1-mini' => 0.0004,   // $0.40 per 1M input tokens.
				'gpt-4.1-nano' => 0.0001,   // $0.10 per 1M input tokens.
			),
		);
		$price_per_1k = $pricing[ $type ][ $model ] ?? 0.001;

		return ( $tokens / 1000 ) * $price_per_1k;
	}

	/**
	 * Get model token limit.
	 *
	 * @param string $model Model name.
	 * @return int Token limit.
	 */
	public function get_model_token_limit( string $model ): int {
		$limits = array(
			'text-embedding-ada-002' => 8191,
			'text-embedding-3-small' => 8191,
			'text-embedding-3-large' => 8191,
			'gpt-5.5'                => 400000,
			'gpt-5.4'                => 400000,
			'gpt-5.4-mini'           => 400000,
			'gpt-5.4-nano'           => 400000,
			'gpt-4.1'                => 1047576,
			'gpt-4.1-mini'           => 1047576,
			'gpt-4.1-nano'           => 1047576,
		);

		return $limits[ $model ] ?? 8191;
	}
}
