<?php
/**
 * AI provider resolver helpers.
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_ai_provider' ) ) {
	/**
	 * Active chat/generation provider.
	 *
	 * @return \Supercharger\Core\AI\AI_Provider_Interface
	 */
	function supercharger_ai_provider() {
		return \Supercharger\Core\AI\Provider_Factory::chat();
	}
}

if ( ! function_exists( 'supercharger_embedding_provider' ) ) {
	/**
	 * Embedding provider (OpenAI-compatible).
	 *
	 * @return \Supercharger\Core\AI\AI_Provider_Interface
	 */
	function supercharger_embedding_provider() {
		return \Supercharger\Core\AI\Provider_Factory::embedding();
	}
}

if ( ! function_exists( 'supercharger_ai_usage_today' ) ) {
	/**
	 * Combined usage totals for today across all providers.
	 *
	 * @return array<string, float|int>
	 */
	function supercharger_ai_usage_today(): array {
		$stats = supercharger_get_option( 'supercharger_ai_usage_stats', array() );
		$today = current_time( 'Y-m-d' );
		$day   = $stats[ $today ] ?? array();
		$out   = array(
			'estimated_cost'     => (float) ( $day['estimated_cost'] ?? 0.0 ),
			'embedding_tokens'   => 0,
			'chat_tokens'        => 0,
			'embedding_requests' => 0,
			'chat_requests'      => 0,
		);
		foreach ( $day['providers'] ?? array() as $p ) {
			$out['embedding_tokens']   += (int) ( $p['embedding_tokens'] ?? 0 );
			$out['chat_tokens']        += (int) ( $p['chat_tokens'] ?? 0 );
			$out['embedding_requests'] += (int) ( $p['embedding_requests'] ?? 0 );
			$out['chat_requests']      += (int) ( $p['chat_requests'] ?? 0 );
		}
		return $out;
	}
}

if ( ! function_exists( 'supercharger_migrate_usage_stats' ) ) {
	/**
	 * One-time best-effort migration of the legacy OpenAI-only usage option
	 * into the combined record. Safe to call repeatedly (idempotent).
	 *
	 * @return void
	 */
	function supercharger_migrate_usage_stats(): void {
		$legacy = supercharger_get_option( 'supercharger_openai_usage_stats', null );
		if ( ! is_array( $legacy ) || empty( $legacy ) ) {
			return;
		}
		$combined = supercharger_get_option( 'supercharger_ai_usage_stats', array() );
		foreach ( $legacy as $date => $row ) {
			if ( isset( $combined[ $date ] ) ) {
				continue; // Don't clobber new data.
			}
			$combined[ $date ] = array(
				'estimated_cost' => (float) ( $row['estimated_cost'] ?? 0.0 ),
				'accuracy_stats' => $row['accuracy_stats'] ?? array(
					'total_estimated' => 0,
					'total_actual'    => 0,
					'samples'         => 0,
				),
				'providers'      => array(
					'openai' => array(
						'embedding_tokens'   => (int) ( $row['embedding_tokens'] ?? 0 ),
						'chat_tokens'        => (int) ( $row['chat_tokens'] ?? 0 ),
						'embedding_requests' => (int) ( $row['embedding_requests'] ?? 0 ),
						'chat_requests'      => (int) ( $row['chat_requests'] ?? 0 ),
						'estimated_cost'     => (float) ( $row['estimated_cost'] ?? 0.0 ),
					),
				),
			);
		}
		supercharger_update_option( 'supercharger_ai_usage_stats', $combined );
		supercharger_delete_option( 'supercharger_openai_usage_stats' );
	}
}

// Run migration once on admin_init.
add_action( 'admin_init', 'supercharger_migrate_usage_stats' );
