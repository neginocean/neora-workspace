<?php
/**
 * Neora Theme — Neora Core Presentation Adapter (v1.0).
 *
 * Registers Neora Theme with Neora Core's PresentationAdapterInterface contract.
 * By default, Core renders its full-featured Authentication and 9-tab User Panel
 * surfaces and loads Core UI assets so every auth method and account tab works
 * identically across neora-theme and all child themes, while WooCommerce native
 * My Account remains untouched. Child themes or extensions may explicitly opt
 * into bespoke theme templates via `neora_theme_use_theme_core_templates`.
 *
 * @package NeoraTheme\Integration
 */

declare(strict_types=1);

namespace NeoraTheme\Integration;

use NeoraStudio\NeoraCore\Contracts\PresentationAdapterInterface;
use NeoraStudio\NeoraCore\Contracts\ViewModels\AccountViewModel;
use NeoraStudio\NeoraCore\Contracts\ViewModels\AuthViewModel;

final class CorePresentationAdapter implements PresentationAdapterInterface {
	private CoreSurfaceRenderer $renderer;

	public function __construct( ?CoreSurfaceRenderer $renderer = null ) {
		$this->renderer = $renderer ?? new CoreSurfaceRenderer();
	}

	public function get_api_version(): string {
		return self::API_VERSION;
	}

	public function get_slug(): string {
		return 'neora-theme';
	}

	public function supports( string $surface ): bool {
		if ( ! in_array( $surface, [ 'auth', 'account' ], true ) ) {
			return false;
		}

		if ( function_exists( 'apply_filters' ) ) {
			$use_theme_templates = (bool) apply_filters( 'neora_theme_use_theme_core_templates', false, $surface );
			return (bool) apply_filters( 'neora_theme_supports_core_surface', $use_theme_templates, $surface );
		}

		return false;
	}

	public function should_enqueue_core_styles(): bool {
		$default = ! $this->supports( 'auth' ) || ! $this->supports( 'account' );

		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'neora_theme_enqueue_core_styles', $default );
		}

		return $default;
	}

	public function should_enqueue_core_scripts(): bool {
		$default = ! $this->supports( 'auth' ) || ! $this->supports( 'account' );

		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'neora_theme_enqueue_core_scripts', $default );
		}

		return $default;
	}

	public function overrides_woocommerce_account(): bool {
		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'neora_theme_override_woocommerce_account', false );
		}

		return false;
	}

	public function render_auth( AuthViewModel $model ): string {
		return $this->renderer->render_auth( $model->to_array() );
	}

	public function render_account( AccountViewModel $model ): string {
		$data = $model->to_array();
		if ( $model->auth_model instanceof AuthViewModel ) {
			$data['auth_model'] = $model->auth_model->to_array();
		}

		return $this->renderer->render_account( $data );
	}
}
