<?php
/**
 * Status Icons utility class.
 *
 * Centralized SVG icons for status indicators.
 *
 * @package Supercharger\Core\Admin
 */

declare(strict_types=1);

namespace Supercharger\Core\Admin;

/**
 * Status_Icons class.
 *
 * Provides centralized status icon SVG markup for admin interfaces.
 */
class Status_Icons {

	/**
	 * SVG icon paths (Heroicons outline style, viewBox 0 0 24 24, stroke-based).
	 */
	private const SVG_PATHS = array(
		'check'   => 'M4.5 12.75L10.5 18.75L19.5 5.25',
		'edit'    => 'M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 1 1 3.536 3.536L6.5 21.036H3v-3.572L16.732 3.732Z',
		'clock'   => 'M12 6V12H16.5M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z',
		'circle'  => 'M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z',
		'x-mark'  => 'M6 18L18 6M6 6L18 18',
		'minus'   => 'M5 12H19',
		'pause'   => 'M15.75 5.25L15.75 18.75M8.25 5.25V18.75',
		'warning' => 'M12 9V13M12 17H12.01M5.07183 19H18.9282C20.4678 19 21.4301 17.3333 20.6603 16L13.7321 4C12.9623 2.66667 11.0377 2.66667 10.2679 4L3.33975 16C2.56995 17.3333 3.53223 19 5.07183 19Z',
	);

	/**
	 * Unicode symbols for text-only contexts (tooltips, etc).
	 */
	private const TEXT_SYMBOLS = array(
		'check'   => '✓',
		'edit'    => '✎',
		'clock'   => '◷',
		'circle'  => '○',
		'x-mark'  => '✕',
		'minus'   => '−',
		'pause'   => '‖',
		'warning' => '⚠',
	);

	/**
	 * Status colors.
	 */
	private const COLORS = array(
		'complete'         => '#00a32a',
		'partial'          => '#dba617',
		'pending'          => '#787c82',
		'skipped'          => '#bd5b00',
		'excluded'         => '#a78bfa',
		'error'            => '#d63638',
		'override'         => '#2271b1',
		'partial-excluded' => '#9a6700',
	);

	/**
	 * Status icon configuration.
	 */
	private const STATUS_CONFIG = array(
		'indexed'          => array(
			'icon'  => 'check',
			'color' => 'complete',
		),
		'complete'         => array(
			'icon'  => 'check',
			'color' => 'complete',
		),
		'generated'        => array(
			'icon'  => 'check',
			'color' => 'complete',
		),
		'success'          => array(
			'icon'  => 'check',
			'color' => 'complete',
		),
		'override'         => array(
			'icon'  => 'edit',
			'color' => 'override',
		),
		'partial'          => array(
			'icon'  => 'clock',
			'color' => 'partial',
		),
		'pending'          => array(
			'icon'  => 'circle',
			'color' => 'pending',
		),
		'skipped'          => array(
			'icon'  => 'x-mark',
			'color' => 'skipped',
		),
		'excluded'         => array(
			'icon'  => 'minus',
			'color' => 'excluded',
		),
		'partial_excluded' => array(
			'icon'  => 'clock',
			'color' => 'partial-excluded',
		),
		'error'            => array(
			'icon'  => 'warning',
			'color' => 'error',
		),
		'none'             => array(
			'icon'  => 'circle',
			'color' => 'pending',
		),
	);

	/**
	 * Get SVG markup for a status.
	 *
	 * @param string $status Status key.
	 * @param int    $size   Icon size in pixels.
	 * @return string SVG markup.
	 */
	public static function get_svg( string $status, int $size = 16 ): string {
		$config = self::STATUS_CONFIG[ $status ] ?? self::STATUS_CONFIG['none'];
		$path   = self::SVG_PATHS[ $config['icon'] ];

		return sprintf(
			'<svg viewBox="0 0 24 24" width="%d" height="%d" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="%s"/></svg>',
			$size,
			$size,
			esc_attr( $path )
		);
	}

	/**
	 * Get text symbol for a status (for tooltips and text-only contexts).
	 *
	 * @param string $status Status key.
	 * @return string Unicode symbol.
	 */
	public static function get_symbol( string $status ): string {
		$config = self::STATUS_CONFIG[ $status ] ?? self::STATUS_CONFIG['none'];

		return self::TEXT_SYMBOLS[ $config['icon'] ];
	}

	/**
	 * Get status configuration.
	 *
	 * @param string $status Status key.
	 * @return array Configuration with icon name and color.
	 */
	public static function get_config( string $status ): array {
		$config = self::STATUS_CONFIG[ $status ] ?? self::STATUS_CONFIG['none'];

		return array(
			'icon'   => $config['icon'],
			'color'  => self::COLORS[ $config['color'] ],
			'symbol' => self::TEXT_SYMBOLS[ $config['icon'] ],
		);
	}

	/**
	 * Get color for a status.
	 *
	 * @param string $status Status key.
	 * @return string Hex color value.
	 */
	public static function get_color( string $status ): string {
		$config = self::STATUS_CONFIG[ $status ] ?? self::STATUS_CONFIG['none'];

		return self::COLORS[ $config['color'] ];
	}

	/**
	 * Get CSS class suffix for a status.
	 *
	 * @param string $status Status key.
	 * @return string CSS class suffix.
	 */
	public static function get_class( string $status ): string {
		$config = self::STATUS_CONFIG[ $status ] ?? self::STATUS_CONFIG['none'];

		return $config['color'];
	}

	/**
	 * Output inline JavaScript with icon definitions.
	 *
	 * For use in inline scripts that need access to the same icons.
	 *
	 * @return string JavaScript object definition.
	 */
	public static function get_js_config(): string {
		$svg = array();
		foreach ( self::SVG_PATHS as $name => $path ) {
			$svg[ $name ] = sprintf(
				'<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="%s"/></svg>',
				$path
			);
		}

		$icons = array();
		foreach ( self::STATUS_CONFIG as $status => $config ) {
			$icons[ $status ] = array(
				'symbol' => $svg[ $config['icon'] ],
				'class'  => $config['color'],
				'color'  => self::COLORS[ $config['color'] ],
			);
		}

		return wp_json_encode( $icons );
	}

	/**
	 * Get localization data for JavaScript.
	 *
	 * @return array Data for wp_localize_script.
	 */
	public static function get_localize_data(): array {
		$paths = array();
		foreach ( self::SVG_PATHS as $name => $path ) {
			$paths[ $name ] = $path;
		}

		$statuses = array();
		foreach ( self::STATUS_CONFIG as $status => $config ) {
			$statuses[ $status ] = array(
				'icon'  => $config['icon'],
				'color' => self::COLORS[ $config['color'] ],
			);
		}

		return array(
			'paths'    => $paths,
			'statuses' => $statuses,
		);
	}
}
