<?php
/**
 * Neora Studio — Interactive Product Options / Tier Comparison Cards.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tiers     = is_array( $neora_args['tiers'] ?? null ) ? $neora_args['tiers'] : [];
$archetype = sanitize_key( (string) ( $neora_args['archetype'] ?? 'package' ) );

if ( empty( $tiers ) ) {
	return;
}
?>
<section class="ns-section ns-product-tiers" aria-labelledby="ns-tiers-heading">
	<div class="ns-container">
		<div class="ns-product-tiers__head">
			<p class="ns-eyebrow"><span class="ns-eyebrow__dot" aria-hidden="true"></span><?php esc_html_e( 'AVAILABLE OPTIONS', 'neora-studio' ); ?></p>
			<h2 id="ns-tiers-heading" class="ns-heading">
				<?php
				echo esc_html(
					'service' === $archetype || 'package' === $archetype
						? __( 'Choose the tier that matches your scope.', 'neora-studio' )
						: __( 'Select a license or edition.', 'neora-studio' )
				);
				?>
			</h2>
		</div>

		<div class="ns-tier-grid" data-neora-tier-grid="1">
			<?php foreach ( $tiers as $tier ) : ?>
				<?php
				if ( ! is_array( $tier ) ) {
					continue;
				}
				$tier_title = (string) ( $tier['title'] ?? '' );
				$tier_price = (string) ( $tier['price_html'] ?? '' );
				$tier_desc  = (string) ( $tier['description'] ?? '' );
				$tier_meta  = (string) ( $tier['meta'] ?? '' );
				$attrs_json = wp_json_encode( $tier['attributes'] ?? [] );
				$in_stock   = array_key_exists( 'in_stock', $tier ) ? (bool) $tier['in_stock'] : true;
				$action     = (string) ( $tier['action_type'] ?? 'variation' );
				$tier_url   = (string) ( $tier['url'] ?? '' );
				?>
				<article class="ns-tier-card ns-glass-panel">
					<div class="ns-tier-card__top">
						<h3 class="ns-tier-card__title"><?php echo esc_html( $tier_title ); ?></h3>
						<?php if ( '' !== $tier_price ) : ?>
							<div class="ns-tier-card__price"><?php echo wp_kses_post( $tier_price ); ?></div>
						<?php endif; ?>
					</div>

					<?php if ( '' !== $tier_meta ) : ?>
						<p class="ns-tier-card__meta"><?php echo esc_html( $tier_meta ); ?></p>
					<?php endif; ?>

					<?php if ( '' !== $tier_desc ) : ?>
						<p class="ns-tier-card__desc"><?php echo esc_html( $tier_desc ); ?></p>
					<?php endif; ?>

					<div class="ns-tier-card__foot">
						<?php if ( 'link' === $action && '' !== $tier_url ) : ?>
							<a class="ns-button ns-button--ghost" href="<?php echo esc_url( $tier_url ); ?>">
								<span><?php esc_html_e( 'Inspect Option', 'neora-studio' ); ?></span>
								<span class="ns-dir-arrow" aria-hidden="true">↗</span>
							</a>
						<?php elseif ( $in_stock ) : ?>
							<button
								type="button"
								class="ns-button ns-button--ghost ns-tier-card__select"
								data-neora-select-variation="1"
								data-tier-label="<?php echo esc_attr( $tier_title ); ?>"
								data-attributes="<?php echo esc_attr( is_string( $attrs_json ) ? $attrs_json : '{}' ); ?>"
								aria-pressed="false"
							>
								<span><?php esc_html_e( 'Select Option', 'neora-studio' ); ?></span>
							</button>
						<?php else : ?>
							<span class="ns-tier-card__unavailable"><?php esc_html_e( 'Unavailable', 'neora-studio' ); ?></span>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	</div>
</section>
