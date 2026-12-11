<?php
/**
 * Neora Studio — Portfolio Archive Component.
 *
 * Shared by `archive-neora_portfolio.php`, `taxonomy-portfolio_category.php`,
 * and `page-templates/template-neora-portfolio.php`.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$eyebrow      = (string) ( $neora_args['eyebrow'] ?? __( 'PORTFOLIO', 'neora-studio' ) );
$title        = (string) ( $neora_args['title'] ?? __( 'Selected work &<br><em>creative directions.</em>', 'neora-studio' ) );
$copy         = (string) ( $neora_args['copy'] ?? __( 'An evolving archive of digital platforms, brand systems, and studio direction studies.', 'neora-studio' ) );
$active_term  = sanitize_key( (string) ( $neora_args['active_term'] ?? '' ) );
$intro_html   = (string) ( $neora_args['intro_html'] ?? '' );

$portfolio_data = function_exists( 'neora_child_get_portfolio_items' )
	? neora_child_get_portfolio_items( 24, $active_term )
	: [ 'source' => 'studies', 'items' => [] ];
$items          = $portfolio_data['items'];
$source         = $portfolio_data['source'];
$archive_url    = function_exists( 'neora_child_get_portfolio_archive_url' )
	? neora_child_get_portfolio_archive_url()
	: home_url( '/portfolio/' );

$tax_terms = ( function_exists( 'taxonomy_exists' ) && taxonomy_exists( 'portfolio_category' ) && function_exists( 'get_terms' ) )
	? get_terms(
		[
			'taxonomy'   => 'portfolio_category',
			'hide_empty' => true,
		]
	)
	: [];
$use_taxonomy_links = is_array( $tax_terms ) && ! empty( $tax_terms ) && 'wp_cpt' === $source;

$filters = [
	'all' => __( 'All Work', 'neora-studio' ),
];
foreach ( $items as $item ) {
	$fkey = sanitize_key( (string) ( $item['filter_key'] ?? '' ) );
	$flbl = (string) ( $item['filter_label'] ?? '' );
	if ( '' !== $fkey && '' !== $flbl ) {
		$filters[ $fkey ] = $flbl;
	}
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$active_filter = isset( $_GET['category'] ) && is_scalar( $_GET['category'] ) ? sanitize_key( (string) wp_unslash( $_GET['category'] ) ) : 'all';
if ( ! isset( $filters[ $active_filter ] ) ) {
	$active_filter = 'all';
}
?>
<main id="primary" class="ns-home ns-subpage ns-page-portfolio" tabindex="-1">
	<?php
	echo neora_theme_render_component(
		'child/page-hero',
		[
			'eyebrow'    => $eyebrow,
			'title'      => $title,
			'copy'       => $copy,
			'back_label' => '' !== $active_term ? __( 'All Work', 'neora-studio' ) : '',
			'back_href'  => '' !== $active_term ? $archive_url : '',
			'meta_label' => sprintf(
				/* translators: %d: project count. */
				__( '%02d ITEMS', 'neora-studio' ),
				count( $items )
			),
		]
	);
	?>

	<section class="ns-section ns-portfolio-archive">
		<div class="ns-container">
			<?php if ( $use_taxonomy_links || '' !== $active_term ) : ?>
				<nav class="ns-filter-bar" aria-label="<?php esc_attr_e( 'Filter projects by category', 'neora-studio' ); ?>">
					<a class="ns-filter-btn<?php echo '' === $active_term ? ' is-active' : ''; ?>" href="<?php echo esc_url( $archive_url ); ?>">
						<?php esc_html_e( 'All Work', 'neora-studio' ); ?>
					</a>
					<?php if ( is_array( $tax_terms ) ) : ?>
						<?php foreach ( $tax_terms as $term ) : ?>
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
					<?php endif; ?>
				</nav>
			<?php elseif ( count( $filters ) > 1 ) : ?>
				<div class="ns-filter-bar" data-ns-filter-group="portfolio" role="group" aria-label="<?php esc_attr_e( 'Filter projects by category', 'neora-studio' ); ?>">
					<?php foreach ( $filters as $key => $label ) : ?>
						<?php $is_active = ( $key === $active_filter ); ?>
						<button
							type="button"
							class="ns-filter-btn<?php echo $is_active ? ' is-active' : ''; ?>"
							data-ns-filter="<?php echo esc_attr( $key ); ?>"
							aria-pressed="<?php echo $is_active ? 'true' : 'false'; ?>"
						><?php echo esc_html( $label ); ?></button>
					<?php endforeach; ?>
				</div>
				<p class="ns-sr-only" role="status" aria-live="polite" data-ns-filter-status="portfolio"></p>
			<?php endif; ?>

			<?php if ( '' !== trim( $intro_html ) ) : ?>
				<div class="ns-editorial-body ns-editorial-body--intro">
					<?php echo $intro_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered the_content output. ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $items ) ) : ?>
				<div class="ns-project-grid ns-portfolio-grid" data-ns-portfolio-grid="1">
					<?php foreach ( $items as $item ) : ?>
						<?php
						$fkey   = sanitize_key( (string) ( $item['filter_key'] ?? 'digital' ) );
						$hidden = ( '' === $active_term && ! $use_taxonomy_links && 'all' !== $active_filter && $fkey !== $active_filter );
						?>
						<div class="ns-portfolio-item" data-ns-filter-item="1" data-category="<?php echo esc_attr( $fkey ); ?>"<?php echo $hidden ? ' hidden' : ''; ?>>
							<?php echo neora_theme_render_component( 'child/project-card', $item ); ?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<div class="ns-empty-insights ns-glass-panel">
					<h2 class="ns-heading"><?php esc_html_e( 'No portfolio items published here yet.', 'neora-studio' ); ?></h2>
					<p class="ns-section-heading__copy"><?php esc_html_e( 'View all studio work or reach out to discuss your upcoming digital product or brand identity.', 'neora-studio' ); ?></p>
					<a class="ns-button ns-button--dark" href="<?php echo esc_url( $archive_url ); ?>">
						<?php esc_html_e( 'View all work', 'neora-studio' ); ?> <span aria-hidden="true">↗</span>
					</a>
				</div>
			<?php endif; ?>

			<?php if ( 'studies' === $source ) : ?>
				<p class="ns-work-note">
					<?php esc_html_e( 'Currently displaying Neora Studio concept direction studies.', 'neora-studio' ); ?>
					<span><?php esc_html_e( 'Published portfolio projects appear here automatically.', 'neora-studio' ); ?></span>
				</p>
			<?php endif; ?>
		</div>
	</section>

	<?php echo neora_theme_render_component( 'child/final-cta', [] ); ?>
</main>
