<?php
/**
 * PHPUnit bootstrap for Neora Theme unit & integration tests.
 *
 * @package NeoraTheme\Tests
 */

declare(strict_types=1);

$neora_repo_root = dirname( __DIR__, 4 );

require_once $neora_repo_root . '/plugins/neora-core/vendor/autoload.php';

$neora_patchwork = $neora_repo_root . '/plugins/neora-core/vendor/antecedent/patchwork/Patchwork.php';
if ( is_file( $neora_patchwork ) ) {
	require_once $neora_patchwork;
}
unset( $neora_patchwork );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $neora_repo_root . '/' );
}

if ( ! defined( 'NEORA_THEME_VERSION' ) ) {
	define( 'NEORA_THEME_VERSION', '0.1.0' );
}

if ( ! defined( 'NEORA_THEME_DIR' ) ) {
	define( 'NEORA_THEME_DIR', dirname( __DIR__, 2 ) );
}

if ( ! defined( 'NEORA_THEME_URI' ) ) {
	define( 'NEORA_THEME_URI', 'https://example.test/wp-content/themes/neora-theme' );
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
