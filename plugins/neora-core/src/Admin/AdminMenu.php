<?php
/**
 * Neora Core — Admin Menu & Module Control Dashboard.
 *
 * @package NeoraStudio\NeoraCore\Admin
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Admin;

use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Core\Container;
use NeoraStudio\NeoraCore\Core\HookRegistry;
use NeoraStudio\NeoraCore\Core\ModuleMetadataInterface;
use NeoraStudio\NeoraCore\Core\ModuleStateStore;
use NeoraStudio\NeoraCore\Core\ModuleInterface;
use NeoraStudio\NeoraCore\Modules\Account\SupportTicketService;
use NeoraStudio\NeoraCore\Modules\Account\UserPanelModule;
use NeoraStudio\NeoraCore\Modules\Portfolio\PortfolioModule;
use NeoraStudio\NeoraCore\Modules\Services\ServicesModule;
use NeoraStudio\NeoraCore\Services\Branding\BrandingService;
use NeoraStudio\NeoraCore\Services\Currency\CurrencyService;
use NeoraStudio\NeoraCore\Services\Sms\Providers\MelipayamakProvider;
use NeoraStudio\NeoraCore\Services\Sms\Providers\TwilioProvider;
use NeoraStudio\NeoraCore\Services\Sms\Providers\WebhookProvider;
use NeoraStudio\NeoraCore\Services\Sms\SmsManager;
use NeoraStudio\NeoraCore\Services\Sms\SmsQueue;
use NeoraStudio\NeoraCore\Services\Sms\SmsSettings;

final class AdminMenu implements ModuleMetadataInterface {

	public function get_key(): string {
		return 'neora/admin-menu';
	}

	public function get_name(): string {
		return __( 'Admin Dashboard', 'neora-core' );
	}

	public function get_description(): string {
		return __( 'Core admin menu, system status, and module toggle panel.', 'neora-core' );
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
		$hooks->action( 'admin_menu', [ $this, 'register_menu' ] );
		$hooks->action( 'admin_post_neora_save_modules', [ $this, 'handle_save_modules' ] );
		$hooks->action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
		$hooks->filter( 'admin_footer_text', [ $this, 'filter_admin_footer_text' ] );
	}

	public function register_menu(): void {
		$branding   = $this->get_branding_service();
		$settings   = $branding->get_settings();
		$menu_label = $branding->get_menu_label();
		$menu_icon  = (string) ( $settings['menu_icon'] ?? BrandingService::DEFAULT_ICON );

		add_menu_page(
			$menu_label,
			$menu_label,
			'manage_options',
			'neora-core',
			[ $this, 'render_dashboard' ],
			$menu_icon,
			30
		);
	}

	/**
	 * Load admin CSS/JS strictly on Neora Core pages and Neora CPT screens.
	 */
	public function enqueue_admin_assets(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}

		$is_neora_page  = str_contains( (string) $screen->id, 'neora-core' );
		$is_neora_cpt   = in_array(
			(string) $screen->post_type,
			[ ServicesModule::CPT, PortfolioModule::CPT ],
			true
		);
		$is_ticket_cpt  = SupportTicketService::POST_TYPE === (string) $screen->post_type;

		if ( ! $is_neora_page && ! $is_neora_cpt && ! $is_ticket_cpt ) {
			return;
		}

		$branding = $this->get_branding_service();

		wp_enqueue_style(
			'neora-core-admin',
			NEORA_CORE_URL . 'assets/admin/neora-admin.css',
			[],
			NEORA_CORE_VERSION
		);

		if ( function_exists( 'wp_add_inline_style' ) ) {
			wp_add_inline_style( 'neora-core-admin', $branding->build_inline_css() . "\n" . $this->build_admin_layout_css() );
		}

		if ( $is_neora_cpt ) {
			if ( function_exists( 'wp_enqueue_media' ) ) {
				wp_enqueue_media();
			}
			wp_enqueue_script(
				'neora-core-metabox-media',
				NEORA_CORE_URL . 'assets/admin/neora-metabox-media.js',
				[],
				NEORA_CORE_VERSION,
				true
			);
			wp_localize_script(
				'neora-core-metabox-media',
				'neoraMetaboxMediaData',
				[
					'selectCoverTitle' => __( 'Select Cover Image', 'neora-core' ),
					'useThisCover'     => __( 'Use this image', 'neora-core' ),
				]
			);
		}

		if ( $is_neora_page ) {
			if ( str_contains( (string) $screen->id, 'neora-core-settings' ) && function_exists( 'wp_enqueue_media' ) ) {
				wp_enqueue_media();
			}

			wp_enqueue_script(
				'neora-core-admin',
				NEORA_CORE_URL . 'assets/admin/neora-admin.js',
				[],
				NEORA_CORE_VERSION,
				true
			);

			$ticket_service = new SupportTicketService();
			$tickets_rest   = function_exists( 'rest_url' )
				? (string) rest_url( UserPanelModule::REST_NAMESPACE . '/account/tickets' )
				: '';

			wp_localize_script(
				'neora-core-admin',
				'neoraAdminData',
				[
					'ajaxUrl'            => admin_url( 'admin-ajax.php' ),
					'testSmsNonce'       => wp_create_nonce( 'neora_test_sms' ),
					'defaultColor'       => BrandingService::DEFAULT_COLOR,
					'ticketsBaseUrl'     => $tickets_rest,
					'restNonce'          => wp_create_nonce( 'wp_rest' ),
					'ticketCategories'   => $ticket_service->get_categories(),
					'ticketPriorities'   => $ticket_service->get_priorities(),
					'ticketStatuses'     => $ticket_service->get_statuses(),
					'maxAttachments'     => SupportTicketService::MAX_ATTACHMENTS_PER_MESSAGE,
					'maxAttachmentBytes' => SupportTicketService::MAX_ATTACHMENT_BYTES,
					'i18n'               => [
						'enterMobile'       => __( 'Please enter a valid mobile number first.', 'neora-core' ),
						'sending'           => __( 'Sending...', 'neora-core' ),
						'genericError'      => __( 'An unexpected error occurred while sending the test SMS.', 'neora-core' ),
						'selectLogoTitle'   => __( 'Select Brand Logo', 'neora-core' ),
						'useThisLogo'       => __( 'Use this logo', 'neora-core' ),
						'loadingTickets'    => __( 'Loading tickets...', 'neora-core' ),
						'noTicketsFound'    => __( 'No support tickets match the selected filters.', 'neora-core' ),
						'selectTicketHint'  => __( 'Select a ticket from the queue to view full details, attachments, messaging thread, and audit history.', 'neora-core' ),
						'customerLabel'     => __( 'Customer', 'neora-core' ),
						'departmentLabel'   => __( 'Department', 'neora-core' ),
						'priorityLabel'     => __( 'Priority', 'neora-core' ),
						'statusLabel'       => __( 'Status', 'neora-core' ),
						'saveMeta'          => __( 'Save Ticket Meta', 'neora-core' ),
						'metaUpdated'       => __( 'Ticket metadata updated.', 'neora-core' ),
						'originalMessage'   => __( 'Original Message', 'neora-core' ),
						'attachmentsLabel'  => __( 'Attachments', 'neora-core' ),
						'downloadFile'      => __( 'Download', 'neora-core' ),
						'replyPlaceholder'  => __( 'Write your response to the customer...', 'neora-core' ),
						'sendReply'         => __( 'Send Reply', 'neora-core' ),
						'replyAndClose'     => __( 'Send Reply & Close', 'neora-core' ),
						'reopenTicket'      => __( 'Reopen Ticket', 'neora-core' ),
						'ticketClosed'      => __( 'This ticket is closed. Reopen it to send another reply.', 'neora-core' ),
						'historyLog'        => __( 'Historical Audit Log', 'neora-core' ),
						'noHistory'         => __( 'No historical events recorded yet.', 'neora-core' ),
						'tooManyFiles'      => __( 'You can attach up to 3 files per message.', 'neora-core' ),
						'fileTooLarge'      => __( 'Each attached file must be 5 MB or smaller.', 'neora-core' ),
						'invalidFileType'   => __( 'Allowed attachment types: JPG, PNG, WebP, GIF, PDF, TXT, CSV, and ZIP.', 'neora-core' ),
						'removeFile'        => __( 'Remove', 'neora-core' ),
						'staffBadge'        => __( 'Staff', 'neora-core' ),
					],
				]
			);
		}
	}

	public function render_dashboard(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'neora-core' ) );
		}

		$app     = Bootstrap::app();
		$manager = $app?->module_manager();
		$modules = $manager ? $manager->all() : [];

		/** @var ModuleStateStore $state_store */
		$state_store = ( $app && $app->container()->has( 'neora.module_state' ) )
			? $app->container()->get( 'neora.module_state' )
			: new ModuleStateStore();

		$effective_states   = $state_store->get_effective_states( $modules );
		$saved_states       = $state_store->get_saved_states();
		$branding           = $this->get_branding_service();
		$branding_settings  = $branding->get_settings();
		$page_title         = $branding->get_display_brand_name();
		$dashboard_subtitle = $branding->get_dashboard_subtitle();
		$brand_logo_url     = (string) ( $branding_settings['logo_url'] ?? '' );
		$brand_monogram     = $branding->get_monogram( $page_title );
		$show_version_badge = ! empty( $branding_settings['show_version_badge'] );
		$show_system_info   = ! empty( $branding_settings['show_system_info'] );

		$dependency_errors      = [];
		$declared_dependencies  = [];
		$dependent_modules      = [];
		$has_internal_dep_block = false;

		foreach ( $modules as $key => $module ) {
			$external_errors = $module instanceof ModuleMetadataInterface
				? $module->get_missing_dependencies()
				: [];
			$internal_errors = $manager ? $manager->get_dependency_errors( $key ) : [];

			if ( ! empty( $internal_errors ) ) {
				$has_internal_dep_block = true;
			}

			$dependency_errors[ $key ] = array_values(
				array_unique( array_merge( $external_errors, $internal_errors ) )
			);

			if ( $manager ) {
				$deps = $manager->get_dependencies( $key );
				if ( ! empty( $deps ) ) {
					$labels = [];
					foreach ( $deps as $dep_key ) {
						$dep_mod  = $modules[ $dep_key ] ?? null;
						$labels[] = $dep_mod instanceof ModuleMetadataInterface
							? $dep_mod->get_name()
							: $dep_key;
					}
					$declared_dependencies[ $key ] = $labels;
				}

				$rev_deps = $manager->get_dependents( $key );
				if ( ! empty( $rev_deps ) ) {
					$rev_labels = [];
					foreach ( $rev_deps as $rev_key ) {
						$rev_mod      = $modules[ $rev_key ] ?? null;
						$rev_labels[] = $rev_mod instanceof ModuleMetadataInterface
							? $rev_mod->get_name()
							: $rev_key;
					}
					$dependent_modules[ $key ] = $rev_labels;
				}
			}
		}

		$module_groups     = $this->categorize_modules( $modules );
		$platform_overview = $this->build_platform_overview( $manager );

		$plugin_path = defined( 'NEORA_CORE_PATH' ) ? NEORA_CORE_PATH : dirname( __DIR__, 2 ) . '/';
		$view        = $plugin_path . 'views/admin/dashboard.php';

		if ( is_file( $view ) ) {
			require $view;
		}
	}

	/**
	 * Organize registered modules into semantic ecosystem groups.
	 *
	 * @param array<string, ModuleInterface> $modules Registered module map.
	 * @return array<string, array{title: string, description: string, modules: array<string, ModuleInterface>}>
	 */
	public function categorize_modules( array $modules ): array {
		$groups = [
			'features'     => [
				'title'       => __( 'Feature Modules', 'neora-core' ),
				'description' => __( 'Optional website features that can be enabled or disabled per project.', 'neora-core' ),
				'modules'     => [],
			],
			'integrations' => [
				'title'       => __( 'Ecosystem Bridges', 'neora-core' ),
				'description' => __( 'Integrations connecting third-party WordPress plugins with Neora Core.', 'neora-core' ),
				'modules'     => [],
			],
			'core'         => [
				'title'       => __( 'Core Infrastructure', 'neora-core' ),
				'description' => __( 'Essential platform modules kept active to power administration and configuration.', 'neora-core' ),
				'modules'     => [],
			],
		];

		$bridge_keys = [ 'neora/woocommerce', 'neora/polylang' ];

		foreach ( $modules as $key => $module ) {
			$is_core = $module instanceof ModuleMetadataInterface && $module->is_core();
			$group   = $is_core
				? 'core'
				: ( in_array( $key, $bridge_keys, true ) ? 'integrations' : 'features' );

			if ( function_exists( 'apply_filters' ) ) {
				$filtered = apply_filters( 'neora_core_dashboard_module_group', $group, $key, $module );
				if ( is_string( $filtered ) && array_key_exists( $filtered, $groups ) ) {
					$group = $filtered;
				}
			}

			$groups[ $group ]['modules'][ $key ] = $module;
		}

		return $groups;
	}

	/**
	 * Build at-a-glance status metrics for the dashboard Platform Overview card.
	 *
	 * @return array<string, mixed>
	 */
	public function build_platform_overview( ?\NeoraStudio\NeoraCore\Core\ModuleManager $manager = null ): array {
		$app         = Bootstrap::app();
		$manager     = $manager ?? $app?->module_manager();
		$sms_config  = SmsSettings::get_settings();
		$sms_manager = ( $app && $app->container()->has( 'neora.sms_manager' ) )
			? $app->container()->get( 'neora.sms_manager' )
			: new SmsManager(
				[
					new MelipayamakProvider(),
					new TwilioProvider(),
					new WebhookProvider(),
				]
			);

		$providers     = $sms_manager->get_provider_options();
		$primary_key   = (string) ( $sms_config['default_provider'] ?? 'melipayamak' );
		$fallback_key  = (string) ( $sms_config['international_provider'] ?? '' );
		$primary_label = $providers[ $primary_key ] ?? $primary_key;
		$fallback_lbl  = '' !== $fallback_key ? ( $providers[ $fallback_key ] ?? $fallback_key ) : __( 'None (Primary only)', 'neora-core' );

		$queue = ( $app && $app->container()->has( 'neora.sms_queue' ) )
			? $app->container()->get( 'neora.sms_queue' )
			: new SmsQueue( $sms_manager );

		$currency_service = ( $app && $app->container()->has( 'neora.currency' ) )
			? $app->container()->get( 'neora.currency' )
			: new CurrencyService();
		$active_currency  = $currency_service->get_currency();
		$reg_settings     = CurrencyService::get_settings();

		$bridge_keys   = [ 'neora/woocommerce', 'neora/polylang' ];
		$active_bridge = 0;
		$total_bridge  = 0;
		if ( $manager ) {
			$all = $manager->all();
			foreach ( $bridge_keys as $bkey ) {
				if ( isset( $all[ $bkey ] ) ) {
					++$total_bridge;
					if ( $manager->is_active( $bkey ) ) {
						++$active_bridge;
					}
				}
			}
		}

		$ticket_stats = ( new SupportTicketService() )->get_inbox_stats();

		return [
			'sms_provider_key'     => $primary_key,
			'sms_provider_label'   => $primary_label,
			'sms_fallback_label'   => $fallback_lbl,
			'sms_sandbox_mode'     => ! empty( $sms_config['sandbox_mode'] ),
			'secret_decrypt_error' => SmsSettings::has_secret_decrypt_error(),
			'queue_stats'          => $queue->get_stats(),
			'ticket_stats'         => $ticket_stats,
			'currency_code'        => (string) ( $active_currency['code'] ?? 'IRT' ),
			'currency_sample'      => $currency_service->format( '1500000' ),
			'default_country'      => (string) ( $reg_settings['default_country'] ?? 'IR' ),
			'active_bridges'       => $active_bridge,
			'total_bridges'        => $total_bridge,
			'settings_sms_url'     => admin_url( 'admin.php?page=neora-core-settings&tab=sms' ),
			'settings_queue_url'   => admin_url( 'admin.php?page=neora-core-settings&tab=sms#neora-sms-queue-card' ),
			'settings_region_url'  => admin_url( 'admin.php?page=neora-core-settings&tab=regional' ),
			'settings_brand_url'   => admin_url( 'admin.php?page=neora-core-settings&tab=general' ),
			'tickets_url'          => admin_url( 'admin.php?page=neora-core-tickets' ),
		];
	}

	/**
	 * Scoped RTL-safe CSS for Phase 0B dashboard overview & grouped module sections.
	 */
	public function build_admin_layout_css(): string {
		return '.neora-admin-wrap .neora-overview-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}'
			. '.neora-admin-wrap .neora-stat{display:flex;flex-direction:column;gap:8px}'
			. '.neora-admin-wrap .neora-stat__badges{display:flex;flex-wrap:wrap;align-items:center;gap:6px}'
			. '.neora-admin-wrap .neora-stat__meta{font-size:12px;opacity:.8}'
			. '.neora-admin-wrap .neora-stat__link{margin-block-start:auto;font-size:12px;font-weight:600;text-decoration:none;color:var(--neora-primary,#4f46e5)}'
			. '.neora-admin-wrap .neora-module-group{margin-block-start:22px}'
			. '.neora-admin-wrap .neora-module-group:first-of-type{margin-block-start:8px}'
			. '.neora-admin-wrap .neora-module-group__header{margin-block-end:12px;padding-block-end:8px;border-block-end:1px solid rgba(15,23,42,.08)}'
			. '.neora-admin-wrap .neora-module-group__title{margin:0 0 4px;font-size:15px;font-weight:600}'
			. '.neora-admin-wrap .neora-module-group__desc{margin:0;font-size:12.5px;opacity:.78}'
			. '.neora-admin-wrap .neora-module-card__desc--spaced{margin-block-start:10px}'
			. '.neora-admin-wrap .neora-module-card__meta{margin-block-start:6px;font-size:12px}'
			. '.neora-admin-wrap .neora-submit-row{margin-block-start:20px}'
			. '.neora-admin-wrap .neora-gateway-status__items{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px}'
			. '.neora-admin-wrap .neora-gateway-status__item{display:flex;flex-direction:column;gap:6px;padding:10px 12px;border-radius:8px;background:rgba(15,23,42,.03)}'
			. '.neora-admin-wrap .neora-gateway-status__value{font-size:13.5px}';
	}

	public function handle_save_modules(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'neora-core' ) );
		}

		check_admin_referer( 'neora_save_modules' );

		$app     = Bootstrap::app();
		$manager = $app?->module_manager();

		if ( null === $manager ) {
			wp_safe_redirect( admin_url( 'admin.php?page=neora-core' ) );
			exit;
		}

		/** @var ModuleStateStore $state_store */
		$state_store = $app->container()->has( 'neora.module_state' )
			? $app->container()->get( 'neora.module_state' )
			: new ModuleStateStore();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified via check_admin_referer above.
		$raw_modules = isset( $_POST['neora_modules'] ) && is_array( $_POST['neora_modules'] )
			? wp_unslash( $_POST['neora_modules'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: [];

		$submitted = [];
		foreach ( $manager->all() as $key => $module ) {
			$submitted[ $key ] = ! empty( $raw_modules[ $key ] );
		}

		$state_store->save_states( $submitted, $manager->all() );

		wp_safe_redirect(
			add_query_arg(
				[
					'page'          => 'neora-core',
					'modules_saved' => '1',
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Replace the WordPress admin footer text on Neora screens when configured.
	 */
	public function filter_admin_footer_text( string $text ): string {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! str_contains( (string) $screen->id, 'neora-core' ) ) {
			return $text;
		}

		$settings    = $this->get_branding_service()->get_settings();
		$footer_text = trim( (string) ( $settings['admin_footer_text'] ?? '' ) );

		return '' !== $footer_text ? esc_html( $footer_text ) : $text;
	}

	private function get_branding_service(): BrandingService {
		$app = Bootstrap::app();
		if ( $app && $app->container()->has( 'neora.branding' ) ) {
			/** @var BrandingService $service */
			$service = $app->container()->get( 'neora.branding' );
			return $service;
		}

		return new BrandingService();
	}
}