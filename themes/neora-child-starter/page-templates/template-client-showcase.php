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
					'eyebrow'       => __( 'Child Starter Active', 'neora-child-starter' ),
					'title'         => __( 'Client-Owned Design System & Modular UI', 'neora-child-starter' ),
					'subtitle'      => __( 'Rendered via Neora Theme components with zero core overrides.', 'neora-child-starter' ),
					'primary_label' => __( 'Inspect Architecture', 'neora-child-starter' ),
					'primary_href'  => '#showcase-features',
				],
			],
			[
				'component' => 'sections/feature-grid',
				'props'     => [
					'title'    => __( 'Modular Capabilities', 'neora-child-starter' ),
					'subtitle' => __( 'Tokens, components, hybrid templates, and headless Core bridge.', 'neora-child-starter' ),
					'columns'  => 3,
					'items'    => [
						[
							'eyebrow'     => __( 'Tokens', 'neora-child-starter' ),
							'title'       => __( '4-Tier Design System', 'neora-child-starter' ),
							'description' => __( 'Primitive, semantic, component, and responsive overrides via JSON.', 'neora-child-starter' ),
						],
						[
							'eyebrow'     => __( 'Components', 'neora-child-starter' ),
							'title'       => __( 'Conditional Vite Assets', 'neora-child-starter' ),
							'description' => __( 'Interactive modal and tabs scripts enqueue only on render.', 'neora-child-starter' ),
						],
						[
							'eyebrow'     => __( 'Core', 'neora-child-starter' ),
							'title'       => __( 'Decoupled Auth & Account', 'neora-child-starter' ),
							'description' => __( 'Theme owns UI while WooCommerce native account stays intact.', 'neora-child-starter' ),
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
							'title'   => __( 'Ready for client delivery', 'neora-child-starter' ),
							'summary' => __( 'Duplicate neora-child-starter for each client website.', 'neora-child-starter' ),
							'cta'     => __( 'Open Demo Modal', 'neora-child-starter' ),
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
