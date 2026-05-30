<?php
/**
 * DeepSeek client (OpenAI-compatible, chat only).
 *
 * @package Supercharger\Core\AI
 */

declare(strict_types=1);

namespace Supercharger\Core\AI;

use WP_Error;

/**
 * DeepSeek AI provider client.
 *
 * Extends the OpenAI-compatible base with DeepSeek-specific endpoints,
 * model token limits, pricing, and JSON-mode enforcement. Embeddings
 * are not supported by DeepSeek; calls to make_embedding() return WP_Error.
 */
final class DeepSeek_Client extends OpenAI_Compatible_Client {

	/**
	 * Settings key that holds the DeepSeek API key.
	 *
	 * @return string
	 */
	protected function get_api_key_setting(): string {
		return 'api_deepseek_key';
	}

	/**
	 * Short machine id for this provider.
	 *
	 * @return string
	 */
	public function get_provider_id(): string {
		return 'deepseek';
	}

	/**
	 * Human-readable provider name.
	 *
	 * @return string
	 */
	public function get_provider_name(): string {
		return 'DeepSeek';
	}

	/**
	 * Active default model from settings.
	 *
	 * @return string
	 */
	public function get_default_model(): string {
		$m = supercharger_get_setting( 'api_deepseek_model', 'deepseek-v4-flash' );
		return is_string( $m ) && '' !== $m ? $m : 'deepseek-v4-flash';
	}

	/**
	 * Default embedding model (unused; DeepSeek has no embeddings).
	 *
	 * @return string
	 */
	public function get_default_embedding_model(): string {
		return ''; // No embeddings.
	}

	/**
	 * Full chat completions endpoint URL.
	 *
	 * @return string
	 */
	protected function get_chat_endpoint(): string {
		return 'https://api.deepseek.com/chat/completions';
	}

	/**
	 * Full embeddings endpoint URL (unused).
	 *
	 * @return string
	 */
	protected function get_embeddings_endpoint(): string {
		return ''; // Unused.
	}

	/**
	 * Full models listing endpoint URL.
	 *
	 * @return string
	 */
	protected function get_models_endpoint(): string {
		return 'https://api.deepseek.com/models';
	}

	/**
	 * Provider capabilities (no embeddings for DeepSeek).
	 *
	 * @return array<string>
	 */
	public function get_capabilities(): array {
		return array( 'chat_completion', 'models_list' );
	}

	/**
	 * DeepSeek has no embeddings endpoint.
	 *
	 * Always returns WP_Error; the array branch exists only to match the parent signature.
	 *
	 * @param string               $content Content to embed.
	 * @param array<string, mixed> $options Options.
	 * @return array<float>|WP_Error
	 */
	public function make_embedding( string $content, array $options = array() ): array|WP_Error {
		return new WP_Error( 'embeddings_unsupported', __( 'DeepSeek does not support embeddings. Configure an OpenAI key for indexing.', 'supercharger' ) );
	}

	/**
	 * Request strict JSON output from DeepSeek.
	 *
	 * @param array<string, mixed> $params  Request params.
	 * @param string               $model   Model id.
	 * @param array<string, mixed> $options Caller options.
	 * @return array<string, mixed>
	 */
	protected function prepare_chat_params( array $params, string $model, array $options ): array {
		$params['response_format'] = array( 'type' => 'json_object' );
		return $params;
	}

	/**
	 * Get the token limit for a given model.
	 *
	 * @param string $model Model id.
	 * @return int
	 */
	public function get_model_token_limit( string $model ): int {
		$limits = array(
			'deepseek-v4-flash' => 1000000,
			'deepseek-v4-pro'   => 1000000,
		);
		return $limits[ $model ] ?? 1000000;
	}

	/**
	 * Calculate the cost of an API call in USD.
	 *
	 * @param string $type  Usage type ('chat' or 'embedding').
	 * @param int    $tokens Number of tokens used.
	 * @param string $model  Model id.
	 * @return float
	 */
	public function calculate_cost( string $type, int $tokens, string $model ): float {
		// USD per 1K tokens (blended input/output; May 2026 pricing).
		$pricing      = array(
			'deepseek-v4-flash' => 0.00021,
			'deepseek-v4-pro'   => 0.00261,
		);
		$price_per_1k = $pricing[ $model ] ?? 0.0005;
		return ( $tokens / 1000 ) * $price_per_1k;
	}
}
