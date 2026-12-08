<?php
/**
 * Neora Core — Guest Account Fallback Template.
 *
 * @var string $root_attrs
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
?>
<div <?php echo $root_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<div class="neora-ui-ambient">
		<div class="neora-ui-card">
			<?php
			echo UiComponents::empty_state( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				[
					'title'        => __( 'Account', 'neora-core' ),
					'description'  => __( 'Sign in to view your account.', 'neora-core' ),
					'action_label' => __( 'Sign In or Register', 'neora-core' ),
					'action_href'  => function_exists( 'wp_login_url' ) ? (string) wp_login_url() : '',
				]
			);
			?>
		</div>
	</div>
</div>
