<?php
/**
 * Template Name: Neora Client Showcase
 *
 * Complete child-theme composition demonstrating custom design tokens,
 * built-in parent sections, custom child components, tabs, and modal triggers.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="primary" class="neora-main" tabindex="-1">
	<?php
	neora_theme_render_sections(
		[
			[
				'component' => 'sections/hero',
				'props'     => [
					'eyebrow'       => __( 'Child Starter Active', 'neora-studio' ),
					'title'         => __( 'Client-Owned Design System & Modular UI', 'neora-studio' ),
					'subtitle'      => __( 'Rendered via Neora Theme components with zero core overrides.', 'neora-studio' ),
					'primary_label' => __( 'Inspect Architecture', 'neora-studio' ),
					'primary_href'  => '#showcase-features',
				],
			],
			[
				'component' => 'sections/feature-grid',
				'props'     => [
					'title'    => __( 'Modular Capabilities', 'neora-studio' ),
					'subtitle' => __( 'Tokens, components, hybrid templates, and headless Core bridge.', 'neora-studio' ),
					'columns'  => 3,
					'items'    => [
						[
							'eyebrow'     => __( 'Tokens', 'neora-studio' ),
							'title'       => __( '4-Tier Design System', 'neora-studio' ),
							'description' => __( 'Primitive, semantic, component, and responsive overrides via JSON.', 'neora-studio' ),
						],
						[
							'eyebrow'     => __( 'Components', 'neora-studio' ),
							'title'       => __( 'Conditional Vite Assets', 'neora-studio' ),
							'description' => __( 'Interactive modal and tabs scripts enqueue only on render.', 'neora-studio' ),
						],
						[
							'eyebrow'     => __( 'Core', 'neora-studio' ),
							'title'       => __( 'Decoupled Auth & Account', 'neora-studio' ),
							'description' => __( 'Theme owns UI while WooCommerce native account stays intact.', 'neora-studio' ),
						],
					],
				],
			],
			[
				'component' => 'layouts/container',
				'props'     => [
					'tag'  => 'section',
					'html' => neora_theme_render_component(
						'child/cta-banner',
						[
							'title'   => __( 'Ready for client delivery', 'neora-studio' ),
							'summary' => __( 'Duplicate neora-studio for each client website.', 'neora-studio' ),
							'cta'     => __( 'Open Demo Modal', 'neora-studio' ),
							'href'    => '#showcase-modal',
						]
					),
				],
			],
		],
		'client-showcase',
		true
	);
	?>
</main>
<?php
get_footer();
