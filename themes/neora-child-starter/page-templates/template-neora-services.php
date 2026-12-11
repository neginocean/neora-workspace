<?php
/**
 * Template Name: Neora Studio — Services
 * Template Post Type: page
 *
 * Detailed service categories and individual capabilities.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_has_page_copy = false;
$ns_page_excerpt  = '';
if ( have_posts() ) {
	the_post();
	$ns_raw           = (string) get_the_content();
	$ns_has_page_copy = '' !== trim( wp_strip_all_tags( $ns_raw ) );
	$ns_page_excerpt  = has_excerpt() ? (string) get_the_excerpt() : '';
}
?>
<main id="primary" class="ns-home ns-subpage ns-page-services" tabindex="-1">
	<?php
	echo neora_theme_render_component(
		'child/page-hero',
		[
			'eyebrow'    => __( 'SERVICES & CAPABILITIES', 'neora-studio' ),
			'title'      => __( 'From first thought<br>to <em>the finer details.</em>', 'neora-studio' ),
			'copy'       => '' !== $ns_page_excerpt
				? $ns_page_excerpt
				: __( 'Three interconnected disciplines designed to shape how your brand looks, reads, and performs across every touchpoint.', 'neora-studio' ),
			'meta_label' => __( '03 DISCIPLINES', 'neora-studio' ),
		]
	);
	?>

	<section class="ns-section ns-services-overview">
		<div class="ns-container">
			<div class="ns-services-grid">
				<?php
				echo neora_theme_render_component(
					'child/service-card',
					[
						'number' => '01',
						'title'  => __( 'Digital experiences', 'neora-studio' ),
						'copy'   => __( 'Distinctive websites built around your people, your purpose and your next chapter.', 'neora-studio' ),
						'items'  => [
							__( 'Custom website design & development', 'neora-studio' ),
							__( 'E-commerce experiences', 'neora-studio' ),
							__( 'Educational platforms & LMS', 'neora-studio' ),
							__( 'UI/UX design & redesign', 'neora-studio' ),
						],
					]
				);
				echo neora_theme_render_component(
					'child/service-card',
					[
						'number' => '02',
						'title'  => __( 'Brand identity', 'neora-studio' ),
						'copy'   => __( 'A visual language with a point of view — consistent, memorable and made to last.', 'neora-studio' ),
						'items'  => [
							__( 'Logo & visual identity', 'neora-studio' ),
							__( 'Art direction & brand systems', 'neora-studio' ),
							__( 'Packaging, labels & stationery', 'neora-studio' ),
							__( 'Print & editorial design', 'neora-studio' ),
						],
					]
				);
				echo neora_theme_render_component(
					'child/service-card',
					[
						'number' => '03',
						'title'  => __( 'Ongoing growth', 'neora-studio' ),
						'copy'   => __( 'A good launch is a beginning. We stay close and help your digital presence evolve.', 'neora-studio' ),
						'items'  => [
							__( 'Website care & maintenance', 'neora-studio' ),
							__( 'Performance optimization', 'neora-studio' ),
							__( 'Continuous improvements', 'neora-studio' ),
							__( 'Technical support', 'neora-studio' ),
						],
					]
				);
				?>
			</div>

			<nav class="ns-jump-links" aria-label="<?php esc_attr_e( 'Service disciplines', 'neora-studio' ); ?>">
				<a class="ns-text-link" href="#service-digital"><?php esc_html_e( '01 Digital Experiences', 'neora-studio' ); ?> <span aria-hidden="true">↓</span></a>
				<a class="ns-text-link" href="#service-brand"><?php esc_html_e( '02 Brand Identity', 'neora-studio' ); ?> <span aria-hidden="true">↓</span></a>
				<a class="ns-text-link" href="#service-growth"><?php esc_html_e( '03 Ongoing Growth', 'neora-studio' ); ?> <span aria-hidden="true">↓</span></a>
			</nav>
		</div>
	</section>

	<?php if ( $ns_has_page_copy ) : ?>
		<section class="ns-section ns-section--compact">
			<div class="ns-container ns-editorial-body">
				<?php the_content(); ?>
			</div>
		</section>
	<?php endif; ?>

	<div class="ns-service-details-stack">
		<?php
		echo neora_theme_render_component(
			'child/service-detail',
			[
				'id'      => 'service-digital',
				'number'  => '01',
				'eyebrow' => __( 'DIGITAL EXPERIENCES', 'neora-studio' ),
				'title'   => __( 'Websites & <em>digital products.</em>', 'neora-studio' ),
				'summary' => __( 'Custom-engineered digital spaces crafted for speed, readability, and effortless content management in WordPress.', 'neora-studio' ),
				'items'   => [
					[
						'title'        => __( 'Custom Websites & Flagships', 'neora-studio' ),
						'copy'         => __( 'Tailored WordPress themes built on modular design tokens — never bloated off-the-shelf page builders.', 'neora-studio' ),
						'deliverables' => [ __( 'Information architecture', 'neora-studio' ), __( 'Custom child theme', 'neora-studio' ), __( 'LTR & RTL support', 'neora-studio' ) ],
					],
					[
						'title'        => __( 'E-commerce Experiences', 'neora-studio' ),
						'copy'         => __( 'Thoughtful WooCommerce storefronts balancing editorial storytelling with friction-free checkout and account flows.', 'neora-studio' ),
						'deliverables' => [ __( 'Product presentation', 'neora-studio' ), __( 'Filterable catalogs', 'neora-studio' ), __( 'Checkout clarity', 'neora-studio' ) ],
					],
					[
						'title'        => __( 'Educational Platforms & LMS', 'neora-studio' ),
						'copy'         => __( 'Calm learning portals for academies, studios, and membership communities with structured course progression.', 'neora-studio' ),
						'deliverables' => [ __( 'Student dashboard', 'neora-studio' ), __( 'Lesson hierarchy', 'neora-studio' ), __( 'Member authentication', 'neora-studio' ) ],
					],
					[
						'title'        => __( 'UI/UX Design & Redesign', 'neora-studio' ),
						'copy'         => __( 'Deep UX audits and systematic interface redesigns turning complex workflows into intuitive user journeys.', 'neora-studio' ),
						'deliverables' => [ __( 'UX audit', 'neora-studio' ), __( 'Interactive prototypes', 'neora-studio' ), __( 'Design token library', 'neora-studio' ) ],
					],
				],
			]
		);

		echo neora_theme_render_component(
			'child/service-detail',
			[
				'id'      => 'service-brand',
				'number'  => '02',
				'eyebrow' => __( 'BRAND IDENTITY', 'neora-studio' ),
				'title'   => __( 'Systems with a <em>distinct point of view.</em>', 'neora-studio' ),
				'summary' => __( 'Cohesive visual identities designed to translate seamlessly between screens, packaging, and printed artifacts.', 'neora-studio' ),
				'items'   => [
					[
						'title'        => __( 'Logo & Core Visual Identity', 'neora-studio' ),
						'copy'         => __( 'Distinctive marks, color palettes, and bilingual typography systems anchored in your positioning.', 'neora-studio' ),
						'deliverables' => [ __( 'Primary & secondary marks', 'neora-studio' ), __( 'Color & type rules', 'neora-studio' ), __( 'Brand guideline book', 'neora-studio' ) ],
					],
					[
						'title'        => __( 'Art Direction & Campaign Systems', 'neora-studio' ),
						'copy'         => __( 'Coordinated visual language across photography guidance, launch assets, and digital social kits.', 'neora-studio' ),
						'deliverables' => [ __( 'Creative direction', 'neora-studio' ), __( 'Social templates', 'neora-studio' ), __( 'Motion principles', 'neora-studio' ) ],
					],
					[
						'title'        => __( 'Packaging, Labels & Stationery', 'neora-studio' ),
						'copy'         => __( 'Tactile print systems crafted with attention to proportion, material finish, and shelf presence.', 'neora-studio' ),
						'deliverables' => [ __( 'Structural dielines', 'neora-studio' ), __( 'Label typography', 'neora-studio' ), __( 'Print-ready production files', 'neora-studio' ) ],
					],
				],
			]
		);

		echo neora_theme_render_component(
			'child/service-detail',
			[
				'id'      => 'service-growth',
				'number'  => '03',
				'eyebrow' => __( 'ONGOING GROWTH', 'neora-studio' ),
				'title'   => __( 'Stewardship beyond <em>launch day.</em>', 'neora-studio' ),
				'summary' => __( 'Continuous care, speed refinement, and iterative improvements that keep your platform fast and dependable.', 'neora-studio' ),
				'items'   => [
					[
						'title'        => __( 'Website Care & Maintenance', 'neora-studio' ),
						'copy'         => __( 'Proactive WordPress core, plugin, and theme compatibility updates with reliable off-site backup discipline.', 'neora-studio' ),
						'deliverables' => [ __( 'Safe updates', 'neora-studio' ), __( 'Security hardening', 'neora-studio' ), __( 'Uptime monitoring', 'neora-studio' ) ],
					],
					[
						'title'        => __( 'Performance & SEO Optimization', 'neora-studio' ),
						'copy'         => __( 'Asset bundling, Core Web Vitals tuning, semantic structure, and clean schema practices for organic discovery.', 'neora-studio' ),
						'deliverables' => [ __( 'Asset optimization', 'neora-studio' ), __( 'Core Web Vitals audit', 'neora-studio' ), __( 'Technical SEO hygiene', 'neora-studio' ) ],
					],
					[
						'title'        => __( 'Continuous Feature Evolution', 'neora-studio' ),
						'copy'         => __( 'Dedicated design and engineering capacity as your business launches new products, campaigns, or portals.', 'neora-studio' ),
						'deliverables' => [ __( 'New landing sections', 'neora-studio' ), __( 'Component extensions', 'neora-studio' ), __( 'Priority support', 'neora-studio' ) ],
					],
				],
			]
		);
		?>
	</div>

	<?php echo neora_theme_render_component( 'child/final-cta', [] ); ?>
</main>
<?php
get_footer();
