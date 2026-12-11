<?php
/**
 * Neora Studio — Services Archive Component.
 *
 * Shared by `archive-service.php` and `taxonomy-service_category.php`.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$eyebrow     = (string) ( $neora_args['eyebrow'] ?? __( 'SERVICES & CAPABILITIES', 'neora-studio' ) );
$title       = (string) ( $neora_args['title'] ?? __( 'From first thought<br>to <em>the finer details.</em>', 'neora-studio' ) );
$copy        = (string) ( $neora_args['copy'] ?? __( 'Tailored digital engineering, visual identity systems, and ongoing technical stewardship built for longevity.', 'neora-studio' ) );
$active_term = sanitize_key( (string) ( $neora_args['active_term'] ?? '' ) );

$services_data = function_exists( 'neora_child_get_services' )
	? neora_child_get_services( 24, $active_term )
	: [ 'source' => 'defaults', 'items' => [] ];
$items         = $services_data['items'];
$archive_url   = function_exists( 'neora_child_get_services_archive_url' )
	? neora_child_get_services_archive_url()
	: home_url( '/services/' );

$terms = ( function_exists( 'taxonomy_exists' ) && taxonomy_exists( 'service_category' ) && function_exists( 'get_terms' ) )
	? get_terms(
		[
			'taxonomy'   => 'service_category',
			'hide_empty' => true,
		]
	)
	: [];
?>
<main id="primary" class="ns-home ns-subpage ns-page-services" tabindex="-1">
	<?php
	echo neora_theme_render_component(
		'child/page-hero',
		[
			'eyebrow'    => $eyebrow,
			'title'      => $title,
			'copy'       => $copy,
			'back_label' => '' !== $active_term ? __( 'All Services', 'neora-studio' ) : '',
			'back_href'  => '' !== $active_term ? $archive_url : '',
			'meta_label' => sprintf(
				/* translators: %d: service count. */
				__( '%02d SERVICES', 'neora-studio' ),
				count( $items )
			),
		]
	);
	?>

	<section class="ns-section ns-services-archive">
		<div class="ns-container">
			<?php if ( is_array( $terms ) && ! empty( $terms ) ) : ?>
				<nav class="ns-filter-bar" aria-label="<?php esc_attr_e( 'Filter services by category', 'neora-studio' ); ?>">
					<a class="ns-filter-btn<?php echo '' === $active_term ? ' is-active' : ''; ?>" href="<?php echo esc_url( $archive_url ); ?>">
						<?php esc_html_e( 'All Services', 'neora-studio' ); ?>
					</a>
					<?php foreach ( $terms as $term ) : ?>
						<?php
						if ( ! isset( $term->slug, $term->name ) ) {
							continue;
						}
						$term_link = get_term_link( $term );
						if ( ! is_string( $term_link ) ) {
							continue;
						}
						$is_current = ( $active_term === sanitize_key( (string) $term->slug ) );
						?>
						<a
							class="ns-filter-btn<?php echo $is_current ? ' is-active' : ''; ?>"
							href="<?php echo esc_url( $term_link ); ?>"
							<?php echo $is_current ? 'aria-current="page"' : ''; ?>
						>
							<?php echo esc_html( (string) $term->name ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>

			<?php if ( ! empty( $items ) ) : ?>
				<div class="ns-services-cards-grid">
					<?php foreach ( $items as $item ) : ?>
						<?php echo neora_theme_render_component( 'child/service-card', $item ); ?>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<div class="ns-empty-insights ns-glass-panel">
					<h2 class="ns-heading"><?php esc_html_e( 'No services found in this category.', 'neora-studio' ); ?></h2>
					<p class="ns-section-heading__copy"><?php esc_html_e( 'Explore all studio disciplines or reach out directly to discuss your scope.', 'neora-studio' ); ?></p>
					<a class="ns-button ns-button--dark" href="<?php echo esc_url( $archive_url ); ?>">
						<?php esc_html_e( 'View all services', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
					</a>
				</div>
			<?php endif; ?>
		</div>
	</section>

	<section class="ns-process ns-section">
		<div class="ns-container">
			<?php
			echo neora_theme_render_component(
				'child/section-heading',
				[
					'eyebrow' => __( 'HOW WE DELIVER', 'neora-studio' ),
					'title'   => __( 'A clear path.<br><em>Exceptional outcomes.</em>', 'neora-studio' ),
					'copy'    => __( 'Every engagement follows a transparent five-stage workflow from discovery through ongoing evolution.', 'neora-studio' ),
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
