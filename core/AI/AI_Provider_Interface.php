<?php
/**
 * AI Provider Interface for Supercharger
 *
 * @package Supercharger\Core\AI
 */

declare(strict_types=1);

namespace Supercharger\Core\AI;

use WP_Error;

/**
 * Interface for AI provider implementations
 */
interface AI_Provider_Interface {

	/**
	 * Make embeddings for content
	 *
	 * @param string               $content Content to embed.
	 * @param array<string, mixed> $options Additional options.
	 * @return array<float>|WP_Error Embedding vector or error.
	 */
	public function make_embedding( string $content, array $options = array() ): array|WP_Error;

	/**
	 * Make chat completion
	 *
	 * @param array<array<string, string>> $messages Chat messages.
	 * @param array<string, mixed>         $options  Additional options.
	 * @return array<string, mixed>|WP_Error Response or error.
	 */
	public function make_chat_completion( array $messages, array $options = array() ): array|WP_Error;

	/**
	 * Get available models
	 *
	 * @return array<array<string, mixed>>|WP_Error Models list or error.
	 */
	public function get_models(): array|WP_Error;

	/**
	 * Get current usage statistics
	 *
	 * @return array<string, mixed> Usage statistics.
	 */
	public function get_usage_stats(): array;

	/**
	 * Reset daily usage
	 *
	 * @return void
	 */
	public function reset_daily_usage(): void;

	/**
	 * Check if the provider is properly configured
	 *
	 * @return bool True if configured, false otherwise.
	 */
	public function is_configured(): bool;

	/**
	 * Get provider name
	 *
	 * @return string Provider name.
	 */
	public function get_provider_name(): string;

	/**
	 * Get supported capabilities
	 *
	 * @return array<string> Capabilities array.
	 */
	public function get_capabilities(): array;

	/**
	 * Estimate token count for content
	 *
	 * @param string $content Content to estimate.
	 * @return int Estimated tokens.
	 */
	public function estimate_token_count( string $content ): int;
}
