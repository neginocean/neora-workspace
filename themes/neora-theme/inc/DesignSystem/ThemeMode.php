<?php
/**
 * Neora Theme — Zero-Flash Light/Dark Theme Preference Manager.
 *
 * Emits a synchronous pre-paint head script resolving stored browser preference,
 * signed-in Neora Core user theme metadata, and OS prefers-color-scheme, while
 * exposing frontend sync configuration and filtering Core surfaces.
 *
 * @package NeoraTheme\DesignSystem
 */

declare(strict_types=1);

namespace NeoraTheme\DesignSystem;

final class ThemeMode {
	public const STORAGE_KEY = 'neora-theme-preference';
	public const META_KEY    = '_neora_theme_preference';

	/**
	 * Resolve initial theme mode ('auto', 'light', or 'dark') for the current user.
	 */
	public function get_initial_mode(): string {
		$mode = 'auto';

		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() && function_exists( 'get_current_user_id' ) && function_exists( 'get_user_meta' ) ) {
			$user_id = (int) get_current_user_id();
			if ( $user_id > 0 ) {
				$raw = get_user_meta( $user_id, self::META_KEY, true );
				if ( is_string( $raw ) && in_array( $raw, [ 'auto', 'light', 'dark' ], true ) ) {
					$mode = $raw;
				}
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_initial_mode', $mode );
			if ( is_string( $filtered ) && in_array( $filtered, [ 'auto', 'light', 'dark' ], true ) ) {
				$mode = $filtered;
			}
		}

		return $mode;
	}

	/**
	 * Filter Neora Core's initial surface theme variant to stay aligned with user preference.
	 */
	public function filter_core_frontend_theme( string $theme ): string {
		$mode = $this->get_initial_mode();
		if ( in_array( $mode, [ 'light', 'dark' ], true ) ) {
			return $mode;
		}
		return in_array( $theme, [ 'light', 'dark' ], true ) ? $theme : 'light';
	}

	/**
	 * Build inline zero-flash theme initialization JavaScript for <head>.
	 */
	public function get_inline_bootstrap_js(): string {
		$storage_key  = self::STORAGE_KEY;
		$initial_mode = $this->get_initial_mode();
		$is_logged_in = function_exists( 'is_user_logged_in' ) && is_user_logged_in() ? 'true' : 'false';

		$key_json  = function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $storage_key ) : json_encode( $storage_key );
		$mode_json = function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $initial_mode ) : json_encode( $initial_mode );

		return "(function(){try{var k={$key_json},s={$mode_json},auth={$is_logged_in},m=null;try{m=window.localStorage.getItem(k);}catch(e){}if(auth&&(s==='light'||s==='dark'||s==='auto')){if(m!=='light'&&m!=='dark'&&m!=='auto'){m=s;}}if(m!=='light'&&m!=='dark'&&m!=='auto'){m=s||'auto';}var d=m==='dark'||(m==='auto'&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches);var t=d?'dark':'light';var r=document.documentElement;r.setAttribute('data-neora-theme',t);r.setAttribute('data-neora-theme-mode',m);r.style.colorScheme=t;}catch(e){}})();";
	}

	/**
	 * Output the zero-flash inline script in <head> before stylesheets paint.
	 */
	public function render_head_bootstrap(): void {
		echo '<script id="neora-theme-bootstrap">' . $this->get_inline_bootstrap_js() . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Values JSON-encoded via wp_json_encode.
	}

	/**
	 * Append theme configuration into NeoraThemeConfig for frontend JS controllers.
	 *
	 * @param array<string, mixed> $config Existing frontend JS config.
	 * @return array<string, mixed>
	 */
	public function filter_frontend_config( array $config ): array {
		$logged_in = function_exists( 'is_user_logged_in' ) && is_user_logged_in();

		$config['theme'] = [
			'storageKey'         => self::STORAGE_KEY,
			'initialMode'        => $this->get_initial_mode(),
			'isLoggedIn'         => $logged_in,
			'accountSettingsUrl' => ( $logged_in && function_exists( 'rest_url' ) )
				? (string) rest_url( 'neora/v1/account/settings' )
				: '',
			'restNonce'          => ( $logged_in && function_exists( 'wp_create_nonce' ) )
				? (string) wp_create_nonce( 'wp_rest' )
				: '',
			'labels'             => [
				'switchToDark'  => function_exists( '__' ) ? __( 'Switch to dark mode', 'neora-theme' ) : 'Switch to dark mode',
				'switchToLight' => function_exists( '__' ) ? __( 'Switch to light mode', 'neora-theme' ) : 'Switch to light mode',
				'darkLabel'     => function_exists( '__' ) ? __( 'Dark', 'neora-theme' ) : 'Dark',
				'lightLabel'    => function_exists( '__' ) ? __( 'Light', 'neora-theme' ) : 'Light',
			],
		];

		return $config;
	}
}
