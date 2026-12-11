<?php
/**
 * Neora Core — Frontend Glassmorphism Assets, Token Bridge & RTL/LTR Engine.
 *
 * Registers theme-independent frontend UI assets and enqueues them strictly on
 * pages where a Neora surface (login form, user panel, shortcode, block) is
 * rendered.
 *
 * @package NeoraStudio\NeoraCore\Services\Frontend
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Services\Frontend;

use NeoraStudio\NeoraCore\Contracts\AdapterRegistry;
use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Core\HookRegistry;
use NeoraStudio\NeoraCore\Modules\Multilingual\PolylangModule;
use NeoraStudio\NeoraCore\Services\Branding\BrandingService;
use NeoraStudio\NeoraCore\Services\Sms\PhoneNumber;

final class FrontendAssets {

	public const STYLE_HANDLE  = 'neora-core-ui';
	public const SCRIPT_HANDLE = 'neora-core-ui';
	public const SDK_HANDLE    = 'neora-core-sdk';

	private bool $registered         = false;
	private bool $requested          = false;
	private bool $enqueued           = false;
	private bool $sdk_registered     = false;
	private bool $sdk_enqueued       = false;
	private bool $sdk_auth_localized = false;

	public function boot( HookRegistry $hooks ): void {
		$hooks->action( 'wp_enqueue_scripts', [ $this, 'register_assets' ], 5 );
		$hooks->action( 'wp_enqueue_scripts', [ $this, 'maybe_enqueue_requested' ], 90 );
	}

	/**
	 * Reset internal request lifecycle state (primarily for isolated tests).
	 */
	public function reset(): void {
		$this->registered         = false;
		$this->requested          = false;
		$this->enqueued           = false;
		$this->sdk_registered     = false;
		$this->sdk_enqueued       = false;
		$this->sdk_auth_localized = false;
	}

	/**
	 * Mark frontend UI assets as required for the current page load.
	 */
	public function request(): void {
		$this->requested = true;
	}

	public function is_requested(): bool {
		return $this->requested;
	}

	public function is_registered(): bool {
		return $this->registered;
	}

	public function is_enqueued(): bool {
		return $this->enqueued;
	}

	public function is_sdk_registered(): bool {
		return $this->sdk_registered;
	}

	public function is_sdk_enqueued(): bool {
		return $this->sdk_enqueued;
	}

	/**
	 * Register Neora frontend CSS/JS handles and inject dynamic Branding tokens.
	 */
	public function register_assets(): void {
		if ( $this->registered ) {
			return;
		}

		$base_url = defined( 'NEORA_CORE_URL' ) ? NEORA_CORE_URL : '';
		$version  = defined( 'NEORA_CORE_VERSION' ) ? NEORA_CORE_VERSION : '0.1.0';

		if ( function_exists( 'wp_register_style' ) ) {
			wp_register_style(
				self::STYLE_HANDLE,
				$base_url . 'assets/frontend/neora-ui.css',
				[],
				$version
			);

			if ( function_exists( 'wp_add_inline_style' ) ) {
				wp_add_inline_style(
					self::STYLE_HANDLE,
					self::resolve_branding_service()->build_frontend_inline_css()
				);
			}
		}

		if ( function_exists( 'wp_register_script' ) ) {
			wp_register_script(
				self::SCRIPT_HANDLE,
				$base_url . 'assets/frontend/neora-ui.js',
				[],
				$version,
				true
			);

			if ( function_exists( 'wp_localize_script' ) ) {
				wp_localize_script(
					self::SCRIPT_HANDLE,
					'neoraUiConfig',
					$this->get_frontend_config()
				);
			}
		}

		$this->registered = true;
	}

	/**
	 * Enqueue previously requested assets on wp_enqueue_scripts priority 90.
	 */
	public function maybe_enqueue_requested(): void {
		if ( ! $this->requested ) {
			return;
		}

		$this->enqueue();
	}

	/**
	 * Register the headless Neora Core behavioral JS SDK without Core styles.
	 */
	public function register_sdk_assets(): void {
		if ( $this->sdk_registered ) {
			return;
		}

		$base_url = defined( 'NEORA_CORE_URL' ) ? NEORA_CORE_URL : '';
		$version  = defined( 'NEORA_CORE_VERSION' ) ? NEORA_CORE_VERSION : '0.1.0';
		$sdk_ver  = defined( 'NEORA_CORE_PATH' ) && is_file( NEORA_CORE_PATH . 'assets/frontend/neora-core-sdk.js' )
			? (string) filemtime( NEORA_CORE_PATH . 'assets/frontend/neora-core-sdk.js' )
			: $version;

		if ( function_exists( 'wp_register_script' ) ) {
			wp_register_script(
				self::SDK_HANDLE,
				$base_url . 'assets/frontend/neora-core-sdk.js',
				[],
				$sdk_ver,
				true
			);

			if ( function_exists( 'wp_localize_script' ) ) {
				wp_localize_script(
					self::SDK_HANDLE,
					'neoraUiConfig',
					$this->get_frontend_config()
				);
			}
		}

		$this->sdk_registered = true;
	}

	/**
	 * Enqueue only the headless Neora Core JS SDK without visual CSS or legacy UI JS.
	 */
	public function enqueue_sdk(): void {
		$this->register_sdk_assets();
		if ( $this->sdk_enqueued ) {
			return;
		}

		if ( function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( self::SDK_HANDLE );
		}

		$this->sdk_enqueued = true;
	}

	/**
	 * Attach neoraAuthAccountConfig to the headless SDK handle when Core legacy scripts are suppressed.
	 *
	 * @param array<string, mixed> $config Canonical auth/account localization payload.
	 */
	public function localize_sdk_auth_config( array $config ): void {
		$this->register_sdk_assets();
		if ( $this->sdk_auth_localized ) {
			return;
		}

		if ( function_exists( 'wp_localize_script' ) ) {
			wp_localize_script(
				self::SDK_HANDLE,
				'neoraAuthAccountConfig',
				$config
			);
		}

		$this->sdk_auth_localized = true;
	}

	/**
	 * Ensure frontend design system assets are registered and enqueued immediately.
	 */
	public function enqueue(): void {
		$this->requested = true;

		$registry         = function_exists( 'neora_adapter_registry' ) ? neora_adapter_registry() : null;
		$has_adapter      = $registry instanceof AdapterRegistry && $registry->has_active();
		$use_core_styles  = ! $has_adapter || $registry->should_enqueue_core_styles();
		$use_core_scripts = ! $has_adapter || $registry->should_enqueue_core_scripts();

		if ( $has_adapter ) {
			$this->enqueue_sdk();
		}

		if ( $use_core_styles || $use_core_scripts ) {
			$this->register_assets();
		}

		if ( $this->enqueued ) {
			return;
		}

		if ( $use_core_styles && function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( self::STYLE_HANDLE );
		}

		if ( $use_core_scripts && function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( self::SCRIPT_HANDLE );
		}

		$this->enqueued = true;

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_core_enqueue_frontend_assets', $this );
		}
	}

	/**
	 * Determine whether the active frontend locale uses RTL layout.
	 */
	public function is_rtl(): bool {
		$is_rtl = false;

		$pll_rtl = PolylangModule::current_is_rtl();
		if ( null !== $pll_rtl ) {
			$is_rtl = $pll_rtl;
		} elseif ( function_exists( 'is_rtl' ) ) {
			$is_rtl = (bool) is_rtl();
		} else {
			$locale = function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US';
			$prefix = strtolower( substr( trim( $locale ), 0, 2 ) );
			$is_rtl = in_array( $prefix, [ 'fa', 'ar', 'he', 'ur' ], true );
		}

		if ( function_exists( 'apply_filters' ) ) {
			$is_rtl = (bool) apply_filters( 'neora_core_is_rtl', $is_rtl );
		}

		return $is_rtl;
	}

	public function get_direction(): string {
		return $this->is_rtl() ? 'rtl' : 'ltr';
	}

	public function get_theme_variant(): string {
		$theme = 'light';
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_core_frontend_theme', $theme );
			if ( is_string( $filtered ) && in_array( $filtered, [ 'light', 'dark' ], true ) ) {
				$theme = $filtered;
			}
		}

		return $theme;
	}

	/**
	 * Build safe frontend localization config for neora-ui.js.
	 *
	 * @return array<string, mixed>
	 */
	public function get_frontend_config(): array {
		$branding = self::resolve_branding_service();
		$config   = [
			'isRtl'          => $this->is_rtl(),
			'dir'            => $this->get_direction(),
			'theme'          => $this->get_theme_variant(),
			'locale'         => PolylangModule::current_language( 'locale' ),
			'lang'           => PolylangModule::current_language( 'slug' ),
			'defaultCountry' => PhoneNumber::get_default_country(),
			'brandName'      => $branding->get_display_brand_name(),
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_core_frontend_config', $config );
			if ( is_array( $filtered ) ) {
				$config = $filtered;
			}
		}

		return $config;
	}

	/**
	 * Return standardized root HTML attributes for Neora frontend surfaces.
	 *
	 * @param array<string, mixed> $extra Optional extra attributes ('class', 'surface', 'theme', etc.).
	 * @return array<string, string>
	 */
	public function get_root_attributes( array $extra = [] ): array {
		$classes = [ 'neora-ui', 'neora-ui--glass' ];
		if ( ! empty( $extra['class'] ) && is_string( $extra['class'] ) ) {
			foreach ( preg_split( '/\s+/', trim( $extra['class'] ) ) ?: [] as $cls ) {
				$clean = function_exists( 'sanitize_html_class' )
					? sanitize_html_class( $cls )
					: (string) ( preg_replace( '/[^A-Za-z0-9_-]/', '', $cls ) ?? '' );
				if ( '' !== $clean && ! in_array( $clean, $classes, true ) ) {
					$classes[] = $clean;
				}
			}
		}

		$theme = isset( $extra['theme'] ) && in_array( $extra['theme'], [ 'light', 'dark' ], true )
			? (string) $extra['theme']
			: $this->get_theme_variant();

		$attrs = [
			'class'            => implode( ' ', $classes ),
			'dir'              => $this->get_direction(),
			'data-neora-theme' => $theme,
		];

		if ( ! empty( $extra['surface'] ) && is_scalar( $extra['surface'] ) ) {
			$attrs['data-neora-surface'] = (string) ( preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $extra['surface'] ) ) ?? '' );
		}

		if ( ! empty( $extra['id'] ) && is_scalar( $extra['id'] ) ) {
			$attrs['id'] = (string) ( preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $extra['id'] ) ?? '' );
		}

		return $attrs;
	}

	/**
	 * Render escaped HTML attributes string for a `.neora-ui` root wrapper.
	 *
	 * @param array<string, mixed> $extra Optional extra attributes.
	 */
	public function render_root_attributes( array $extra = [] ): string {
		$parts = [];
		foreach ( $this->get_root_attributes( $extra ) as $name => $value ) {
			if ( '' === $value ) {
				continue;
			}
			$escaped = function_exists( 'esc_attr' )
				? esc_attr( $value )
				: htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
			$parts[] = $name . '="' . $escaped . '"';
		}

		return implode( ' ', $parts );
	}

	private static function resolve_branding_service(): BrandingService {
		$app = Bootstrap::app();
		if ( $app && $app->container()->has( 'neora.branding' ) ) {
			/** @var BrandingService $service */
			$service = $app->container()->get( 'neora.branding' );
			return $service;
		}

		return new BrandingService();
	}
}
