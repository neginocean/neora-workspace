<?php
/** Neora Studio — portfolio project card. */
declare(strict_types=1);
if ( ! defined( 'ABSPATH' ) ) { exit; }
$title = (string) ( $neora_args['title'] ?? 'Project title' );
$category = (string) ( $neora_args['category'] ?? 'Digital experience' );
$number = (string) ( $neora_args['number'] ?? '01' );
$style = sanitize_html_class( (string) ( $neora_args['visual'] ?? 'aurora' ) );
$href = (string) ( $neora_args['href'] ?? '#contact' );
$filter_key = sanitize_key( (string) ( $neora_args['filter_key'] ?? '' ) );
$image_url = (string) ( $neora_args['image_url'] ?? '' );
$data_attr = '' !== $filter_key ? ' data-ns-project-card="1" data-category="' . esc_attr( $filter_key ) . '"' : '';
?>
<a class="ns-project" href="<?php echo esc_url( $href ); ?>"<?php echo $data_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above when present. ?>>
  <div class="ns-project__visual ns-project__visual--<?php echo esc_attr( $style ); ?>">
    <span class="ns-project__number"><?php echo esc_html( $number ); ?> / SELECTED WORK</span>
    <?php if ( '' !== $image_url ) : ?>
      <img class="ns-project__img" src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy" />
    <?php else : ?>
      <div class="ns-project-art" aria-hidden="true">
        <?php if ( 'atelier' === $style ) : ?>
          <div class="ns-art-atelier"><span>ATELIER</span><i></i><b>Objects<br>of meaning.</b></div>
        <?php elseif ( 'commerce' === $style ) : ?>
          <div class="ns-art-commerce"><span>FORM / FUNCTION</span><b>Less,<br>but better.</b><i></i><small>COLLECTION 01&nbsp; ↗</small></div>
        <?php else : ?>
          <div class="ns-art-aurora"><i></i><b>Beyond<br>the ordinary.</b><span>AN IMMERSIVE DIGITAL WORLD</span></div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <span class="ns-project__arrow" aria-hidden="true">↗</span>
  </div>
  <div class="ns-project__meta"><div><h3><?php echo esc_html( $title ); ?></h3><p><?php echo esc_html( $category ); ?></p></div><span class="ns-project__view">VIEW PROJECT&nbsp; ↗</span></div>
</a>
