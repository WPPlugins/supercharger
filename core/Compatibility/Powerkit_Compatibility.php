<?php
/**
 * Powerkit compatibility for Supercharger
 *
 * Prevents Powerkit features (Pin It button, Lightbox, Table of Contents)
 * from attaching to images and headings rendered by Supercharger modules.
 *
 * @package Supercharger\Core\Compatibility
 */

declare(strict_types=1);

namespace Supercharger\Core\Compatibility;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers exclude filters so Powerkit ignores Supercharger module output.
 *
 * All module templates share the `.supercharger-module` wrapper, so a single
 * selector covers every current and future module for the image-based
 * features. The Table of Contents parser matches against the heading tag
 * itself (not an ancestor), so it is excluded by heading class instead.
 *
 * Filters are registered unconditionally: when Powerkit is inactive they are
 * simply never applied, and registering early avoids plugin load-order issues.
 */
class Powerkit_Compatibility {

	/**
	 * Shared wrapper class present on every Supercharger module.
	 */
	private const MODULE_WRAPPER = '.supercharger-module';

	/**
	 * Singleton instance
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Private constructor for singleton pattern
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Get singleton instance
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register Powerkit filters
	 *
	 * @return void
	 */
	private function init_hooks(): void {
		add_filter( 'powerkit_pinit_exclude_selectors', array( $this, 'exclude_pinit_selectors' ) );
		add_filter( 'powerkit_lightbox_exclude_selectors', array( $this, 'exclude_lightbox_selectors' ) );
		add_filter( 'pk_toc_exclude', array( $this, 'exclude_toc_headings' ) );
	}

	/**
	 * Exclude module images from the Powerkit "Pin It" button.
	 *
	 * Powerkit matches an ancestor via `.closest()`, so excluding the shared
	 * wrapper covers images in every module.
	 *
	 * @param mixed $selectors List of CSS selectors to exclude.
	 * @return array<int, string>
	 */
	public function exclude_pinit_selectors( $selectors ): array {
		$selectors   = (array) $selectors;
		$selectors[] = self::MODULE_WRAPPER;

		return $selectors;
	}

	/**
	 * Exclude module images from the Powerkit Lightbox.
	 *
	 * Uses the same ancestor-match (`.closest()`) semantics as Pin It.
	 *
	 * @param mixed $selectors List of CSS selectors to exclude.
	 * @return array<int, string>
	 */
	public function exclude_lightbox_selectors( $selectors ): array {
		$selectors   = (array) $selectors;
		$selectors[] = self::MODULE_WRAPPER;

		return $selectors;
	}

	/**
	 * Exclude module headings from the Powerkit Table of Contents.
	 *
	 * The TOC parser treats each pipe-delimited entry as a regular expression
	 * matched against the heading tag's own HTML, so the shared wrapper cannot
	 * be used here. Only the AI Recommendations module renders headings
	 * (`h2.ai-recommendations__heading`, `h3.ai-recommendations__title`).
	 *
	 * @param mixed $list Pipe-delimited list of exclude patterns.
	 * @return string
	 */
	public function exclude_toc_headings( $list ): string {
		return (string) $list . '|ai-recommendations__heading|ai-recommendations__title';
	}
}
