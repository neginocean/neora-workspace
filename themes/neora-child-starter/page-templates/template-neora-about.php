<?php
/**
 * Template Name: Neora Studio — About
 * Template Post Type: page
 *
 * Studio story, philosophy, values, and approach.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_has_page_copy = false;
$ns_page_title    = '';
$ns_page_excerpt  = '';
if ( have_posts() ) {
	the_post();
	$ns_raw          = (string) get_the_content();
	$ns_has_page_copy = '' !== trim( wp_strip_all_tags( $ns_raw ) );
	$ns_page_title   = (string) get_the_title();
	$ns_page_excerpt = has_excerpt() ? (string) get_the_excerpt() : '';
}
?>
<main id="primary" class="ns-home ns-subpage ns-page-about" tabindex="-1">
	<?php
	echo neora_theme_render_component(
		'child/page-hero',
		[
			'eyebrow'    => __( 'ABOUT THE STUDIO', 'neora-studio' ),
			'title'      => __( 'Independent design,<br><em>built to last.</em>', 'neora-studio' ),
			'copy'       => '' !== $ns_page_excerpt
				? $ns_page_excerpt
				: __( 'Neora Studio brings brand direction, digital product thinking, and clean front-end engineering together under one calm, focused roof.', 'neora-studio' ),
			'meta_label' => 'NEORA / STUDIO',
		]
	);
	?>

	<section class="ns-intro ns-section">
		<div class="ns-container ns-intro__grid">
			<div class="ns-intro__aside">
				<span class="ns-vertical-label"><?php esc_html_e( 'OUR STORY / 001', 'neora-studio' ); ?></span>
				<div class="ns-intro__symbol">N<span>.</span></div>
			</div>
			<div class="ns-intro__content">
				<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'SMALL STUDIO. CLEAR CONVICTION.', 'neora-studio' ); ?></p>
				<h2 class="ns-heading"><?php echo wp_kses( __( 'Good design gets attention.<br><em>Great experiences stay with you.</em>', 'neora-studio' ), [ 'em' => [], 'br' => [] ] ); ?></h2>
				<?php if ( $ns_has_page_copy ) : ?>
					<div class="ns-editorial-body">
						<?php the_content(); ?>
					</div>
				<?php else : ?>
					<p class="ns-intro__copy">
						<?php esc_html_e( 'We started Neora with a simple conviction: brands and websites work best when strategy, visual craft, and technology are shaped as one single conversation rather than handed across disconnected teams.', 'neora-studio' ); ?>
					</p>
					<p class="ns-intro__copy">
						<?php esc_html_e( 'Working closely with founders, creative directors, and growing teams, we take on a focused number of projects at a time so every interface, wordmark, and line of code receives deliberate care.', 'neora-studio' ); ?>
					</p>
				<?php endif; ?>
			</div>
		</div>
	</section>

	<section class="ns-philosophy ns-section">
		<div class="ns-container">
			<div class="ns-philosophy__head">
				<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'THE NEORA POINT OF VIEW', 'neora-studio' ); ?></p>
				<h2 class="ns-heading"><?php echo wp_kses( __( 'A little more thought.<br><em>A lot more meaning.</em>', 'neora-studio' ), [ 'em' => [], 'br' => [] ] ); ?></h2>
			</div>
			<div class="ns-feature-list">
				<?php echo neora_theme_render_component( 'child/feature-item', [ 'number' => '01', 'title' => __( 'Purposeful by nature', 'neora-studio' ), 'copy' => __( 'Every choice has a reason. We bring clarity to the complex and make every detail earn its place.', 'neora-studio' ) ] ); ?>
				<?php echo neora_theme_render_component( 'child/feature-item', [ 'number' => '02', 'title' => __( 'Precise by design', 'neora-studio' ), 'copy' => __( 'A beautiful idea deserves thoughtful execution. Design and technology move together, never in competition.', 'neora-studio' ) ] ); ?>
				<?php echo neora_theme_render_component( 'child/feature-item', [ 'number' => '03', 'title' => __( 'Ready to evolve', 'neora-studio' ), 'copy' => __( 'We build with the future in mind — flexible foundations, lasting systems and room for what comes next.', 'neora-studio' ) ] ); ?>
			</div>
		</div>
	</section>

	<section class="ns-section ns-values">
		<div class="ns-container">
			<?php
			echo neora_theme_render_component(
				'child/section-heading',
				[
					'eyebrow' => __( 'CORE VALUES & APPROACH', 'neora-studio' ),
					'title'   => __( 'Principles that guide<br><em>how we build.</em>', 'neora-studio' ),
					'copy'    => __( 'Four standards we hold across every identity system and digital platform we ship.', 'neora-studio' ),
				]
			);
			?>
			<div class="ns-values-grid">
				<article class="ns-value-card ns-glass-panel">
					<span class="ns-value-card__num">01</span>
					<h3><?php esc_html_e( 'Clarity before decoration', 'neora-studio' ); ?></h3>
					<p><?php esc_html_e( 'Before choosing gradients or motion, we refine hierarchy, messaging, and user journeys so visitors always know where they are.', 'neora-studio' ); ?></p>
				</article>
				<article class="ns-value-card ns-glass-panel">
					<span class="ns-value-card__num">02</span>
					<h3><?php esc_html_e( 'Bilingual & RTL craftsmanship', 'neora-studio' ); ?></h3>
					<p><?php esc_html_e( 'Both Persian RTL and English LTR layouts are treated as first-class design surfaces — never an afterthought.', 'neora-studio' ); ?></p>
				</article>
				<article class="ns-value-card ns-glass-panel">
					<span class="ns-value-card__num">03</span>
					<h3><?php esc_html_e( 'Lightweight engineering', 'neora-studio' ); ?></h3>
					<p><?php esc_html_e( 'Zero heavy page-builder bloat. We deliver semantic markup, token-driven CSS, and fast Vite-compiled assets.', 'neora-studio' ); ?></p>
				</article>
				<article class="ns-value-card ns-glass-panel">
					<span class="ns-value-card__num">04</span>
					<h3><?php esc_html_e( 'Direct collaboration', 'neora-studio' ); ?></h3>
					<p><?php esc_html_e( 'You work straight with the designers and engineers crafting your product — clear communication from first sketch to launch.', 'neora-studio' ); ?></p>
				</article>
			</div>
		</div>
	</section>

	<section class="ns-process ns-section">
		<div class="ns-container">
			<?php
			echo neora_theme_render_component(
				'child/section-heading',
				[
					'eyebrow' => __( 'HOW WE WORK', 'neora-studio' ),
					'title'   => __( 'Five calm steps<br><em>from idea to launch.</em>', 'neora-studio' ),
				]
			);
			?>
			<div class="ns-process-grid">
				<?php echo neora_theme_render_component( 'child/process-step', [ 'number' => '01', 'title' => __( 'Discover', 'neora-studio' ), 'copy' => __( 'We listen, ask better questions and get to the heart of what you need.', 'neora-studio' ) ] ); ?>
				<?php echo neora_theme_render_component( 'child/process-step', [ 'number' => '02', 'title' => __( 'Define', 'neora-studio' ), 'copy' => __( 'We shape the strategy, direction and structure before the pixels.', 'neora-studio' ) ] ); ?>
				<?php echo neora_theme_render_component( 'child/process-step', [ 'number' => '03', 'title' => __( 'Design', 'neora-studio' ), 'copy' => __( 'We turn the direction into a distinctive, intuitive experience.', 'neora-studio' ) ] ); ?>
				<?php echo neora_theme_render_component( 'child/process-step', [ 'number' => '04', 'title' => __( 'Develop', 'neora-studio' ), 'copy' => __( 'We bring it to life with care, precision and performance in mind.', 'neora-studio' ) ] ); ?>
				<?php echo neora_theme_render_component( 'child/process-step', [ 'number' => '05', 'title' => __( 'Evolve', 'neora-studio' ), 'copy' => __( 'We launch, learn and keep making the experience better.', 'neora-studio' ) ] ); ?>
			</div>
		</div>
	</section>

	<?php echo neora_theme_render_component( 'child/final-cta', [] ); ?>
</main>
<?php
get_footer();
