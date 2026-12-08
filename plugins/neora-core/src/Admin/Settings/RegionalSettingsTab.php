<?php
/**
 * Neora Core — Currency & Regional Preferences Settings Tab.
 *
 * @package NeoraStudio\NeoraCore\Admin\Settings
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Admin\Settings;

use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Services\Currency\CurrencyService;

final class RegionalSettingsTab implements SettingsTabInterface {

	public const OPTION_KEY   = CurrencyService::OPTION_KEY;
	public const OPTION_GROUP = 'neora_core_regional_group';
	public const PAGE_SLUG    = 'neora-core-settings-regional';

	public function get_slug(): string {
		return 'regional';
	}

	public function get_title(): string {
		return __( 'Currency & Regional', 'neora-core' );
	}

	public function get_description(): string {
		return __( 'Primary currency, ISO region defaults, numeral formatting, and WooCommerce sync.', 'neora-core' );
	}

	public function register(): void {
		$currency_service = self::resolve_currency_service();
		$currency_options = [];
		foreach ( $currency_service->get_currencies() as $code => $info ) {
			$currency_options[ $code ] = sprintf( '%s — %s (%s)', $code, $info['name'], $info['symbol'] );
		}

		register_setting(
			self::OPTION_GROUP,
			self::OPTION_KEY,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize_settings' ],
				'default'           => CurrencyService::get_default_settings(),
			]
		);

		add_settings_section(
			'neora_regional_currency_section',
			__( 'Currency & Regional Preferences', 'neora-core' ),
			[ $this, 'render_section_description' ],
			self::PAGE_SLUG
		);

		add_settings_field(
			'default_currency',
			__( 'Default Currency', 'neora-core' ),
			[ $this, 'render_select_field' ],
			self::PAGE_SLUG,
			'neora_regional_currency_section',
			[
				'key'         => 'default_currency',
				'options'     => $currency_options,
				'description' => __( 'Primary currency used for Services pricing and Neora formatting helpers.', 'neora-core' ),
			]
		);

		add_settings_field(
			'default_country',
			__( 'Default Country / Region', 'neora-core' ),
			[ $this, 'render_select_field' ],
			self::PAGE_SLUG,
			'neora_regional_currency_section',
			[
				'key'         => 'default_country',
				'options'     => $currency_service->get_supported_countries(),
				'description' => __( 'Default ISO region used for regional formatting and phone number normalization.', 'neora-core' ),
			]
		);

		add_settings_field(
			'numeral_style',
			__( 'Numeral Style', 'neora-core' ),
			[ $this, 'render_select_field' ],
			self::PAGE_SLUG,
			'neora_regional_currency_section',
			[
				'key'     => 'numeral_style',
				'options' => [
					'auto'    => __( 'Automatic (Match site language / Polylang)', 'neora-core' ),
					'persian' => __( 'Persian digits (۰-۹)', 'neora-core' ),
					'latin'   => __( 'Latin digits (0-9)', 'neora-core' ),
				],
			]
		);

		add_settings_field(
			'thousand_separator',
			__( 'Thousand Separator', 'neora-core' ),
			[ $this, 'render_select_field' ],
			self::PAGE_SLUG,
			'neora_regional_currency_section',
			[
				'key'     => 'thousand_separator',
				'options' => [
					'comma'         => __( 'Comma (,)', 'neora-core' ),
					'persian_comma' => __( 'Persian separator (٬)', 'neora-core' ),
					'space'         => __( 'Space ( )', 'neora-core' ),
					'dot'           => __( 'Dot (.)', 'neora-core' ),
					'none'          => __( 'None', 'neora-core' ),
				],
			]
		);

		add_settings_field(
			'decimal_separator',
			__( 'Decimal Separator', 'neora-core' ),
			[ $this, 'render_select_field' ],
			self::PAGE_SLUG,
			'neora_regional_currency_section',
			[
				'key'     => 'decimal_separator',
				'options' => [
					'dot'             => __( 'Dot (.)', 'neora-core' ),
					'slash'           => __( 'Slash (/)', 'neora-core' ),
					'persian_decimal' => __( 'Persian decimal (٫)', 'neora-core' ),
					'comma'           => __( 'Comma (,)', 'neora-core' ),
				],
			]
		);

		add_settings_field(
			'symbol_position',
			__( 'Currency Symbol Position', 'neora-core' ),
			[ $this, 'render_select_field' ],
			self::PAGE_SLUG,
			'neora_regional_currency_section',
			[
				'key'     => 'symbol_position',
				'options' => [
					'default'      => __( 'Currency default', 'neora-core' ),
					'before'       => __( 'Left ($100)', 'neora-core' ),
					'before_space' => __( 'Left with space ($ 100)', 'neora-core' ),
					'after'        => __( 'Right (100$)', 'neora-core' ),
					'after_space'  => __( 'Right with space (100 tomans)', 'neora-core' ),
				],
			]
		);

		add_settings_field(
			'sync_woocommerce_currency',
			__( 'WooCommerce Currency Sync', 'neora-core' ),
			[ $this, 'render_checkbox_field' ],
			self::PAGE_SLUG,
			'neora_regional_currency_section',
			[
				'key'   => 'sync_woocommerce_currency',
				'label' => __( 'Automatically follow WooCommerce active store currency when WooCommerce is active', 'neora-core' ),
			]
		);
	}

	public function render( string $active_tab ): void {
		?>
		<div class="neora-card">
			<form method="post" action="options.php" novalidate="novalidate">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				?>
				<p class="submit">
					<button type="submit" class="neora-btn neora-btn--primary">
						<?php esc_html_e( 'Save Settings', 'neora-core' ); ?>
					</button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * @param mixed $input Raw regional form input.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( mixed $input ): array {
		return self::resolve_currency_service()->sanitize_settings( $input );
	}

	public function render_section_description(): void {
		$service = self::resolve_currency_service();
		$active  = $service->get_currency();
		echo '<p>' . esc_html__( 'Configure active currency, regional numeral formatting, and localization defaults.', 'neora-core' ) . '</p>';
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: 1: active currency code, 2: formatted sample amount */
				__( 'Active effective currency: %1$s (Sample: %2$s)', 'neora-core' ),
				$active['code'],
				$service->format( '1500000' )
			)
		) . '</p>';
	}

	/**
	 * @param array{key?: string, options?: array<string, string>, description?: string} $args
	 */
	public function render_select_field( array $args ): void {
		$key         = $args['key'] ?? '';
		$options     = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : [];
		$description = $args['description'] ?? '';
		$settings    = CurrencyService::get_settings();
		$current     = (string) ( $settings[ $key ] ?? '' );
		$id          = 'neora_regional_' . $key;
		?>
		<select
			id="<?php echo esc_attr( $id ); ?>"
			name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
		>
			<?php foreach ( $options as $opt_value => $opt_label ) : ?>
				<option value="<?php echo esc_attr( (string) $opt_value ); ?>" <?php selected( $current, (string) $opt_value ); ?>>
					<?php echo esc_html( (string) $opt_label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param array<string, string> $args
	 */
	public function render_checkbox_field( array $args ): void {
		$key      = $args['key'] ?? '';
		$label    = $args['label'] ?? '';
		$settings = CurrencyService::get_settings();
		$checked  = ! empty( $settings[ $key ] );
		$id       = 'neora_regional_' . $key;
		?>
		<label for="<?php echo esc_attr( $id ); ?>">
			<input
				type="checkbox"
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
				value="1"
				<?php checked( $checked, true ); ?>
			/>
			<?php echo esc_html( $label ); ?>
		</label>
		<?php
	}

	public static function resolve_currency_service(): CurrencyService {
		$app = Bootstrap::app();
		if ( $app && $app->container()->has( 'neora.currency' ) ) {
			/** @var CurrencyService $service */
			$service = $app->container()->get( 'neora.currency' );
			return $service;
		}

		return new CurrencyService();
	}
}
