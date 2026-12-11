<?php
/**
 * Template Name: Neora Studio — Portfolio
 * Template Post Type: page
 *
 * Project archive with interactive category filtering and reusable project cards.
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

$ns_portfolio = neora_child_get_portfolio_items();
$ns_items     = $ns_portfolio['items'];
$ns_source    = $ns_portfolio['source'];

// Build unique category filter pills from real items present.
$ns_filters = [
	'all' => __( 'All Work', 'neora-studio' ),
];
foreach ( $ns_items as $ns_item ) {
	$ns_fkey = sanitize_key( (string) ( $ns_item['filter_key'] ?? '' ) );
	$ns_flbl = (string) ( $ns_item['filter_label'] ?? '' );
	if ( '' !== $ns_fkey && '' !== $ns_flbl ) {
		$ns_filters[ $ns_fkey ] = $ns_flbl;
	}
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$ns_active_filter = isset( $_GET['category'] ) && is_scalar( $_GET['category'] ) ? sanitize_key( (string) wp_unslash( $_GET['category'] ) ) : 'all';
if ( ! isset( $ns_filters[ $ns_active_filter ] ) ) {
	$ns_active_filter = 'all';
}
?>
<main id="primary" class="ns-home ns-subpage ns-page-portfolio" tabindex="-1">
	<?php
	echo neora_theme_render_component(
		'child/page-hero',
		[
			'eyebrow'    => __( 'PORTFOLIO', 'neora-studio' ),
			'title'      => __( 'Selected work &<br><em>creative directions.</em>', 'neora-studio' ),
			'copy'       => '' !== $ns_page_excerpt
				? $ns_page_excerpt
				: __( 'An evolving archive of digital platforms, brand systems, and studio direction studies.', 'neora-studio' ),
			'meta_label' => sprintf(
				/* translators: %d: project count. */
				__( '%02d ITEMS', 'neora-studio' ),
				count( $ns_items )
			),
		]
	);
	?>

	<section class="ns-section ns-portfolio-archive">
		<div class="ns-container">
			<?php if ( count( $ns_filters ) > 1 ) : ?>
				<div class="ns-filter-bar" data-ns-filter-group="portfolio" role="group" aria-label="<?php esc_attr_e( 'Filter projects by category', 'neora-studio' ); ?>">
					<?php foreach ( $ns_filters as $ns_key => $ns_label ) : ?>
						<?php $ns_is_active = ( $ns_key === $ns_active_filter ); ?>
						<button
							type="button"
							class="ns-filter-btn<?php echo $ns_is_active ? ' is-active' : ''; ?>"
							data-ns-filter="<?php echo esc_attr( $ns_key ); ?>"
							aria-pressed="<?php echo $ns_is_active ? 'true' : 'false'; ?>"
						><?php echo esc_html( $ns_label ); ?></button>
					<?php endforeach; ?>
				</div>
				<p class="ns-sr-only" role="status" aria-live="polite" data-ns-filter-status="portfolio"></p>
			<?php endif; ?>

			<?php if ( $ns_has_page_copy ) : ?>
				<div class="ns-editorial-body ns-editorial-body--intro">
					<?php the_content(); ?>
				</div>
			<?php endif; ?>

			<div class="ns-project-grid ns-portfolio-grid" data-ns-portfolio-grid="1">
				<?php foreach ( $ns_items as $ns_item ) : ?>
					<?php
					$ns_fkey     = sanitize_key( (string) ( $ns_item['filter_key'] ?? 'digital' ) );
					$ns_hidden   = ( 'all' !== $ns_active_filter && $ns_fkey !== $ns_active_filter );
					?>
					<div class="ns-portfolio-item" data-ns-filter-item="1" data-category="<?php echo esc_attr( $ns_fkey ); ?>"<?php echo $ns_hidden ? ' hidden' : ''; ?>>
						<?php
						echo neora_theme_render_component(
							'child/project-card',
							[
								'number'     => (string) ( $ns_item['number'] ?? '01' ),
								'title'      => (string) ( $ns_item['title'] ?? '' ),
								'category'   => (string) ( $ns_item['category'] ?? '' ),
								'visual'     => (string) ( $ns_item['visual'] ?? 'aurora' ),
								'image_url'  => (string) ( $ns_item['image_url'] ?? '' ),
								'filter_key' => $ns_fkey,
								'href'       => (string) ( $ns_item['href'] ?? '#' ),
							]
						);
						?>
					</div>
				<?php endforeach; ?>
			</div>

			<?php if ( 'studies' === $ns_source ) : ?>
				<p class="ns-work-note">
					<?php esc_html_e( 'Currently displaying Neora Studio concept direction studies.', 'neora-studio' ); ?>
					<span><?php esc_html_e( 'Published WordPress case studies appear here automatically.', 'neora-studio' ); ?></span>
				</p>
			<?php endif; ?>
		</div>
	</section>

	<?php echo neora_theme_render_component( 'child/final-cta', [] ); ?>
</main>
<?php
get_footer();
