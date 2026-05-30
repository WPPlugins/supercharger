<?php
/**
 * Translatable user strings (WPML / Polylang String Translation).
 *
 * User-entered display strings from module settings (widget titles, badge text,
 * button labels, ...) are registered with the active multilingual plugin so they
 * can be translated per language, and returned translated when rendered on the
 * front end. Admin / REST reads always return the untranslated source string.
 *
 * @package Supercharger\Core\Helpers
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'supercharger_translatable_setting_keys' ) ) {
	/**
	 * Module setting keys whose values are user-facing display strings.
	 *
	 * @return array<string> Translatable setting keys.
	 */
	function supercharger_translatable_setting_keys(): array {
		return (array) apply_filters(
			'supercharger_translatable_setting_keys',
			array(
				'widget_title',
				'ai_badge_text',
				'initial_text',
				'initial_button',
				'pill_title',
			)
		);
	}
}

if ( ! function_exists( 'supercharger_register_translatable_string' ) ) {
	/**
	 * Register a source string with the active multilingual plugin.
	 *
	 * @param string $name  Unique string name (e.g. "module:field").
	 * @param string $value Source string value.
	 * @return void
	 */
	function supercharger_register_translatable_string( string $name, string $value ): void {
		if ( '' === $value ) {
			return;
		}

		if ( function_exists( 'pll_register_string' ) ) {
			pll_register_string( $name, $value, 'Supercharger' );
		}

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- external WPML hook, not ours
			do_action( 'wpml_register_single_string', 'Supercharger', $name, $value );
		}
	}
}

if ( ! function_exists( 'supercharger_translate_setting_string' ) ) {
	/**
	 * Register and translate a display string for the current language.
	 *
	 * Falls back to the source value when no multilingual plugin is active or no
	 * translation exists.
	 *
	 * @param string $value Source string value.
	 * @param string $name  Unique string name (e.g. "module:field").
	 * @return string Translated value, or the source value.
	 */
	function supercharger_translate_setting_string( string $value, string $name ): string {
		if ( '' === $value ) {
			return $value;
		}

		supercharger_register_translatable_string( $name, $value );

		if ( function_exists( 'pll__' ) ) {
			$translated = pll__( $value );
			if ( is_string( $translated ) && '' !== $translated ) {
				return $translated;
			}
		}

		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- external WPML hook, not ours
			$translated = apply_filters( 'wpml_translate_single_string', $value, 'Supercharger', $name );
			if ( is_string( $translated ) && '' !== $translated ) {
				return $translated;
			}
		}

		return $value;
	}
}

if ( ! function_exists( 'supercharger_filter_translate_module_setting' ) ) {
	/**
	 * Translate translatable module display strings on the front end.
	 *
	 * Hooked on `supercharger_module_setting_value`. Admin and REST requests
	 * return the untranslated source so the settings UI edits the canonical value.
	 *
	 * @param mixed  $value Setting value.
	 * @param string $key   Setting key.
	 * @param string $slug  Module slug.
	 * @return mixed
	 */
	function supercharger_filter_translate_module_setting( $value, $key, $slug ) {
		// Only translate front-end output; admin/REST must show the source string.
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $value;
		}

		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}

		if ( ! in_array( $key, supercharger_translatable_setting_keys(), true ) ) {
			return $value;
		}

		return supercharger_translate_setting_string( $value, $slug . ':' . $key );
	}
}
add_filter( 'supercharger_module_setting_value', 'supercharger_filter_translate_module_setting', 10, 3 );

if ( ! function_exists( 'supercharger_register_translatable_module_strings' ) ) {
	/**
	 * Proactively register active modules' translatable strings so they appear in
	 * the multilingual plugin's string-translation UI without a front-end hit.
	 *
	 * @return void
	 */
	function supercharger_register_translatable_module_strings(): void {
		if ( ! function_exists( 'pll_register_string' ) && ! defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return;
		}

		$keys = supercharger_translatable_setting_keys();

		foreach ( supercharger_get_active_modules() as $slug => $module ) {
			foreach ( $keys as $key ) {
				// Raw stored value (no translation filter applies to this helper).
				$value = supercharger_get_module_setting( (string) $slug, $key, '' );
				if ( is_string( $value ) && '' !== $value ) {
					supercharger_register_translatable_string( $slug . ':' . $key, $value );
				}
			}
		}
	}
}
add_action( 'admin_init', 'supercharger_register_translatable_module_strings' );
