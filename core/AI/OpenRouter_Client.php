<?php
/**
 * OpenRouter client (OpenAI-compatible, chat only, dynamic pricing).
 *
 * @package Supercharger\Core\AI
 */

declare(strict_types=1);

namespace Supercharger\Core\AI;

use WP_Error;

/**
 * OpenRouter AI provider client.
 *
 * Extends the OpenAI-compatible base with OpenRouter-specific endpoints,
 * identifying headers (HTTP-Referer, X-Title), a free-text model slug,
 * and dynamic pricing fetched from the OpenRouter models API (cached 12h).
 * Embeddings are not supported; calls to make_embedding() return WP_Error.
 */
final class OpenRouter_Client extends OpenAI_Compatible_Client {

	private const MODELS_TRANSIENT = 'supercharger_openrouter_models';
	private const FALLBACK_PER_1K  = 0.001;
	private const FALLBACK_CONTEXT = 8192;

	/**
	 * Settings key that holds the OpenRouter API key.
	 *
	 * @return string
	 */
	protected function get_api_key_setting(): string {
		return 'api_openrouter_key';
	}

	/**
	 * Short machine id for this provider.
	 *
	 * @return string
	 */
	public function get_provider_id(): string {
		return 'openrouter';
	}

	/**
	 * Human-readable provider name.
	 *
	 * @return string
	 */
	public function get_provider_name(): string {
		return 'OpenRouter';
	}

	/**
	 * Active default model from settings (free-text slug, may be empty).
	 *
	 * @return string
	 */
	public function get_default_model(): string {
		$m = supercharger_get_setting( 'api_openrouter_model', '' );
		return is_string( $m ) ? $m : '';
	}

	/**
	 * Default embedding model (unused; OpenRouter has no embeddings here).
	 *
	 * @return string
	 */
	public function get_default_embedding_model(): string {
		return '';
	}

	/**
	 * Full chat completions endpoint URL.
	 *
	 * @return string
	 */
	protected function get_chat_endpoint(): string {
		return 'https://openrouter.ai/api/v1/chat/completions';
	}

	/**
	 * Full embeddings endpoint URL (unused).
	 *
	 * @return string
	 */
	protected function get_embeddings_endpoint(): string {
		return '';
	}

	/**
	 * Full models listing endpoint URL.
	 *
	 * @return string
	 */
	protected function get_models_endpoint(): string {
		return 'https://openrouter.ai/api/v1/models';
	}

	/**
	 * Provider capabilities (no embeddings for OpenRouter).
	 *
	 * @return array<string>
	 */
	public function get_capabilities(): array {
		return array( 'chat_completion', 'models_list' );
	}

	/**
	 * OpenRouter does not support embeddings.
	 *
	 * Always returns WP_Error; the array branch exists only to match the parent signature.
	 *
	 * @param string               $content Content to embed.
	 * @param array<string, mixed> $options Options.
	 * @return array<float>|WP_Error
	 */
	public function make_embedding( string $content, array $options = array() ): array|WP_Error {
		return new WP_Error( 'embeddings_unsupported', __( 'OpenRouter does not support embeddings here. Configure an OpenAI key for indexing.', 'supercharger' ) );
	}

	/**
	 * OpenRouter recommends identifying headers.
	 *
	 * @return array<string, string>
	 */
	protected function get_request_headers(): array {
		return array(
			'Authorization' => 'Bearer ' . $this->api_key,
			'Content-Type'  => 'application/json',
			'HTTP-Referer'  => home_url(),
			'X-Title'       => 'Supercharger',
		);
	}

	/**
	 * Get the token limit for a given model from the cached catalog.
	 *
	 * @param string $model Model id.
	 * @return int
	 */
	public function get_model_token_limit( string $model ): int {
		$catalog = $this->get_model_catalog();
		return (int) ( $catalog[ $model ]['context'] ?? self::FALLBACK_CONTEXT );
	}

	/**
	 * Calculate the cost of an API call in USD.
	 *
	 * Uses live pricing from the model catalog when available; falls back to
	 * FALLBACK_PER_1K so the daily limit still applies for unknown models.
	 *
	 * @param string $type   Usage type ('chat' or 'embedding').
	 * @param int    $tokens Number of tokens used.
	 * @param string $model  Model id.
	 * @return float
	 */
	public function calculate_cost( string $type, int $tokens, string $model ): float {
		$catalog = $this->get_model_catalog();
		if ( isset( $catalog[ $model ] ) ) {
			// Genuinely free models (pricing 0) intentionally cost 0 and bypass the daily limit.
			// OpenRouter prices are USD per token; use a blended prompt+completion average.
			$prompt     = (float) $catalog[ $model ]['prompt'];
			$completion = (float) $catalog[ $model ]['completion'];
			$per_token  = ( $prompt + $completion ) / 2;
			return $tokens * $per_token;
		}
		return ( $tokens / 1000 ) * self::FALLBACK_PER_1K;
	}

	/**
	 * Fetch + cache the OpenRouter model catalog.
	 *
	 * Caches for 12h even on failure/empty result to avoid hammering the API.
	 *
	 * @return array<string, array{prompt: float, completion: float, context: int}>
	 */
	private function get_model_catalog(): array {
		$cached = get_transient( self::MODELS_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$catalog  = array();
		$response = wp_remote_get(
			$this->get_models_endpoint(),
			array(
				'headers' => $this->get_request_headers(),
				'timeout' => 15,
			)
		);
		if ( is_wp_error( $response ) ) {
			supercharger_log_warning( 'OpenRouter models fetch failed: ' . $response->get_error_message(), 'openrouter_client', null, 'get_model_catalog' );
		} elseif ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			// Non-200 (e.g. 401/429) is not a WP_Error; log it so live pricing loss is visible.
			supercharger_log_warning( 'OpenRouter models fetch returned HTTP ' . wp_remote_retrieve_response_code( $response ) . '; using fallback pricing', 'openrouter_client', null, 'get_model_catalog' );
		} else {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			foreach ( $data['data'] ?? array() as $entry ) {
				$id = $entry['id'] ?? '';
				if ( '' === $id ) {
					continue;
				}
				$catalog[ $id ] = array(
					'prompt'     => (float) ( $entry['pricing']['prompt'] ?? 0 ),
					'completion' => (float) ( $entry['pricing']['completion'] ?? 0 ),
					'context'    => (int) ( $entry['context_length'] ?? self::FALLBACK_CONTEXT ),
				);
			}
		}
		// Cache for 12h even if empty, to avoid hammering the API on failure.
		set_transient( self::MODELS_TRANSIENT, $catalog, 12 * HOUR_IN_SECONDS );
		return $catalog;
	}
}
