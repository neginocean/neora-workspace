<?php
/**
 * Neora Studio — Structured Product Information Bento & Custom ARIA Tabs.
 *
 * Desktop renders a 3-column bento (Specs + Support | Visual | 3-Tab Panel).
 * Mobile collapses into a single unified tabbed card matching the mobile wireframe.
 *
 * @package NeoraChildStarter
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$title         = (string) ( $neora_args['title'] ?? '' );
$category_name = (string) ( $neora_args['category_name'] ?? '' );
$archetype     = sanitize_key( (string) ( $neora_args['archetype'] ?? 'digital' ) );
$specs         = is_array( $neora_args['specs'] ?? null ) ? $neora_args['specs'] : [];
$support       = is_array( $neora_args['support'] ?? null ) ? $neora_args['support'] : [];
$visual_id     = (int) ( $neora_args['visual_id'] ?? 0 );
$tabs          = is_array( $neora_args['tabs'] ?? null ) ? $neora_args['tabs'] : [];

if ( empty( $specs ) && empty( $tabs ) && empty( $support ) ) {
	return;
}

$has_support = ! empty( $support['title'] ) && ! empty( $support['url'] );
?>
<section class="ns-section ns-product-bento ns-product-bento--<?php echo esc_attr( $archetype ); ?>" aria-labelledby="ns-product-bento-heading">
	<div class="ns-container">
		<h2 id="ns-product-bento-heading" class="ns-sr-only"><?php esc_html_e( 'Product Information & Specifications', 'neora-studio' ); ?></h2>

		<div class="ns-bento-grid">
			<?php if ( ! empty( $specs ) || $has_support ) : ?>
				<div class="ns-bento-aside">
					<?php if ( ! empty( $specs ) ) : ?>
						<div class="ns-bento-card ns-bento-specs ns-glass-panel">
							<div class="ns-bento-specs__head">
								<h3 class="ns-bento-card__title"><?php esc_html_e( 'Specifications', 'neora-studio' ); ?></h3>
								<span class="ns-bento-specs__icon" aria-hidden="true">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
								</span>
							</div>
							<dl class="ns-bento-specs__list">
								<?php foreach ( $specs as $row ) : ?>
									<?php if ( empty( $row['label'] ) || empty( $row['value'] ) ) : continue; endif; ?>
									<div class="ns-bento-specs__row">
										<dt><?php echo esc_html( (string) $row['label'] ); ?></dt>
										<dd><?php echo esc_html( (string) $row['value'] ); ?></dd>
									</div>
								<?php endforeach; ?>
							</dl>
						</div>
					<?php endif; ?>

					<?php if ( $has_support ) : ?>
						<a class="ns-bento-card ns-bento-support ns-glass-panel" href="<?php echo esc_url( (string) $support['url'] ); ?>">
							<span class="ns-bento-support__icon" aria-hidden="true">
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 18v-6a9 9 0 0 1 18 0v6"/><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/></svg>
							</span>
							<div class="ns-bento-support__body">
								<strong class="ns-bento-support__title"><?php echo esc_html( (string) $support['title'] ); ?></strong>
								<?php if ( ! empty( $support['copy'] ) ) : ?>
									<span class="ns-bento-support__copy"><?php echo esc_html( (string) $support['copy'] ); ?></span>
								<?php endif; ?>
							</div>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="ns-bento-visual ns-glass-panel">
				<?php if ( $visual_id > 0 && function_exists( 'wp_get_attachment_image' ) ) : ?>
					<?php
					echo wp_get_attachment_image(
						$visual_id,
						'large',
						false,
						[
							'class'    => 'ns-bento-visual__img',
							'loading'  => 'lazy',
							'decoding' => 'async',
							'sizes'    => '(max-width: 960px) 100vw, 24vw',
							'alt'      => $title,
						]
					);
					?>
				<?php else : ?>
					<div class="ns-project-monogram ns-bento-visual__monogram" aria-hidden="true">
						<?php if ( '' !== $category_name ) : ?>
							<span class="ns-project-monogram__cat"><?php echo esc_html( $category_name ); ?></span>
						<?php endif; ?>
						<strong class="ns-project-monogram__title"><?php echo esc_html( $title ); ?></strong>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $tabs ) ) : ?>
				<div class="ns-bento-card ns-bento-tabs-card ns-glass-panel" data-neora-tabs="1">
					<div class="ns-bento-tablist" role="tablist" aria-label="<?php esc_attr_e( 'Product details sections', 'neora-studio' ); ?>">
						<?php foreach ( $tabs as $index => $tab ) : ?>
							<?php
							$tab_id   = sanitize_key( (string) ( $tab['id'] ?? 'tab-' . $index ) );
							$is_first = 0 === $index;
							?>
							<button
								type="button"
								class="ns-bento-tab<?php echo $is_first ? ' is-active' : ''; ?>"
								role="tab"
								id="ns-tab-<?php echo esc_attr( $tab_id ); ?>"
								aria-selected="<?php echo $is_first ? 'true' : 'false'; ?>"
								aria-controls="ns-tabpanel-<?php echo esc_attr( $tab_id ); ?>"
								tabindex="<?php echo $is_first ? '0' : '-1'; ?>"
								data-neora-tab-trigger="<?php echo esc_attr( $tab_id ); ?>"
							>
								<?php echo esc_html( (string) ( $tab['label'] ?? '' ) ); ?>
							</button>
						<?php endforeach; ?>
					</div>

					<div class="ns-bento-panels">
						<?php foreach ( $tabs as $index => $tab ) : ?>
							<?php
							$tab_id      = sanitize_key( (string) ( $tab['id'] ?? 'tab-' . $index ) );
							$is_first    = 0 === $index;
							$tab_heading = (string) ( $tab['heading'] ?? '' );
							$desc_html   = (string) ( $tab['description_html'] ?? '' );
							$checklist   = is_array( $tab['checklist'] ?? null ) ? $tab['checklist'] : [];
							$downloads   = is_array( $tab['downloads'] ?? null ) ? $tab['downloads'] : [];
							$attributes  = is_array( $tab['attributes'] ?? null ) ? $tab['attributes'] : [];
							$tiers       = is_array( $tab['tiers'] ?? null ) ? $tab['tiers'] : [];
							?>
							<div
								class="ns-bento-tabpanel<?php echo $is_first ? ' is-active' : ''; ?>"
								role="tabpanel"
								id="ns-tabpanel-<?php echo esc_attr( $tab_id ); ?>"
								aria-labelledby="ns-tab-<?php echo esc_attr( $tab_id ); ?>"
								tabindex="0"
								data-neora-tab-panel="<?php echo esc_attr( $tab_id ); ?>"
								<?php echo $is_first ? '' : 'hidden'; ?>
							>
								<?php if ( '' !== $tab_heading ) : ?>
									<h3 class="ns-bento-tabpanel__heading"><?php echo esc_html( $tab_heading ); ?></h3>
								<?php endif; ?>

								<?php if ( '' !== trim( $desc_html ) ) : ?>
									<div class="ns-editorial-body ns-bento-tabpanel__prose">
										<?php echo wp_kses_post( $desc_html ); ?>
									</div>
								<?php endif; ?>

								<?php if ( ! empty( $checklist ) ) : ?>
									<ul class="ns-bento-checklist">
										<?php foreach ( $checklist as $item ) : ?>
											<?php if ( empty( $item['title'] ) ) : continue; endif; ?>
											<li class="ns-bento-checklist__item">
												<span class="ns-bento-checklist__check" aria-hidden="true">
													<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
												</span>
												<div class="ns-bento-checklist__text">
													<strong><?php echo esc_html( (string) $item['title'] ); ?></strong>
													<?php if ( ! empty( $item['copy'] ) ) : ?>
														<span><?php echo esc_html( (string) $item['copy'] ); ?></span>
													<?php endif; ?>
												</div>
											</li>
										<?php endforeach; ?>
									</ul>
								<?php endif; ?>

								<?php if ( ! empty( $downloads ) ) : ?>
									<div class="ns-bento-downloads">
										<p class="ns-bento-downloads__label"><?php esc_html_e( 'Included Files', 'neora-studio' ); ?></p>
										<ul class="ns-tag-list">
											<?php foreach ( $downloads as $file ) : ?>
												<li>
													<?php
													$fname = (string) ( $file['name'] ?? '' );
													$fext  = (string) ( $file['ext'] ?? '' );
													echo esc_html( '' !== $fext ? "{$fname} ({$fext})" : $fname );
													?>
												</li>
											<?php endforeach; ?>
										</ul>
									</div>
								<?php endif; ?>

								<?php if ( ! empty( $attributes ) ) : ?>
									<dl class="ns-bento-specs__list ns-bento-specs__list--panel">
										<?php foreach ( $attributes as $attr ) : ?>
											<?php if ( empty( $attr['label'] ) || empty( $attr['value'] ) ) : continue; endif; ?>
											<div class="ns-bento-specs__row">
												<dt><?php echo esc_html( (string) $attr['label'] ); ?></dt>
												<dd><?php echo esc_html( (string) $attr['value'] ); ?></dd>
											</div>
										<?php endforeach; ?>
									</dl>
								<?php endif; ?>

								<?php if ( ! empty( $tiers ) ) : ?>
									<div class="ns-bento-tiers" data-neora-tier-grid="1">
										<?php foreach ( $tiers as $tier ) : ?>
											<?php
											$tier_title  = (string) ( $tier['title'] ?? '' );
											$tier_price  = (string) ( $tier['price_html'] ?? '' );
											$tier_desc   = (string) ( $tier['description'] ?? '' );
											$tier_attrs  = is_array( $tier['attributes'] ?? null ) ? $tier['attributes'] : [];
											$action_type = (string) ( $tier['action_type'] ?? 'variation' );
											$tier_url    = (string) ( $tier['url'] ?? '#' );
											$in_stock    = ! empty( $tier['in_stock'] );
											?>
											<article class="ns-bento-tier">
												<div class="ns-bento-tier__head">
													<strong><?php echo esc_html( $tier_title ); ?></strong>
													<?php if ( '' !== $tier_price ) : ?>
														<span class="ns-bento-tier__price"><?php echo wp_kses_post( $tier_price ); ?></span>
													<?php endif; ?>
												</div>
												<?php if ( '' !== $tier_desc ) : ?>
													<p class="ns-bento-tier__desc"><?php echo esc_html( $tier_desc ); ?></p>
												<?php endif; ?>
												<?php if ( 'link' === $action_type ) : ?>
													<a class="ns-button ns-button--ghost ns-bento-tier__btn" href="<?php echo esc_url( $tier_url ); ?>">
														<?php esc_html_e( 'Explore Option', 'neora-studio' ); ?>
													</a>
												<?php else : ?>
													<button
														type="button"
														class="ns-button ns-button--ghost ns-bento-tier__btn"
														data-neora-select-variation="1"
														data-tier-label="<?php echo esc_attr( $tier_title ); ?>"
														data-attributes="<?php echo esc_attr( (string) wp_json_encode( $tier_attrs ) ); ?>"
														aria-pressed="false"
														<?php echo $in_stock ? '' : 'disabled'; ?>
													>
														<?php echo esc_html( $in_stock ? __( 'Select Option', 'neora-studio' ) : __( 'Unavailable', 'neora-studio' ) ); ?>
													</button>
												<?php endif; ?>
											</article>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>

					<?php if ( $has_support ) : ?>
						<div class="ns-bento-mobile-support">
							<a href="<?php echo esc_url( (string) $support['url'] ); ?>">
								<span><?php echo esc_html( (string) $support['title'] ); ?></span>
								<span class="ns-dir-arrow" aria-hidden="true">→</span>
							</a>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</section>
