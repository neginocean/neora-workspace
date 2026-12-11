<?php
/**
 * Template Name: Neora Studio — Project Details
 * Template Post Type: page
 *
 * Reusable case-study page template supporting WordPress Page Content,
 * Featured Image, optional metadata fields, and `?study=` direction studies.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_post_id = 0;
if ( have_posts() ) {
	the_post();
	$ns_post_id = (int) get_the_ID();
}

$ns_project        = neora_child_get_project_context( $ns_post_id );
$ns_portfolio_url  = neora_child_get_page_url_by_template( 'page-templates/template-neora-portfolio.php', '/portfolio/' );
$ns_all_portfolio  = neora_child_get_portfolio_items()['items'];
$ns_related        = array_values(
	array_filter(
		$ns_all_portfolio,
		static function ( array $item ) use ( $ns_project ): bool {
			if ( '' !== $ns_project['slug'] && isset( $item['slug'] ) ) {
				return $item['slug'] !== $ns_project['slug'];
			}
			return true;
		}
	)
);
$ns_related = array_slice( $ns_related, 0, 2 );
?>
<main id="primary" class="ns-home ns-subpage ns-page-project" tabindex="-1">
	<?php
	echo neora_theme_render_component(
		'child/page-hero',
		[
			'eyebrow'    => sprintf(
				/* translators: %s: case study number. */
				__( '%s / CASE STUDY', 'neora-studio' ),
				(string) $ns_project['number']
			),
			'title'      => esc_html( (string) $ns_project['title'] ),
			'copy'       => (string) $ns_project['subtitle'],
			'back_label' => __( 'All Work', 'neora-studio' ),
			'back_href'  => $ns_portfolio_url,
			'meta_label' => (string) $ns_project['year'],
		]
	);
	?>

	<section class="ns-section ns-project-details">
		<div class="ns-container">
			<dl class="ns-project-specs">
				<div class="ns-project-specs__cell">
					<dt><?php esc_html_e( 'CONTEXT', 'neora-studio' ); ?></dt>
					<dd><?php echo esc_html( (string) $ns_project['client'] ); ?></dd>
				</div>
				<div class="ns-project-specs__cell">
					<dt><?php esc_html_e( 'DISCIPLINE', 'neora-studio' ); ?></dt>
					<dd><?php echo esc_html( (string) $ns_project['sector'] ); ?></dd>
				</div>
				<div class="ns-project-specs__cell">
					<dt><?php esc_html_e( 'SCOPE', 'neora-studio' ); ?></dt>
					<dd><?php echo esc_html( (string) $ns_project['scope'] ); ?></dd>
				</div>
				<div class="ns-project-specs__cell">
					<dt><?php esc_html_e( 'YEAR', 'neora-studio' ); ?></dt>
					<dd><?php echo esc_html( (string) $ns_project['year'] ); ?></dd>
				</div>
			</dl>

			<div class="ns-project-showcase ns-project__visual ns-project__visual--<?php echo esc_attr( sanitize_html_class( (string) $ns_project['visual'] ) ); ?>">
				<?php if ( '' !== $ns_project['image_url'] ) : ?>
					<img class="ns-project-showcase__img" src="<?php echo esc_url( (string) $ns_project['image_url'] ); ?>" alt="<?php echo esc_attr( (string) $ns_project['title'] ); ?>" />
				<?php else : ?>
					<div class="ns-project-art" aria-hidden="true">
						<?php if ( 'atelier' === $ns_project['visual'] ) : ?>
							<div class="ns-art-atelier"><span>ATELIER</span><i></i><b>Objects<br>of meaning.</b></div>
						<?php elseif ( 'commerce' === $ns_project['visual'] ) : ?>
							<div class="ns-art-commerce"><span>FORM / FUNCTION</span><b>Less,<br>but better.</b><i></i><small>COLLECTION 01&nbsp; ↗</small></div>
						<?php else : ?>
							<div class="ns-art-aurora"><i></i><b>Beyond<br>the ordinary.</b><span>AN IMMERSIVE DIGITAL WORLD</span></div>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="ns-project-story">
				<div class="ns-project-story__main">
					<?php if ( 'post' === $ns_project['mode'] && ! empty( $ns_project['has_content'] ) ) : ?>
						<div class="ns-editorial-body">
							<?php the_content(); ?>
						</div>
					<?php else : ?>
						<?php if ( '' !== $ns_project['challenge'] ) : ?>
							<div class="ns-story-block">
								<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( '01 / THE CHALLENGE', 'neora-studio' ); ?></p>
								<h2 class="ns-heading"><?php esc_html_e( 'Framing the problem.', 'neora-studio' ); ?></h2>
								<p class="ns-story-block__copy"><?php echo esc_html( (string) $ns_project['challenge'] ); ?></p>
							</div>
						<?php endif; ?>

						<?php if ( '' !== $ns_project['solution'] ) : ?>
							<div class="ns-story-block">
								<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( '02 / APPROACH & CRAFT', 'neora-studio' ); ?></p>
								<h2 class="ns-heading"><?php esc_html_e( 'Designing the system.', 'neora-studio' ); ?></h2>
								<p class="ns-story-block__copy"><?php echo esc_html( (string) $ns_project['solution'] ); ?></p>
							</div>
						<?php endif; ?>
					<?php endif; ?>
				</div>

				<aside class="ns-project-story__aside ns-glass-panel">
					<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'DELIVERABLES', 'neora-studio' ); ?></p>
					<?php if ( ! empty( $ns_project['deliverables'] ) ) : ?>
						<ul class="ns-deliverables-list">
							<?php foreach ( $ns_project['deliverables'] as $ns_deliv ) : ?>
								<li><?php echo esc_html( (string) $ns_deliv ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( '' !== $ns_project['live_url'] ) : ?>
						<a class="ns-button ns-button--dark ns-project-live-btn" href="<?php echo esc_url( (string) $ns_project['live_url'] ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Visit live project', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
						</a>
					<?php else : ?>
						<a class="ns-button ns-button--dark ns-project-live-btn" href="<?php echo esc_url( neora_child_get_page_url_by_template( 'page-templates/template-neora-contact.php', '/contact/' ) ); ?>">
							<?php esc_html_e( 'Discuss a similar project', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
						</a>
					<?php endif; ?>
				</aside>
			</div>
		</div>
	</section>

	<?php if ( ! empty( $ns_related ) ) : ?>
		<section class="ns-section ns-related-work">
			<div class="ns-container">
				<?php
				echo neora_theme_render_component(
					'child/section-heading',
					[
						'eyebrow' => __( 'CONTINUE EXPLORING', 'neora-studio' ),
						'title'   => __( 'More selected work.', 'neora-studio' ),
					]
				);
				?>
				<div class="ns-related-grid">
					<?php foreach ( $ns_related as $ns_item ) : ?>
						<?php
						echo neora_theme_render_component(
							'child/project-card',
							[
								'number'    => (string) ( $ns_item['number'] ?? '01' ),
								'title'     => (string) ( $ns_item['title'] ?? '' ),
								'category'  => (string) ( $ns_item['category'] ?? '' ),
								'visual'    => (string) ( $ns_item['visual'] ?? 'aurora' ),
								'image_url' => (string) ( $ns_item['image_url'] ?? '' ),
								'href'      => (string) ( $ns_item['href'] ?? '#' ),
							]
						);
						?>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<?php echo neora_theme_render_component( 'child/final-cta', [] ); ?>
</main>
<?php
get_footer();
