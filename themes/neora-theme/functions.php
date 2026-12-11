<?php
/**
 * Neora Theme — Core Bootstrap.
	 *
 * Registers the PSR-4 autoloader for NeoraTheme\ classes, loads helper
 * functions, and boots the ThemeKernel foundation.
	 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'NEORA_THEME_VERSION' ) ) {
	define( 'NEORA_THEME_VERSION', '0.1.0' );
}

if ( ! defined( 'NEORA_THEME_DIR' ) ) {
	define( 'NEORA_THEME_DIR', get_template_directory() );
}

if ( ! defined( 'NEORA_THEME_URI' ) ) {
	define( 'NEORA_THEME_URI', get_template_directory_uri() );
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'NeoraTheme\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$file     = NEORA_THEME_DIR . '/inc/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_file( $file ) ) {
			require_once $file;
		}
	}
);

require_once NEORA_THEME_DIR . '/inc/helpers.php';

\NeoraTheme\Core\ThemeKernel::instance()->boot();
