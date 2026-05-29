<?php
/**
 * Permission trait for REST controllers
 *
 * @package Supercharger\Core\Rest\Traits
 */

declare(strict_types=1);

namespace Supercharger\Core\Rest\Traits;

/**
 * Trait for handling REST API permissions
 */
trait Permission_Trait {

	/**
	 * Check admin permissions
	 *
	 * @return bool
	 */
	public function check_admin_permissions(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Check if user can view public data
	 *
	 * @return bool
	 */
	public function check_public_permissions(): bool {
		return true;
	}

	/**
	 * Check if user can edit content
	 *
	 * @return bool
	 */
	public function check_edit_permissions(): bool {
		return current_user_can( 'edit_posts' );
	}
}
