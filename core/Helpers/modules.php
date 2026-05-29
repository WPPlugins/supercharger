<?php
/**
 * Module helpers for Supercharger
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_get_active_modules' ) ) {
	/**
	 * Get all active modules.
	 *
	 * @return array<string, \Supercharger\Core\Interfaces\Module_Interface> Active modules.
	 */
	function supercharger_get_active_modules(): array {
		$all_modules = supercharger_plugin()->modules()->get_module_instances();
		$active      = array();
		foreach ( $all_modules as $slug => $module ) {
			if ( $module->is_enabled() ) {
				$active[ $slug ] = $module;
			}
		}
		return $active;
	}
}

if ( ! function_exists( 'supercharger_is_module_active' ) ) {
	/**
	 * Check if module is active.
	 *
	 * @param string $module_slug Module slug.
	 * @return bool True if active, false otherwise.
	 */
	function supercharger_is_module_active( string $module_slug ): bool {
		$module = supercharger_plugin()->modules()->get_module_instance( $module_slug );
		return $module && $module->is_enabled();
	}
}

if ( ! function_exists( 'supercharger_get_module' ) ) {
	/**
	 * Get module instance.
	 *
	 * @param string $module_slug Module slug.
	 * @return \Supercharger\Core\Interfaces\Module_Interface|null Module instance or null.
	 */
	function supercharger_get_module( string $module_slug ) {
		return supercharger_plugin()->modules()->get_module_instance( $module_slug );
	}
}

if ( ! function_exists( 'supercharger_auto_insert_allowed' ) ) {
	/**
	 * Determine whether a module's auto-insert should run for the given post.
	 *
	 * Resolution order:
	 *   1. Per-post override 'off'    -> false.
	 *   2. Per-post override 'on'     -> bypass the global setting (still subject to the step 4 dedup).
	 *   3. No override ('inherit')    -> the module's 'enable_auto_insert' setting.
	 *   4. Dedup: if the module's block is already placed in the content -> false,
	 *      because the manually placed block already renders the widget.
	 *
	 * @param string   $slug    Module slug (e.g. 'ai-content-summarizer').
	 * @param int|null $post_id Post ID. Defaults to the current post in the loop.
	 * @return bool
	 */
	function supercharger_auto_insert_allowed( string $slug, ?int $post_id = null ): bool {
		$post_id = $post_id ?? (int) get_the_ID();
		if ( ! $post_id ) {
			return false;
		}

		$overrides = get_post_meta( $post_id, '_supercharger_auto_insert_overrides', true );
		$override  = ( is_array( $overrides ) && isset( $overrides[ $slug ] ) ) ? (string) $overrides[ $slug ] : '';

		if ( 'off' === $override ) {
			return false;
		}

		$allowed = ( 'on' === $override )
			? true
			: (bool) supercharger_get_module_setting( $slug, 'enable_auto_insert', true );

		if ( ! $allowed ) {
			return false;
		}

		$post = get_post( $post_id );
		if ( $post instanceof WP_Post && has_block( 'supercharger/' . $slug, $post ) ) {
			return false;
		}

		return true;
	}
}
