<?php
/**
 * AI Statistics REST controller
 *
 * @package Supercharger\Core\Rest\Controllers
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Core\AI\OpenAI_Client;
use Supercharger\Core\Rest\Abstract_Controller;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for AI usage statistics
 */
class AI_Stats_Controller extends Abstract_Controller {

	/**
	 * Route prefix for this controller
	 *
	 * @var string
	 */
	protected string $route_prefix = 'ai-stats';

	/**
	 * Register routes for this controller
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// AI usage stats endpoint.
		$this->register_route(
			'',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_ai_stats' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);
	}

	/**
	 * Get AI usage statistics endpoint
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_ai_stats( WP_REST_Request $request ): WP_REST_Response {
		try {
			$openai_client = new OpenAI_Client();

			// Get current usage stats.
			$usage_stats = $openai_client->get_usage_stats();

			// Get daily limit from settings.
			$daily_limit = (float) supercharger_get_setting( 'api_daily_limit', 10.0 );

			// Ensure cost is a float and handle precision issues.
			$current_cost = (float) ( $usage_stats['estimated_cost'] ?? 0.0 );

			// Calculate usage percentage.
			$usage_percentage = ( $daily_limit > 0 && $current_cost > 0 ) ? ( $current_cost / $daily_limit ) * 100 : 0;

			// Format data for frontend.
			$stats = array(
				'todaysCost'        => round( $current_cost, 4 ),
				'dailyLimit'        => round( $daily_limit, 4 ),
				'usagePercentage'   => round( $usage_percentage, 1 ),
				'totalRequests'     => $usage_stats['embedding_requests'] + $usage_stats['chat_requests'],
				'embeddingRequests' => $usage_stats['embedding_requests'],
				'chatRequests'      => $usage_stats['chat_requests'],
				'totalTokens'       => $usage_stats['embedding_tokens'] + $usage_stats['chat_tokens'],
				'status'            => $this->get_usage_status( $usage_percentage ),
				'isConfigured'      => $openai_client->is_configured(),
				'isDryRunMode'      => (bool) supercharger_get_setting( 'api_dry_run_mode', false ),
			);

			supercharger_log_system(
				'Loaded AI usage statistics',
				'ai-stats',
				null,
				'get'
			);

			return $this->success_response( $stats );
		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to retrieve AI statistics',
				'ai-stats',
				null,
				'get',
				array( 'exception' => $e->getMessage() )
			);
			return $this->server_error_response( __( 'Failed to retrieve AI statistics.', 'supercharger' ), $e );
		}
	}

	/**
	 * Get usage status based on percentage
	 *
	 * @param float $usage_percentage Usage percentage.
	 * @return string Status string.
	 */
	private function get_usage_status( float $usage_percentage ): string {
		if ( $usage_percentage >= 90 ) {
			return 'critical';
		} elseif ( $usage_percentage >= 80 ) {
			return 'warning';
		} elseif ( $usage_percentage >= 70 ) {
			return 'moderate';
		} else {
			return 'healthy';
		}
	}
}
