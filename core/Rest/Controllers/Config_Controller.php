<?php
/**
 * Plugin Config REST controller
 *
 * @package Supercharger\Core\Rest\Controllers
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Controllers;

use Supercharger\Bootstrap\Settings;
use Supercharger\Core\Rest\Abstract_Controller;
use WP_REST_Request;
use WP_REST_Response;

/**
 * REST controller for app configuration
 */
class Config_Controller extends Abstract_Controller {

	/**
	 * Route prefix for this controller
	 *
	 * @var string
	 */
	protected string $route_prefix = 'config';

	/**
	 * Register routes for this controller
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// App config endpoint.
		$this->register_route(
			'',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_config' ),
				'permission_callback' => array( $this, 'check_admin_permissions' ),
			)
		);
	}

	/**
	 * Get app config endpoint
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_config( WP_REST_Request $request ): WP_REST_Response {
		try {
			$has_api_key = ! empty( supercharger_get_setting( 'api_openai_key' ) );

			$provider      = supercharger_ai_provider();
			$provider_id   = $provider->get_provider_id();
			$provider_name = $provider->get_provider_name();
			$provider_ok   = $provider->is_configured();

			// Embeddings always use OpenAI, so the OpenAI key drives embedding status.
			$embedding_ok = $has_api_key;

			$config = array(
				'hasApiKey'       => $has_api_key,
				'license'         => 'free',
				'openaiStatus'    => $provider_ok ? 'connected' : 'not_configured',
				'providerId'      => $provider_id,
				'providerName'    => $provider_name,
				'providerStatus'  => $provider_ok ? 'connected' : 'not_configured',
				'embeddingStatus' => $embedding_ok ? 'connected' : 'not_configured',
			);

			/**
			 * Filters the admin config payload returned to the React app.
			 *
			 * The Pro plugin hooks here to set `license` to the active tier
			 * and to expose any additional Pro-only flags. The base plugin
			 * always advertises a free tier.
			 *
			 * @param array $config Config payload.
			 */
			$config = apply_filters( 'supercharger_admin_config', $config );

			supercharger_log_system(
				'Loaded app config',
				'config',
				null,
				'get'
			);

			return $this->success_response( $config );
		} catch ( \Exception $e ) {
			supercharger_log_error(
				'Failed to retrieve app config',
				'config',
				null,
				'get',
				array( 'exception' => $e->getMessage() )
			);
			return $this->server_error_response( __( 'Failed to retrieve app config.', 'supercharger' ), $e );
		}
	}
}
