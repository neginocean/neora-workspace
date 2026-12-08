<?php
/**
 * Admin Settings Page Module (Tabbed Settings Shell Coordinator).
 *
 * Delegates domain-specific sections, fields, sanitization, and AJAX tools to
 * focused tab handlers implementing SettingsTabInterface.
 *
 * @package NeoraStudio\NeoraCore\Admin
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Admin;

use NeoraStudio\NeoraCore\Admin\Settings\GeneralSettingsTab;
use NeoraStudio\NeoraCore\Admin\Settings\RegionalSettingsTab;
use NeoraStudio\NeoraCore\Admin\Settings\SettingsTabInterface;
use NeoraStudio\NeoraCore\Admin\Settings\SmsSettingsTab;
use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Core\Container;
use NeoraStudio\NeoraCore\Core\HookRegistry;
use NeoraStudio\NeoraCore\Core\ModuleMetadataInterface;
use NeoraStudio\NeoraCore\Services\Branding\BrandingService;
use NeoraStudio\NeoraCore\Services\Currency\CurrencyService;
use NeoraStudio\NeoraCore\Services\Sms\SmsSettings;

final class SettingsPage implements ModuleMetadataInterface {

	public const OPTION_KEY          = SmsSettings::OPTION_KEY;
	public const GENERAL_OPTION_KEY  = GeneralSettingsTab::OPTION_KEY;
	public const REGIONAL_OPTION_KEY = RegionalSettingsTab::OPTION_KEY;

	private const PAGE_SLUG = 'neora-core-settings';

	private GeneralSettingsTab $general_tab;
	private RegionalSettingsTab $regional_tab;
	private SmsSettingsTab $sms_tab;

	public function __construct(
		?GeneralSettingsTab $general_tab = null,
		?RegionalSettingsTab $regional_tab = null,
		?SmsSettingsTab $sms_tab = null
	) {
		$this->general_tab  = $general_tab ?? new GeneralSettingsTab();
		$this->regional_tab = $regional_tab ?? new RegionalSettingsTab();
		$this->sms_tab      = $sms_tab ?? new SmsSettingsTab();
	}

	public function get_key(): string {
		return 'neora/settings-page';
	}

	public function get_name(): string {
		return __( 'Platform Settings', 'neora-core' );
	}

	public function get_description(): string {
		return __( 'Modular tabbed configuration for branding, regional currency, SMS gateways, and active integrations.', 'neora-core' );
	}

	public function is_core(): bool {
		return true;
	}

	public function is_default_enabled(): bool {
		return true;
	}

	public function get_missing_dependencies(): array {
		return [];
	}

	public function has_rewrite_rules(): bool {
		return false;
	}

	public function register( Container $container ): void {}

	public function boot( HookRegistry $hooks ): void {
		$hooks->action( 'admin_menu', [ $this, 'register_submenu' ], 20 );
		$hooks->action( 'admin_init', [ $this, 'register_settings' ] );
		$hooks->action( 'admin_notices', [ $this, 'render_secretbox_notice' ] );
		$hooks->filter( 'pre_add_option_' . self::OPTION_KEY, [ $this, 'encrypt_password_before_add' ], 10, 1 );
		$hooks->filter( 'pre_update_option_' . self::OPTION_KEY, [ $this, 'encrypt_password_before_save' ], 10, 2 );
		$hooks->action( 'wp_ajax_neora_test_sms', [ $this, 'handle_ajax_test_sms' ] );
		$hooks->action( 'wp_ajax_neora_sms_queue_action', [ $this, 'handle_ajax_queue_action' ] );
	}

	public function register_submenu(): void {
		add_submenu_page(
			'neora-core',
			__( 'Neora Core Settings', 'neora-core' ),
			__( 'Settings', 'neora-core' ),
			'manage_options',
			self::PAGE_SLUG,
			[ $this, 'render_settings_page' ]
		);
	}

	/**
	 * Return built-in structured tab instances keyed by tab slug.
	 *
	 * @return array<string, SettingsTabInterface>
	 */
	public function get_builtin_tabs(): array {
		return [
			$this->general_tab->get_slug()  => $this->general_tab,
			$this->regional_tab->get_slug() => $this->regional_tab,
			$this->sms_tab->get_slug()      => $this->sms_tab,
		];
	}

	/**
	 * Return registered settings tabs (extensible via 'neora_core_settings_tabs').
	 *
	 * @return array<string, array{title: string, description?: string, callback?: callable, wrap_card?: bool}>
	 */
	public static function get_tabs(): array {
		$instance = new self();
		return $instance->resolve_tabs();
	}

	/**
	 * Build the full tab map using active tab handler instances.
	 *
	 * @return array<string, array{title: string, description?: string, callback?: callable, wrap_card?: bool}>
	 */
	public function resolve_tabs(): array {
		$tabs = [];
		foreach ( $this->get_builtin_tabs() as $slug => $tab ) {
			$tabs[ $slug ] = [
				'title'       => $tab->get_title(),
				'description' => $tab->get_description(),
				'callback'    => [ $tab, 'render' ],
				'wrap_card'   => false,
			];
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_core_settings_tabs', $tabs );
			if ( is_array( $filtered ) && ! empty( $filtered ) ) {
				$sanitized = [];
				foreach ( $filtered as $raw_slug => $tab_def ) {
					if ( ! is_string( $raw_slug ) || ! is_array( $tab_def ) ) {
						continue;
					}

					$clean_slug = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $raw_slug ) );
					if ( ! is_string( $clean_slug ) || '' === $clean_slug ) {
						continue;
					}

					$raw_title = $tab_def['title'] ?? '';
					$title     = is_scalar( $raw_title )
						? ( function_exists( 'sanitize_text_field' ) ? trim( sanitize_text_field( (string) $raw_title ) ) : trim( strip_tags( (string) $raw_title ) ) )
						: '';
					if ( '' === $title ) {
						continue;
					}

					$entry = [ 'title' => $title ];
					if ( isset( $tab_def['description'] ) && is_scalar( $tab_def['description'] ) ) {
						$entry['description'] = function_exists( 'sanitize_text_field' )
							? trim( sanitize_text_field( (string) $tab_def['description'] ) )
							: trim( strip_tags( (string) $tab_def['description'] ) );
					}
					if ( isset( $tab_def['callback'] ) && ! is_string( $tab_def['callback'] ) && is_callable( $tab_def['callback'] ) ) {
						$entry['callback'] = $tab_def['callback'];
					}
					if ( array_key_exists( 'wrap_card', $tab_def ) ) {
						$entry['wrap_card'] = (bool) $tab_def['wrap_card'];
					}

					$sanitized[ $clean_slug ] = $entry;
				}

				if ( ! empty( $sanitized ) ) {
					return $sanitized;
				}
			}
		}

		return $tabs;
	}

	public function register_settings(): void {
		foreach ( $this->get_builtin_tabs() as $tab ) {
			$tab->register();
		}
	}

	/**
	 * @return array<string, string|bool>
	 */
	public static function get_default_general_settings(): array {
		return BrandingService::get_default_settings();
	}

	/**
	 * @return array<string, string|bool>
	 */
	public static function get_general_settings(): array {
		return GeneralSettingsTab::resolve_branding_service()->get_settings();
	}

	/**
	 * @param mixed $input Raw general form input.
	 * @return array<string, string|bool>
	 */
	public function sanitize_general_settings( mixed $input ): array {
		return $this->general_tab->sanitize_settings( $input );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_regional_settings(): array {
		return CurrencyService::get_settings();
	}

	/**
	 * @param mixed $input Raw regional form input.
	 * @return array<string, mixed>
	 */
	public function sanitize_regional_settings( mixed $input ): array {
		return $this->regional_tab->sanitize_settings( $input );
	}

	public static function is_password_defined_in_config(): bool {
		return SmsSettings::is_password_defined_in_config();
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_default_settings(): array {
		return SmsSettings::get_default_settings();
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		return SmsSettings::get_settings();
	}

	public function encrypt_password_before_add( mixed $value ): mixed {
		return $this->sms_tab->encrypt_secrets_before_save( $value, null );
	}

	public function encrypt_password_before_save( mixed $value, mixed $old_value = null ): mixed {
		return $this->sms_tab->encrypt_secrets_before_save( $value, $old_value );
	}

	public function render_secretbox_notice(): void {
		$this->sms_tab->render_secretbox_notice();
	}

	/**
	 * @param mixed $input Raw form input.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( mixed $input ): array {
		return $this->sms_tab->sanitize_settings( $input );
	}

	public function handle_ajax_test_sms(): void {
		$this->sms_tab->handle_ajax_test_sms();
	}

	public function handle_ajax_queue_action(): void {
		$this->sms_tab->handle_ajax_queue_action();
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'neora-core' ) );
		}

		$tabs = $this->resolve_tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_tab    = isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : '';
		$active_tab = array_key_exists( $raw_tab, $tabs ) ? $raw_tab : (string) array_key_first( $tabs );

		$branding          = $this->get_branding_service();
		$branding_settings = $branding->get_settings();
		$brand_name        = $branding->get_display_brand_name();
		$settings_subtitle = $branding->get_settings_subtitle();
		$brand_logo_url    = (string) ( $branding_settings['logo_url'] ?? '' );
		$brand_monogram    = $branding->get_monogram( $brand_name );
		$builtin_tabs      = $this->get_builtin_tabs();

		$plugin_path       = defined( 'NEORA_CORE_PATH' ) ? NEORA_CORE_PATH : dirname( __DIR__, 2 ) . '/';
		$view              = $plugin_path . 'views/admin/settings.php';
		if ( is_file( $view ) ) {
			require $view;
		}
	}

	private function get_branding_service(): BrandingService {
		return GeneralSettingsTab::resolve_branding_service();
	}
}
