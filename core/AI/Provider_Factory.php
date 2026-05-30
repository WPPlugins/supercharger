<?php
/**
 * Resolves AI clients from settings.
 *
 * @package Supercharger\Core\AI
 */

declare(strict_types=1);

namespace Supercharger\Core\AI;

/**
 * Resolves the active AI provider client from plugin settings.
 */
final class Provider_Factory {

	/**
	 * Pure static factory; not instantiable.
	 */
	private function __construct() {}

	/**
	 * Map of provider id => client class.
	 *
	 * @return array<string, class-string<AI_Provider_Interface>>
	 */
	public static function chat_providers(): array {
		return array(
			'openai'     => OpenAI_Client::class,
			'anthropic'  => Anthropic_Client::class,
			'deepseek'   => DeepSeek_Client::class,
			'openrouter' => OpenRouter_Client::class,
		);
	}

	/**
	 * Build the active chat provider client.
	 */
	public static function chat(): AI_Provider_Interface {
		$id    = (string) supercharger_get_setting( 'api_provider', 'openai' );
		$map   = self::chat_providers();
		$class = $map[ $id ] ?? OpenAI_Client::class;
		return new $class();
	}

	/**
	 * Build the embedding provider client (always OpenAI — the only provider
	 * with embeddings that match the plugin's vector store).
	 */
	public static function embedding(): AI_Provider_Interface {
		return new OpenAI_Client();
	}
}
