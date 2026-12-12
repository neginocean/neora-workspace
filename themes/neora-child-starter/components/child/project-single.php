<?php
/**
 * Neora Studio — Single Portfolio Project & Case Study Component.
 *
 * Shared by `single-neora_portfolio.php` and `page-templates/template-neora-project.php`.
 * Displays real WordPress post content, Core portfolio metadata, CoverImageHelper visual,
 * challenges, strategy/solution, outcomes, gallery, related services, and related projects
 * without inventing unsupported client claims.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$post_id      = (int) ( $neora_args['post_id'] ?? 0 );
$content_html = (string) ( $neora_args['content_html'] ?? '' );

$project = function_exists( 'neora_child_get_project_context' )
	? neora_child_get_project_context( $post_id )
	: [];

$portfolio_url = function_exists( 'neora_child_get_portfolio_archive_url' )
	? neora_child_get_portfolio_archive_url()
	: home_url( '/portfolio/' );
$contact_url = function_exists( 'neora_child_get_page_url_by_template' )
	? neora_child_get_page_url_by_template( 'page-templates/template-neora-contact.php', '/contact/' )
	: home_url( '/contact/' );

$all_portfolio = function_exists( 'neora_child_get_portfolio_items' )
	? neora_child_get_portfolio_items( 12 )['items']
	: [];

$related = array_values(
	array_filter(
		$all_portfolio,
		static function ( array $item ) use ( $project ): bool {
			if ( ! empty( $project['slug'] ) && isset( $item['slug'] ) ) {
				return $item['slug'] !== $project['slug'];
			}
			if ( ! empty( $project['post_id'] ) && ! empty( $item['post_id'] ) ) {
				return (int) $item['post_id'] !== (int) $project['post_id'];
			}
			return true;
		}
	)
);
$related = array_slice( $related, 0, 2 );

$cover_id  = (int) ( $project['cover_id'] ?? 0 );
$image_url = (string) ( $project['image_url'] ?? '' );
$cover_fit = (string) ( $project['cover_fit'] ?? 'auto' );
$is_study  = ! empty( $project['is_study'] );
$has_media = $cover_id > 0 || '' !== $image_url;

$specs = [];
if ( ! empty( $project['client'] ) ) {
	$specs[] = [
		'label' => $is_study ? __( 'CONTEXT', 'neora-studio' ) : __( 'CLIENT', 'neora-studio' ),
		'value' => (string) $project['client'],
	];
}
if ( ! empty( $project['sector'] ) ) {
	$specs[] = [
		'label' => __( 'DISCIPLINE', 'neora-studio' ),
		'value' => (string) $project['sector'],
	];
}
if ( ! empty( $project['scope'] ) ) {
	$specs[] = [
		'label' => __( 'SCOPE', 'neora-studio' ),
		'value' => (string) $project['scope'],
	];
}
if ( ! empty( $project['year'] ) ) {
	$specs[] = [
		'label' => __( 'YEAR', 'neora-studio' ),
		'value' => (string) $project['year'],
	];
}

$eyebrow = ! empty( $project['categories'][0]['name'] )
	? strtoupper( (string) $project['categories'][0]['name'] )
	: sprintf(
		/* translators: %s: case study number. */
		__( '%s / CASE STUDY', 'neora-studio' ),
		(string) ( $project['number'] ?? '01' )
	);

$visual_classes = [
	'ns-project-showcase',
	'ns-project__visual',
	'ns-project__visual--' . sanitize_html_class( (string) ( $project['visual'] ?? 'aurora' ) ),
];
if ( $has_media ) {
	$visual_classes[] = 'ns-media-fit';
	$visual_classes[] = 'ns-media-fit--' . ( in_array( $cover_fit, [ 'auto', 'cover', 'contain' ], true ) ? $cover_fit : 'auto' );
}
?>
<main id="primary" class="ns-home ns-subpage ns-page-project" tabindex="-1">
	<?php
	echo neora_theme_render_component(
		'child/page-hero',
		[
			'eyebrow'    => $eyebrow,
			'title'      => esc_html( (string) ( $project['title'] ?? '' ) ),
			'copy'       => (string) ( $project['subtitle'] ?? '' ),
			'back_label' => __( 'All Work', 'neora-studio' ),
			'back_href'  => $portfolio_url,
			'meta_label' => (string) ( $project['year'] ?? '' ),
		]
	);
	?>

	<section class="ns-section ns-project-details">
		<div class="ns-container">
			<?php if ( ! empty( $specs ) ) : ?>
				<dl class="ns-project-specs">
					<?php foreach ( $specs as $spec ) : ?>
						<div class="ns-project-specs__cell">
							<dt><?php echo esc_html( $spec['label'] ); ?></dt>
							<dd><?php echo esc_html( $spec['value'] ); ?></dd>
						</div>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>

			<?php if ( $has_media || $is_study ) : ?>
				<div class="<?php echo esc_attr( implode( ' ', $visual_classes ) ); ?>">
					<?php if ( $cover_id > 0 && function_exists( 'wp_get_attachment_image' ) ) : ?>
						<?php
						echo wp_get_attachment_image(
							$cover_id,
							'full',
							false,
							[
								'class'         => 'ns-project-showcase__img',
								'loading'       => 'eager',
								'fetchpriority' => 'high',
								'decoding'      => 'async',
								'sizes'         => '(max-width: 1180px) 94vw, 1120px',
								'alt'           => (string) ( $project['title'] ?? '' ),
							]
						);
						?>
					<?php elseif ( '' !== $image_url ) : ?>
						<img class="ns-project-showcase__img" src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( (string) ( $project['title'] ?? '' ) ); ?>" decoding="async" fetchpriority="high" />
					<?php elseif ( $is_study ) : ?>
						<div class="ns-project-art" aria-hidden="true">
							<?php if ( 'atelier' === ( $project['visual'] ?? '' ) ) : ?>
								<div class="ns-art-atelier"><span><?php esc_html_e( 'ATELIER', 'neora-studio' ); ?></span><i></i><b><?php echo wp_kses( __( 'Objects<br>of meaning.', 'neora-studio' ), [ 'br' => [] ] ); ?></b></div>
							<?php elseif ( 'commerce' === ( $project['visual'] ?? '' ) ) : ?>
								<div class="ns-art-commerce"><span><?php esc_html_e( 'FORM / FUNCTION', 'neora-studio' ); ?></span><b><?php echo wp_kses( __( 'Less,<br>but better.', 'neora-studio' ), [ 'br' => [] ] ); ?></b><i></i><small><?php esc_html_e( 'COLLECTION 01', 'neora-studio' ); ?>&nbsp; <span class="ns-dir-arrow" aria-hidden="true">↗</span></small></div>
							<?php else : ?>
								<div class="ns-art-aurora"><i></i><b><?php echo wp_kses( __( 'Beyond<br>the ordinary.', 'neora-studio' ), [ 'br' => [] ] ); ?></b><span><?php esc_html_e( 'AN IMMERSIVE DIGITAL WORLD', 'neora-studio' ); ?></span></div>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="ns-project-story">
				<div class="ns-project-story__main">
					<?php if ( 'post' === ( $project['mode'] ?? '' ) && ! empty( $project['has_content'] ) && '' !== trim( $content_html ) ) : ?>
						<div class="ns-editorial-body ns-story-block">
							<?php echo $content_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered the_content output. ?>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $project['challenge'] ) ) : ?>
						<div class="ns-story-block">
							<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'CHALLENGES & CONTEXT', 'neora-studio' ); ?></p>
							<h2 class="ns-heading"><?php esc_html_e( 'Framing the problem.', 'neora-studio' ); ?></h2>
							<p class="ns-story-block__copy"><?php echo esc_html( (string) $project['challenge'] ); ?></p>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $project['objectives'] ) ) : ?>
						<div class="ns-story-block">
							<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'OBJECTIVES', 'neora-studio' ); ?></p>
							<ul class="ns-structured-list">
								<?php foreach ( $project['objectives'] as $obj ) : ?>
									<li><?php echo esc_html( (string) $obj ); ?></li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $project['solution'] ) ) : ?>
						<div class="ns-story-block">
							<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'STRATEGY & SOLUTION', 'neora-studio' ); ?></p>
							<h2 class="ns-heading"><?php esc_html_e( 'Designing the system.', 'neora-studio' ); ?></h2>
							<p class="ns-story-block__copy"><?php echo esc_html( (string) $project['solution'] ); ?></p>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $project['outcomes'] ) ) : ?>
						<div class="ns-story-block ns-outcomes-box ns-glass-panel">
							<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'OUTCOMES', 'neora-studio' ); ?></p>
							<ul class="ns-structured-list">
								<?php foreach ( $project['outcomes'] as $outcome ) : ?>
									<li><?php echo esc_html( (string) $outcome ); ?></li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $project['gallery_ids'] ) && function_exists( 'wp_get_attachment_image' ) ) : ?>
						<div class="ns-story-block">
							<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'PROJECT GALLERY', 'neora-studio' ); ?></p>
							<div class="ns-project-gallery">
								<?php foreach ( $project['gallery_ids'] as $img_id ) : ?>
									<figure class="ns-project-gallery__item">
										<?php
										echo wp_get_attachment_image(
											(int) $img_id,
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
					<?php if ( ! empty( $project['deliverables'] ) ) : ?>
						<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'DELIVERABLES', 'neora-studio' ); ?></p>
						<ul class="ns-deliverables-list">
							<?php foreach ( $project['deliverables'] as $deliv ) : ?>
								<li><?php echo esc_html( (string) $deliv ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>

					<?php if ( ! empty( $project['related_services'] ) ) : ?>
						<div class="ns-related-services">
							<p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php esc_html_e( 'RELATED SERVICES', 'neora-studio' ); ?></p>
							<ul class="ns-tag-list">
								<?php foreach ( $project['related_services'] as $rel_srv ) : ?>
									<li>
										<a href="<?php echo esc_url( (string) $rel_srv['href'] ); ?>">
											<?php echo esc_html( (string) $rel_srv['title'] ); ?> <span class="ns-dir-arrow" aria-hidden="true">↗</span>
										</a>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $project['live_url'] ) ) : ?>
						<a class="ns-button ns-button--dark ns-project-live-btn" href="<?php echo esc_url( (string) $project['live_url'] ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Visit live project', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
						</a>
					<?php endif; ?>

					<a
						class="ns-button <?php echo empty( $project['live_url'] ) ? 'ns-button--dark' : 'ns-button--outline'; ?> ns-project-live-btn"
						href="<?php echo esc_url( $contact_url ); ?>"
					>
						<?php esc_html_e( 'Discuss a similar project', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
					</a>
				</aside>
			</div>
		</div>
	</section>

	<?php if ( ! empty( $related ) ) : ?>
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
					<?php foreach ( $related as $item ) : ?>
						<?php echo neora_theme_render_component( 'child/project-card', $item ); ?>
					<?php endforeach; ?>
				</div>
			</div>
		</section>
	<?php endif; ?>

	<?php echo neora_theme_render_component( 'child/final-cta', [] ); ?>
</main>
