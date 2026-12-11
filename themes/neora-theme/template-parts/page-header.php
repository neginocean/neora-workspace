<?php
/**
 * Neora Theme — Reusable Page / Archive Header Partial.
 *
 * @package NeoraTheme
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$neora_title = isset( $neora_args['title'] ) ? (string) $neora_args['title'] : '';
$neora_desc  = isset( $neora_args['description'] ) ? (string) $neora_args['description'] : '';
?>
<header class="neora-page-header">
	<?php if ( '' !== $neora_title ) : ?>
		<h1 class="neora-heading neora-heading--3xl neora-page-header__title"><?php echo esc_html( $neora_title ); ?></h1>
	<?php endif; ?>

	<?php if ( '' !== $neora_desc ) : ?>
		<p class="neora-page-header__description"><?php echo esc_html( $neora_desc ); ?></p>
	<?php endif; ?>
</header>
