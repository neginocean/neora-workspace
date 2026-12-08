<?php
/**
 * Neora Core — Addresses Tab Template.
 *
 * @var array<string, array<string, string>> $addresses
 * @var array<string, string>                $country_choices
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;

if ( ! defined( 'ABSPATH' ) && ! defined( 'NEORA_CORE_VERSION' ) ) {
	exit;
}
$neora_groups = [
	'billing'  => __( 'Billing Address', 'neora-core' ),
	'shipping' => __( 'Shipping Address', 'neora-core' ),
];
?>
<div class="neora-account-section-stack">
	<?php
	foreach ( $neora_groups as $neora_type => $neora_title ) :
		$neora_addr   = $addresses[ $neora_type ] ?? [];
		$neora_fields = [
			'first_name' => __( 'First Name', 'neora-core' ),
			'last_name'  => __( 'Last Name', 'neora-core' ),
			'company'    => __( 'Company', 'neora-core' ),
			'country'    => __( 'Country', 'neora-core' ),
			'state'      => __( 'Province / State', 'neora-core' ),
			'city'       => __( 'City', 'neora-core' ),
			'address_1'  => __( 'Street Address', 'neora-core' ),
			'address_2'  => __( 'Apartment / Unit', 'neora-core' ),
			'postcode'   => __( 'Postal Code', 'neora-core' ),
		];
		if ( 'billing' === $neora_type ) {
			$neora_fields['phone'] = __( 'Phone', 'neora-core' );
			$neora_fields['email'] = __( 'Email Address', 'neora-core' );
		}
		?>
		<div class="neora-account-subpanel">
			<div class="neora-account-subpanel__head">
				<h3 class="neora-account-subpanel__title"><?php echo esc_html( $neora_title ); ?></h3>
			</div>
			<form class="neora-auth-form" data-neora-address-form="<?php echo esc_attr( $neora_type ); ?>" novalidate="novalidate">
				<div class="neora-account-form-grid">
					<?php
					foreach ( $neora_fields as $neora_key => $neora_label ) :
						$neora_inp_id = 'neora-addr-' . $neora_type . '-' . $neora_key;
						$neora_cur    = (string) ( $neora_addr[ $neora_key ] ?? '' );
						if ( 'country' === $neora_key ) :
							$neora_opts_map = $country_choices;
							$neora_cur_iso  = strtoupper( trim( $neora_cur ) );
							if ( '' !== $neora_cur_iso && ! isset( $neora_opts_map[ $neora_cur_iso ] ) ) {
								$neora_opts_map[ $neora_cur_iso ] = $neora_cur_iso;
							}
							?>
							<div class="neora-ui-field">
								<label class="neora-ui-label" for="<?php echo esc_attr( $neora_inp_id ); ?>"><?php echo esc_html( $neora_label ); ?></label>
								<select id="<?php echo esc_attr( $neora_inp_id ); ?>" name="country" class="neora-ui-select">
									<option value=""><?php echo esc_html__( 'Select country…', 'neora-core' ); ?></option>
									<?php foreach ( $neora_opts_map as $neora_code => $neora_c_label ) : ?>
										<option value="<?php echo esc_attr( (string) $neora_code ); ?>"<?php echo $neora_cur_iso === $neora_code ? ' selected="selected"' : ''; ?>><?php echo esc_html( (string) $neora_c_label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<?php
							continue;
						endif;
						$neora_is_ltr = in_array( $neora_key, [ 'postcode', 'phone', 'email' ], true );
						?>
						<div class="neora-ui-field">
							<label class="neora-ui-label" for="<?php echo esc_attr( $neora_inp_id ); ?>"><?php echo esc_html( $neora_label ); ?></label>
							<input type="text" id="<?php echo esc_attr( $neora_inp_id ); ?>" name="<?php echo esc_attr( $neora_key ); ?>" class="<?php echo esc_attr( 'neora-ui-input' . ( $neora_is_ltr ? ' neora-ui-ltr' : '' ) ); ?>"<?php echo $neora_is_ltr ? ' dir="ltr"' : ''; ?> value="<?php echo esc_attr( $neora_cur ); ?>" />
						</div>
					<?php endforeach; ?>
				</div>
				<div data-neora-address-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>
				<div><?php echo UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Save Address', 'neora-core' ), 'variant' => 'primary' ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
			</form>
		</div>
	<?php endforeach; ?>
</div>
