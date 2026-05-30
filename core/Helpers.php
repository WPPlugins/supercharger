<?php
/**
 * Helper loader for Supercharger
 *
 * @package Supercharger\Core
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$supercharger_helper_files = array(
	__DIR__ . '/Helpers/multisite.php',
	__DIR__ . '/Helpers/instances.php',
	__DIR__ . '/Helpers/utilities.php',
	__DIR__ . '/Helpers/validation.php',
	__DIR__ . '/Helpers/developer.php',
	__DIR__ . '/Helpers/color.php',
	__DIR__ . '/Helpers/options.php',
	__DIR__ . '/Helpers/logging.php',
	__DIR__ . '/Helpers/modules.php',
	__DIR__ . '/Helpers/stats.php',
	__DIR__ . '/Helpers/content-generation.php',
	__DIR__ . '/Helpers/post-duplicates.php',
	__DIR__ . '/Helpers/page-context.php',
	__DIR__ . '/Helpers/style-presets.php',
	__DIR__ . '/Helpers/post-meta.php',
	__DIR__ . '/Helpers/ai.php',
	__DIR__ . '/Helpers/i18n-strings.php',
);

foreach ( $supercharger_helper_files as $supercharger_helper_file ) {
	if ( file_exists( $supercharger_helper_file ) ) {
		require_once $supercharger_helper_file;
	}
}
