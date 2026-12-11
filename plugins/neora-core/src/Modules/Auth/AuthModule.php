<?php
/**
 * Neora Core — Passwordless OTP Authentication Module.
 *
 * @package NeoraStudio\NeoraCore\Modules\Auth
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Auth;

use NeoraStudio\NeoraCore\Admin\Settings\AuthSettingsTab;
use NeoraStudio\NeoraCore\Contracts\AdapterRegistry;
use NeoraStudio\NeoraCore\Contracts\ViewModels\AuthViewModel;
use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Core\Container;
use NeoraStudio\NeoraCore\Core\HookRegistry;
use NeoraStudio\NeoraCore\Core\ModuleMetadataInterface;
use NeoraStudio\NeoraCore\Modules\Account\AccountService;
use NeoraStudio\NeoraCore\Modules\Multilingual\PolylangModule;
use NeoraStudio\NeoraCore\Services\Currency\CurrencyService;
use NeoraStudio\NeoraCore\Services\Frontend\FrontendAssets;
use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;
use NeoraStudio\NeoraCore\Services\Sms\OtpManager;
use NeoraStudio\NeoraCore\Services\Sms\PhoneNumber;
use NeoraStudio\NeoraCore\Services\Sms\SmsManager;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class AuthModule implements ModuleMetadataInterface {

	/**
	 * Module identifier.
	 */
	public const KEY = 'neora/auth';

	/**
	 * User meta key storing the normalized mobile number.
	 */
	public const META_MOBILE = '_neora_mobile';

	/**
	 * REST API namespace.
	 */
	public const REST_NAMESPACE = 'neora/v1';

	/**
	 * Shortcode tag for SMS OTP authentication UI.
	 */
	public const SHORTCODE_AUTH = 'neora_auth';

	/**
	 * Shared frontend asset handle for Phase 2 Auth & Account UI.
	 */
	public const FRONTEND_HANDLE = 'neora-core-auth-account';

	/**
	 * Maximum OTP requests allowed per IP within the rate-limit window.
	 */
	private const IP_RATE_LIMIT_MAX = 10;

	/**
	 * Maximum OTP verification attempts allowed per IP within the rate-limit window.
	 */
	private const VERIFY_IP_RATE_LIMIT_MAX = 15;

	/**
	 * IP rate-limit window in seconds (10 minutes).
	 */
	private const IP_RATE_LIMIT_WINDOW = 600;

	/**
	 * WordPress capabilities that must never log in passwordlessly via SMS OTP.
	 *
	 * @var list<string>
	 */
	public const PRIVILEGED_CAPABILITIES = [
		'manage_options',
		'edit_others_posts',
		'manage_woocommerce',
		'manage_neora_tickets',
		'edit_users',
		'delete_users',
		'promote_users',
		'create_users',
		'activate_plugins',
		'install_plugins',
		'edit_themes',
		'switch_themes',
		'manage_network',
	];

	private ?OtpManager $otp_manager;
	private ?ModernAuthController $modern_auth = null;

	public function __construct( ?OtpManager $otp_manager = null ) {
		$this->otp_manager = $otp_manager;
	}

	public function get_key(): string {      
		return self::KEY;      
	}

    public function get_name(): string {
        return __( 'OTP Authentication', 'neora-core' );
    }

	 public function get_description(): string {
        return __( 'Passwordless mobile OTP login and user provisioning via REST API.', 'neora-core' );
    }

	public function is_core(): bool {
		return false;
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
	/**
	 * Resolve shared services from the DI container.
	 */
	public function register( Container $container ): void {
		if ( null === $this->otp_manager && $container->has( 'neora.otp' ) ) {
			/** @var OtpManager $otp */
			$otp               = $container->get( 'neora.otp' );
			$this->otp_manager = $otp;
		}
	}

	/**
	 * Attach WordPress hooks.
	 */
	public function boot( HookRegistry $hooks ): void {
		$hooks->action( 'rest_api_init', [ $this, 'register_rest_routes' ] );
		$hooks->action( 'rest_api_init', [ $this->get_modern_auth_controller(), 'register_rest_routes' ] );
		$hooks->action( 'init', [ $this, 'register_shortcodes' ] );
		$hooks->action( 'wp_enqueue_scripts', [ self::class, 'register_frontend_assets' ], 10 );
		$hooks->action( 'admin_init', [ $this, 'register_auth_settings_tab' ], 20 );
		$hooks->filter( 'neora_core_settings_tabs', [ $this, 'filter_settings_tabs' ], 20, 1 );
		$hooks->filter( 'pre_update_option_' . AuthSettings::OPTION_KEY, [ AuthSettings::class, 'encrypt_secrets_before_save' ], 10, 2 );
		$hooks->filter( 'pre_add_option_' . AuthSettings::OPTION_KEY, [ AuthSettings::class, 'encrypt_secrets_before_save' ], 10, 1 );
		$hooks->filter( 'neora_polylang_strings', [ $this, 'register_polylang_strings' ], 10, 1 );
		$hooks->filter( 'allowed_http_origins', [ $this, 'filter_allowed_http_origins' ], 20, 1 );
		$hooks->filter( 'allowed_redirect_hosts', [ $this, 'filter_allowed_redirect_hosts' ], 20, 2 );
		$hooks->filter( 'rest_allowed_cors_headers', [ $this, 'filter_rest_cors_headers' ], 20, 1 );
		$hooks->action( 'send_headers', [ $this, 'maybe_send_auth_coop_header' ], 20 );
	}

	/**
	 * @param mixed $strings Polylang registered strings.
	 * @return array<string, mixed>
	 */
	public function register_polylang_strings( mixed $strings ): array {
		$list     = is_array( $strings ) ? $strings : [];
		$settings = AuthSettings::get_settings();
		if ( ! empty( $settings['google_button_label'] ) && is_string( $settings['google_button_label'] ) ) {
			$list['auth_google_button_label'] = [
				'value'     => $settings['google_button_label'],
				'multiline' => false,
			];
		}
		return $list;
	}

	/**
	 * Allow credentialed REST calls from this site's HTTPS, www/apex, and Polylang language origins.
	 *
	 * @param mixed $origins Allowed HTTP origins.
	 * @return array<int, string>
	 */
	public function filter_allowed_http_origins( mixed $origins ): array {
		$list = is_array( $origins ) ? array_values( array_filter( $origins, 'is_string' ) ) : [];

		$req_origin = '';
		if ( function_exists( 'get_http_origin' ) ) {
			$req_origin = trim( (string) get_http_origin() );
		} elseif ( ! empty( $_SERVER['HTTP_ORIGIN'] ) && is_string( $_SERVER['HTTP_ORIGIN'] ) ) {
			$req_origin = trim( $_SERVER['HTTP_ORIGIN'] );
		}

		if ( '' !== $req_origin ) {
			$parsed = parse_url( $req_origin );
			if ( is_array( $parsed ) && ! empty( $parsed['scheme'] ) && ! empty( $parsed['host'] ) ) {
				$scheme = strtolower( (string) $parsed['scheme'] );
				$host   = strtolower( (string) $parsed['host'] );
				if ( in_array( $scheme, [ 'http', 'https' ], true ) && AuthSettings::is_allowed_site_host( $host, '' ) ) {
					$normalized = $scheme . '://' . $host . ( ! empty( $parsed['port'] ) ? ':' . (int) $parsed['port'] : '' );
					if ( ! in_array( $normalized, $list, true ) ) {
						$list[] = $normalized;
					}
				}
			}
		}

		return $list;
	}

	/**
	 * Permit safe redirects across www/apex aliases and Polylang language domains.
	 *
	 * @param mixed $hosts Allowed redirect hosts.
	 * @return array<int, string>
	 */
	public function filter_allowed_redirect_hosts( mixed $hosts, mixed $candidate_host = '' ): array {
		$list  = is_array( $hosts ) ? array_values( array_filter( $hosts, 'is_string' ) ) : [];
		$clean = is_string( $candidate_host ) ? strtolower( trim( $candidate_host ) ) : '';
		if ( '' !== $clean && AuthSettings::is_allowed_site_host( $clean, '' ) && ! in_array( $clean, $list, true ) ) {
			$list[] = $clean;
		}
		return $list;
	}

	/**
	 * Ensure REST CORS preflights accept Neora's locale and WP nonce headers.
	 *
	 * @param mixed $headers Allowed CORS header names.
	 * @return array<int, string>
	 */
	public function filter_rest_cors_headers( mixed $headers ): array {
		$list = is_array( $headers ) ? array_values( array_filter( $headers, 'is_string' ) ) : [];
		foreach ( [ 'X-WP-Nonce', 'X-Neora-Lang', 'Content-Type' ] as $req_header ) {
			if ( ! in_array( $req_header, $list, true ) ) {
				$list[] = $req_header;
			}
		}
		return $list;
	}

	/**
	 * Relax strict COOP on pages rendering Google GIS popup when Client-ID-only mode is active.
	 */
	public function maybe_send_auth_coop_header(): void {
		if ( headers_sent() || ( function_exists( 'is_admin' ) && is_admin() ) ) {
			return;
		}
		if ( ! AuthSettings::is_google_enabled() || 'gis_popup' !== AuthSettings::get_effective_google_mode() ) {
			return;
		}

		$is_guest    = ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in();
		$should_send = $is_guest;
		if ( ! $should_send && function_exists( 'has_shortcode' ) && isset( $GLOBALS['post'] ) && is_object( $GLOBALS['post'] ) && isset( $GLOBALS['post']->post_content ) ) {
			$should_send = has_shortcode( (string) $GLOBALS['post']->post_content, self::SHORTCODE_AUTH )
				|| has_shortcode( (string) $GLOBALS['post']->post_content, 'neora_account' );
		}
		if ( function_exists( 'apply_filters' ) ) {
			$should_send = (bool) apply_filters( 'neora_auth_send_coop_header', $should_send );
		}

		if ( $should_send ) {
			header( 'Cross-Origin-Opener-Policy: same-origin-allow-popups' );
		}
	}

	public function register_auth_settings_tab(): void {
		if ( class_exists( AuthSettingsTab::class ) ) {
			( new AuthSettingsTab() )->register();
		}
	}

	/**
	 * @param mixed $tabs Registered settings tabs.
	 * @return array<string, mixed>
	 */
	public function filter_settings_tabs( mixed $tabs ): array {
		$list = is_array( $tabs ) ? $tabs : [];
		if ( class_exists( AuthSettingsTab::class ) && ! isset( $list['auth'] ) ) {
			$auth_tab     = new AuthSettingsTab();
			$list['auth'] = [
				'title'       => $auth_tab->get_title(),
				'description' => $auth_tab->get_description(),
				'callback'    => [ $auth_tab, 'render' ],
				'wrap_card'   => false,
			];
		}
		return $list;
	}

	public function register_shortcodes(): void {
		if ( function_exists( 'add_shortcode' ) ) {
			add_shortcode( self::SHORTCODE_AUTH, [ $this, 'render_shortcode' ] );
		}
	}

	/**
	 * Register Phase 2 frontend assets cleanly without enqueuing until rendered.
	 */
	public static function register_frontend_assets(): void {
		$registry         = function_exists( 'neora_adapter_registry' ) ? neora_adapter_registry() : null;
		$has_adapter      = $registry instanceof AdapterRegistry && $registry->has_active();
		$use_core_styles  = ! $has_adapter || $registry->should_enqueue_core_styles();
		$use_core_scripts = ! $has_adapter || $registry->should_enqueue_core_scripts();

		$base_url = defined( 'NEORA_CORE_URL' ) ? NEORA_CORE_URL : '';
		$version  = defined( 'NEORA_CORE_VERSION' ) ? NEORA_CORE_VERSION : '0.1.0';
		$css_ver  = defined( 'NEORA_CORE_PATH' ) && is_file( NEORA_CORE_PATH . 'assets/frontend/neora-auth-account.css' )
			? (string) filemtime( NEORA_CORE_PATH . 'assets/frontend/neora-auth-account.css' )
			: $version;
		$js_ver   = defined( 'NEORA_CORE_PATH' ) && is_file( NEORA_CORE_PATH . 'assets/frontend/neora-auth-account.js' )
			? (string) filemtime( NEORA_CORE_PATH . 'assets/frontend/neora-auth-account.js' )
			: $version;

		if ( $use_core_styles && function_exists( 'wp_register_style' ) ) {
			wp_register_style(
				self::FRONTEND_HANDLE,
				$base_url . 'assets/frontend/neora-auth-account.css',
				[ FrontendAssets::STYLE_HANDLE ],
				$css_ver
			);
		}

		if ( $use_core_scripts && function_exists( 'wp_register_script' ) ) {
			wp_register_script(
				self::FRONTEND_HANDLE,
				$base_url . 'assets/frontend/neora-auth-account.js',
				[ FrontendAssets::SCRIPT_HANDLE ],
				$js_ver,
				true
			);

			if ( function_exists( 'wp_localize_script' ) ) {
				wp_localize_script(
					self::FRONTEND_HANDLE,
					'neoraAuthAccountConfig',
					self::get_frontend_auth_config()
				);
			}
		}
	}

	/**
	 * Ensure Phase 1 design system + Phase 2 auth/account assets are enqueued.
	 */
	public static function enqueue_frontend_assets(): void {
		neora_enqueue_ui();
		self::register_frontend_assets();

		$registry         = function_exists( 'neora_adapter_registry' ) ? neora_adapter_registry() : null;
		$has_adapter      = $registry instanceof AdapterRegistry && $registry->has_active();
		$use_core_styles  = ! $has_adapter || $registry->should_enqueue_core_styles();
		$use_core_scripts = ! $has_adapter || $registry->should_enqueue_core_scripts();

		if ( $use_core_styles && function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( self::FRONTEND_HANDLE );
		}
		if ( $use_core_scripts && function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( self::FRONTEND_HANDLE );
		} elseif ( $has_adapter ) {
			$assets = neora_frontend_assets();
			$assets->enqueue_sdk();
			$assets->localize_sdk_auth_config( self::get_frontend_auth_config() );
		}
	}

	/**
	 * Build canonical auth config shared cleanly by both AuthModule and UserPanelModule.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_shared_frontend_auth_config(): array {
		$auth_cfg = function_exists( 'neora_get_auth_config' ) ? neora_get_auth_config() : [];
		$rest     = static function ( string $route ): string {
			$raw = function_exists( 'rest_url' )
				? (string) rest_url( self::REST_NAMESPACE . $route )
				: AuthSettings::get_current_site_origin() . '/wp-json/' . self::REST_NAMESPACE . $route;
			return AuthSettings::normalize_rest_url( $raw );
		};

		$settings       = AuthSettings::get_settings();
		$google_enabled = AuthSettings::is_google_enabled();
		$google_mode    = $google_enabled ? AuthSettings::get_effective_google_mode() : 'gis_popup';
		$raw_label      = (string) ( $settings['google_button_label'] ?? __( 'Continue with Google', 'neora-core' ) );
		$google_label   = function_exists( 'neora_translate_string' ) ? neora_translate_string( $raw_label ) : $raw_label;

		return [
			'sendOtpUrl'            => AuthSettings::normalize_rest_url( (string) ( $auth_cfg['send_otp_url'] ?? $rest( '/auth/send-otp' ) ) ),
			'verifyOtpUrl'          => AuthSettings::normalize_rest_url( (string) ( $auth_cfg['verify_otp_url'] ?? $rest( '/auth/verify-otp' ) ) ),
			'countriesUrl'          => AuthSettings::normalize_rest_url( (string) ( $auth_cfg['countries_url'] ?? $rest( '/auth/countries' ) ) ),
			'authMethodsUrl'        => $rest( '/auth/methods' ),
			'emailLoginSendUrl'     => $rest( '/auth/email/send-otp' ),
			'emailLoginVerifyUrl'   => $rest( '/auth/email/verify-otp' ),
			'passwordLoginUrl'      => $rest( '/auth/password/login' ),
			'googleLoginUrl'        => $rest( '/auth/google' ),
			'googleStartUrl'        => ( $google_enabled && AuthSettings::has_google_client_secret() ) ? $rest( '/auth/google/start' ) : '',
			'googleRedirectUri'     => AuthSettings::get_google_redirect_uri(),
			'googleAuthMode'        => $google_mode,
			'googleClientId'        => $google_enabled ? AuthSettings::get_google_client_id() : '',
			'googleButtonLabel'     => $google_label,
			'passkeyLoginOptsUrl'   => $rest( '/auth/passkey/login/options' ),
			'passkeyLoginVerifyUrl' => $rest( '/auth/passkey/login/verify' ),
			'passkeyRegOptsUrl'     => $rest( '/auth/passkey/register/options' ),
			'passkeyRegVerifyUrl'   => $rest( '/auth/passkey/register/verify' ),
			'passkeysUrl'           => $rest( '/auth/passkeys' ),
			'recoveryRequestUrl'    => $rest( '/auth/recovery/request' ),
			'recoveryConfirmUrl'    => $rest( '/auth/recovery/confirm' ),
			'stepUpVerifyUrl'       => $rest( '/auth/step-up/verify' ),
			'devicesUrl'            => $rest( '/auth/devices' ),
			'deviceRevokeUrl'       => $rest( '/auth/devices/revoke' ),
			'restNonce'             => (string) ( $auth_cfg['rest_nonce'] ?? ( function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '' ) ),
			'defaultCountry'        => (string) ( $auth_cfg['default_country'] ?? PhoneNumber::get_default_country() ),
			'lang'                  => function_exists( 'neora_current_lang' ) ? neora_current_lang( 'slug' ) : '',
			'i18n'                  => [
				'invalidPhone'          => __( 'Please enter a valid mobile number.', 'neora-core' ),
				'invalidOtp'            => __( 'Please enter the 5-digit verification code.', 'neora-core' ),
				'verifying'             => __( 'Verifying...', 'neora-core' ),
				'saving'                => __( 'Saving...', 'neora-core' ),
				'resendWait'            => __( 'Resend available in %ss', 'neora-core' ),
				'otpSent'               => __( 'A verification code has been sent.', 'neora-core' ),
				'networkError'          => __( 'Network error. Please try again.', 'neora-core' ),
				'googleCancelled'       => __( 'Google sign-in was cancelled.', 'neora-core' ),
				'googleExpired'         => __( 'Your Google sign-in session expired. Please try again.', 'neora-core' ),
				'googleFailed'          => __( 'Google sign-in could not be completed. Please try again.', 'neora-core' ),
				'googleRoleBlocked'     => __( 'Google Sign-In is not permitted for this account role.', 'neora-core' ),
				'googleSubMismatch'     => __( 'This email is already linked to a different Google account.', 'neora-core' ),
				'registrationDisabled'  => __( 'New account registration is currently disabled.', 'neora-core' ),
				'stepupUnavailable'     => __( 'Additional verification is required, but no secondary channel is available.', 'neora-core' ),
				'rateLimited'           => __( 'Too many sign-in attempts. Please wait a moment and try again.', 'neora-core' ),
				'stepupPrompt'          => __( 'Unusual sign-in detected. Please enter the verification code sent to your secondary contact.', 'neora-core' ),
			],
		];
	}

	/**
	 * Build localized config passed to neora-auth-account.js.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_frontend_auth_config(): array {
		if ( class_exists( \NeoraStudio\NeoraCore\Modules\Account\UserPanelModule::class ) ) {
			return \NeoraStudio\NeoraCore\Modules\Account\UserPanelModule::get_frontend_account_config();
		}

		$shared = self::get_shared_frontend_auth_config();
		$rest   = static fn( string $route ): string => AuthSettings::normalize_rest_url(
			function_exists( 'rest_url' ) ? (string) rest_url( self::REST_NAMESPACE . $route ) : ''
		);

		$fallback_i18n = array_merge(
			$shared['i18n'],
			[
				'selectImage'        => __( 'Please choose an image file.', 'neora-core' ),
				'invalidImageType'   => __( 'Only JPG, PNG, and WebP images are allowed.', 'neora-core' ),
				'imageTooLarge'      => __( 'Profile image must be 2 MB or smaller.', 'neora-core' ),
				'passwordMismatch'   => __( 'New password and confirmation do not match.', 'neora-core' ),
				'item'               => __( 'Item', 'neora-core' ),
				'qty'                => __( 'Qty', 'neora-core' ),
				'total'              => __( 'Total', 'neora-core' ),
				'printInvoice'       => __( 'Print Invoice', 'neora-core' ),
				'detailsInvoice'     => __( 'Details & Invoice', 'neora-core' ),
				'payNow'             => __( 'Pay Now', 'neora-core' ),
				'cancelOrder'        => __( 'Cancel Order', 'neora-core' ),
				'confirmCancelOrder' => __( 'Are you sure you want to cancel this order?', 'neora-core' ),
				'orderCancelled'     => __( 'Order cancelled successfully.', 'neora-core' ),
				'orderAgain'         => __( 'Order Again', 'neora-core' ),
				'orderLabel'         => __( 'Order #%s', 'neora-core' ),
				'ordersCount'        => __( '%d order(s)', 'neora-core' ),
				'noFilteredOrders'   => __( 'No orders match this filter.', 'neora-core' ),
				'unableToLoadOrders' => __( 'Unable to load orders.', 'neora-core' ),
				'itemSingular'       => __( '%d item', 'neora-core' ),
				'itemPlural'         => __( '%d items', 'neora-core' ),
				'moreItems'          => __( '+%d more', 'neora-core' ),
				'sku'                => __( 'SKU:', 'neora-core' ),
				'subtotal'           => __( 'Subtotal', 'neora-core' ),
				'discount'           => __( 'Discount', 'neora-core' ),
				'shipping'           => __( 'Shipping', 'neora-core' ),
				'tax'                => __( 'Tax', 'neora-core' ),
				'billingAddress'     => __( 'Billing Address', 'neora-core' ),
				'shippingAddress'    => __( 'Shipping Address', 'neora-core' ),
				'contact'            => __( 'Contact', 'neora-core' ),
				'orderTimeline'      => __( 'Order Status Timeline', 'neora-core' ),
				'financialSummary'   => __( 'Financial Summary', 'neora-core' ),
				'orderUpdates'       => __( 'Order Updates', 'neora-core' ),
				'shippingTracking'   => __( 'Shipping Tracking', 'neora-core' ),
				'trackShipment'      => __( 'Track Shipment', 'neora-core' ),
				'downloads'          => __( 'Downloadable Files', 'neora-core' ),
				'download'           => __( 'Download', 'neora-core' ),
				'unlimited'          => __( 'Unlimited', 'neora-core' ),
				'reopenTicket'       => __( 'Reopen Ticket', 'neora-core' ),
				'closeTicket'        => __( 'Close Ticket', 'neora-core' ),
				'replyPlaceholder'   => __( 'Write your reply...', 'neora-core' ),
				'sendReply'          => __( 'Send Reply', 'neora-core' ),
			]
		);

		return array_merge(
			$shared,
			[
				'profileGetUrl'         => $rest( '/account/me' ),
				'profileUpdateUrl'      => $rest( '/account/profile' ),
				'avatarUrl'             => $rest( '/account/avatar' ),
				'avatarRemoveUrl'       => $rest( '/account/avatar/remove' ),
				'mobileSendOtpUrl'      => $rest( '/account/mobile/send-otp' ),
				'mobileVerifyOtpUrl'    => $rest( '/account/mobile/verify-otp' ),
				'emailSendOtpUrl'       => $rest( '/account/email/send-otp' ),
				'emailConfirmUrl'       => $rest( '/account/email/confirm' ),
				'emailCancelUrl'        => $rest( '/account/email/cancel' ),
				'passwordUrl'           => $rest( '/account/security/password' ),
				'passwordSendOtpUrl'    => $rest( '/account/security/password/send-otp' ),
				'sessionRevokeUrl'      => $rest( '/account/security/sessions/revoke' ),
				'privacyExportUrl'      => $rest( '/account/privacy/export' ),
				'notificationsReadUrl'  => $rest( '/account/notifications/read' ),
				'notificationsPrefsUrl' => $rest( '/account/notifications/preferences' ),
				'ordersBaseUrl'         => $rest( '/account/orders' ),
				'addressesUrl'          => $rest( '/account/addresses' ),
				'ticketsBaseUrl'        => $rest( '/account/tickets' ),
				'settingsUrl'           => $rest( '/account/settings' ),
				'deleteRequestUrl'      => $rest( '/account/delete-request' ),
				'i18n'                  => $fallback_i18n,
			]
		);
	}

	/**
	 * Shortcode handler for `[neora_auth]`.
	 *
	 * @param mixed $atts Shortcode attributes.
	 */
	public function render_shortcode( mixed $atts = [] ): string {
		$defaults = [
			'mode'                => 'card',
			'id'                  => 'neora-auth-modal',
			'redirect'            => '',
			'title'               => '',
			'subtitle'            => '',
			'theme'               => '',
			'trigger_label'       => '',
			'trigger_variant'     => 'primary',
			'show_when_logged_in' => 'yes',
			'class'               => '',
		];

		$raw    = is_array( $atts ) ? $atts : [];
		$parsed = function_exists( 'shortcode_atts' )
			? shortcode_atts( $defaults, $raw, self::SHORTCODE_AUTH )
			: array_merge( $defaults, $raw );

		return $this->render_auth_surface( $parsed );
	}

	/**
	 * Build an immutable view model for the authentication surface.
	 *
	 * @param array<string, mixed> $args Rendering configuration.
	 */
	public function build_auth_view_model( array $args = [] ): AuthViewModel {
		$mode            = 'modal' === strtolower( trim( (string) ( $args['mode'] ?? 'card' ) ) ) ? 'modal' : 'card';
		$theme           = (string) ( $args['theme'] ?? '' );
		$redirect        = self::sanitize_redirect_url( (string) ( $args['redirect'] ?? '' ), '' );
		$modal_id        = (string) ( $args['id'] ?? 'neora-auth-modal' );
		$show_when_in    = ! in_array( strtolower( (string) ( $args['show_when_logged_in'] ?? 'yes' ) ), [ '0', 'false', 'no' ], true );
		$logged_in       = function_exists( 'is_user_logged_in' ) && is_user_logged_in();
		$visible         = ! ( $logged_in && ! $show_when_in );
		$frontend_assets = neora_frontend_assets();
		$is_rtl          = $frontend_assets->is_rtl();
		$direction       = $frontend_assets->get_direction();
		$resolved_theme  = in_array( $theme, [ 'light', 'dark' ], true ) ? $theme : $frontend_assets->get_theme_variant();

		$branding   = function_exists( 'neora_branding_service' ) ? neora_branding_service() : null;
		$brand_name = $branding ? $branding->get_display_brand_name() : __( 'Neora Core', 'neora-core' );
		$monogram   = $branding ? $branding->get_monogram( $brand_name ) : 'N';
		$logo_url   = function_exists( 'neora_get_brand_logo_url' ) ? neora_get_brand_logo_url() : '';

		$title    = '' !== trim( (string) ( $args['title'] ?? '' ) )
			? (string) $args['title']
			: __( 'Sign In or Register', 'neora-core' );
		$subtitle = '' !== trim( (string) ( $args['subtitle'] ?? '' ) )
			? (string) $args['subtitle']
			: __( 'Choose Mobile OTP, Email, Passkey, or Google to sign in securely.', 'neora-core' );

		$trigger_label   = '' !== trim( (string) ( $args['trigger_label'] ?? '' ) )
			? (string) $args['trigger_label']
			: $title;
		$trigger_variant = (string) ( $args['trigger_variant'] ?? 'primary' );

		$user_data = [
			'id'           => 0,
			'display_name' => '',
			'mobile'       => '',
			'account_url'  => function_exists( 'neora_account_url' ) ? neora_account_url() : '',
			'logout_url'   => function_exists( 'wp_logout_url' ) ? (string) wp_logout_url() : '',
		];
		if ( $logged_in ) {
			$user_id   = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
			$user_obj  = $user_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
			$user_data = [
				'id'           => $user_id,
				'display_name' => is_object( $user_obj ) && ! empty( $user_obj->display_name ) ? (string) $user_obj->display_name : __( 'Member', 'neora-core' ),
				'mobile'       => function_exists( 'neora_get_user_mobile' ) ? neora_get_user_mobile( $user_id, 'local' ) : '',
				'account_url'  => function_exists( 'neora_account_url' ) ? neora_account_url() : '',
				'logout_url'   => function_exists( 'wp_logout_url' ) ? (string) wp_logout_url() : '',
			];
		}

		$auth_settings  = AuthSettings::get_settings();
		$google_enabled = AuthSettings::is_google_enabled();
		$google_mode    = $google_enabled ? AuthSettings::get_effective_google_mode() : 'gis_popup';
		$raw_g_label    = (string) ( $auth_settings['google_button_label'] ?? __( 'Continue with Google', 'neora-core' ) );
		$google_label   = function_exists( 'neora_translate_string' ) ? neora_translate_string( $raw_g_label ) : $raw_g_label;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$magic_token  = isset( $_GET['neora_magic'] ) && is_scalar( $_GET['neora_magic'] )
			? (string) preg_replace( '/[^a-f0-9]/i', '', (string) $_GET['neora_magic'] )
			: '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$stepup_token = isset( $_GET['neora_stepup'] ) && is_scalar( $_GET['neora_stepup'] )
			? (string) preg_replace( '/[^a-f0-9]/i', '', (string) $_GET['neora_stepup'] )
			: '';
		$allowed_errors = [ 'google_cancelled', 'google_expired', 'google_failed', 'google_disabled', 'google_role_blocked', 'google_sub_mismatch', 'registration_disabled', 'stepup_unavailable', 'rate_limited' ];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_err_slug   = isset( $_GET['neora_auth_error'] ) && is_scalar( $_GET['neora_auth_error'] )
			? ( function_exists( 'sanitize_key' ) ? sanitize_key( (string) $_GET['neora_auth_error'] ) : strtolower( trim( (string) $_GET['neora_auth_error'] ) ) )
			: '';
		$auth_err_slug  = in_array( $raw_err_slug, $allowed_errors, true ) ? $raw_err_slug : '';

		$surface = $logged_in ? 'auth_signed_in' : ( 'modal' === $mode ? 'auth_modal' : 'auth' );

		$model = AuthViewModel::from_array(
			[
				'surface'         => $surface,
				'mode'            => $mode,
				'modal_id'        => $modal_id,
				'theme'           => $theme,
				'resolved_theme'  => $resolved_theme,
				'direction'       => $direction,
				'is_rtl'          => $is_rtl,
				'logged_in'       => $logged_in,
				'visible'         => $visible,
				'title'           => $title,
				'subtitle'        => $subtitle,
				'trigger_label'   => $trigger_label,
				'trigger_variant' => $trigger_variant,
				'redirect_url'    => $redirect,
				'brand'           => [
					'name'     => $brand_name,
					'monogram' => $monogram,
					'logo_url' => $logo_url,
				],
				'user'            => $user_data,
				'methods'         => [
					'mobile_otp'     => ! empty( $auth_settings['enable_mobile_otp'] ),
					'email_auth'     => ! empty( $auth_settings['enable_email_auth'] ),
					'password_login' => ! empty( $auth_settings['enable_password_login'] ),
					'passkeys'       => ! empty( $auth_settings['enable_passkeys'] ),
					'google'         => $google_enabled,
					'google_mode'    => $google_mode,
					'google_label'   => $google_label,
				],
				'phone'           => [
					'default_country' => PhoneNumber::get_default_country(),
					'calling_codes'   => PhoneNumber::get_country_calling_codes(),
				],
				'tokens'          => [
					'magic'      => $magic_token,
					'stepup'     => $stepup_token,
					'error_slug' => $auth_err_slug,
				],
				'config'          => self::get_frontend_auth_config(),
				'args'            => $args,
			]
		);

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_core_auth_view_model', $model, $args );
			if ( $filtered instanceof AuthViewModel ) {
				$model = $filtered;
			}
		}

		return $model;
	}

	/**
	 * Render the glassmorphism SMS OTP card or modal trigger + dialog.
	 *
	 * @param array<string, mixed> $args Rendering configuration.
	 */
	public function render_auth_surface( array $args = [] ): string {
		self::enqueue_frontend_assets();

		$registry = function_exists( 'neora_adapter_registry' ) ? neora_adapter_registry() : null;
		if ( $registry instanceof AdapterRegistry && $registry->has_active( 'auth' ) ) {
			$adapter = $registry->get();
			if ( null !== $adapter ) {
				$model = $this->build_auth_view_model( $args );
				if ( ! $model->visible ) {
					return '';
				}
				return $adapter->render_auth( $model );
			}
		}

		$mode     = 'modal' === strtolower( trim( (string) ( $args['mode'] ?? 'card' ) ) ) ? 'modal' : 'card';
		$theme    = (string) ( $args['theme'] ?? '' );
		$redirect = self::sanitize_redirect_url( (string) ( $args['redirect'] ?? '' ), '' );
		$modal_id = (string) ( $args['id'] ?? 'neora-auth-modal' );
		$show_in  = ! in_array( strtolower( (string) ( $args['show_when_logged_in'] ?? 'yes' ) ), [ '0', 'false', 'no' ], true );

		$logged_in = function_exists( 'is_user_logged_in' ) && is_user_logged_in();
		if ( $logged_in && ! $show_in ) {
			return '';
		}

		$branding   = function_exists( 'neora_branding_service' ) ? neora_branding_service() : null;
		$brand_name = $branding ? $branding->get_display_brand_name() : __( 'Neora Core', 'neora-core' );
		$monogram   = $branding ? $branding->get_monogram( $brand_name ) : 'N';
		$logo_url   = function_exists( 'neora_get_brand_logo_url' ) ? neora_get_brand_logo_url() : '';

		$title    = '' !== trim( (string) ( $args['title'] ?? '' ) )
			? (string) $args['title']
			: __( 'Sign In or Register', 'neora-core' );
		$subtitle = '' !== trim( (string) ( $args['subtitle'] ?? '' ) )
			? (string) $args['subtitle']
			: __( 'Choose Mobile OTP, Email, Passkey, or Google to sign in securely.', 'neora-core' );

		if ( $logged_in ) {
			$user_id      = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
			$user         = $user_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
			$display_name = is_object( $user ) && ! empty( $user->display_name ) ? (string) $user->display_name : __( 'Member', 'neora-core' );
			$mobile       = function_exists( 'neora_get_user_mobile' ) ? neora_get_user_mobile( $user_id, 'local' ) : '';
			$account_url  = function_exists( 'neora_account_url' ) ? neora_account_url() : '';
			$logout_url   = function_exists( 'wp_logout_url' ) ? (string) wp_logout_url() : '';

			$root_attrs = neora_ui_root_attributes(
				[
					'surface' => 'auth_signed_in',
					'theme'   => $theme,
					'class'   => 'neora-auth-wrap',
				]
			);

			$actions = '';
			if ( '' !== $account_url ) {
				$actions .= UiComponents::button(
					[
						'label'   => __( 'Go to Account', 'neora-core' ),
						'href'    => $account_url,
						'variant' => 'primary',
						'size'    => 'sm',
					]
				);
			}
			if ( '' !== $logout_url ) {
				$actions .= UiComponents::button(
					[
						'label'   => __( 'Sign Out', 'neora-core' ),
						'href'    => $logout_url,
						'variant' => 'glass',
						'size'    => 'sm',
					]
				);
			}

			return '<div ' . $root_attrs . '><div class="neora-ui-ambient"><div class="neora-ui-card neora-ui-card--elevated">'
				. '<div class="neora-ui-card__header">'
				. '<div><h2 class="neora-ui-card__title">' . esc_html( __( 'You are signed in', 'neora-core' ) ) . '</h2>'
				. '<p class="neora-ui-card__subtitle">' . esc_html( $display_name ) . ( '' !== $mobile ? ' — <span class="neora-ui-ltr">' . esc_html( $mobile ) . '</span>' : '' ) . '</p></div>'
				. UiComponents::badge( __( 'Verified', 'neora-core' ), 'success' )
				. '</div>'
				. ( '' !== $actions ? '<div class="neora-auth-meta-row">' . $actions . '</div>' : '' )
				. '</div></div></div>';
		}

		$brand_badge = '' !== $logo_url
			? '<span class="neora-auth-brand"><img src="' . esc_url( $logo_url ) . '" alt="' . esc_attr( $brand_name ) . '" /></span>'
			: '<span class="neora-auth-brand" aria-hidden="true">' . esc_html( $monogram ) . '</span>';

		$auth_settings  = AuthSettings::get_settings();
		$google_enabled = AuthSettings::is_google_enabled();
		$google_mode    = $google_enabled ? AuthSettings::get_effective_google_mode() : 'gis_popup';
		$raw_g_label    = (string) ( $auth_settings['google_button_label'] ?? __( 'Continue with Google', 'neora-core' ) );
		$google_label   = function_exists( 'neora_translate_string' ) ? neora_translate_string( $raw_g_label ) : $raw_g_label;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$magic_token    = isset( $_GET['neora_magic'] ) && is_scalar( $_GET['neora_magic'] )
			? preg_replace( '/[^a-f0-9]/i', '', (string) $_GET['neora_magic'] )
			: '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$stepup_token   = isset( $_GET['neora_stepup'] ) && is_scalar( $_GET['neora_stepup'] )
			? preg_replace( '/[^a-f0-9]/i', '', (string) $_GET['neora_stepup'] )
			: '';
		$allowed_errors = [ 'google_cancelled', 'google_expired', 'google_failed', 'google_disabled', 'google_role_blocked', 'google_sub_mismatch', 'registration_disabled', 'stepup_unavailable', 'rate_limited' ];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_err_slug   = isset( $_GET['neora_auth_error'] ) && is_scalar( $_GET['neora_auth_error'] )
			? ( function_exists( 'sanitize_key' ) ? sanitize_key( (string) $_GET['neora_auth_error'] ) : strtolower( trim( (string) $_GET['neora_auth_error'] ) ) )
			: '';
		$auth_err_slug  = in_array( $raw_err_slug, $allowed_errors, true ) ? $raw_err_slug : '';

		$method_tabs = '<div class="neora-auth-methods" role="tablist" aria-label="' . esc_attr__( 'Sign-in methods', 'neora-core' ) . '">';
		if ( ! empty( $auth_settings['enable_mobile_otp'] ) ) {
			$method_tabs .= '<button type="button" class="neora-auth-method-tab is-active" role="tab" aria-selected="true" data-neora-auth-tab="phone">' . esc_html__( 'Mobile', 'neora-core' ) . '</button>';
		}
		if ( ! empty( $auth_settings['enable_email_auth'] ) || ! empty( $auth_settings['enable_password_login'] ) ) {
			$method_tabs .= '<button type="button" class="neora-auth-method-tab" role="tab" aria-selected="false" data-neora-auth-tab="email">' . esc_html__( 'Email / Password', 'neora-core' ) . '</button>';
		}
		if ( ! empty( $auth_settings['enable_passkeys'] ) ) {
			$method_tabs .= '<button type="button" class="neora-auth-method-tab" role="tab" aria-selected="false" data-neora-auth-tab="passkey">' . esc_html__( 'Passkey', 'neora-core' ) . '</button>';
		}
		$method_tabs .= '</div>';

		$google_svg = '<svg class="neora-auth-google-icon" width="18" height="18" viewBox="0 0 18 18" aria-hidden="true" focusable="false">'
			. '<path fill="#4285F4" d="M17.64 9.205c0-.639-.057-1.252-.164-1.841H9v3.481h4.844a4.14 4.14 0 0 1-1.796 2.716v2.259h2.908c1.702-1.567 2.684-3.875 2.684-6.615z"/>'
			. '<path fill="#34A853" d="M9 18c2.43 0 4.467-.806 5.956-2.18l-2.908-2.259c-.806.54-1.837.86-3.048.86-2.344 0-4.328-1.584-5.036-3.711H.957v2.332A8.997 8.997 0 0 0 9 18z"/>'
			. '<path fill="#FBBC05" d="M3.964 10.71A5.41 5.41 0 0 1 3.682 9c0-.593.102-1.17.282-1.71V4.958H.957A8.996 8.996 0 0 0 0 9c0 1.452.348 2.827.957 4.042l3.007-2.332z"/>'
			. '<path fill="#EA4335" d="M9 3.58c1.321 0 2.508.454 3.44 1.345l2.582-2.58C13.463.891 11.426 0 9 0A8.997 8.997 0 0 0 .957 4.958L3.964 7.29C4.672 5.163 6.656 3.58 9 3.58z"/>'
			. '</svg>';

		$oauth_btn_hidden = 'oauth_redirect' !== $google_mode ? ' hidden="hidden"' : '';
		$gis_btn_hidden   = 'oauth_redirect' === $google_mode ? ' hidden="hidden"' : '';
		$google_slot      = $google_enabled
			? '<div class="neora-auth-divider"><span>' . esc_html__( 'or', 'neora-core' ) . '</span></div>'
				. '<div class="neora-auth-google-wrap" data-neora-google-wrap="1">'
				. '<button type="button" class="neora-ui-btn neora-auth-google-btn" data-neora-google-oauth-btn="1"' . $oauth_btn_hidden . '>'
				. $google_svg . '<span>' . esc_html( $google_label ) . '</span>'
				. '</button>'
				. '<div data-neora-google-btn="1"' . $gis_btn_hidden . '></div>'
				. '</div>'
			: '';

		$card_inner = '<div class="neora-ui-card neora-ui-card--elevated neora-auth-card" data-neora-auth="1"'
			. ( '' !== $redirect ? ' data-neora-redirect="' . esc_url( $redirect ) . '"' : '' )
			. ( '' !== $magic_token ? ' data-neora-magic-token="' . esc_attr( (string) $magic_token ) . '"' : '' )
			. ( '' !== $stepup_token ? ' data-neora-stepup-token="' . esc_attr( (string) $stepup_token ) . '"' : '' )
			. ( '' !== $auth_err_slug ? ' data-neora-auth-error="' . esc_attr( $auth_err_slug ) . '"' : '' )
			. '>'
			. '<div class="neora-auth-header">'
			. $brand_badge
			. '<div><h2 class="neora-auth-title">' . esc_html( $title ) . '</h2>'
			. '<p class="neora-auth-subtitle">' . esc_html( $subtitle ) . '</p></div>'
			. '</div>'
			. '<div data-neora-auth-alert="1" class="neora-ui-alert neora-ui-alert--danger" role="alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
			. $method_tabs
			. '<form class="neora-auth-form neora-auth-step" data-neora-auth-step="phone" novalidate>'
			. UiComponents::phone_field()
			. UiComponents::button(
				[
					'label'   => __( 'Send Verification Code', 'neora-core' ),
					'variant' => 'primary',
					'type'    => 'submit',
					'block'   => true,
				]
			)
			. '</form>'
			. '<form class="neora-auth-form neora-auth-step" data-neora-auth-step="otp" hidden="hidden" novalidate>'
			. '<div class="neora-auth-target">'
			. '<span class="neora-auth-target__number neora-ui-ltr" data-neora-auth-target-label="1"></span>'
			. UiComponents::button(
				[
					'label'   => __( 'Edit Number', 'neora-core' ),
					'variant' => 'ghost',
					'size'    => 'sm',
					'attrs'   => [ 'data-neora-auth-edit' => '1' ],
				]
			)
			. '</div>'
			. UiComponents::otp_field(
				[
					'label' => __( 'Enter Verification Code', 'neora-core' ),
				]
			)
			. '<div class="neora-auth-meta-row">'
			. '<span class="neora-auth-timer" data-neora-auth-timer="1" aria-live="polite"></span>'
			. UiComponents::button(
				[
					'label'   => __( 'Resend Code', 'neora-core' ),
					'variant' => 'ghost',
					'size'    => 'sm',
					'attrs'   => [ 'data-neora-auth-resend' => '1' ],
				]
			)
			. '</div>'
			. UiComponents::button(
				[
					'label'   => __( 'Verify & Sign In', 'neora-core' ),
					'variant' => 'primary',
					'type'    => 'submit',
					'block'   => true,
				]
			)
			. '</form>'
			. '<form class="neora-auth-form neora-auth-step" data-neora-auth-step="email" hidden="hidden" novalidate>'
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-auth-identifier">' . esc_html__( 'Email Address or Mobile Number', 'neora-core' ) . '</label>'
			. '<input type="text" id="neora-auth-identifier" name="identifier" class="neora-ui-input neora-ui-ltr" dir="ltr" placeholder="name@example.com" autocomplete="username" required="required" />'
			. '</div>'
			. '<div class="neora-ui-field" data-neora-email-password-wrap="1" hidden="hidden">'
			. '<label class="neora-ui-label" for="neora-auth-password">' . esc_html__( 'Password', 'neora-core' ) . '</label>'
			. '<input type="password" id="neora-auth-password" name="password" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="current-password" />'
			. '</div>'
			. '<div class="neora-auth-meta-row">'
			. '<button type="button" class="neora-ui-btn neora-ui-btn--ghost neora-ui-btn--sm" data-neora-toggle-pw-mode="1">' . esc_html__( 'Use Password Instead', 'neora-core' ) . '</button>'
			. '<button type="button" class="neora-ui-btn neora-ui-btn--ghost neora-ui-btn--sm" data-neora-open-recovery="1">' . esc_html__( 'Recover Account', 'neora-core' ) . '</button>'
			. '</div>'
			. UiComponents::button(
				[
					'label'   => __( 'Continue with Email', 'neora-core' ),
					'variant' => 'primary',
					'type'    => 'submit',
					'block'   => true,
					'attrs'   => [ 'data-neora-email-submit' => '1' ],
				]
			)
			. '</form>'
			. '<form class="neora-auth-form neora-auth-step" data-neora-auth-step="email-otp" hidden="hidden" novalidate>'
			. '<div class="neora-auth-target"><span class="neora-auth-target__number neora-ui-ltr" data-neora-email-target-label="1"></span>'
			. '<button type="button" class="neora-ui-btn neora-ui-btn--ghost neora-ui-btn--sm" data-neora-email-edit="1">' . esc_html__( 'Edit', 'neora-core' ) . '</button></div>'
			. '<div class="neora-ui-field"><label class="neora-ui-label" for="neora-auth-email-code">' . esc_html__( '6-Digit Verification Code', 'neora-core' ) . '</label>'
			. '<input type="text" id="neora-auth-email-code" name="email_code" inputmode="numeric" maxlength="6" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="one-time-code" required="required" /></div>'
			. UiComponents::button(
				[
					'label'   => __( 'Verify & Sign In', 'neora-core' ),
					'variant' => 'primary',
					'type'    => 'submit',
					'block'   => true,
				]
			)
			. '</form>'
			. '<div class="neora-auth-form neora-auth-step" data-neora-auth-step="passkey" hidden="hidden">'
			. '<p class="neora-ui-hint">' . esc_html__( 'Sign in instantly using your device biometrics, security key, or synced passkey.', 'neora-core' ) . '</p>'
			. '<div class="neora-ui-field"><label class="neora-ui-label" for="neora-passkey-id">' . esc_html__( 'Email or Mobile (optional)', 'neora-core' ) . '</label>'
			. '<input type="text" id="neora-passkey-id" name="passkey_identifier" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="username webauthn" /></div>'
			. UiComponents::button(
				[
					'label'   => __( 'Sign In with Passkey', 'neora-core' ),
					'variant' => 'primary',
					'type'    => 'button',
					'block'   => true,
					'attrs'   => [ 'data-neora-passkey-login' => '1' ],
				]
			)
			. '</div>'
			. '<form class="neora-auth-form neora-auth-step" data-neora-auth-step="recovery" hidden="hidden" novalidate>'
			. '<div class="neora-ui-field"><label class="neora-ui-label" for="neora-rec-id">' . esc_html__( 'Verified Email or Mobile Number', 'neora-core' ) . '</label>'
			. '<input type="text" id="neora-rec-id" name="recovery_identifier" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" /></div>'
			. '<div data-neora-recovery-confirm-fields="1" hidden="hidden" class="neora-auth-form">'
			. '<div class="neora-ui-field"><label class="neora-ui-label" for="neora-rec-code">' . esc_html__( 'Recovery Code', 'neora-core' ) . '</label>'
			. '<input type="text" id="neora-rec-code" name="recovery_code" inputmode="numeric" maxlength="6" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="one-time-code" /></div>'
			. '<div class="neora-ui-field"><label class="neora-ui-label" for="neora-rec-pw">' . esc_html__( 'New Password', 'neora-core' ) . '</label>'
			. '<input type="password" id="neora-rec-pw" name="recovery_password" minlength="8" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="new-password" /></div>'
			. '</div>'
			. UiComponents::button(
				[
					'label'   => __( 'Send Recovery Code', 'neora-core' ),
					'variant' => 'primary',
					'type'    => 'submit',
					'block'   => true,
					'attrs'   => [ 'data-neora-recovery-submit' => '1' ],
				]
			)
			. '</form>'
			. '<form class="neora-auth-form neora-auth-step" data-neora-auth-step="stepup" hidden="hidden" novalidate>'
			. '<p class="neora-ui-hint" data-neora-stepup-hint="1"></p>'
			. '<div class="neora-ui-field"><label class="neora-ui-label" for="neora-stepup-code">' . esc_html__( 'Security Verification Code', 'neora-core' ) . '</label>'
			. '<input type="text" id="neora-stepup-code" name="stepup_code" inputmode="numeric" maxlength="6" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="one-time-code" required="required" /></div>'
			. UiComponents::button(
				[
					'label'   => __( 'Confirm Sign-In', 'neora-core' ),
					'variant' => 'primary',
					'type'    => 'submit',
					'block'   => true,
				]
			)
			. '</form>'
			. $google_slot
			. '</div>';

		if ( 'modal' === $mode ) {
			$trigger_label   = '' !== trim( (string) ( $args['trigger_label'] ?? '' ) )
				? (string) $args['trigger_label']
				: $title;
			$trigger_variant = (string) ( $args['trigger_variant'] ?? 'primary' );
			$root_attrs      = neora_ui_root_attributes(
				[
					'surface' => 'auth_modal',
					'theme'   => $theme,
					'class'   => (string) ( $args['class'] ?? '' ),
				]
			);

			return '<div ' . $root_attrs . '>'
				. UiComponents::button(
					[
						'label'   => $trigger_label,
						'variant' => $trigger_variant,
						'attrs'   => [ 'data-neora-modal-open' => '#' . $modal_id ],
					]
				)
				. '<div id="' . esc_attr( $modal_id ) . '" class="neora-ui-modal" hidden="hidden" aria-hidden="true" role="dialog" aria-modal="true">'
				. '<div class="neora-ui-modal__backdrop" data-neora-modal-close="1"></div>'
				. '<div class="neora-ui-modal__dialog">'
				. '<button type="button" class="neora-ui-btn neora-ui-btn--ghost neora-ui-btn--sm neora-auth-modal-close" data-neora-modal-close="1" aria-label="' . esc_attr__( 'Close', 'neora-core' ) . '">&times;</button>'
				. $card_inner
				. '</div>'
				. '</div>'
				. '</div>';
		}

		$root_cls   = trim( 'neora-auth-wrap ' . (string) ( $args['class'] ?? '' ) );
		$root_attrs = neora_ui_root_attributes(
			[
				'surface' => 'auth',
				'theme'   => $theme,
				'class'   => $root_cls,
			]
		);

		return '<div ' . $root_attrs . '><div class="neora-ui-ambient">' . $card_inner . '</div></div>';
	}

	/**
	 * Register OTP authentication REST endpoints.
	 */
	public function register_rest_routes(): void {
		$mobile_arg = [
			'required'          => true,
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'validate_callback' => static function ( mixed $param, mixed $request = null ): bool {
				if ( ! is_scalar( $param ) ) {
					return false;
				}
				$country = ( $request instanceof WP_REST_Request )
					? self::sanitize_country_param( $request->get_param( 'country' ) )
					: null;
				return null !== PhoneNumber::normalize_e164( (string) $param, $country );
			},
		];

		$country_arg = [
			'required'          => false,
			'type'              => 'string',
			'sanitize_callback' => static fn( mixed $param ): string => self::sanitize_country_param( $param ) ?? '',
			'validate_callback' => static fn( mixed $param ): bool =>
				'' === trim( (string) $param ) || 1 === preg_match( '/^[A-Za-z]{2}$/D', trim( (string) $param ) ),
		];

		register_rest_route(
			self::REST_NAMESPACE,
			'/auth/send-otp',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_request_otp' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'mobile'  => $mobile_arg,
					'country' => $country_arg,
				],
			]
		);

		$code_arg = [
			'required'          => true,
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'validate_callback' => static fn( mixed $param ): bool =>
				is_scalar( $param ) && 1 === preg_match(
					'/^[0-9]{5}$/D',
					OtpManager::normalize_digits( (string) $param )
				),
		];

		register_rest_route(
			self::REST_NAMESPACE,
			'/auth/verify-otp',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_verify_otp' ],
				'permission_callback' => '__return_true',
				'args'                => [
					'mobile'  => $mobile_arg,
					'country' => $country_arg,
					'code'    => $code_arg,
				],
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/auth/countries',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_get_countries' ],
				'permission_callback' => '__return_true',
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/auth/me',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_get_me' ],
				'permission_callback' => [ $this, 'check_authenticated_user' ],
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/auth/logout',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_logout' ],
				'permission_callback' => [ $this, 'check_authenticated_user' ],
			]
		);

		$password_arg = [
			'required' => false,
			'type'     => 'string',
		];

		register_rest_route(
			self::REST_NAMESPACE,
			'/auth/change-mobile/send',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_change_mobile_send' ],
				'permission_callback' => [ $this, 'check_authenticated_user' ],
				'args'                => [
					'mobile'           => $mobile_arg,
					'country'          => $country_arg,
					'current_password' => $password_arg,
				],
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/auth/change-mobile/verify',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_change_mobile_verify' ],
				'permission_callback' => [ $this, 'check_authenticated_user' ],
				'args'                => [
					'mobile'           => $mobile_arg,
					'country'          => $country_arg,
					'code'             => $code_arg,
					'current_password' => $password_arg,
				],
			]
		);
	}

	/**
	 * Ensure route access is restricted to authenticated WordPress users.
	 */
	public function check_authenticated_user(): bool {
		return function_exists( 'is_user_logged_in' )
			&& is_user_logged_in()
			&& function_exists( 'get_current_user_id' )
			&& get_current_user_id() > 0;
	}

	/**
	 * Return supported countries and international calling codes for auth UI.
	 */
	public function handle_get_countries(): WP_REST_Response {
		$currency_service = new CurrencyService();
		$names            = $currency_service->get_supported_countries();
		$calling_codes    = PhoneNumber::get_country_calling_codes();
		$countries        = [];

		foreach ( $calling_codes as $iso => $dial ) {
			$countries[] = [
				'code'      => $iso,
				'name'      => (string) ( $names[ $iso ] ?? $iso ),
				'dial_code' => '+' . $dial,
			];
		}

		return new WP_REST_Response(
			[
				'default_country' => PhoneNumber::get_default_country(),
				'countries'       => $countries,
			],
			200
		);
	}

	/**
	 * Handle OTP generation and SMS dispatch.
	 */
	public function handle_request_otp( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$raw_mobile = (string) $request->get_param( 'mobile' );
		$country    = self::sanitize_country_param( $request->get_param( 'country' ) );
		$mobile     = PhoneNumber::normalize_e164( $raw_mobile, $country );

		if ( null === $mobile ) {
			return new WP_Error(
				'neora_otp_invalid_mobile',
				__( 'The provided mobile number is invalid.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$ip_check = $this->check_ip_rate_limit( 'send', self::IP_RATE_LIMIT_MAX );
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$this->increment_ip_rate_limit( 'send' );

		$result = $this->get_otp_manager()->request_otp( $mobile, 'login', $country );

		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			$data = $result->get_error_data();
			$meta = is_array( $data ) ? $data : [];

			if ( in_array( $code, [ 'neora_otp_cooldown', 'neora_otp_rate_limited', 'neora_otp_invalid_mobile', 'neora_sms_invalid_mobile' ], true ) ) {
				$meta['status'] = in_array( $code, [ 'neora_otp_cooldown', 'neora_otp_rate_limited' ], true ) ? 429 : 400;
				return new WP_Error( $code, $result->get_error_message(), $meta );
			}

			do_action( 'neora_auth_otp_send_failed', $mobile, $result );

			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log(
					sprintf(
						'[Neora Core Auth] OTP delivery failed for %s (%s): %s',
						SmsManager::mask_mobile( $mobile ),
						$code,
						$result->get_error_message()
					)
				);
			}

			$status = in_array( $code, [ 'neora_sms_http_error', 'neora_sms_gateway_http_status', 'neora_sms_gateway_rejected' ], true )
				? 502
				: 500;

			return new WP_Error(
				'neora_otp_delivery_failed',
				__( 'Unable to send verification code at the moment. Please try again later.', 'neora-core' ),
				[ 'status' => $status ]
			);
		}

		return new WP_REST_Response(
			[
				'success'          => true,
				'message'          => __( 'Verification code sent successfully.', 'neora-core' ),
				'mobile_e164'      => $mobile,
				'cooldown_seconds' => OtpManager::COOLDOWN_SECONDS,
				'expires_in'       => OtpManager::EXPIRATION_SECONDS,
			],
			200
		);
	}

	/**
	 * Verify OTP and authenticate (or register) the WordPress user.
	 */
	public function handle_verify_otp( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$raw_mobile = (string) $request->get_param( 'mobile' );
		$raw_code   = (string) $request->get_param( 'code' );
		$country    = self::sanitize_country_param( $request->get_param( 'country' ) );
		$mobile     = PhoneNumber::normalize_e164( $raw_mobile, $country );

		if ( null === $mobile ) {
			return new WP_Error(
				'neora_otp_invalid_mobile',
				__( 'The provided mobile number is invalid.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$ip_check = $this->check_ip_rate_limit( 'verify', self::VERIFY_IP_RATE_LIMIT_MAX );
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$verify_result = $this->get_otp_manager()->verify_otp( $mobile, $raw_code, 'login', $country );

		if ( is_wp_error( $verify_result ) ) {
			$this->increment_ip_rate_limit( 'verify' );

			$code   = $verify_result->get_error_code();
			$status = in_array( $code, [ 'neora_otp_max_attempts', 'neora_otp_busy' ], true ) ? 429 : 400;

			return new WP_Error(
				$code,
				$verify_result->get_error_message(),
				[ 'status' => $status ]
			);
		}

		$user_lock_key  = 'neora_lock_otp_user_' . md5( $mobile );
		$user_lock_mode = self::acquire_atomic_lock( $user_lock_key, 10 );
		if ( false === $user_lock_mode ) {
			return new WP_Error(
				'neora_auth_busy',
				__( 'Please wait a moment and try your verification again.', 'neora-core' ),
				[ 'status' => 503 ]
			);
		}

		try {
			$resolved          = $this->resolve_user_for_mobile( $mobile );
			$user_id           = $resolved['user_id'];
			$needs_mobile_sync = $resolved['needs_mobile_sync'];
			$is_new_user       = false;

			if ( null === $user_id ) {
				$created = $this->create_user_for_mobile( $mobile );
				if ( is_wp_error( $created ) ) {
					return $created;
				}

				$user_id     = $created;
				$is_new_user = true;
			} elseif ( ! self::is_user_allowed_otp_login( $user_id ) ) {
				$this->increment_ip_rate_limit( 'verify' );
				return new WP_Error(
					'neora_auth_role_not_allowed',
					__( 'Passwordless OTP login is not permitted for this account role.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			} elseif ( $needs_mobile_sync && function_exists( 'update_user_meta' ) ) {
				update_user_meta( $user_id, self::META_MOBILE, $mobile );
			}
		} finally {
			self::release_atomic_lock( $user_lock_key, $user_lock_mode );
		}

		// Sync $_COOKIE[LOGGED_IN_COOKIE] during cookie emission so wp_create_nonce('wp_rest')
		// binds to the newly issued session token rather than a pre-login empty token.
		$cookie_sync = null;
		if ( defined( 'LOGGED_IN_COOKIE' ) && function_exists( 'add_action' ) ) {
			$cookie_name = (string) constant( 'LOGGED_IN_COOKIE' );
			$cookie_sync = static function ( mixed $logged_in_cookie ) use ( $cookie_name ): void {
				if ( is_string( $logged_in_cookie ) && '' !== $logged_in_cookie ) {
					$_COOKIE[ $cookie_name ] = $logged_in_cookie;
				}
			};
			add_action( 'set_logged_in_cookie', $cookie_sync, 10, 1 );
		}

		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true );

		if ( null !== $cookie_sync && function_exists( 'remove_action' ) ) {
			remove_action( 'set_logged_in_cookie', $cookie_sync, 10 );
		}

		$user = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : false;
		if ( is_object( $user ) && isset( $user->user_login ) ) {
			do_action( 'wp_login', (string) $user->user_login, $user );
		}

		do_action( 'neora_auth_user_logged_in', $user_id, $mobile, $is_new_user );

		$default_redirect = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
		$raw_redirect     = apply_filters( 'neora_auth_login_redirect', $default_redirect, $user_id, $request );
		$redirect_url     = self::sanitize_redirect_url( is_string( $raw_redirect ) ? $raw_redirect : '', $default_redirect );
		$rest_nonce       = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '';

		return new WP_REST_Response(
			[
				'success'      => true,
				'message'      => __( 'Logged in successfully.', 'neora-core' ),
				'user_id'      => $user_id,
				'mobile_e164'  => $mobile,
				'is_new_user'  => $is_new_user,
				'redirect_url' => $redirect_url,
				'rest_nonce'   => $rest_nonce,
			],
			200
		);
	}

	/**
	 * Return authenticated user session bootstrap payload for User Panel UIs.
	 */
	public function handle_get_me(): WP_REST_Response|WP_Error {
		if ( ! $this->check_authenticated_user() ) {
			return new WP_Error(
				'neora_auth_unauthenticated',
				__( 'Authentication required.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		$user_id = (int) get_current_user_id();
		$user    = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : false;
		if ( ! is_object( $user ) || ( isset( $user->ID ) && (int) $user->ID > 0 && (int) $user->ID !== $user_id ) ) {
			return new WP_Error(
				'neora_auth_user_not_found',
				__( 'Authenticated user account could not be found.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$first_name = isset( $user->first_name )
			? (string) $user->first_name
			: ( function_exists( 'get_user_meta' ) ? (string) get_user_meta( $user_id, 'first_name', true ) : '' );
		$last_name  = isset( $user->last_name )
			? (string) $user->last_name
			: ( function_exists( 'get_user_meta' ) ? (string) get_user_meta( $user_id, 'last_name', true ) : '' );
		$has_meta   = function_exists( 'get_user_meta' )
			&& '' !== trim( (string) get_user_meta( $user_id, self::META_MOBILE, true ) );
		$home       = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';

		$payload = [
			'user_id'         => $user_id,
			'display_name'    => isset( $user->display_name ) ? (string) $user->display_name : '',
			'first_name'      => $first_name,
			'last_name'       => $last_name,
			'email'           => isset( $user->user_email ) ? (string) $user->user_email : '',
			'mobile_e164'     => function_exists( 'neora_get_user_mobile' ) ? neora_get_user_mobile( $user_id, 'e164' ) : '',
			'mobile_verified' => $has_meta,
			'roles'           => isset( $user->roles ) && is_array( $user->roles ) ? array_values( $user->roles ) : [],
			'avatar_url'      => function_exists( 'get_avatar_url' ) ? (string) get_avatar_url( $user_id ) : '',
			'logout_url'      => function_exists( 'wp_logout_url' ) ? (string) wp_logout_url( $home ) : '',
			'rest_nonce'      => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_auth_me_payload', $payload, $user_id, $user );
			if ( is_array( $filtered ) ) {
				$payload = $filtered;
			}
		}

		unset( $payload['user_pass'], $payload['user_activation_key'], $payload['session_tokens'], $payload['code_hash'] );

		return new WP_REST_Response( $payload, 200 );
	}

	/**
	 * Log out the active user session and return a fresh guest REST nonce.
	 */
	public function handle_logout( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->check_authenticated_user() ) {
			return new WP_Error(
				'neora_auth_unauthenticated',
				__( 'Authentication required.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		$user_id = (int) get_current_user_id();

		if ( function_exists( 'wp_logout' ) ) {
			wp_logout();
		}

		if ( function_exists( 'wp_set_current_user' ) ) {
			wp_set_current_user( 0 );
		}

		if ( defined( 'LOGGED_IN_COOKIE' ) ) {
			unset( $_COOKIE[ (string) constant( 'LOGGED_IN_COOKIE' ) ] );
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_auth_user_logged_out', $user_id );
		}

		$home         = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';
		$raw_redirect = function_exists( 'apply_filters' )
			? apply_filters( 'neora_auth_logout_redirect', $home, $user_id, $request )
			: $home;
		$redirect_url = self::sanitize_redirect_url( is_string( $raw_redirect ) ? $raw_redirect : '', $home );
		$rest_nonce   = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '';

		return new WP_REST_Response(
			[
				'success'      => true,
				'message'      => __( 'Logged out successfully.', 'neora-core' ),
				'redirect_url' => $redirect_url,
				'rest_nonce'   => $rest_nonce,
			],
			200
		);
	}

	/**
	 * Send a user-scoped OTP to verify a new mobile number before updating _neora_mobile.
	 */
	public function handle_change_mobile_send( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->check_authenticated_user() ) {
			return new WP_Error(
				'neora_auth_unauthenticated',
				__( 'Authentication required.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		$user_id  = (int) get_current_user_id();
		$password = is_string( $request->get_param( 'current_password' ) ) ? (string) $request->get_param( 'current_password' ) : '';
		$result   = $this->get_account_service()->send_mobile_change_otp(
			$user_id,
			(string) $request->get_param( 'mobile' ),
			(string) ( self::sanitize_country_param( $request->get_param( 'country' ) ) ?? '' ),
			[
				'auth_compat'      => true,
				'current_password' => $password,
			]
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			[
				'success'          => true,
				'message'          => __( 'Verification code sent to your new mobile number.', 'neora-core' ),
				'mobile_e164'      => (string) $result['e164'],
				'cooldown_seconds' => OtpManager::COOLDOWN_SECONDS,
				'expires_in'       => OtpManager::EXPIRATION_SECONDS,
			],
			200
		);
	}

	/**
	 * Verify user-scoped OTP and atomically update the authenticated user's verified mobile.
	 */
	public function handle_change_mobile_verify( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->check_authenticated_user() ) {
			return new WP_Error(
				'neora_auth_unauthenticated',
				__( 'Authentication required.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		$user_id  = (int) get_current_user_id();
		$password = is_string( $request->get_param( 'current_password' ) ) ? (string) $request->get_param( 'current_password' ) : '';
		$result   = $this->get_account_service()->verify_mobile_change_otp(
			$user_id,
			(string) $request->get_param( 'mobile' ),
			(string) $request->get_param( 'code' ),
			(string) ( self::sanitize_country_param( $request->get_param( 'country' ) ) ?? '' ),
			[
				'auth_compat'        => true,
				'sync_extended_meta' => false,
				'current_password'   => $password,
			]
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			[
				'success'     => true,
				'message'     => __( 'Mobile number updated successfully.', 'neora-core' ),
				'user_id'     => $user_id,
				'mobile_e164' => (string) $result['mobile_e164'],
			],
			200
		);
	}

	private function get_account_service(): AccountService {
		return new AccountService( $this->get_otp_manager() );
	}

	/**
	 * Resolve shared OtpManager from DI container when booted, or fallback for standalone tests.
	 */
	private function get_modern_auth_controller(): ModernAuthController {
		if ( null === $this->modern_auth ) {
			$otp               = $this->get_otp_manager();
			$security          = new AuthSecurityService( $otp );
			$this->modern_auth = new ModernAuthController( $security, new GoogleIdTokenVerifier(), new WebAuthnService(), $otp );
		}
		return $this->modern_auth;
	}

	private function get_otp_manager(): OtpManager {
		if ( null === $this->otp_manager ) {
			$app = Bootstrap::app();
			if ( $app && $app->container()->has( 'neora.otp' ) ) {
				/** @var OtpManager $otp */
				$otp               = $app->container()->get( 'neora.otp' );
				$this->otp_manager = $otp;
			} else {
				$this->otp_manager = new OtpManager( new SmsManager() );
			}
		}

		return $this->otp_manager;
	}

	/**
	 * Locate an existing user by E.164 mobile meta, legacy login, or external filter
	 * without mutating user meta prior to OTP role/ownership validation.
	 *
	 * @return array{user_id: ?int, needs_mobile_sync: bool}
	 */
	private function resolve_user_for_mobile( string $mobile ): array {
		$candidates = [ $mobile ];
		$iran_local = PhoneNumber::to_iran_local( $mobile );
		if ( null !== $iran_local ) {
			$candidates[] = $iran_local;
		}

		$query_args = 1 === count( $candidates )
			? [
				'meta_key'   => self::META_MOBILE,
				'meta_value' => $mobile,
				'number'     => 1,
				'fields'     => 'ID',
			]
			: [
				'meta_query' => [
					[
						'key'     => self::META_MOBILE,
						'value'   => $candidates,
						'compare' => 'IN',
					],
				],
				'number'     => 1,
				'fields'     => 'ID',
			];

		$users = get_users( $query_args );

		if ( is_array( $users ) && ! empty( $users ) ) {
			$first      = $users[0];
			$user_id    = is_object( $first ) ? (int) $first->ID : (int) $first;
			$needs_sync = false;
			if ( $user_id > 0 && count( $candidates ) > 1 && function_exists( 'get_user_meta' ) ) {
				$stored     = (string) get_user_meta( $user_id, self::META_MOBILE, true );
				$needs_sync = ( $stored !== $mobile );
			}

			return [
				'user_id'           => $user_id > 0 ? $user_id : null,
				'needs_mobile_sync' => $needs_sync,
			];
		}

		foreach ( $candidates as $login_candidate ) {
			$legacy_user = get_user_by( 'login', $login_candidate );
			if ( is_object( $legacy_user ) && isset( $legacy_user->ID ) ) {
				$legacy_id = (int) $legacy_user->ID;
				if ( $legacy_id > 0 && ! self::has_conflicting_verified_mobile( $legacy_id, $mobile ) ) {
					return [
						'user_id'           => $legacy_id,
						'needs_mobile_sync' => true,
					];
				}
			}
		}

		$matched_user_id = apply_filters( 'neora_auth_find_user_id', null, $mobile );
		if ( is_numeric( $matched_user_id ) && (int) $matched_user_id > 0 ) {
			$user_id = (int) $matched_user_id;
			if ( ! self::has_conflicting_verified_mobile( $user_id, $mobile ) ) {
				return [
					'user_id'           => $user_id,
					'needs_mobile_sync' => true,
				];
			}
		}

		return [
			'user_id'           => null,
			'needs_mobile_sync' => false,
		];
	}

	/**
	 * Guard legacy/external user matches against hijacking accounts that already hold
	 * a different verified _neora_mobile number.
	 */
	private static function has_conflicting_verified_mobile( int $user_id, string $target_e164 ): bool {
		if ( $user_id <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return false;
		}

		$existing_raw = trim( (string) get_user_meta( $user_id, self::META_MOBILE, true ) );
		if ( '' === $existing_raw ) {
			return false;
		}

		$existing_e164 = PhoneNumber::normalize_e164( $existing_raw ) ?? $existing_raw;
		return $existing_e164 !== $target_e164;
	}

	private static function sanitize_country_param( mixed $raw ): ?string {
		if ( ! is_scalar( $raw ) ) {
			return null;
		}

		$country = strtoupper( trim( (string) $raw ) );
		return 1 === preg_match( '/^[A-Z]{2}$/D', $country ) ? $country : null;
	}

	/**
	 * Validate a redirect URL so auth forms/endpoints cannot act as open redirects.
	 */
	public static function sanitize_redirect_url( string $raw_url, string $fallback = '' ): string {
		$cleaned = preg_replace( '/[\x00-\x1F\x7F]+/', '', trim( $raw_url ) );
		if ( ! is_string( $cleaned ) || '' === $cleaned ) {
			return $fallback;
		}

		// Block protocol-relative (//evil.com), backslash tricks (/\evil.com), and non-HTTP schemes.
		if ( str_starts_with( $cleaned, '//' ) || str_contains( $cleaned, '\\' ) ) {
			return $fallback;
		}

		if ( str_starts_with( $cleaned, '/' ) ) {
			return $cleaned;
		}

		$parsed = parse_url( $cleaned );
		if ( ! is_array( $parsed ) ) {
			return $fallback;
		}

		$scheme = isset( $parsed['scheme'] ) ? strtolower( (string) $parsed['scheme'] ) : '';
		if ( ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
			return $fallback;
		}

		if ( function_exists( 'wp_validate_redirect' ) ) {
			$validated = wp_validate_redirect( $cleaned, $fallback );
			return is_string( $validated ) && '' !== $validated ? $validated : $fallback;
		}

		$target_host = isset( $parsed['host'] ) ? strtolower( trim( (string) $parsed['host'] ) ) : '';
		if ( '' === $target_host ) {
			return $fallback;
		}

		$site_candidates = [];
		if ( function_exists( 'home_url' ) ) {
			$site_candidates[] = (string) home_url( '/' );
		}
		if ( function_exists( 'rest_url' ) ) {
			$site_candidates[] = (string) rest_url( '/' );
		}
		if ( defined( 'NEORA_CORE_URL' ) ) {
			$site_candidates[] = (string) constant( 'NEORA_CORE_URL' );
		}

		$allowed_hosts = [];
		foreach ( $site_candidates as $candidate ) {
			$host = parse_url( $candidate, PHP_URL_HOST );
			if ( is_string( $host ) && '' !== trim( $host ) ) {
				$allowed_hosts[] = strtolower( trim( $host ) );
			}
		}
		$allowed_hosts = array_values( array_unique( $allowed_hosts ) );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered_hosts = apply_filters( 'allowed_redirect_hosts', $allowed_hosts, $target_host );
			if ( is_array( $filtered_hosts ) ) {
				$allowed_hosts = array_values(
					array_unique(
						array_filter(
							array_map(
								static fn( mixed $h ): string => is_string( $h ) ? strtolower( trim( $h ) ) : '',
								$filtered_hosts
							),
							static fn( string $h ): bool => '' !== $h
						)
					)
				);
			}
		}

		if ( in_array( $target_host, $allowed_hosts, true ) ) {
			return $cleaned;
		}
		return AuthSettings::is_allowed_site_host( $target_host, $allowed_hosts[0] ?? '' ) ? $cleaned : $fallback;
	}

	/**
	 * Provision a new WordPress subscriber without exposing the mobile in user_login.
	 */
	private function create_user_for_mobile( string $mobile ): int|WP_Error {
		$allow_registration = function_exists( 'apply_filters' )
			? (bool) apply_filters( 'neora_auth_allow_registration', true, $mobile )
			: true;

		if ( ! $allow_registration ) {
			return new WP_Error(
				'neora_auth_registration_disabled',
				__( 'New account registration is currently disabled.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		$opaque_login = 'neora_' . bin2hex( random_bytes( 6 ) );

		$user_id = wp_insert_user(
			[
				'user_login'    => $opaque_login,
				'user_nicename' => $opaque_login,
				'user_pass'     => wp_generate_password( 24, true ),
				'role'          => 'subscriber',
			]
		);

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		$created_id = (int) $user_id;
		if ( $created_id <= 0 ) {
			return new WP_Error(
				'neora_auth_registration_failed',
				__( 'Unable to create user account.', 'neora-core' ),
				[ 'status' => 500 ]
			);
		}

		update_user_meta( $created_id, self::META_MOBILE, $mobile );

		do_action( 'neora_auth_user_registered', $created_id, $mobile );

		return $created_id;
	}

	private function get_client_ip(): string {
		return self::resolve_client_ip();
	}

	/**
	 * Resolve client IP with fail-closed trusted proxy header validation.
	 *
	 * Proxy headers (`X-Forwarded-For`, `CF-Connecting-IP`, `X-Real-IP`) are ignored
	 * unless `REMOTE_ADDR` explicitly matches `neora_auth_trusted_proxies`. When a
	 * trusted proxy chain is configured, candidate hops are walked right-to-left and
	 * validated strictly against spoofing.
	 */
	public static function resolve_client_ip(): string {
		$raw = $_SERVER['REMOTE_ADDR'] ?? '';
		$ip  = self::normalize_ip_hop( is_string( $raw ) ? $raw : '' );

		$trusted_proxies = [];
		if ( '' !== $ip && function_exists( 'apply_filters' ) ) {
			$filtered_proxies = apply_filters( 'neora_auth_trusted_proxies', $trusted_proxies );
			if ( is_array( $filtered_proxies ) ) {
				$trusted_proxies = array_values(
					array_filter(
						array_map(
							static fn( mixed $entry ): string => is_string( $entry ) ? trim( $entry ) : '',
							$filtered_proxies
						),
						static fn( string $entry ): bool => '' !== $entry
					)
				);
			}
		}

		if ( '' !== $ip && ! empty( $trusted_proxies ) && self::ip_matches_trusted_proxies( $ip, $trusted_proxies ) ) {
			$header_keys = [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ];
			if ( function_exists( 'apply_filters' ) ) {
				$filtered_headers = apply_filters( 'neora_auth_trusted_proxy_headers', $header_keys );
				if ( is_array( $filtered_headers ) ) {
					$header_keys = array_values(
						array_filter(
							array_map(
								static fn( mixed $h ): string => is_string( $h ) ? strtoupper( trim( $h ) ) : '',
								$filtered_headers
							),
							static fn( string $h ): bool => '' !== $h
						)
					);
				}
			}

			foreach ( $header_keys as $header_key ) {
				$header_raw = $_SERVER[ $header_key ] ?? '';
				if ( ! is_string( $header_raw ) || '' === trim( $header_raw ) ) {
					continue;
				}

				$hops         = array_reverse( explode( ',', $header_raw ) );
				$resolved_hop = '';
				$aborted      = false;

				foreach ( $hops as $raw_hop ) {
					$candidate = self::normalize_ip_hop( $raw_hop );
					if ( '' === $candidate ) {
						$aborted = true;
						break;
					}
					if ( self::ip_matches_trusted_proxies( $candidate, $trusted_proxies ) ) {
						$resolved_hop = $candidate;
						continue;
					}
					$resolved_hop = $candidate;
					break;
				}

				if ( ! $aborted && '' !== $resolved_hop ) {
					$ip = $resolved_hop;
					break;
				}
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_auth_client_ip', $ip );
			if ( is_string( $filtered ) ) {
				$filtered = trim( $filtered );
				if ( '' === $filtered || false !== filter_var( $filtered, FILTER_VALIDATE_IP ) ) {
					return $filtered;
				}
			}
		}

		return $ip;
	}

	private static function normalize_ip_hop( string $hop ): string {
		$clean = trim( $hop );
		if ( '' === $clean ) {
			return '';
		}

		if ( str_starts_with( $clean, '[' ) ) {
			if ( preg_match( '/^\[([^\]]+)\](?::\d{1,5})?$/', $clean, $m ) ) {
				$clean = trim( $m[1] );
			} else {
				return '';
			}
		} elseif ( 1 === preg_match( '/^(\d{1,3}(?:\.\d{1,3}){3}):(\d{1,5})$/', $clean, $m ) ) {
			$port = (int) $m[2];
			if ( $port < 1 || $port > 65535 ) {
				return '';
			}
			$clean = $m[1];
		}

		return false !== filter_var( $clean, FILTER_VALIDATE_IP ) ? $clean : '';
	}

	/**
	 * @param array<int, string> $proxies
	 */
	private static function ip_matches_trusted_proxies( string $ip, array $proxies ): bool {
		foreach ( $proxies as $entry ) {
			if ( ! is_string( $entry ) ) {
				continue;
			}
			$clean = trim( $entry );
			if ( '' === $clean ) {
				continue;
			}
			if ( str_contains( $clean, '/' ) ) {
				if ( self::ip_in_cidr( $ip, $clean ) ) {
					return true;
				}
				continue;
			}
			if ( false !== filter_var( $clean, FILTER_VALIDATE_IP ) && @inet_pton( $ip ) === @inet_pton( $clean ) ) {
				return true;
			}
		}

		return false;
	}

	private static function ip_in_cidr( string $ip, string $cidr ): bool {
		$parts = explode( '/', $cidr, 2 );
		if ( 2 !== count( $parts ) || '' === trim( $parts[0] ) || ! is_numeric( trim( $parts[1] ) ) ) {
			return false;
		}

		$subnet_bin = @inet_pton( trim( $parts[0] ) );
		$ip_bin     = @inet_pton( $ip );
		if ( ! is_string( $subnet_bin ) || ! is_string( $ip_bin ) || strlen( $subnet_bin ) !== strlen( $ip_bin ) ) {
			return false;
		}

		$max_bits = strlen( $ip_bin ) * 8;
		$prefix   = (int) trim( $parts[1] );
		if ( $prefix < 0 || $prefix > $max_bits ) {
			return false;
		}

		$full_bytes     = intdiv( $prefix, 8 );
		$remaining_bits = $prefix % 8;

		if ( $full_bytes > 0 && substr( $ip_bin, 0, $full_bytes ) !== substr( $subnet_bin, 0, $full_bytes ) ) {
			return false;
		}

		if ( $remaining_bits > 0 ) {
			$mask = ( 0xFF << ( 8 - $remaining_bits ) ) & 0xFF;
			if ( ( ord( $ip_bin[ $full_bytes ] ) & $mask ) !== ( ord( $subnet_bin[ $full_bytes ] ) & $mask ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Role-aware security policy: fail closed when user roles are unavailable,
	 * require every held role to be allowed, and block privileged capabilities.
	 */
	public static function is_user_allowed_otp_login( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		$user = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;

		$allowed_roles = [ 'subscriber', 'customer' ];
		if ( function_exists( 'apply_filters' ) ) {
			$filtered_roles = apply_filters( 'neora_auth_allowed_roles', $allowed_roles );
			if ( is_array( $filtered_roles ) ) {
				$allowed_roles = $filtered_roles;
			}
		}

		$allowed_roles = array_values(
			array_unique(
				array_filter(
					array_map(
						static fn( mixed $r ): string => is_string( $r ) ? trim( $r ) : '',
						$allowed_roles
					),
					static fn( string $r ): bool => '' !== $r
				)
			)
		);

		$user_roles = [];
		if ( is_object( $user ) && isset( $user->roles ) && is_array( $user->roles ) ) {
			foreach ( $user->roles as $role ) {
				if ( is_string( $role ) && '' !== trim( $role ) ) {
					$user_roles[] = trim( $role );
				}
			}
		}

		$allowed = ! empty( $user_roles ) && ! empty( $allowed_roles ) && empty( array_diff( $user_roles, $allowed_roles ) );

		if ( $allowed && function_exists( 'user_can' ) ) {
			foreach ( self::PRIVILEGED_CAPABILITIES as $cap ) {
				if ( user_can( $user_id, $cap ) ) {
					$allowed = false;
					break;
				}
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'neora_auth_can_user_login_with_otp', $allowed, $user_id, $user );
		}

		return $allowed;
	}

	private static function acquire_atomic_lock( string $lock_key, int $ttl = 10 ): string|false {
		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_add' ) ) {
			for ( $i = 0; $i < 4; ++$i ) {
				if ( wp_cache_add( $lock_key, time() + $ttl, 'neora_locks', $ttl ) ) {
					return 'ext';
				}
				if ( $i < 3 ) {
					usleep( 20000 );
				}
			}

			return false;
		}

		if ( ! function_exists( 'add_option' ) || ! function_exists( 'delete_option' ) ) {
			return 'noop';
		}

		for ( $i = 0; $i < 4; ++$i ) {
			if ( add_option( $lock_key, (string) ( time() + $ttl ), '', 'no' ) ) {
				return 'option';
			}

			if ( function_exists( 'get_option' ) ) {
				$raw_existing = get_option( $lock_key, '' );
				if ( is_numeric( $raw_existing ) && (int) $raw_existing < time() ) {
					delete_option( $lock_key );
					continue;
				}
			}

			if ( $i < 3 ) {
				usleep( 20000 );
			}
		}

		return false;
	}

	private static function release_atomic_lock( string $lock_key, string $mode ): void {
		if ( 'ext' === $mode && function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $lock_key, 'neora_locks' );
			return;
		}

		if ( 'option' === $mode && function_exists( 'delete_option' ) ) {
			delete_option( $lock_key );
		}
	}

	public static function normalize_rate_limit_ip( string $ip ): string {
		$clean = trim( $ip );
		if ( '' === $clean || ! str_contains( $clean, ':' ) ) {
			return $clean;
		}

		if ( function_exists( 'inet_pton' ) && function_exists( 'inet_ntop' ) ) {
			$packed = @inet_pton( $clean );
			if ( is_string( $packed ) && 16 === strlen( $packed ) ) {
				$masked = substr( $packed, 0, 8 ) . str_repeat( "\0", 8 );
				$ntop   = inet_ntop( $masked );
				if ( is_string( $ntop ) && '' !== $ntop ) {
					return $ntop . '/64';
				}
			}
		}

		return $clean;
	}

	private function get_ip_rate_limit_key( string $ip, string $scope ): string {
		$bucket = self::normalize_rate_limit_ip( $ip );
		return 'send' === $scope
			? 'neora_otp_ip_' . md5( $bucket )
			: 'neora_otp_ip_' . $scope . '_' . md5( $bucket );
	}

	private function check_ip_rate_limit( string $scope = 'send', int $default_max = self::IP_RATE_LIMIT_MAX ): true|WP_Error {
		$ip = $this->get_client_ip();
		if ( '' === $ip ) {
			return true;
		}

		$filter_name  = in_array( $scope, [ 'send', 'change_send' ], true ) ? 'neora_auth_ip_rate_limit_max' : 'neora_auth_verify_ip_rate_limit_max';
		$max_requests = (int) apply_filters( $filter_name, $default_max );
		if ( $max_requests <= 0 ) {
			return true;
		}

		$key    = $this->get_ip_rate_limit_key( $ip, $scope );
		$record = get_transient( $key );
		$now    = time();

		if (
			is_array( $record )
			&& isset( $record['count'], $record['window_start'] )
			&& ( $now - (int) $record['window_start'] ) < self::IP_RATE_LIMIT_WINDOW
			&& (int) $record['count'] >= $max_requests
		) {
			$retry_after = self::IP_RATE_LIMIT_WINDOW - ( $now - (int) $record['window_start'] );

			return new WP_Error(
				'neora_auth_rate_limited',
				__( 'Too many requests from your IP address. Please try again later.', 'neora-core' ),
				[
					'status'      => 429,
					'retry_after' => max( 1, $retry_after ),
				]
			);
		}

		return true;
	}

	private function increment_ip_rate_limit( string $scope = 'send' ): void {
		$ip = $this->get_client_ip();
		if ( '' === $ip ) {
			return;
		}

		$key    = $this->get_ip_rate_limit_key( $ip, $scope );
		$record = get_transient( $key );
		$now    = time();

		if (
			! is_array( $record )
			|| ! isset( $record['count'], $record['window_start'] )
			|| ( $now - (int) $record['window_start'] ) >= self::IP_RATE_LIMIT_WINDOW
		) {
			set_transient(
				$key,
				[
					'count'        => 1,
					'window_start' => $now,
				],
				self::IP_RATE_LIMIT_WINDOW
			);
			return;
		}

		$elapsed         = $now - (int) $record['window_start'];
		$remaining_ttl   = max( 1, self::IP_RATE_LIMIT_WINDOW - $elapsed );
		$record['count'] = (int) $record['count'] + 1;

		set_transient( $key, $record, $remaining_ttl );
	}
}