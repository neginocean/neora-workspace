<?php
/**
 * Neora Theme — Core Surface Renderer.
 *
 * Renders Neora Core auth and account surfaces using Theme templates,
 * Design System tokens, and conditional Vite assets without hard-coupling
 * core theme classes to plugin availability.
 *
 * @package NeoraTheme\Integration
 */

declare(strict_types=1);

namespace NeoraTheme\Integration;

use NeoraTheme\Assets\AssetManager;
use NeoraTheme\Templates\TemplateLocator;

final class CoreSurfaceRenderer {
	public const FRONTEND_HANDLE = 'neora-core-auth-ui';
	public const FRONTEND_ENTRY  = 'src/components/core-auth.js';

	private TemplateLocator $templates;

	private AssetManager $assets;

	public function __construct(
		?TemplateLocator $templates = null,
		?AssetManager $assets = null
	) {
		$this->templates = $templates ?? new TemplateLocator();
		$this->assets    = $assets ?? new AssetManager();
	}

	/**
	 * Render normalized auth view payload through child-overridable template.
	 *
	 * @param array<string, mixed> $model Normalized AuthViewModel array.
	 */
	public function render_auth( array $model ): string {
		if ( isset( $model['visible'] ) && ! $model['visible'] ) {
			return '';
		}

		$this->request_frontend_assets( 'auth', $model );

		$html = $this->templates->render( 'components/core/auth', $model );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_render_core_auth', $html, $model );
			if ( is_string( $filtered ) ) {
				$html = $filtered;
			}
		}

		return $html;
	}

	/**
	 * Render normalized account panel view payload through child-overridable template.
	 *
	 * @param array<string, mixed> $model Normalized AccountViewModel array.
	 */
	public function render_account( array $model ): string {
		if ( isset( $model['visible'] ) && ! $model['visible'] ) {
			return '';
		}

		$this->request_frontend_assets( 'account', $model );

		$html = $this->templates->render( 'components/core/account', $model );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_render_core_account', $html, $model );
			if ( is_string( $filtered ) ) {
				$html = $filtered;
			}
		}

		return $html;
	}

	/**
	 * Request the theme's lightweight behavioral adapter script when a Core surface renders.
	 *
	 * @param array<string, mixed> $model Surface model payload.
	 */
	private function request_frontend_assets( string $surface, array $model ): void {
		$this->assets->request_script(
			self::FRONTEND_HANDLE,
			self::FRONTEND_ENTRY,
			[ AssetManager::SCRIPT_HANDLE ],
			true,
			'defer'
		);

		if ( 'auth' === $surface && isset( $model['mode'] ) && 'modal' === $model['mode'] ) {
			$this->assets->request_script(
				'neora-component-modal',
				'src/components/modal.js',
				[ AssetManager::SCRIPT_HANDLE ],
				true,
				'defer'
			);
		}
	}
}
