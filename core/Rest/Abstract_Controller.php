<?php
/**
 * Abstract base controller for REST API
 *
 * @package Supercharger\Core\Rest
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest;

use Supercharger\Core\Rest\Traits\Permission_Trait;
use Supercharger\Core\Rest\Traits\Response_Trait;
use WP_REST_Request;

/**
 * Abstract base controller for REST API endpoints
 */
abstract class Abstract_Controller {

	use Permission_Trait;
	use Response_Trait;

	/**
	 * API namespace
	 */
	protected const NAMESPACE = 'supercharger/v1';

	/**
	 * Controller route prefix
	 *
	 * @var string
	 */
	protected string $route_prefix = '';

	/**
	 * Register routes for this controller
	 *
	 * @return void
	 */
	abstract public function register_routes(): void;

	/**
	 * Get the full route path
	 *
	 * @param string $endpoint Endpoint path.
	 * @return string
	 */
	protected function get_route( string $endpoint ): string {
		$prefix = ! empty( $this->route_prefix ) ? '/' . $this->route_prefix : '';
		return $prefix . $endpoint;
	}

	/**
	 * Register a REST route
	 *
	 * @param string $route Route pattern.
	 * @param array  $args Route arguments.
	 * @return bool
	 */
	protected function register_route( string $route, array $args ): bool {
		return register_rest_route( self::NAMESPACE, $this->get_route( $route ), $args );
	}

	/**
	 * Validate JSON request data
	 *
	 * @param WP_REST_Request $request Request object.
	 * @param array           $required_fields Required field names.
	 * @return array|WP_REST_Response Array of validated data or error response.
	 */
	protected function validate_json_request( WP_REST_Request $request, array $required_fields = array() ) {
		$data = $request->get_json_params();

		if ( ! is_array( $data ) ) {
			return $this->validation_error_response( 'request', __( 'Invalid JSON data.', 'supercharger' ) );
		}

		foreach ( $required_fields as $field ) {
			if ( ! isset( $data[ $field ] ) ) {
				return $this->validation_error_response(
					$field,
					sprintf(
						/* translators: %s: field name */
						__( 'Field "%s" is required.', 'supercharger' ),
						$field
					)
				);
			}
		}

		return $data;
	}

	/**
	 * Sanitize string value
	 *
	 * @param mixed $value Value to sanitize.
	 * @return string
	 */
	protected function sanitize_string( $value ): string {
		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}

	/**
	 * Sanitize integer value
	 *
	 * @param mixed $value Value to sanitize.
	 * @param int   $fallback Fallback value if invalid.
	 * @return int
	 */
	protected function sanitize_int( $value, int $fallback = 0 ): int {
		return is_numeric( $value ) ? (int) $value : $fallback;
	}

	/**
	 * Sanitize boolean value
	 *
	 * @param mixed $value Value to sanitize.
	 * @return bool
	 */
	protected function sanitize_bool( $value ): bool {
		return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}

}
