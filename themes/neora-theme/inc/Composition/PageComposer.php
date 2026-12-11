<?php
/**
 * Neora Theme — Hybrid Page Composer.
 *
 * Shared declarative page and section composition layer powering WordPress
 * templates, template parts, PHP landing templates, and client overrides via
 * ComponentRegistry and TemplateLocator.
 *
 * @package NeoraTheme\Composition
 */

declare(strict_types=1);

namespace NeoraTheme\Composition;

use NeoraTheme\Components\ComponentRegistry;
use NeoraTheme\Templates\TemplateLocator;

final class PageComposer {
	private ComponentRegistry $components;

	private TemplateLocator $templates;

	public function __construct(
		?ComponentRegistry $components = null,
		?TemplateLocator $templates = null
	) {
		$this->components = $components ?? new ComponentRegistry();
		$this->templates  = $templates ?? new TemplateLocator();
	}

	/**
	 * Render a single section config via ComponentRegistry or TemplateLocator.
	 *
	 * Accepts:
	 * - ['component' => 'sections/hero', 'props' => [...]]
	 * - ['template'  => 'template-parts/entry-card', 'args' => [...], 'name' => '']
	 *
	 * @param array<string, mixed> $section Section descriptor.
	 */
	public function render_section( array $section, bool $echo = false ): string {
		$html = '';

		if ( ! empty( $section['component'] ) && is_string( $section['component'] ) ) {
			$props = isset( $section['props'] ) && is_array( $section['props'] ) ? $section['props'] : [];
			$html  = $this->components->render( $section['component'], $props );
		} elseif ( ! empty( $section['template'] ) && is_string( $section['template'] ) ) {
			$args = isset( $section['args'] ) && is_array( $section['args'] ) ? $section['args'] : [];
			$name = isset( $section['name'] ) && is_string( $section['name'] ) ? $section['name'] : '';
			$html = $this->templates->render( $section['template'], $args, $name );
		}

		if ( $echo ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Components and templates escape their own output.
		}

		return $html;
	}

	/**
	 * Compose an ordered list of sections with WordPress context filtering.
	 *
	 * @param array<int, array<string, mixed>> $sections Declarative section list.
	 * @param string                           $context  Template/layout context identifier.
	 */
	public function render_sections( array $sections, string $context = 'default', bool $echo = false ): string {
		$clean_context = function_exists( 'sanitize_key' )
			? sanitize_key( $context )
			: ( preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $context ) ) ?? 'default' );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_compose_sections', $sections, $clean_context );
			if ( is_array( $filtered ) ) {
				$sections = $filtered;
			}
		}

		$chunks = [];
		foreach ( $sections as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$rendered = $this->render_section( $section );
			if ( '' !== $rendered ) {
				$chunks[] = $rendered;
			}
		}

		$output = implode( "\n", $chunks );

		if ( $echo ) {
			echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Components and templates escape their own output.
		}

		return $output;
	}

	/**
	 * Render a template part with optional child variation and fallback content.
	 *
	 * @param array<string, mixed> $args Template variables exposed as $neora_args.
	 */
	public function render_partial( string $slug, array $args = [], string $name = '', bool $echo = false ): string {
		return $this->templates->render( $slug, $args, $name, $echo );
	}
}
