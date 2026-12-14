<?php
/**
 * Neora Studio — Progressive WooCommerce Catalog Filter & Sort Bar.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$shop_url        = (string) ( $neora_args['shop_url'] ?? home_url( '/shop/' ) );
$all_cats_url    = (string) ( $neora_args['all_cats_url'] ?? $shop_url );
$current_url     = (string) ( $neora_args['current_url'] ?? $shop_url );
$active_category = (string) ( $neora_args['active_category'] ?? '' );
$active_type     = (string) ( $neora_args['active_type'] ?? 'all' );
$active_orderby  = (string) ( $neora_args['active_orderby'] ?? 'menu_order' );
$search_query    = (string) ( $neora_args['search_query'] ?? '' );
$categories      = is_array( $neora_args['categories'] ?? null ) ? $neora_args['categories'] : [];
$archetypes      = is_array( $neora_args['archetypes'] ?? null ) ? $neora_args['archetypes'] : [];
$orderby_options = is_array( $neora_args['orderby_options'] ?? null ) ? $neora_args['orderby_options'] : [];
?>
<div class="ns-catalog-toolbar" data-neora-catalog-toolbar="1">
	<?php if ( ! empty( $categories ) ) : ?>
		<nav class="ns-filter-bar ns-catalog-toolbar__cats" aria-label="<?php esc_attr_e( 'Filter offerings by category', 'neora-studio' ); ?>">
			<a
				class="ns-filter-btn<?php echo '' === $active_category ? ' is-active' : ''; ?>"
				href="<?php echo esc_url( $all_cats_url ); ?>"
				<?php echo '' === $active_category ? 'aria-current="page"' : ''; ?>
			>
				<?php esc_html_e( 'All Categories', 'neora-studio' ); ?>
			</a>
			<?php foreach ( $categories as $cat ) : ?>
				<?php $is_cur = ! empty( $cat['current'] ); ?>
				<a
					class="ns-filter-btn<?php echo $is_cur ? ' is-active' : ''; ?>"
					href="<?php echo esc_url( (string) $cat['url'] ); ?>"
					<?php echo $is_cur ? 'aria-current="page"' : ''; ?>
				>
					<?php echo esc_html( (string) $cat['name'] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>

	<div class="ns-catalog-toolbar__meta-row">
		<?php if ( count( $archetypes ) > 1 ) : ?>
			<nav class="ns-catalog-types" aria-label="<?php esc_attr_e( 'Filter by offering format', 'neora-studio' ); ?>">
				<?php foreach ( $archetypes as $type_item ) : ?>
					<?php $is_type_cur = ! empty( $type_item['current'] ); ?>
					<a
						class="ns-catalog-type-link<?php echo $is_type_cur ? ' is-active' : ''; ?>"
						href="<?php echo esc_url( (string) $type_item['url'] ); ?>"
						<?php echo $is_type_cur ? 'aria-current="page"' : ''; ?>
					>
						<?php echo esc_html( (string) $type_item['label'] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>

		<?php if ( ! empty( $orderby_options ) ) : ?>
			<form class="ns-catalog-sort" method="get" action="<?php echo esc_url( $current_url ); ?>">
				<?php if ( 'all' !== $active_type && '' !== $active_type ) : ?>
					<input type="hidden" name="neora_type" value="<?php echo esc_attr( $active_type ); ?>" />
				<?php endif; ?>
				<?php if ( '' !== $search_query ) : ?>
					<input type="hidden" name="s" value="<?php echo esc_attr( $search_query ); ?>" />
					<input type="hidden" name="post_type" value="product" />
				<?php endif; ?>
				<label class="ns-sr-only" for="ns-catalog-orderby"><?php esc_html_e( 'Sort offerings', 'neora-studio' ); ?></label>
				<select
					id="ns-catalog-orderby"
					name="orderby"
					class="ns-catalog-sort__select"
					data-neora-catalog-sort="1"
				>
					<?php foreach ( $orderby_options as $val => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $val ); ?>" <?php selected( $active_orderby, (string) $val ); ?>>
							<?php echo esc_html( (string) $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<noscript>
					<button type="submit" class="ns-filter-btn"><?php esc_html_e( 'Apply', 'neora-studio' ); ?></button>
				</noscript>
			</form>
		<?php endif; ?>
	</div>
</div>
