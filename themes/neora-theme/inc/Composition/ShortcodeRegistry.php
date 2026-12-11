<?php
/**
 * Neora Theme — Allowlisted Component Shortcode Registry.
 *
 * Exposes safe, design-token-backed shortcodes powered by ComponentRegistry so
 * WordPress Pages and classic editors share the exact same rendering contracts
 * and conditional Vite assets as PHP templates.
 *
 * @package NeoraTheme\Composition
 */

declare(strict_types=1);

namespace NeoraTheme\Composition;

use NeoraTheme\Components\ComponentRegistry;

final class ShortcodeRegistry {
	private ComponentRegistry $components;

	private bool $registered = false;

	/**
	 * Stack of collected nested [neora_tab] items for [neora_tabs].
	 *
	 * @var array<int, array<int, array{title: string, html: string}>>
	 */
	private array $tab_stack = [];

	/**
	 * Default component slugs allowed via [neora_component slug="..."].
	 *
	 * @var array<int, string>
	 */
	private const DEFAULT_ALLOWED_COMPONENTS = [
		'primitives/button',
		'primitives/badge',
		'primitives/heading',
		'ui/card',
		'ui/modal',
		'ui/tabs',
		'sections/hero',
		'sections/feature-grid',
		'layouts/container',
		'layouts/grid',
	];

	public function __construct( ?ComponentRegistry $components = null ) {
		$this->components = $components ?? new ComponentRegistry();
	}

	public function reset(): void {
		$this->registered = false;
		$this->tab_stack  = [];
	}

	/**
	 * Register Neora theme shortcodes with WordPress.
	 */
	public function register(): void {
		if ( $this->registered || ! function_exists( 'add_shortcode' ) ) {
			return;
		}

		$this->registered = true;

		add_shortcode( 'neora_component', [ $this, 'handle_generic_component' ] );
		add_shortcode( 'neora_button', [ $this, 'handle_button' ] );
		add_shortcode( 'neora_badge', [ $this, 'handle_badge' ] );
		add_shortcode( 'neora_card', [ $this, 'handle_card' ] );
		add_shortcode( 'neora_modal', [ $this, 'handle_modal' ] );
		add_shortcode( 'neora_tabs', [ $this, 'handle_tabs' ] );
		add_shortcode( 'neora_tab', [ $this, 'handle_tab_item' ] );
		add_shortcode( 'neora_hero', [ $this, 'handle_hero' ] );
		add_shortcode( 'neora_container', [ $this, 'handle_container' ] );

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_theme_shortcodes_registered', $this );
		}
	}

	/**
	 * Handle [neora_component slug="..." ...] using an allowlist.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes.
	 * @param string|null                 $content Inner shortcode content.
	 */
	public function handle_generic_component( array|string $atts, ?string $content = null ): string {
		$raw_atts = is_array( $atts ) ? $atts : [];
		$slug     = isset( $raw_atts['slug'] ) ? strtolower( trim( (string) $raw_atts['slug'] ) ) : '';

		if ( ! $this->is_allowed_component( $slug ) ) {
			return '';
		}

		unset( $raw_atts['slug'] );
		$props = [];
		foreach ( $raw_atts as $key => $value ) {
			if ( is_string( $key ) && '' !== $key ) {
				$props[ $key ] = $value;
			}
		}

		if ( null !== $content && '' !== trim( $content ) ) {
			$props['html'] = $this->render_inner_content( $content );
		}

		return $this->components->render( $slug, $props );
	}

	/**
	 * Handle [neora_button label="..." href="..." variant="primary"].
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function handle_button( array|string $atts, ?string $content = null ): string {
		$props = $this->parse_atts(
			$atts,
			[
				'label'   => '',
				'href'    => '',
				'type'    => 'button',
				'variant' => 'primary',
				'size'    => 'md',
				'class'   => '',
				'target'  => '',
			],
			'neora_button'
		);

		if ( '' === $props['label'] && null !== $content ) {
			$props['label'] = trim( wp_strip_all_tags( $content ) );
		}

		return $this->components->render( 'primitives/button', $props );
	}

	/**
	 * Handle [neora_badge label="..." variant="neutral"].
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function handle_badge( array|string $atts, ?string $content = null ): string {
		$props = $this->parse_atts(
			$atts,
			[
				'label'   => '',
				'variant' => 'neutral',
				'class'   => '',
			],
			'neora_badge'
		);

		if ( '' === $props['label'] && null !== $content ) {
			$props['label'] = trim( wp_strip_all_tags( $content ) );
		}

		return $this->components->render( 'primitives/badge', $props );
	}

	/**
	 * Handle [neora_card title="..." eyebrow="..." href="..." cta_label="..."]...[/neora_card].
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function handle_card( array|string $atts, ?string $content = null ): string {
		$props = $this->parse_atts(
			$atts,
			[
				'title'       => '',
				'eyebrow'     => '',
				'description' => '',
				'href'        => '',
				'cta_label'   => '',
				'class'       => '',
			],
			'neora_card'
		);

		if ( null !== $content && '' !== trim( $content ) ) {
			$props['html'] = $this->render_inner_content( $content );
		}

		return $this->components->render( 'ui/card', $props );
	}

	/**
	 * Handle [neora_modal id="..." title="..."]...[/neora_modal].
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function handle_modal( array|string $atts, ?string $content = null ): string {
		$props = $this->parse_atts(
			$atts,
			[
				'id'          => 'neora-modal',
				'title'       => '',
				'content'     => '',
				'close_label' => 'Close dialog',
				'class'       => '',
			],
			'neora_modal'
		);

		if ( null !== $content && '' !== trim( $content ) ) {
			$props['html'] = $this->render_inner_content( $content );
		}

		return $this->components->render( 'ui/modal', $props );
	}

	/**
	 * Handle [neora_tabs id="..." label="..."][neora_tab title="..."]...[/neora_tab][/neora_tabs].
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function handle_tabs( array|string $atts, ?string $content = null ): string {
		$props = $this->parse_atts(
			$atts,
			[
				'id'    => 'neora-tabs',
				'label' => 'Content sections',
				'class' => '',
			],
			'neora_tabs'
		);

		$this->tab_stack[] = [];
		if ( null !== $content && '' !== trim( $content ) && function_exists( 'do_shortcode' ) ) {
			do_shortcode( $content );
		}
		$items = array_pop( $this->tab_stack );

		$props['items'] = is_array( $items ) ? $items : [];
		return $this->components->render( 'ui/tabs', $props );
	}

	/**
	 * Handle nested [neora_tab title="..."]...[/neora_tab] inside [neora_tabs].
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function handle_tab_item( array|string $atts, ?string $content = null ): string {
		if ( empty( $this->tab_stack ) ) {
			return '';
		}

		$parsed = $this->parse_atts( $atts, [ 'title' => '' ], 'neora_tab' );
		$idx    = count( $this->tab_stack ) - 1;

		$this->tab_stack[ $idx ][] = [
			'title' => (string) $parsed['title'],
			'html'  => null !== $content ? $this->render_inner_content( $content ) : '',
		];

		return '';
	}

	/**
	 * Handle [neora_hero title="..." subtitle="..." primary_label="..." primary_href="..."].
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function handle_hero( array|string $atts, ?string $content = null ): string {
		$props = $this->parse_atts(
			$atts,
			[
				'eyebrow'         => '',
				'title'           => '',
				'subtitle'        => '',
				'primary_label'   => '',
				'primary_href'    => '',
				'secondary_label' => '',
				'secondary_href'  => '',
				'align'           => 'start',
				'class'           => '',
			],
			'neora_hero'
		);

		if ( '' === $props['subtitle'] && null !== $content && '' !== trim( $content ) ) {
			$props['subtitle'] = trim( wp_strip_all_tags( $content ) );
		}

		return $this->components->render( 'sections/hero', $props );
	}

	/**
	 * Handle [neora_container width="default" tag="div"]...[/neora_container].
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function handle_container( array|string $atts, ?string $content = null ): string {
		$props = $this->parse_atts(
			$atts,
			[
				'tag'   => 'div',
				'width' => 'default',
				'class' => '',
			],
			'neora_container'
		);

		if ( null !== $content && '' !== trim( $content ) ) {
			$props['html'] = $this->render_inner_content( $content );
		}

		return $this->components->render( 'layouts/container', $props );
	}

	/**
	 * Return allowlisted component slugs usable via [neora_component].
	 *
	 * @return array<int, string>
	 */
	public function get_allowed_components(): array {
		$allowed = self::DEFAULT_ALLOWED_COMPONENTS;

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_theme_shortcode_allowed_components', $allowed );
			if ( is_array( $filtered ) ) {
				$allowed = array_values( array_filter( $filtered, 'is_string' ) );
			}
		}

		return $allowed;
	}

	private function is_allowed_component( string $slug ): bool {
		return '' !== $slug && in_array( $slug, $this->get_allowed_components(), true );
	}

	/**
	 * Normalize shortcode attributes against defaults.
	 *
	 * @param array<string, mixed>|string $atts      Raw shortcode attributes.
	 * @param array<string, mixed>        $defaults  Default attribute map.
	 * @param string                      $shortcode Shortcode tag name.
	 * @return array<string, mixed>
	 */
	private function parse_atts( array|string $atts, array $defaults, string $shortcode ): array {
		$raw = is_array( $atts ) ? $atts : [];

		if ( function_exists( 'shortcode_atts' ) ) {
			return shortcode_atts( $defaults, $raw, $shortcode );
		}

		$merged = $defaults;
		foreach ( $defaults as $key => $default ) {
			if ( array_key_exists( $key, $raw ) ) {
				$merged[ $key ] = $raw[ $key ];
			}
		}

		return $merged;
	}

	private function render_inner_content( string $content ): string {
		$processed = function_exists( 'do_shortcode' ) ? do_shortcode( $content ) : $content;
		return function_exists( 'wp_kses_post' ) ? wp_kses_post( $processed ) : $processed;
	}
}
