<?php
/**
 * Neora Core — General & White-Label Branding Settings Tab.
 *
 * @package NeoraStudio\NeoraCore\Admin\Settings
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Admin\Settings;

use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Services\Branding\BrandingService;

final class GeneralSettingsTab implements SettingsTabInterface {

	public const OPTION_KEY   = BrandingService::OPTION_KEY;
	public const OPTION_GROUP = 'neora_core_general_group';
	public const PAGE_SLUG    = 'neora-core-settings-general';

	public function get_slug(): string {
		return 'general';
	}

	public function get_title(): string {
		return __( 'General & Branding', 'neora-core' );
	}

	public function get_description(): string {
		return __( 'Brand & platform identity, admin menu appearance, and dashboard visibility.', 'neora-core' );
	}

	public function register(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_KEY,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize_settings' ],
				'default'           => BrandingService::get_default_settings(),
			]
		);

		add_settings_section(
			'neora_general_branding_section',
			__( 'Platform Branding (White-Label)', 'neora-core' ),
			[ $this, 'render_section_description' ],
			self::PAGE_SLUG
		);

		add_settings_field(
			'brand_name',
			__( 'Platform Brand Name', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_general_branding_section',
			[
				'key'         => 'brand_name',
				'placeholder' => 'Neora Core',
				'description' => __( 'Displayed as the main dashboard title for this client site.', 'neora-core' ),
			]
		);

		add_settings_field(
			'menu_label',
			__( 'Admin Menu Label', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_general_branding_section',
			[
				'key'         => 'menu_label',
				'placeholder' => 'Neora Core',
				'description' => __( 'Customizes the top-level WordPress admin menu item label.', 'neora-core' ),
			]
		);

		add_settings_field(
			'menu_icon',
			__( 'Admin Menu Icon', 'neora-core' ),
			[ $this, 'render_select_field' ],
			self::PAGE_SLUG,
			'neora_general_branding_section',
			[
				'key'         => 'menu_icon',
				'options'     => BrandingService::get_menu_icons(),
				'description' => __( 'Selects the Dashicon shown next to the top-level admin menu item.', 'neora-core' ),
			]
		);

		add_settings_field(
			'logo_url',
			__( 'Brand Logo', 'neora-core' ),
			[ $this, 'render_logo_field' ],
			self::PAGE_SLUG,
			'neora_general_branding_section',
			[
				'key'         => 'logo_url',
				'description' => __( 'Optional square logo URL displayed in Neora admin headers. Leave empty to use the brand monogram.', 'neora-core' ),
			]
		);

		add_settings_field(
			'brand_color',
			__( 'Brand Accent Color', 'neora-core' ),
			[ $this, 'render_color_field' ],
			self::PAGE_SLUG,
			'neora_general_branding_section',
			[
				'key'         => 'brand_color',
				'description' => __( 'Primary accent color applied to Neora admin buttons, active tabs, switches, and badges.', 'neora-core' ),
			]
		);

		add_settings_field(
			'dashboard_subtitle',
			__( 'Dashboard Subtitle', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_general_branding_section',
			[
				'key'         => 'dashboard_subtitle',
				'placeholder' => __( 'Modular WordPress platform foundation & module manager.', 'neora-core' ),
				'description' => __( 'Displayed beneath the main heading on the Modules Dashboard.', 'neora-core' ),
			]
		);

		add_settings_field(
			'settings_subtitle',
			__( 'Settings Header Subtitle', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_general_branding_section',
			[
				'key'         => 'settings_subtitle',
				'placeholder' => __( 'Manage branding, SMS gateway, and active module configurations.', 'neora-core' ),
				'description' => __( 'Displayed beneath the main heading on the Settings page.', 'neora-core' ),
			]
		);

		add_settings_field(
			'admin_footer_text',
			__( 'Admin Footer Text', 'neora-core' ),
			[ $this, 'render_text_field' ],
			self::PAGE_SLUG,
			'neora_general_branding_section',
			[
				'key'         => 'admin_footer_text',
				'placeholder' => __( 'Powered by Neora Studio', 'neora-core' ),
				'description' => __( 'Optional custom footer text displayed on Neora Core admin pages.', 'neora-core' ),
			]
		);

		add_settings_field(
			'show_version_badge',
			__( 'Version Badge', 'neora-core' ),
			[ $this, 'render_checkbox_field' ],
			self::PAGE_SLUG,
			'neora_general_branding_section',
			[
				'key'   => 'show_version_badge',
				'label' => __( 'Display the plugin version badge in the dashboard header', 'neora-core' ),
			]
		);

		add_settings_field(
			'show_system_info',
			__( 'System Info Card', 'neora-core' ),
			[ $this, 'render_checkbox_field' ],
			self::PAGE_SLUG,
			'neora_general_branding_section',
			[
				'key'   => 'show_system_info',
				'label' => __( 'Display the System version summary card on the dashboard', 'neora-core' ),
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
	 * @param mixed $input Raw general form input.
	 * @return array<string, string|bool>
	 */
	public function sanitize_settings( mixed $input ): array {
		return self::resolve_branding_service()->sanitize_settings( $input );
	}

	public function render_section_description(): void {
		echo '<p>' . esc_html__( 'Customize branding labels when deploying Neora Core on client websites.', 'neora-core' ) . '</p>';
	}

	/**
	 * @param array<string, string> $args
	 */
	public function render_text_field( array $args ): void {
		$key         = $args['key'] ?? '';
		$placeholder = $args['placeholder'] ?? '';
		$description = $args['description'] ?? '';
		$settings    = self::resolve_branding_service()->get_settings();
		$value       = (string) ( $settings[ $key ] ?? '' );
		?>
		<input
			type="text"
			id="<?php echo esc_attr( 'neora_general_' . $key ); ?>"
			name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
			value="<?php echo esc_attr( $value ); ?>"
			placeholder="<?php echo esc_attr( $placeholder ); ?>"
			class="regular-text"
		/>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param array{key?: string, options?: array<string, string>, description?: string} $args
	 */
	public function render_select_field( array $args ): void {
		$key         = $args['key'] ?? '';
		$options     = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : [];
		$description = $args['description'] ?? '';
		$settings    = self::resolve_branding_service()->get_settings();
		$current     = (string) ( $settings[ $key ] ?? '' );
		$id          = 'neora_general_' . $key;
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
	public function render_logo_field( array $args ): void {
		$key         = $args['key'] ?? 'logo_url';
		$description = $args['description'] ?? '';
		$settings    = self::resolve_branding_service()->get_settings();
		$value       = (string) ( $settings[ $key ] ?? '' );
		$id          = 'neora_general_' . $key;
		?>
		<div class="neora-logo-field">
			<div class="neora-logo-field__preview <?php echo '' !== $value ? 'has-logo' : ''; ?>" id="neora-logo-preview">
				<?php if ( '' !== $value ) : ?>
					<img src="<?php echo esc_url( $value ); ?>" alt="<?php esc_attr_e( 'Brand Logo Preview', 'neora-core' ); ?>" />
				<?php endif; ?>
			</div>
			<div class="neora-logo-field__controls">
				<input
					type="url"
					id="<?php echo esc_attr( $id ); ?>"
					name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
					value="<?php echo esc_attr( $value ); ?>"
					placeholder="https://example.com/logo.png"
					class="regular-text"
					dir="ltr"
				/>
				<button type="button" id="neora-select-logo-btn" class="neora-btn neora-btn--secondary">
					<?php esc_html_e( 'Select Logo', 'neora-core' ); ?>
				</button>
				<button type="button" id="neora-remove-logo-btn" class="neora-btn neora-btn--secondary" <?php echo '' === $value ? 'hidden' : ''; ?>>
					<?php esc_html_e( 'Remove', 'neora-core' ); ?>
				</button>
			</div>
		</div>
		<?php if ( '' !== $description ) : ?>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param array<string, string> $args
	 */
	public function render_color_field( array $args ): void {
		$key         = $args['key'] ?? 'brand_color';
		$description = $args['description'] ?? '';
		$settings    = self::resolve_branding_service()->get_settings();
		$value       = BrandingService::sanitize_hex_color( $settings[ $key ] ?? '' ) ?: BrandingService::DEFAULT_COLOR;
		$id          = 'neora_general_' . $key;
		?>
		<div class="neora-color-field">
			<input
				type="color"
				id="<?php echo esc_attr( $id . '_picker' ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				class="neora-color-field__picker"
				aria-label="<?php esc_attr_e( 'Brand Color Picker', 'neora-core' ); ?>"
			/>
			<input
				type="text"
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( self::OPTION_KEY . '[' . $key . ']' ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				class="small-text neora-color-field__hex"
				maxlength="7"
				dir="ltr"
			/>
			<button type="button" id="neora-reset-brand-color" class="neora-btn neora-btn--secondary">
				<?php esc_html_e( 'Reset Default', 'neora-core' ); ?>
			</button>
		</div>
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
		$settings = self::resolve_branding_service()->get_settings();
		$checked  = ! empty( $settings[ $key ] );
		$id       = 'neora_general_' . $key;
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

	public static function resolve_branding_service(): BrandingService {
		$app = Bootstrap::app();
		if ( $app && $app->container()->has( 'neora.branding' ) ) {
			/** @var BrandingService $service */
			$service = $app->container()->get( 'neora.branding' );
			return $service;
		}

		return new BrandingService();
	}
}
