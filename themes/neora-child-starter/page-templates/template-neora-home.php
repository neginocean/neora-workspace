<?php
/**
 * Template Name: Neora Studio — Home
 * Template Post Type: page
 *
 * The Neora Studio homepage, wired to Neora Core Services & Portfolio CPTs
 * with CoverImageHelper imagery, trust & process sections, and bilingual copy.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_about_url = function_exists( 'neora_child_get_page_url_by_template' )
	? neora_child_get_page_url_by_template( 'page-templates/template-neora-about.php', '/about/' )
	: home_url( '/about/' );

$ns_portfolio_url = function_exists( 'neora_child_get_portfolio_archive_url' )
	? neora_child_get_portfolio_archive_url()
	: home_url( '/portfolio/' );

$ns_services_url = function_exists( 'neora_child_get_services_archive_url' )
	? neora_child_get_services_archive_url()
	: home_url( '/services/' );

$ns_portfolio = function_exists( 'neora_child_get_portfolio_items' )
	? neora_child_get_portfolio_items( 4 )
	: [ 'source' => 'studies', 'items' => [] ];
$ns_projects  = $ns_portfolio['items'];
$ns_p_source  = $ns_portfolio['source'];

$ns_services_data = function_exists( 'neora_child_get_services' )
	? neora_child_get_services( 6 )
	: [ 'source' => 'defaults', 'items' => [] ];
$ns_services      = $ns_services_data['items'];
$ns_s_source      = $ns_services_data['source'];

$ns_home_portfolio_has_cpt = ( 'wp_cpt' === $ns_p_source && count( $ns_projects ) > 3 );
?>
<main id="primary" class="ns-home" tabindex="-1">
	<?php echo neora_theme_render_component( 'child/home-hero', [] ); ?>

	<section class="ns-section ns-work" id="work">
		<div class="ns-container">
			<div class="ns-section-head-row">
				<?php
				echo neora_theme_render_component(
					'child/section-heading',
					[
						'eyebrow' => __( 'A FEW THINGS WE DO', 'neora-studio' ),
						'title'   => __( 'Selected work.', 'neora-studio' ),
						'copy'    => __( 'A collection of digital experiences and visual identities, made with clarity, character and care.', 'neora-studio' ),
					]
				);
				?>
				<a class="ns-text-link ns-section-more" href="<?php echo esc_url( $ns_portfolio_url ); ?>">
					<?php esc_html_e( 'Explore all work', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
				</a>
			</div>

			<div class="ns-project-grid<?php echo $ns_home_portfolio_has_cpt ? ' ns-project-grid--balanced' : ''; ?>">
				<?php foreach ( $ns_projects as $ns_project ) : ?>
					<?php echo neora_theme_render_component( 'child/project-card', $ns_project ); ?>
				<?php endforeach; ?>
			</div>

			<?php if ( 'studies' === $ns_p_source ) : ?>
				<p class="ns-work-note">
					<?php esc_html_e( 'A glimpse into the kind of work we love to create.', 'neora-studio' ); ?>
					<span><?php esc_html_e( 'More stories coming soon.', 'neora-studio' ); ?></span>
				</p>
			<?php endif; ?>
		</div>
	</section>

	<section class="ns-intro ns-section">
		<div class="ns-container ns-intro__grid">
			<div class="ns-intro__aside">
				<span class="ns-vertical-label"><?php esc_html_e( 'THE STUDIO / 001', 'neora-studio' ); ?></span>
				<div class="ns-intro__symbol">N<span>.</span></div>
			</div>
			<div class="ns-intro__content">
				<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'SMALL STUDIO. BIG PICTURE.', 'neora-studio' ); ?></p>
				<h2 class="ns-heading"><?php echo wp_kses( __( 'Good design gets attention.<br><em>Great experiences stay with you.</em>', 'neora-studio' ), [ 'em' => [], 'br' => [] ] ); ?></h2>
				<p class="ns-intro__copy">
					<?php esc_html_e( 'Neora is an independent creative studio bringing brand thinking, digital design and development together. We create thoughtful identities and websites that feel unmistakably yours — beautiful on the surface, considered all the way through.', 'neora-studio' ); ?>
				</p>
				<a class="ns-text-link" href="<?php echo esc_url( $ns_about_url ); ?>">
					<?php esc_html_e( 'A little more about us', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
				</a>
			</div>
		</div>
	</section>

	<section class="ns-section ns-services" id="services">
		<div class="ns-container">
			<div class="ns-section-head-row">
				<?php
				echo neora_theme_render_component(
					'child/section-heading',
					[
						'eyebrow' => __( 'WHAT WE BRING TO THE TABLE', 'neora-studio' ),
						'title'   => __( 'From first thought<br>to <em>the finer details.</em>', 'neora-studio' ),
						'copy'    => __( 'One connected team for the way your brand looks, feels and works.', 'neora-studio' ),
					]
				);
				?>
				<a class="ns-text-link ns-section-more" href="<?php echo esc_url( $ns_services_url ); ?>">
					<?php esc_html_e( 'All services', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
				</a>
			</div>

			<div class="<?php echo 'wp_cpt' === $ns_s_source ? 'ns-services-cards-grid' : 'ns-services-grid'; ?>">
				<?php foreach ( $ns_services as $ns_service ) : ?>
					<?php echo neora_theme_render_component( 'child/service-card', $ns_service ); ?>
				<?php endforeach; ?>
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

			<div class="ns-trust-grid" aria-label="<?php esc_attr_e( 'Studio engineering and collaboration standards', 'neora-studio' ); ?>">
				<article class="ns-trust-card ns-glass-panel">
					<span class="ns-trust-card__num">A / 01</span>
					<h3><?php esc_html_e( 'Bilingual RTL & LTR architecture', 'neora-studio' ); ?></h3>
					<p><?php esc_html_e( 'Every component, navigation drawer, and typography rule is engineered natively for Persian and English.', 'neora-studio' ); ?></p>
				</article>
				<article class="ns-trust-card ns-glass-panel">
					<span class="ns-trust-card__num">A / 02</span>
					<h3><?php esc_html_e( 'Clean, maintainable WordPress code', 'neora-studio' ); ?></h3>
					<p><?php esc_html_e( 'Modular design tokens and lightweight templates free of bloated third-party page builders.', 'neora-studio' ); ?></p>
				</article>
				<article class="ns-trust-card ns-glass-panel">
					<span class="ns-trust-card__num">A / 03</span>
					<h3><?php esc_html_e( 'Direct senior collaboration', 'neora-studio' ); ?></h3>
					<p><?php esc_html_e( 'You collaborate directly with the designers and engineers building your product from discovery to launch.', 'neora-studio' ); ?></p>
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
					'eyebrow' => __( 'HOW WE GET THERE', 'neora-studio' ),
					'title'   => __( 'A clear path.<br><em>Exceptional outcomes.</em>', 'neora-studio' ),
					'copy'    => __( 'A collaborative process that keeps the big picture in focus and the details under control.', 'neora-studio' ),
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
