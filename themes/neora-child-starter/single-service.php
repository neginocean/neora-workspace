<?php
/**
 * Neora Studio — Single Service Detail Template (`service`).
 *
 * Supports overview & detailed description, objectives, benefits, deliverables,
 * implementation stages, CoverImageHelper visuals, gallery, related work, and inquiry CTA.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$ns_services_url = function_exists( 'neora_child_get_services_archive_url' )
	? neora_child_get_services_archive_url()
	: home_url( '/services/' );
$ns_contact_url = function_exists( 'neora_child_get_page_url_by_template' )
	? neora_child_get_page_url_by_template( 'page-templates/template-neora-contact.php', '/contact/' )
	: home_url( '/contact/' );
?>
<main id="primary" class="ns-home ns-subpage ns-page-service-single" tabindex="-1">
	<?php
	while ( have_posts() ) :
		the_post();
		$ns_pid     = (int) get_the_ID();
		$ns_service = function_exists( 'neora_child_get_service_context' )
			? neora_child_get_service_context( $ns_pid )
			: [];

		$ns_eyebrow = ! empty( $ns_service['categories'][0]['name'] )
			? strtoupper( (string) $ns_service['categories'][0]['name'] )
			: __( 'SERVICE DETAIL', 'neora-studio' );

		$ns_meta_parts = array_filter(
			[
				(string) ( $ns_service['code'] ?? '' ),
				(string) ( $ns_service['price'] ?? '' ),
			]
		);

		echo neora_theme_render_component(
			'child/page-hero',
			[
				'eyebrow'    => $ns_eyebrow,
				'title'      => esc_html( (string) ( $ns_service['title'] ?? get_the_title() ) ),
				'copy'       => (string) ( $ns_service['summary'] ?? '' ),
				'back_label' => __( 'All Services', 'neora-studio' ),
				'back_href'  => $ns_services_url,
				'meta_label' => implode( ' · ', $ns_meta_parts ),
			]
		);

		$ns_cover_id  = (int) ( $ns_service['cover_id'] ?? 0 );
		$ns_image_url = (string) ( $ns_service['image_url'] ?? '' );
		$ns_cover_fit = (string) ( $ns_service['cover_fit'] ?? 'auto' );
		$ns_has_media = $ns_cover_id > 0 || '' !== $ns_image_url;

		$ns_specs = [];
		if ( ! empty( $ns_service['categories'][0]['name'] ) ) {
			$ns_specs[] = [
				'label' => __( 'DISCIPLINE', 'neora-studio' ),
				'value' => (string) $ns_service['categories'][0]['name'],
			];
		}
		if ( ! empty( $ns_service['code'] ) ) {
			$ns_specs[] = [
				'label' => __( 'SERVICE CODE', 'neora-studio' ),
				'value' => (string) $ns_service['code'],
			];
		}
		if ( ! empty( $ns_service['timeline'] ) ) {
			$ns_specs[] = [
				'label' => __( 'TIMELINE', 'neora-studio' ),
				'value' => (string) $ns_service['timeline'],
			];
		}
		if ( ! empty( $ns_service['price'] ) ) {
			$ns_specs[] = [
				'label' => __( 'STARTING INVESTMENT', 'neora-studio' ),
				'value' => (string) $ns_service['price'],
			];
		}

		$ns_inquiry_url = function_exists( 'add_query_arg' )
			? (string) add_query_arg( 'service', (string) ( $ns_service['title'] ?? get_the_title() ), $ns_contact_url )
			: $ns_contact_url;

		$ns_stages = ! empty( $ns_service['stages'] ) && is_array( $ns_service['stages'] )
			? $ns_service['stages']
			: [
				[
					'title' => __( 'Discover', 'neora-studio' ),
					'copy'  => __( 'We listen, ask better questions and get to the heart of what you need.', 'neora-studio' ),
				],
				[
					'title' => __( 'Define', 'neora-studio' ),
					'copy'  => __( 'We shape the strategy, direction and structure before the pixels.', 'neora-studio' ),
				],
				[
					'title' => __( 'Design', 'neora-studio' ),
					'copy'  => __( 'We turn the direction into a distinctive, intuitive experience.', 'neora-studio' ),
				],
				[
					'title' => __( 'Develop', 'neora-studio' ),
					'copy'  => __( 'We bring it to life with care, precision and performance in mind.', 'neora-studio' ),
				],
				[
					'title' => __( 'Evolve', 'neora-studio' ),
					'copy'  => __( 'We launch, learn and keep making the experience better.', 'neora-studio' ),
				],
			];

		$ns_other_services = [];
		if ( function_exists( 'neora_child_get_services' ) ) {
			$ns_all_srv = neora_child_get_services( 6 );
			if ( 'wp_cpt' === $ns_all_srv['source'] ) {
				$ns_other_services = array_slice(
					array_values(
						array_filter(
							$ns_all_srv['items'],
							static fn( array $item ): bool => (int) ( $item['post_id'] ?? 0 ) !== $ns_pid
						)
					),
					0,
					3
				);
			}
		}
		?>

		<section id="post-<?php the_ID(); ?>" <?php post_class( 'ns-section ns-service-single' ); ?>>
			<div class="ns-container">
				<?php if ( ! empty( $ns_specs ) ) : ?>
					<dl class="ns-project-specs">
						<?php foreach ( $ns_specs as $ns_spec ) : ?>
							<div class="ns-project-specs__cell">
								<dt><?php echo esc_html( $ns_spec['label'] ); ?></dt>
								<dd><?php echo esc_html( $ns_spec['value'] ); ?></dd>
							</div>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>

				<?php if ( $ns_has_media ) : ?>
					<div class="ns-project-showcase ns-service-showcase ns-media-fit ns-media-fit--<?php echo esc_attr( $ns_cover_fit ); ?>">
						<?php if ( $ns_cover_id > 0 && function_exists( 'wp_get_attachment_image' ) ) : ?>
							<?php
							echo wp_get_attachment_image(
								$ns_cover_id,
								'full',
								false,
								[
									'class'         => 'ns-project-showcase__img',
									'loading'       => 'eager',
									'fetchpriority' => 'high',
									'decoding'      => 'async',
									'sizes'         => '(max-width: 1180px) 94vw, 1120px',
									'alt'           => (string) ( $ns_service['title'] ?? get_the_title() ),
								]
							);
							?>
						<?php else : ?>
							<img class="ns-project-showcase__img" src="<?php echo esc_url( $ns_image_url ); ?>" alt="<?php echo esc_attr( (string) ( $ns_service['title'] ?? get_the_title() ) ); ?>" decoding="async" fetchpriority="high" />
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<div class="ns-project-story">
					<div class="ns-project-story__main">
						<?php if ( ! empty( $ns_service['has_content'] ) ) : ?>
							<div class="ns-story-block ns-editorial-body">
								<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'OVERVIEW & SCOPE', 'neora-studio' ); ?></p>
								<?php the_content(); ?>
							</div>
						<?php elseif ( ! empty( $ns_service['summary'] ) ) : ?>
							<div class="ns-story-block">
								<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'OVERVIEW', 'neora-studio' ); ?></p>
								<p class="ns-story-block__copy"><?php echo esc_html( (string) $ns_service['summary'] ); ?></p>
							</div>
						<?php endif; ?>

						<?php if ( ! empty( $ns_service['objectives'] ) || ! empty( $ns_service['benefits'] ) ) : ?>
							<div class="ns-story-block ns-service-pillars">
								<?php if ( ! empty( $ns_service['objectives'] ) ) : ?>
									<div class="ns-value-card ns-glass-panel">
										<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'OBJECTIVES', 'neora-studio' ); ?></p>
										<ul class="ns-structured-list">
											<?php foreach ( $ns_service['objectives'] as $ns_obj ) : ?>
												<li><?php echo esc_html( (string) $ns_obj ); ?></li>
											<?php endforeach; ?>
										</ul>
									</div>
								<?php endif; ?>

								<?php if ( ! empty( $ns_service['benefits'] ) ) : ?>
									<div class="ns-value-card ns-glass-panel">
										<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'BENEFITS', 'neora-studio' ); ?></p>
										<ul class="ns-structured-list">
											<?php foreach ( $ns_service['benefits'] as $ns_ben ) : ?>
												<li><?php echo esc_html( (string) $ns_ben ); ?></li>
											<?php endforeach; ?>
										</ul>
									</div>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<?php if ( ! empty( $ns_service['gallery_ids'] ) && function_exists( 'wp_get_attachment_image' ) ) : ?>
							<div class="ns-story-block">
								<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'VISUAL PREVIEW', 'neora-studio' ); ?></p>
								<div class="ns-project-gallery">
									<?php foreach ( $ns_service['gallery_ids'] as $ns_img_id ) : ?>
										<figure class="ns-project-gallery__item">
											<?php
											echo wp_get_attachment_image(
												(int) $ns_img_id,
												'large',
												false,
												[
													'class'    => 'ns-project-gallery__img',
													'loading'  => 'lazy',
													'decoding' => 'async',
													'sizes'    => '(max-width: 720px) 94vw, 480px',
												]
											);
											?>
										</figure>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endif; ?>
					</div>

					<aside class="ns-project-story__aside ns-glass-panel">
						<?php if ( ! empty( $ns_service['deliverables'] ) ) : ?>
							<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'KEY DELIVERABLES', 'neora-studio' ); ?></p>
							<ul class="ns-deliverables-list">
								<?php foreach ( $ns_service['deliverables'] as $ns_deliv ) : ?>
									<li><?php echo esc_html( (string) $ns_deliv ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>

						<?php if ( ! empty( $ns_service['categories'] ) ) : ?>
							<div class="ns-related-services">
								<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'CATEGORIES', 'neora-studio' ); ?></p>
								<ul class="ns-tag-list">
									<?php foreach ( $ns_service['categories'] as $ns_cat ) : ?>
										<li>
											<?php if ( ! empty( $ns_cat['url'] ) ) : ?>
												<a href="<?php echo esc_url( (string) $ns_cat['url'] ); ?>"><?php echo esc_html( (string) $ns_cat['name'] ); ?></a>
											<?php else : ?>
												<span><?php echo esc_html( (string) $ns_cat['name'] ); ?></span>
											<?php endif; ?>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>

						<a class="ns-button ns-button--dark ns-project-live-btn" href="<?php echo esc_url( $ns_inquiry_url ); ?>">
							<?php esc_html_e( 'Request this service', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
						</a>
					</aside>
				</div>
			</div>
		</section>

		<section class="ns-process ns-section ns-service-stages">
			<div class="ns-container">
				<?php
				echo neora_theme_render_component(
					'child/section-heading',
					[
						'eyebrow' => __( 'IMPLEMENTATION STAGES', 'neora-studio' ),
						'title'   => __( 'How we move<br><em>from brief to launch.</em>', 'neora-studio' ),
					]
				);
				?>
				<div class="ns-process-grid">
					<?php foreach ( $ns_stages as $ns_idx => $ns_stage ) : ?>
						<?php
						echo neora_theme_render_component(
							'child/process-step',
							[
								'number' => sprintf( '%02d', $ns_idx + 1 ),
								'title'  => (string) ( $ns_stage['title'] ?? '' ),
								'copy'   => (string) ( $ns_stage['copy'] ?? '' ),
							]
						);
						?>
					<?php endforeach; ?>
				</div>
			</div>
		</section>

		<?php if ( ! empty( $ns_service['related_projects'] ) ) : ?>
			<section class="ns-section ns-related-work">
				<div class="ns-container">
					<?php
					echo neora_theme_render_component(
						'child/section-heading',
						[
							'eyebrow' => __( 'RELATED WORK', 'neora-studio' ),
							'title'   => __( 'Projects shaped by this discipline.', 'neora-studio' ),
						]
					);
					?>
					<div class="ns-related-grid">
						<?php foreach ( $ns_service['related_projects'] as $ns_rel_proj ) : ?>
							<?php echo neora_theme_render_component( 'child/project-card', $ns_rel_proj ); ?>
						<?php endforeach; ?>
					</div>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( ! empty( $ns_other_services ) ) : ?>
			<section class="ns-section ns-services">
				<div class="ns-container">
					<?php
					echo neora_theme_render_component(
						'child/section-heading',
						[
							'eyebrow' => __( 'MORE SERVICES', 'neora-studio' ),
							'title'   => __( 'Explore related capabilities.', 'neora-studio' ),
						]
					);
					?>
					<div class="ns-services-cards-grid">
						<?php foreach ( $ns_other_services as $ns_srv_item ) : ?>
							<?php echo neora_theme_render_component( 'child/service-card', $ns_srv_item ); ?>
						<?php endforeach; ?>
					</div>
				</div>
			</section>
		<?php endif; ?>
	<?php endwhile; ?>

	<?php echo neora_theme_render_component( 'child/final-cta', [] ); ?>
</main>
<?php
get_footer();
