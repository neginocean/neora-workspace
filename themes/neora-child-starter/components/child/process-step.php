<?php
/** Neora Studio — process step. */
declare(strict_types=1);
if ( ! defined( 'ABSPATH' ) ) { exit; }
$number = (string) ( $neora_args['number'] ?? '01' );
$title = (string) ( $neora_args['title'] ?? '' );
$copy = (string) ( $neora_args['copy'] ?? '' );
?>
<article class="ns-process-step"><span class="ns-process-step__number"><?php echo esc_html( $number ); ?></span><h3><?php echo esc_html( $title ); ?></h3><p><?php echo esc_html( $copy ); ?></p></article>
