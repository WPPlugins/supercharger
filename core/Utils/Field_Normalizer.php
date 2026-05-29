<?php
/**
 * Field Normalizer utility class for Supercharger
 *
 * Handles normalization of field values for consistent storage and retrieval.
 *
 * @package Supercharger\Core\Utils
 */

declare(strict_types=1);

namespace Supercharger\Core\Utils;

/**
 * Field Normalizer class for unified field value normalization
 */
class Field_Normalizer {

	/**
	 * Normalize stored value for frontend consumers.
	 *
	 * @param mixed                $value        Stored value.
	 * @param array<string, mixed> $field_config Field configuration.
	 * @param bool                 $from_db      Whether value came from database.
	 * @return mixed
	 */
	public static function normalize_field_value( $value, array $field_config, bool $from_db = true ) {
		$field_type = $field_config['type'] ?? '';
		$attributes = $field_config['attributes'] ?? array();

		if ( 'typography' === $field_type ) {
			return self::normalize_typography_value( $value, $attributes, $from_db );
		}

		if ( 'color' === $field_type && ! empty( $attributes['allow_global'] ) ) {
			return self::normalize_color_value( $value, $field_config, $from_db );
		}

		if ( 'dimension' === $field_type && ! empty( $attributes['allow_global'] ) ) {
			return self::normalize_dimension_value( $value, $attributes, $from_db );
		}

		if ( 'range_slider' === $field_type ) {
			return self::normalize_range_slider_value( $value, $field_config );
		}

		return $value;
	}

	/**
	 * Normalize typography values stored as strings.
	 *
	 * @param mixed                $value      Value pulled from storage.
	 * @param array<string, mixed> $attributes Field attributes.
	 * @param bool                 $from_db    Whether value came from database.
	 * @return array<string, mixed>
	 */
	public static function normalize_typography_value( $value, array $attributes = array(), bool $from_db = true ): array {
		if ( is_string( $value ) && '' !== trim( $value ) ) {
			$value = array(
				'font-family' => $value,
			);
		}

		if ( ! is_array( $value ) ) {
			$value = array();
		}

		if ( isset( $value['use_global'] ) ) {
			$value['use_global'] = (bool) $value['use_global'];
		} elseif ( ! $from_db && ! empty( $attributes['global_default'] ) ) {
			$value['use_global'] = true;
		}

		return $value;
	}

	/**
	 * Normalize color values for modules/extensions when global overrides are allowed.
	 *
	 * @param mixed                $value        Raw stored value.
	 * @param array<string, mixed> $field_config Field configuration.
	 * @param bool                 $from_db      Whether value came from database.
	 * @return array{value:string,value_dark:string,use_global:bool}
	 */
	public static function normalize_color_value( $value, array $field_config = array(), bool $from_db = true ): array {
		$attributes       = $field_config['attributes'] ?? array();
		$default_dark     = $field_config['default_dark'] ?? '';
		$color_value      = '';
		$color_value_dark = '';
		$use_global       = false;

		if ( is_array( $value ) ) {
			$color_value      = isset( $value['value'] ) ? (string) $value['value'] : '';
			$color_value_dark = isset( $value['value_dark'] ) ? (string) $value['value_dark'] : '';
			$use_global       = isset( $value['use_global'] ) ? (bool) $value['use_global'] : false;
		} elseif ( is_string( $value ) ) {
			$color_value = $value;
		}

		// If value was not stored in DB and global_default is true, set use_global.
		if ( ! $from_db && ! empty( $attributes['global_default'] ) ) {
			$use_global = true;
		}

		// If value_dark is empty and we have default_dark, use it.
		if ( '' === $color_value_dark && '' !== $default_dark ) {
			$color_value_dark = $default_dark;
		}

		return array(
			'value'      => $color_value,
			'value_dark' => $color_value_dark,
			'use_global' => $use_global,
		);
	}

	/**
	 * Normalize dimension values for modules/extensions when global overrides are allowed.
	 *
	 * @param mixed                $value      Raw stored value.
	 * @param array<string, mixed> $attributes Field attributes.
	 * @param bool                 $from_db    Whether value came from database.
	 * @return array{value:string,use_global:bool}
	 */
	public static function normalize_dimension_value( $value, array $attributes = array(), bool $from_db = true ): array {
		$dimension_value = '';
		$use_global      = false;

		if ( is_array( $value ) ) {
			$dimension_value = isset( $value['value'] ) ? (string) $value['value'] : '';
			$use_global      = isset( $value['use_global'] ) ? (bool) $value['use_global'] : false;
		} elseif ( is_string( $value ) || is_numeric( $value ) ) {
			$dimension_value = (string) $value;
		}

		// If value was not stored in DB and global_default is true, set use_global.
		if ( ! $from_db && ! empty( $attributes['global_default'] ) ) {
			$use_global = true;
		}

		return array(
			'value'      => $dimension_value,
			'use_global' => $use_global,
		);
	}

	/**
	 * Normalize range slider values.
	 *
	 * @param mixed                $value        Raw stored value.
	 * @param array<string, mixed> $field_config Field configuration.
	 * @return array{0: int, 1: int}
	 */
	public static function normalize_range_slider_value( $value, array $field_config = array() ): array {
		$attributes = $field_config['attributes'] ?? array();
		$min        = (int) ( $attributes['min'] ?? 1 );
		$max        = (int) ( $attributes['max'] ?? 10 );
		$default    = $field_config['default'] ?? array( $min, $max );

		if ( is_array( $value ) && count( $value ) === 2 ) {
			return array( (int) $value[0], (int) $value[1] );
		}

		return is_array( $default ) ? array_map( 'intval', $default ) : array( $min, $max );
	}
}
