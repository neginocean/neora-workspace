<?php
/**
 * Neora Theme — Component Rendering Contract.
 *
 * Defines the explicit interface for object-oriented reusable components,
 * UI widgets, sections, and layouts registered with ComponentRegistry.
 *
 * @package NeoraTheme\Components
 */

declare(strict_types=1);

namespace NeoraTheme\Components;

interface ComponentContract {
	/**
	 * Normalized slug (e.g. 'primitives/button', 'ui/modal', 'sections/hero').
	 */
	public function get_slug(): string;

	/**
	 * Default prop values merged with incoming render args.
	 *
	 * @return array<string, mixed>
	 */
	public function get_default_props(): array;

	/**
	 * Optional conditional Vite assets loaded only when this component renders.
	 *
	 * Supported keys:
	 * - 'scripts': array<int, array{handle: string, entry: string, deps?: array<int, string>, in_footer?: bool, strategy?: string}>
	 * - 'styles':  array<int, array{handle: string, entry: string, deps?: array<int, string>}>
	 *
	 * @return array<string, mixed>
	 */
	public function get_assets(): array;

	/**
	 * Render HTML for the merged/validated props.
	 *
	 * @param array<string, mixed> $props Merged component props.
	 */
	public function render( array $props ): string;
}
