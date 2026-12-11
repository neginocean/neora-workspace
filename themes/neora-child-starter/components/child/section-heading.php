<?php
/** Neora Studio — editorial section heading. */
declare(strict_types=1);
if ( ! defined( 'ABSPATH' ) ) { exit; }
$eyebrow = (string) ( $neora_args['eyebrow'] ?? '' );
$title = (string) ( $neora_args['title'] ?? '' );
$copy = (string) ( $neora_args['copy'] ?? '' );
$align = ( 'center' === ( $neora_args['align'] ?? '' ) ) ? ' ns-section-heading--center' : '';
?>
<div class="ns-section-heading<?php echo esc_attr( $align ); ?>">
  <?php if ( $eyebrow ) : ?><p class="ns-eyebrow"><span class="ns-eyebrow__dot"></span><?php echo esc_html( $eyebrow ); ?></p><?php endif; ?>
  <?php if ( $title ) : ?><h2 class="ns-heading"><?php echo wp_kses( $title, [ 'em' => [], 'br' => [] ] ); ?></h2><?php endif; ?>
  <?php if ( $copy ) : ?><p class="ns-section-heading__copy"><?php echo esc_html( $copy ); ?></p><?php endif; ?>
</div>
