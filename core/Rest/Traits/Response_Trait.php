<?php
/**
 * Response trait for REST controllers
 *
 * @package Supercharger\Core\Rest\Traits
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Traits;

use WP_REST_Response;

/**
 * Trait for standardized REST API responses
 */
trait Response_Trait {

	/**
	 * Return success response
	 *
	 * @param mixed  $data Optional data to include.
	 * @param string $message Optional success message.
	 * @param int    $status HTTP status code.
	 * @return WP_REST_Response
	 */
	protected function success_response( $data = null, string $message = '', int $status = 200 ): WP_REST_Response {
		$response = array( 'success' => true );

		if ( ! empty( $message ) ) {
			$response['message'] = $message;
		}

		if ( null !== $data ) {
			$response['data'] = $data;
		}

		return new WP_REST_Response( $response, $status );
	}

	/**
	 * Return error response
	 *
	 * @param string $message Error message.
	 * @param int    $status HTTP status code.
	 * @param array  $data Optional error data.
	 * @return WP_REST_Response
	 */
	protected function error_response( string $message, int $status = 400, array $data = array() ): WP_REST_Response {
		$response = array(
			'success' => false,
			'message' => $message,
		);

		if ( ! empty( $data ) ) {
			$response = array_merge( $response, $data );
		}

		return new WP_REST_Response( $response, $status );
	}

	/**
	 * Return validation error response
	 *
	 * @param string $field Field name that failed validation.
	 * @param string $message Validation error message.
	 * @return WP_REST_Response
	 */
	protected function validation_error_response( string $field, string $message ): WP_REST_Response {
		return $this->error_response(
			$message,
			400,
			array(
				'field' => $field,
				'type'  => 'validation_error',
			)
		);
	}

	/**
	 * Return internal server error response
	 *
	 * @param string          $message Error message.
	 * @param \Exception|null $exception Optional exception for debugging.
	 * @return WP_REST_Response
	 */
	protected function server_error_response( string $message, ?\Exception $exception = null ): WP_REST_Response {
		$data = array();

		// Include exception details in development mode.
		if ( defined( 'SUPERCHARGER_DEV_MODE' ) && SUPERCHARGER_DEV_MODE && $exception ) {
			$data['error'] = $exception->getMessage();
			$data['trace'] = $exception->getTraceAsString();
		}

		return $this->error_response( $message, 500, $data );
	}

	/**
	 * Return not found error response
	 *
	 * @param string $resource_type Type of resource that was not found.
	 * @return WP_REST_Response
	 */
	protected function not_found_response( string $resource_type = 'resource' ): WP_REST_Response {
		return $this->error_response(
			sprintf(
				/* translators: %s: resource type */
				__( '%s not found.', 'supercharger' ),
				ucfirst( $resource_type )
			),
			404
		);
	}
}
