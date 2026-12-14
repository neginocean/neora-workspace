<?php
/**
 * Neora Core — Complete Modular Frontend User Account System.
 *
 * Provides `[neora_account]` and `neora_render_account_panel()` with a clean,
 * extensible glassmorphism shell that adapts dynamically across corporate,
 * e-commerce, and educational sites.
 *
 * @package NeoraStudio\NeoraCore\Modules\Account
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Account;

use NeoraStudio\NeoraCore\Contracts\AdapterRegistry;
use NeoraStudio\NeoraCore\Contracts\ViewModels\AccountViewModel;
use NeoraStudio\NeoraCore\Core\Container;
use NeoraStudio\NeoraCore\Core\HookRegistry;
use NeoraStudio\NeoraCore\Core\ModuleMetadataInterface;
use NeoraStudio\NeoraCore\Modules\Auth\AuthModule;
use NeoraStudio\NeoraCore\Modules\Auth\AuthSecurityService;
use NeoraStudio\NeoraCore\Modules\Auth\AuthSettings;
use NeoraStudio\NeoraCore\Modules\Auth\WebAuthnService;
use NeoraStudio\NeoraCore\Modules\Multilingual\PolylangModule;
use NeoraStudio\NeoraCore\Services\Frontend\FrontendAssets;
use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;
use NeoraStudio\NeoraCore\Services\Sms\PhoneNumber;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class UserPanelModule implements ModuleMetadataInterface {

	public const KEY               = 'neora/account';
	public const SHORTCODE_ACCOUNT = 'neora_account';
	public const REST_NAMESPACE    = 'neora/v1';
	public const FRONTEND_HANDLE   = 'neora-core-auth-account';

	private AccountService $accounts;
	private SupportTicketService $tickets;
	private CommerceAccountService $commerce;

	/** @var array<int, bool> */
	private array $recorded_login_users = [];

	public function __construct(
		?AccountService $accounts = null,
		?SupportTicketService $tickets = null,
		?CommerceAccountService $commerce = null
	) {
		$this->accounts = $accounts ?? new AccountService();
		$this->tickets  = $tickets ?? new SupportTicketService();
		$this->commerce = $commerce ?? new CommerceAccountService();
	}

	public function get_key(): string {
		return self::KEY;
	}

	public function get_name(): string {
		return __( 'User Account Panel', 'neora-core' );
	}

	public function get_description(): string {
		return __( 'Modular glassmorphism frontend account system with profile, security, orders, addresses, notifications, services, support tickets, and account settings.', 'neora-core' );
	}

	public function is_core(): bool {
		return false;
	}

	public function is_default_enabled(): bool {
		return true;
	}

	/**
	 * @return array<int, string>
	 */
	public function get_missing_dependencies(): array {
		return [];
	}

	public function has_rewrite_rules(): bool {
		return false;
	}

	public function register( Container $container ): void {
		$container->set(
			'neora.account',
			fn(): self => $this
		);
	}

	public function boot( HookRegistry $hooks ): void {
		$hooks->action( 'init', [ $this->tickets, 'register_post_type' ], 10 );
		$hooks->action( 'pre_get_comments', [ $this->tickets, 'exclude_ticket_comments' ], 10, 1 );
		$hooks->filter( 'comments_open', [ $this->tickets, 'filter_ticket_comments_open' ], 10, 2 );
		$hooks->filter( 'preprocess_comment', [ $this->tickets, 'normalize_admin_ticket_comment' ], 10, 1 );
		$hooks->action( 'wp_insert_comment', [ $this->tickets, 'handle_wp_insert_comment' ], 10, 2 );
		$hooks->action( 'add_meta_boxes_' . SupportTicketService::POST_TYPE, [ $this->tickets, 'add_admin_meta_box' ], 10 );
		$hooks->action( 'save_post_' . SupportTicketService::POST_TYPE, [ $this->tickets, 'save_admin_meta_box' ], 10, 2 );
		$hooks->action( 'post_edit_form_tag', [ $this->tickets, 'enable_admin_multipart_form' ], 10, 1 );
		$hooks->filter( 'manage_' . SupportTicketService::POST_TYPE . '_posts_columns', [ $this->tickets, 'filter_admin_columns' ], 10, 1 );
		$hooks->action( 'manage_' . SupportTicketService::POST_TYPE . '_posts_custom_column', [ $this->tickets, 'render_admin_column' ], 10, 2 );
		$hooks->action( 'admin_menu', [ $this, 'register_admin_menu' ], 15 );
		$hooks->action( 'init', [ $this, 'register_shortcodes' ], 10 );
		$hooks->action( 'wp_enqueue_scripts', [ $this, 'maybe_enqueue_frontend_assets' ], 10 );
		$hooks->action( 'rest_api_init', [ $this, 'register_rest_routes' ], 10 );
		$hooks->action( 'wp_login', [ $this, 'handle_wp_login' ], 10, 2 );
		$hooks->action( 'neora_auth_user_logged_in', [ $this, 'handle_otp_login' ], 10, 1 );
		$hooks->action( 'neora_auth_user_registered', [ $this, 'handle_otp_register' ], 10, 1 );
		$hooks->action( 'after_password_reset', [ $this, 'handle_wp_password_reset' ], 10, 1 );
		$hooks->filter( 'pre_get_avatar_data', [ $this, 'filter_avatar_data' ], 10, 2 );
		$hooks->filter( 'locale', [ $this, 'filter_frontend_locale' ], 10, 1 );
	}

	/**
	 * Register and enqueue account panel assets early when shortcode is present in the post.
	 */
	public function maybe_enqueue_frontend_assets(): void {
		self::register_frontend_assets();

		$should_enqueue = false;
		$post           = function_exists( 'get_post' ) ? get_post() : null;
		if ( ! is_object( $post ) && function_exists( 'get_queried_object' ) ) {
			$queried = get_queried_object();
			if ( is_object( $queried ) && isset( $queried->post_content ) ) {
				$post = $queried;
			}
		}

		$is_singular = function_exists( 'is_singular' ) && is_singular();
		$is_page     = function_exists( 'is_page' ) && is_page();
		if ( ( $is_singular || $is_page ) && is_object( $post ) && isset( $post->post_content ) && is_string( $post->post_content ) ) {
			if ( function_exists( 'has_shortcode' ) && has_shortcode( $post->post_content, self::SHORTCODE_ACCOUNT ) ) {
				$should_enqueue = true;
			} elseif ( function_exists( 'has_block' ) && has_block( 'neora/account', $post ) ) {
				$should_enqueue = true;
			} elseif ( str_contains( $post->post_content, '[' . self::SHORTCODE_ACCOUNT ) ) {
				$should_enqueue = true;
			}
		}

		$registry          = function_exists( 'neora_adapter_registry' ) ? neora_adapter_registry() : null;
		$has_adapter       = $registry instanceof AdapterRegistry && $registry->has_active();
		$allow_wc_override = ! $has_adapter || $registry->overrides_woocommerce_account();

		if ( ! $should_enqueue && $allow_wc_override && function_exists( 'is_account_page' ) && is_account_page() ) {
			$should_enqueue = true;
		}

		if ( function_exists( 'apply_filters' ) ) {
			$should_enqueue = (bool) apply_filters( 'neora_account_should_enqueue_assets', $should_enqueue, $post );
		}

		if ( $should_enqueue ) {
			self::enqueue_frontend_assets();
		}
	}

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

		if ( $use_core_styles && function_exists( 'wp_register_style' ) && ( ! function_exists( 'wp_style_is' ) || ! wp_style_is( self::FRONTEND_HANDLE, 'registered' ) ) ) {
			wp_register_style(
				self::FRONTEND_HANDLE,
				$base_url . 'assets/frontend/neora-auth-account.css',
				[ FrontendAssets::STYLE_HANDLE ],
				$css_ver
			);
		}

		if ( $use_core_scripts && function_exists( 'wp_register_script' ) && ( ! function_exists( 'wp_script_is' ) || ! wp_script_is( self::FRONTEND_HANDLE, 'registered' ) ) ) {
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
					self::get_frontend_account_config()
				);
			}
		}
	}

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
			$assets->localize_sdk_auth_config( self::get_frontend_account_config() );
		}
	}

	/**
	 * Build localized config passed to neora-auth-account.js, reusing AuthModule's canonical auth config.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_frontend_account_config(): array {
		$shared_auth = AuthModule::get_shared_frontend_auth_config();
		$rest        = static function ( string $route ): string {
			$raw = function_exists( 'rest_url' ) ? (string) rest_url( self::REST_NAMESPACE . $route ) : '';
			return AuthSettings::normalize_rest_url( $raw );
		};
		$ticket_service = new SupportTicketService();
		$current_uid    = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;

		$account_i18n = array_merge(
			is_array( $shared_auth['i18n'] ?? null ) ? $shared_auth['i18n'] : [],
			[
				'selectImage'           => __( 'Please choose an image file.', 'neora-core' ),
				'invalidImageType'      => __( 'Only JPG, PNG, and WebP images are allowed.', 'neora-core' ),
				'imageTooLarge'         => __( 'Profile image must be 2 MB or smaller.', 'neora-core' ),
				'passwordMismatch'      => __( 'New password and confirmation do not match.', 'neora-core' ),
				'item'                  => __( 'Item', 'neora-core' ),
				'qty'                   => __( 'Qty', 'neora-core' ),
				'total'                 => __( 'Total', 'neora-core' ),
				'printInvoice'          => __( 'Print Invoice', 'neora-core' ),
				'detailsInvoice'        => __( 'Details & Invoice', 'neora-core' ),
				'payNow'                => __( 'Pay Now', 'neora-core' ),
				'cancelOrder'           => __( 'Cancel Order', 'neora-core' ),
				'confirmAction'         => __( 'Confirm Action', 'neora-core' ),
				'cancel'                => __( 'Cancel', 'neora-core' ),
				'confirmCancelOrder'    => __( 'Are you sure you want to cancel this order?', 'neora-core' ),
				'orderCancelled'        => __( 'Order cancelled successfully.', 'neora-core' ),
				'orderAgain'            => __( 'Order Again', 'neora-core' ),
				'orderLabel'            => __( 'Order #%s', 'neora-core' ),
				'ordersCount'           => __( '%d order(s)', 'neora-core' ),
				'noFilteredOrders'      => __( 'No orders match this filter.', 'neora-core' ),
				'unableToLoadOrders'    => __( 'Unable to load orders.', 'neora-core' ),
				'itemSingular'          => __( '%d item', 'neora-core' ),
				'itemPlural'            => __( '%d items', 'neora-core' ),
				'moreItems'             => __( '+%d more', 'neora-core' ),
				'sku'                   => __( 'SKU:', 'neora-core' ),
				'subtotal'              => __( 'Subtotal', 'neora-core' ),
				'discount'              => __( 'Discount', 'neora-core' ),
				'shipping'              => __( 'Shipping', 'neora-core' ),
				'tax'                   => __( 'Tax', 'neora-core' ),
				'billingAddress'        => __( 'Billing Address', 'neora-core' ),
				'shippingAddress'       => __( 'Shipping Address', 'neora-core' ),
				'contact'               => __( 'Contact', 'neora-core' ),
				'orderTimeline'         => __( 'Order Status Timeline', 'neora-core' ),
				'financialSummary'      => __( 'Financial Summary', 'neora-core' ),
				'orderUpdates'          => __( 'Order Updates', 'neora-core' ),
				'shippingTracking'      => __( 'Shipping Tracking', 'neora-core' ),
				'trackShipment'         => __( 'Track Shipment', 'neora-core' ),
				'downloads'             => __( 'Downloadable Files', 'neora-core' ),
				'download'              => __( 'Download', 'neora-core' ),
				'unlimited'             => __( 'Unlimited', 'neora-core' ),
				'viewThread'            => __( 'View Thread', 'neora-core' ),
				'reopenTicket'          => __( 'Reopen Ticket', 'neora-core' ),
				'closeTicket'           => __( 'Close Ticket', 'neora-core' ),
				'replyPlaceholder'      => __( 'Write your reply...', 'neora-core' ),
				'sendReply'             => __( 'Send Reply', 'neora-core' ),
				'ticketClosedNotice'    => __( 'This ticket is closed. Reopen it above to send a new reply.', 'neora-core' ),
				'loadMoreTickets'       => __( 'Load More Tickets', 'neora-core' ),
				'myTickets'             => __( 'My Tickets', 'neora-core' ),
				'staffInbox'            => __( 'Support Desk (All Tickets)', 'neora-core' ),
				'allStatuses'           => __( 'All', 'neora-core' ),
				'allDepartments'        => __( 'All Departments', 'neora-core' ),
				'searchTickets'         => __( 'Search tickets...', 'neora-core' ),
				'attachmentsLabel'      => __( 'Attachments', 'neora-core' ),
				'attachFiles'           => __( 'Attach files (optional)', 'neora-core' ),
				'attachHint'            => __( 'Up to 3 files (JPG, PNG, WebP, GIF, PDF, TXT, CSV, ZIP · max 5 MB each).', 'neora-core' ),
				'tooManyFiles'          => __( 'You can attach up to 3 files per message.', 'neora-core' ),
				'fileTooLarge'          => __( 'Each attached file must be 5 MB or smaller.', 'neora-core' ),
				'invalidFileType'       => __( 'Allowed attachment types: JPG, PNG, WebP, GIF, PDF, TXT, CSV, and ZIP.', 'neora-core' ),
				'historyLog'            => __( 'Ticket History & Audit Log', 'neora-core' ),
				'departmentLabel'       => __( 'Department', 'neora-core' ),
				'priorityLabel'         => __( 'Priority', 'neora-core' ),
				'statusLabel'           => __( 'Status', 'neora-core' ),
				'customerLabel'         => __( 'Customer', 'neora-core' ),
				'updateTicket'          => __( 'Update Ticket', 'neora-core' ),
				'ticketUpdated'         => __( 'Ticket updated successfully.', 'neora-core' ),
				'replyAndClose'         => __( 'Reply & Close', 'neora-core' ),
				'downloadFile'          => __( 'Download', 'neora-core' ),
				'removeFile'            => __( 'Remove', 'neora-core' ),
				'noHistoryEvents'       => __( 'No historical events recorded yet.', 'neora-core' ),
				'noMatchingTickets'     => __( 'No support tickets match the selected filters.', 'neora-core' ),
				'originalMessage'       => __( 'Original Message', 'neora-core' ),
				'noSessions'            => __( 'No session metadata available.', 'neora-core' ),
				'passkeyRegistered'     => __( 'Passkey registered successfully.', 'neora-core' ),
				'passkeyRemoved'        => __( 'Passkey removed.', 'neora-core' ),
				'noPasskeys'            => __( 'No passkeys registered yet.', 'neora-core' ),
				'noDevices'             => __( 'No trusted devices recorded yet.', 'neora-core' ),
				'remove'                => __( 'Remove', 'neora-core' ),
				'currentDevice'         => __( 'Current Device', 'neora-core' ),
				'otherDevicesSignedOut' => __( 'Signed out of all other sessions.', 'neora-core' ),
				'deletionPending'       => __( 'An account deletion request submitted on %s is currently pending review.', 'neora-core' ),
				'emailVerified'         => __( 'Email Verified', 'neora-core' ),
				'noEmailAdded'          => __( 'No Email Added', 'neora-core' ),
				'emailPendingBadge'     => __( 'Email Verification Pending', 'neora-core' ),
				'currentPasswordLabel'  => __( 'Current Password', 'neora-core' ),
				'currentPasswordHint'   => __( 'Required to confirm your identity when changing your email address.', 'neora-core' ),
				'updatePassword'        => __( 'Update Password', 'neora-core' ),
			]
		);

		return array_merge(
			$shared_auth,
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
				'deleteSendOtpUrl'      => $rest( '/account/delete-request/send-otp' ),
				'isTicketStaff'         => $current_uid > 0 && $ticket_service->is_ticket_staff( $current_uid ),
				'ticketCategories'      => $ticket_service->get_categories(),
				'ticketPriorities'      => $ticket_service->get_priorities(),
				'ticketStatuses'        => $ticket_service->get_statuses(),
				'maxAttachments'        => SupportTicketService::MAX_ATTACHMENTS_PER_MESSAGE,
				'maxAttachmentBytes'    => SupportTicketService::MAX_ATTACHMENT_BYTES,
				'i18n'                  => $account_i18n,
			]
		);
	}

	/**
	 * Apply the logged-in user's saved account locale preference on frontend pages.
	 */
	public function filter_frontend_locale( string $locale ): string {
		if (
			( function_exists( 'is_admin' ) && is_admin() )
			|| ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() )
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| PolylangModule::is_polylang_active()
		) {
			return $locale;
		}

		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( $user_id <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return $locale;
		}

		$saved = trim( (string) get_user_meta( $user_id, 'locale', true ) );
		if ( '' === $saved ) {
			return $locale;
		}

		$allowed = [ 'en_US', 'fa_IR' ];
		if ( function_exists( 'get_available_languages' ) ) {
			$allowed = array_values( array_unique( array_merge( $allowed, (array) get_available_languages() ) ) );
		}

		$resolved = in_array( $saved, $allowed, true ) ? $saved : $locale;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_account_frontend_locale', $resolved, $locale, $user_id );
			if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
				return $filtered;
			}
		}

		return $resolved;
	}

	/**
	 * Inject custom Neora avatar into WordPress `get_avatar()` / `get_avatar_url()`.
	 *
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	public function filter_avatar_data( array $args, mixed $id_or_email ): array {
		$user_id = 0;
		if ( is_numeric( $id_or_email ) ) {
			$user_id = (int) $id_or_email;
		} elseif ( is_string( $id_or_email ) && '' !== trim( $id_or_email ) && function_exists( 'get_user_by' ) ) {
			$user = get_user_by( 'email', trim( $id_or_email ) );
			if ( is_object( $user ) && isset( $user->ID ) ) {
				$user_id = (int) $user->ID;
			}
		} elseif ( is_object( $id_or_email ) ) {
			if ( isset( $id_or_email->user_id ) && (int) $id_or_email->user_id > 0 ) {
				$user_id = (int) $id_or_email->user_id;
			} elseif ( isset( $id_or_email->ID ) && (int) $id_or_email->ID > 0 ) {
				$user_id = (int) $id_or_email->ID;
			} elseif ( ! empty( $id_or_email->comment_author_email ) && function_exists( 'get_user_by' ) ) {
				$user = get_user_by( 'email', trim( (string) $id_or_email->comment_author_email ) );
				if ( is_object( $user ) && isset( $user->ID ) ) {
					$user_id = (int) $user->ID;
				}
			}
		}

		if ( $user_id > 0 && $this->accounts->has_custom_avatar( $user_id ) ) {
			$custom = $this->accounts->get_avatar_url( $user_id );
			if ( '' !== $custom ) {
				$args['url']          = $custom;
				$args['found_avatar'] = true;
			}
		}

		return $args;
	}

	public function register_shortcodes(): void {
		if ( function_exists( 'add_shortcode' ) ) {
			add_shortcode( self::SHORTCODE_ACCOUNT, [ $this, 'render_shortcode' ] );
		}
	}

	public function handle_wp_login( string $user_login, mixed $user = null ): void {
		if ( is_object( $user ) && isset( $user->ID ) ) {
			$this->record_login_once( (int) $user->ID );
		}
	}

	public function handle_otp_login( int $user_id ): void {
		if ( $user_id > 0 ) {
			$this->record_login_once( $user_id );
		}
	}

	public function handle_otp_register( int $user_id ): void {
		if ( $user_id > 0 ) {
			if ( function_exists( 'update_user_meta' ) ) {
				update_user_meta( $user_id, AccountService::META_PASSWORD_INITIALIZED, '0' );
			}
			$this->record_login_once( $user_id );
			$this->accounts->add_notification(
				$user_id,
				__( 'Welcome to your account', 'neora-core' ),
				__( 'Your account is active and your mobile number is verified.', 'neora-core' ),
				'system'
			);
		}
	}

	private function record_login_once( int $user_id ): void {
		if ( $user_id <= 0 || isset( $this->recorded_login_users[ $user_id ] ) ) {
			return;
		}

		$this->recorded_login_users[ $user_id ] = true;
		$this->accounts->record_login( $user_id );
	}

	public function handle_wp_password_reset( mixed $user ): void {
		$user_id = is_object( $user ) && isset( $user->ID ) ? (int) $user->ID : 0;
		if ( $user_id > 0 && function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, AccountService::META_PASSWORD_INITIALIZED, '1' );
		}
	}

	public function register_rest_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		// 1. Profile retrieval.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/me',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_get_profile' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
			]
		);

		// 2. Profile update.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/profile',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_update_profile' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'first_name'       => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'last_name'        => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'display_name'     => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'user_email'       => [ 'type' => 'string' ],
					'current_password' => [ 'type' => 'string' ],
					'otp_code'         => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		// 3. Avatar upload.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/avatar',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_upload_avatar' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
			]
		);

		// 3b. Avatar removal.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/avatar/remove',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_remove_avatar' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
			]
		);

		// 4. Send OTP for mobile change.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/mobile/send-otp',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_mobile_send_otp' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'mobile'           => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'country'          => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'current_password' => [ 'type' => 'string' ],
				],
			]
		);

		// 5. Verify OTP and apply mobile change.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/mobile/verify-otp',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_mobile_verify_otp' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'mobile'           => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'code'             => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'country'          => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'current_password' => [ 'type' => 'string' ],
				],
			]
		);

		// 5b. Send SMS step-up OTP for passwordless accounts initiating email change.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/email/send-otp',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_email_send_otp' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
			]
		);

		// 5c. Confirm pending email verification code.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/email/confirm',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_email_confirm' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'code' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		// 5d. Cancel pending email change.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/email/cancel',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_email_cancel' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
			]
		);

		// 6. Change or initialize password.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/security/password',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_change_password' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'current_password' => [ 'type' => 'string' ],
					'new_password'     => [ 'type' => 'string' ],
					'confirm_password' => [ 'type' => 'string' ],
					'otp_code'         => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		// 6b. Send SMS OTP for first-time password setup on OTP-only accounts.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/security/password/send-otp',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_password_send_otp' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
			]
		);

		// 7. Revoke session(s).
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/security/sessions/revoke',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_revoke_session' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'verifier'   => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'all_others' => [ 'type' => 'boolean', 'default' => false ],
				],
			]
		);

		// 8. Export personal data.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/privacy/export',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_privacy_export' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
			]
		);

		// 9. Mark notifications read.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/notifications/read',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_notifications_read' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'notification_id' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		// 10. Save notification preferences.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/notifications/preferences',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_notifications_prefs' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'sms_security'  => [ 'type' => 'boolean' ],
					'sms_orders'    => [ 'type' => 'boolean' ],
					'email_updates' => [ 'type' => 'boolean' ],
					'email_digest'  => [ 'type' => 'boolean' ],
				],
			]
		);

		// 11a. Paginated & status-filtered WooCommerce orders list.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/orders',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_get_orders' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'status'   => [ 'type' => 'string', 'default' => 'all', 'sanitize_callback' => 'sanitize_text_field' ],
					'page'     => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'sanitize_callback' => 'absint' ],
					'per_page' => [ 'type' => 'integer', 'default' => 10, 'minimum' => 1, 'maximum' => 50, 'sanitize_callback' => 'absint' ],
				],
			]
		);

		// 11b. Single WooCommerce order detail + invoice + refunds.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/orders/(?P<id>\d+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_get_order' ],
				'permission_callback' => [ $this, 'check_order_access_permission' ],
				'args'                => [
					'id' => [ 'type' => 'integer', 'required' => true, 'minimum' => 1, 'sanitize_callback' => 'absint' ],
				],
			]
		);

		// 11c. Cancel eligible customer order.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/orders/(?P<id>\d+)/cancel',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_cancel_order' ],
				'permission_callback' => [ $this, 'check_order_access_permission' ],
				'args'                => [
					'id' => [ 'type' => 'integer', 'required' => true, 'minimum' => 1, 'sanitize_callback' => 'absint' ],
				],
			]
		);

		// 12. Save billing or shipping address.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/addresses',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_save_address' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'type'       => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'first_name' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'last_name'  => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'company'    => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'country'    => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'state'      => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'city'       => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'address_1'  => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'address_2'  => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'postcode'   => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'phone'      => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'email'      => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_email' ],
				],
			]
		);

		// 13a. Paginated user or staff support tickets list with filters.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/tickets',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_get_tickets' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'page'     => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'sanitize_callback' => 'absint' ],
					'per_page' => [ 'type' => 'integer', 'default' => 15, 'minimum' => 1, 'maximum' => 50, 'sanitize_callback' => 'absint' ],
					'scope'    => [ 'type' => 'string', 'default' => 'mine', 'sanitize_callback' => 'sanitize_text_field' ],
					'status'   => [ 'type' => 'string', 'default' => 'all', 'sanitize_callback' => 'sanitize_text_field' ],
					'category' => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
					'priority' => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
					'search'   => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		// 13b. Create support ticket (JSON or multipart/form-data with attachments).
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/tickets',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_create_ticket' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'subject'  => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'category' => [ 'type' => 'string', 'default' => 'general', 'sanitize_callback' => 'sanitize_text_field' ],
					'priority' => [ 'type' => 'string', 'default' => 'normal', 'sanitize_callback' => 'sanitize_text_field' ],
					'message'  => [ 'type' => 'string' ],
				],
			]
		);

		// 14. View support ticket detail + thread + attachments + audit history.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/tickets/(?P<id>\d+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_get_ticket' ],
				'permission_callback' => [ $this, 'check_ticket_access_permission' ],
				'args'                => [
					'id' => [ 'type' => 'integer', 'required' => true, 'minimum' => 1, 'sanitize_callback' => 'absint' ],
				],
			]
		);

		// 15. Reply to support ticket (JSON or multipart/form-data with attachments + optional staff status).
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/tickets/(?P<id>\d+)/reply',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_reply_ticket' ],
				'permission_callback' => [ $this, 'check_ticket_access_permission' ],
				'args'                => [
					'id'      => [ 'type' => 'integer', 'required' => true, 'minimum' => 1, 'sanitize_callback' => 'absint' ],
					'message' => [ 'type' => 'string' ],
					'status'  => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		// 16. Change support ticket status (and department/priority for staff).
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/tickets/(?P<id>\d+)/status',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_status_ticket' ],
				'permission_callback' => [ $this, 'check_ticket_access_permission' ],
				'args'                => [
					'id'       => [ 'type' => 'integer', 'required' => true, 'minimum' => 1, 'sanitize_callback' => 'absint' ],
					'status'   => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'category' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'priority' => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		// 16b. Authenticated ticket attachment download/preview endpoint.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/tickets/(?P<id>\d+)/attachments/(?P<attachment_id>\d+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_download_ticket_attachment' ],
				'permission_callback' => [ $this, 'check_ticket_access_permission' ],
				'args'                => [
					'id'            => [ 'type' => 'integer', 'required' => true, 'minimum' => 1, 'sanitize_callback' => 'absint' ],
					'attachment_id' => [ 'type' => 'integer', 'required' => true, 'minimum' => 1, 'sanitize_callback' => 'absint' ],
					'disposition'   => [ 'type' => 'string', 'default' => 'attachment', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		// 17. Save account settings (locale + theme).
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/settings',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_save_settings' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'locale'      => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'theme'       => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'current_url' => [ 'type' => 'string', 'sanitize_callback' => 'esc_url_raw' ],
				],
			]
		);

		// 18a. Send SMS step-up OTP for uninitialized account requesting deletion.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/delete-request/send-otp',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_delete_send_otp' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
			]
		);

		// 18b. Request account deletion.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/delete-request',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_delete_request' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
				'args'                => [
					'confirmation'     => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'reason'           => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
					'current_password' => [ 'type' => 'string' ],
					'otp_code'         => [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);
	}

	public function check_logged_in_permission(): bool|WP_Error {
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			return true;
		}

		return new WP_Error(
			'neora_account_unauthorized',
			__( 'Authentication required.', 'neora-core' ),
			[ 'status' => 401 ]
		);
	}

	public function check_ticket_access_permission( WP_REST_Request $request ): bool|WP_Error {
		$auth = $this->check_logged_in_permission();
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		return $this->tickets->can_access_ticket( $ctx['id'], (int) $request->get_param( 'id' ) );
	}

	public function check_order_access_permission( WP_REST_Request $request ): bool|WP_Error {
		$auth = $this->check_logged_in_permission();
		if ( is_wp_error( $auth ) ) {
			return $auth;
		}

		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		return $this->commerce->can_access_order( $ctx['id'], (int) $request->get_param( 'id' ) );
	}

	public function handle_get_profile(): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		return new WP_REST_Response(
			[
				'success' => true,
				'profile' => $this->accounts->get_profile( $ctx['id'], $ctx['user'] ),
			],
			200
		);
	}

	public function handle_update_profile( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$user_id       = $ctx['id'];
		$user          = $ctx['user'];
		$first_name    = self::sanitize_text_param( $request->get_param( 'first_name' ) );
		$last_name     = self::sanitize_text_param( $request->get_param( 'last_name' ) );
		$display_name  = self::sanitize_text_param( $request->get_param( 'display_name' ) );
		$raw_email     = $request->get_param( 'user_email' );
		$email         = is_scalar( $raw_email ) ? trim( (string) $raw_email ) : '';
		$email_pending = false;
		$pending_email = '';

		if ( '' !== $email ) {
			$curr_pw  = is_string( $request->get_param( 'current_password' ) ) ? (string) $request->get_param( 'current_password' ) : '';
			$otp_code = self::sanitize_text_param( $request->get_param( 'otp_code' ) );

			$email_res = $this->accounts->request_email_change(
				$user_id,
				$user,
				$email,
				[
					'current_password' => $curr_pw,
					'otp_code'         => $otp_code,
				]
			);
			if ( is_wp_error( $email_res ) ) {
				return $email_res;
			}

			if ( empty( $email_res['unchanged'] ) && ! empty( $email_res['pending_email'] ) ) {
				$email_pending = true;
				$pending_email = (string) $email_res['pending_email'];
			}
		}

		if ( '' === $display_name ) {
			$combined     = trim( $first_name . ' ' . $last_name );
			$display_name = '' !== $combined
				? $combined
				: (string) ( $user->display_name ?? $user->user_login ?? '' );
		}

		$update_data = [
			'ID'           => $user_id,
			'first_name'   => $first_name,
			'last_name'    => $last_name,
			'display_name' => $display_name,
		];

		if ( function_exists( 'wp_update_user' ) ) {
			$updated = wp_update_user( $update_data );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}

		$this->accounts->record_activity( $user_id, 'profile_updated', __( 'Updated profile details', 'neora-core' ) );
		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_account_profile_updated', $user_id, $update_data );
		}

		$refreshed = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : $user;
		$message   = $email_pending
			? __( 'Profile saved. A verification code has been sent to your new email address.', 'neora-core' )
			: __( 'Profile updated successfully.', 'neora-core' );

		return new WP_REST_Response(
			[
				'success'       => true,
				'message'       => $message,
				'email_pending' => $email_pending,
				'pending_email' => $pending_email,
				'profile'       => $this->accounts->get_profile( $user_id, is_object( $refreshed ) ? $refreshed : $user, $update_data ),
			],
			200
		);
	}

	public function handle_email_send_otp(): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$res = $this->accounts->send_email_step_up_otp( $ctx['id'], $ctx['user'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response( array_merge( [ 'success' => true ], $res ), 200 );
	}

	public function handle_email_confirm( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$code = self::sanitize_text_param( $request->get_param( 'code' ) );
		$res  = $this->accounts->confirm_email_change( $ctx['id'], $ctx['user'], $code );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$refreshed = function_exists( 'get_userdata' ) ? get_userdata( $ctx['id'] ) : $ctx['user'];
		$overrides = [ 'user_email' => $res['user_email'] ];

		return new WP_REST_Response(
			array_merge(
				[ 'success' => true ],
				$res,
				[
					'profile' => $this->accounts->get_profile( $ctx['id'], is_object( $refreshed ) ? $refreshed : $ctx['user'], $overrides ),
				]
			),
			200
		);
	}

	public function handle_email_cancel(): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$this->accounts->cancel_email_change( $ctx['id'] );
		$refreshed = function_exists( 'get_userdata' ) ? get_userdata( $ctx['id'] ) : $ctx['user'];

		return new WP_REST_Response(
			[
				'success' => true,
				'message' => __( 'Pending email change has been cancelled.', 'neora-core' ),
				'profile' => $this->accounts->get_profile( $ctx['id'], is_object( $refreshed ) ? $refreshed : $ctx['user'] ),
			],
			200
		);
	}

	public function handle_upload_avatar( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$files  = method_exists( $request, 'get_file_params' ) ? $request->get_file_params() : [];
		$avatar = is_array( $files['avatar'] ?? null ) ? $files['avatar'] : ( is_array( $_FILES['avatar'] ?? null ) ? $_FILES['avatar'] : [] );
		$result = $this->accounts->update_avatar( $ctx['id'], $avatar );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response(
			[
				'success'    => true,
				'message'    => __( 'Profile picture updated successfully.', 'neora-core' ),
				'avatar_id'  => $result['avatar_id'],
				'avatar_url' => $result['avatar_url'],
			],
			200
		);
	}

	public function handle_remove_avatar(): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$result = $this->accounts->remove_avatar( $ctx['id'], $ctx['user'] );
		return new WP_REST_Response(
			[
				'success'    => true,
				'message'    => __( 'Profile picture removed.', 'neora-core' ),
				'avatar_url' => $result['avatar_url'],
			],
			200
		);
	}

	public function handle_mobile_send_otp( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$curr_pw = is_string( $request->get_param( 'current_password' ) ) ? (string) $request->get_param( 'current_password' ) : '';
		$res     = $this->accounts->send_mobile_change_otp(
			$ctx['id'],
			self::sanitize_text_param( $request->get_param( 'mobile' ) ),
			self::sanitize_text_param( $request->get_param( 'country' ) ),
			[ 'current_password' => $curr_pw ]
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response( array_merge( [ 'success' => true ], $res ), 200 );
	}

	public function handle_mobile_verify_otp( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$curr_pw = is_string( $request->get_param( 'current_password' ) ) ? (string) $request->get_param( 'current_password' ) : '';
		$res     = $this->accounts->verify_mobile_change_otp(
			$ctx['id'],
			self::sanitize_text_param( $request->get_param( 'mobile' ) ),
			self::sanitize_text_param( $request->get_param( 'code' ) ),
			self::sanitize_text_param( $request->get_param( 'country' ) ),
			[ 'current_password' => $curr_pw ]
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response( array_merge( [ 'success' => true ], $res ), 200 );
	}

	public function handle_change_password( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$curr = is_string( $request->get_param( 'current_password' ) ) ? (string) $request->get_param( 'current_password' ) : '';
		$next = is_string( $request->get_param( 'new_password' ) ) ? (string) $request->get_param( 'new_password' ) : '';
		$conf = is_string( $request->get_param( 'confirm_password' ) ) ? (string) $request->get_param( 'confirm_password' ) : '';
		$otp  = self::sanitize_text_param( $request->get_param( 'otp_code' ) );

		$res = $this->accounts->change_password(
			$ctx['id'],
			$ctx['user'],
			$curr,
			$next,
			$conf,
			[ 'otp_code' => $otp ]
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response(
			[
				'success'    => true,
				'message'    => __( 'Password updated successfully.', 'neora-core' ),
				'rest_nonce' => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wp_rest' ) : '',
			],
			200
		);
	}

	public function handle_password_send_otp(): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$res = $this->accounts->send_password_setup_otp( $ctx['id'], $ctx['user'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response( array_merge( [ 'success' => true ], $res ), 200 );
	}

	public function handle_revoke_session( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$verifier   = self::sanitize_text_param( $request->get_param( 'verifier' ) );
		$all_others = (bool) $request->get_param( 'all_others' );

		$res = $this->accounts->revoke_session( $ctx['id'], $verifier, $all_others );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response(
			[
				'success' => true,
				'message' => $all_others
					? __( 'Signed out of all other sessions.', 'neora-core' )
					: __( 'Session revoked successfully.', 'neora-core' ),
			],
			200
		);
	}

	public function handle_privacy_export(): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$res = $this->accounts->export_personal_data( $ctx['id'], $ctx['user'] );
		return new WP_REST_Response( array_merge( [ 'success' => true ], $res ), 200 );
	}

	public function handle_notifications_read( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$nid    = self::sanitize_text_param( $request->get_param( 'notification_id' ) );
		$unread = $this->accounts->mark_notifications_read( $ctx['id'], $nid );

		return new WP_REST_Response(
			[
				'success' => true,
				'message' => __( 'Notifications updated.', 'neora-core' ),
				'unread'  => $unread,
			],
			200
		);
	}

	public function handle_notifications_prefs( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$params = method_exists( $request, 'get_params' ) ? $request->get_params() : [];
		$prefs  = $this->accounts->save_notification_preferences( $ctx['id'], $params );
		return new WP_REST_Response(
			[
				'success'     => true,
				'message'     => __( 'Communication preferences saved.', 'neora-core' ),
				'preferences' => $prefs,
			],
			200
		);
	}

	public function handle_get_orders( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$status   = self::sanitize_text_param( $request->get_param( 'status' ) );
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = (int) $request->get_param( 'per_page' );
		if ( $per_page <= 0 ) {
			$per_page = 10;
		}

		$orders = $this->commerce->get_orders_paginated( $ctx['id'], $status ?: 'all', $page, $per_page );

		return new WP_REST_Response(
			[
				'success' => true,
				'orders'  => $orders,
			],
			200
		);
	}

	public function handle_get_order( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$order = $this->commerce->get_order_detail( $ctx['id'], (int) $request->get_param( 'id' ) );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		return new WP_REST_Response(
			[
				'success' => true,
				'order'   => $order,
			],
			200
		);
	}

	public function handle_cancel_order( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$result = $this->commerce->cancel_order( $ctx['id'], (int) $request->get_param( 'id' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->accounts->record_activity(
			$ctx['id'],
			'order_cancelled',
			sprintf(
				/* translators: %s: order number */
				__( 'Cancelled order #%s', 'neora-core' ),
				(string) ( $result['number'] ?? $result['id'] ?? '' )
			)
		);

		return new WP_REST_Response(
			[
				'success' => true,
				'message' => __( 'Order cancelled successfully.', 'neora-core' ),
				'order'   => $result,
			],
			200
		);
	}

	public function handle_save_address( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$type   = self::sanitize_text_param( $request->get_param( 'type' ) );
		$params = method_exists( $request, 'get_params' ) ? $request->get_params() : [];
		$res    = $this->commerce->save_address( $ctx['id'], $type, $params );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$this->accounts->record_activity( $ctx['id'], 'address_updated', __( 'Updated account address', 'neora-core' ) );

		return new WP_REST_Response(
			[
				'success' => true,
				'message' => __( 'Address saved successfully.', 'neora-core' ),
				'address' => $res,
			],
			200
		);
	}

	public function handle_get_tickets( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = (int) $request->get_param( 'per_page' );
		if ( $per_page <= 0 ) {
			$per_page = 15;
		}

		$tickets = $this->tickets->get_tickets_inbox(
			$ctx['id'],
			[
				'scope'    => self::sanitize_text_param( $request->get_param( 'scope' ) ),
				'status'   => self::sanitize_text_param( $request->get_param( 'status' ) ),
				'category' => self::sanitize_text_param( $request->get_param( 'category' ) ),
				'priority' => self::sanitize_text_param( $request->get_param( 'priority' ) ),
				'search'   => self::sanitize_text_param( $request->get_param( 'search' ) ),
				'page'     => $page,
				'per_page' => $per_page,
			]
		);

		if ( is_wp_error( $tickets ) ) {
			return $tickets;
		}

		return new WP_REST_Response(
			[
				'success' => true,
				'tickets' => $tickets,
			],
			200
		);
	}

	public function handle_create_ticket( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$files = $this->extract_ticket_upload_files( $request );

		$ticket = $this->tickets->create_ticket(
			$ctx['id'],
			self::sanitize_text_param( $request->get_param( 'subject' ) ),
			is_string( $request->get_param( 'message' ) ) ? (string) $request->get_param( 'message' ) : '',
			self::sanitize_text_param( $request->get_param( 'category' ) ),
			self::sanitize_text_param( $request->get_param( 'priority' ) ),
			$files
		);

		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}

		$this->accounts->record_activity( $ctx['id'], 'ticket_created', __( 'Opened a support ticket', 'neora-core' ) );

		return new WP_REST_Response(
			[
				'success' => true,
				'message' => __( 'Support ticket submitted successfully.', 'neora-core' ),
				'ticket'  => $ticket,
			],
			201
		);
	}

	public function handle_get_ticket( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$ticket = $this->tickets->get_ticket_detail( $ctx['id'], (int) $request->get_param( 'id' ) );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}

		return new WP_REST_Response(
			[
				'success' => true,
				'ticket'  => $ticket,
			],
			200
		);
	}

	public function handle_reply_ticket( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$files      = $this->extract_ticket_upload_files( $request );
		$raw_status = self::sanitize_text_param( $request->get_param( 'status' ) );
		$options    = '' !== $raw_status ? [ 'status' => $raw_status ] : [];

		$ticket = $this->tickets->add_reply(
			$ctx['id'],
			(int) $request->get_param( 'id' ),
			is_string( $request->get_param( 'message' ) ) ? (string) $request->get_param( 'message' ) : '',
			$files,
			$options
		);

		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}

		$this->accounts->record_activity( $ctx['id'], 'ticket_replied', __( 'Replied to a support ticket', 'neora-core' ) );

		return new WP_REST_Response(
			[
				'success' => true,
				'message' => __( 'Reply sent successfully.', 'neora-core' ),
				'ticket'  => $ticket,
			],
			200
		);
	}

	public function handle_status_ticket( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$changes  = [];
		$status   = self::sanitize_text_param( $request->get_param( 'status' ) );
		$category = self::sanitize_text_param( $request->get_param( 'category' ) );
		$priority = self::sanitize_text_param( $request->get_param( 'priority' ) );

		if ( '' !== $status ) {
			$changes['status'] = $status;
		}
		if ( '' !== $category ) {
			$changes['category'] = $category;
		}
		if ( '' !== $priority ) {
			$changes['priority'] = $priority;
		}

		if ( empty( $changes ) ) {
			$changes['status'] = '';
		}

		$ticket = $this->tickets->update_ticket_details(
			$ctx['id'],
			(int) $request->get_param( 'id' ),
			$changes
		);

		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}

		$this->accounts->record_activity( $ctx['id'], 'ticket_updated', __( 'Updated a support ticket', 'neora-core' ) );

		return new WP_REST_Response(
			[
				'success' => true,
				'message' => __( 'Ticket updated successfully.', 'neora-core' ),
				'ticket'  => $ticket,
			],
			200
		);
	}

	public function handle_download_ticket_attachment( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$info = $this->tickets->get_authorized_attachment_info(
			$ctx['id'],
			(int) $request->get_param( 'id' ),
			(int) $request->get_param( 'attachment_id' )
		);
		if ( is_wp_error( $info ) ) {
			return $info;
		}

		$disposition = 'inline' === self::sanitize_text_param( $request->get_param( 'disposition' ) ) && ! empty( $info['is_inline_safe'] )
			? 'inline'
			: 'attachment';

		if ( function_exists( 'add_filter' ) ) {
			$serve_filter = static function ( bool $served, mixed $result ) use ( $info, $disposition ): bool {
				if ( $served ) {
					return true;
				}
				if ( ! headers_sent() ) {
					$safe_name = str_replace( [ '"', "\r", "\n" ], '', (string) $info['filename'] );
					header( 'Content-Type: ' . $info['mime_type'] );
					header( 'Content-Length: ' . (string) $info['size'] );
					header( 'Content-Disposition: ' . $disposition . '; filename="' . $safe_name . '"' );
					header( 'X-Content-Type-Options: nosniff' );
					header( 'Cache-Control: private, max-age=3600' );
				}
				@readfile( (string) $info['path'] );
				return true;
			};
			add_filter( 'rest_pre_serve_request', $serve_filter, 10, 2 );
		}

		return new WP_REST_Response(
			[
				'success'     => true,
				'attachment'  => [
					'id'          => $info['id'],
					'filename'    => $info['filename'],
					'mime_type'   => $info['mime_type'],
					'size'        => $info['size'],
					'disposition' => $disposition,
				],
			],
			200
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function extract_ticket_upload_files( WP_REST_Request $request ): array {
		$files = method_exists( $request, 'get_file_params' ) ? $request->get_file_params() : [];
		if ( ! is_array( $files ) || empty( $files ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$files = isset( $_FILES ) && is_array( $_FILES ) ? $_FILES : [];
		}

		if ( is_array( $files['attachments'] ?? null ) ) {
			return $files['attachments'];
		}
		if ( is_array( $files['attachment'] ?? null ) ) {
			return $files['attachment'];
		}

		return $files;
	}

	public function handle_save_settings( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$polylang_active = PolylangModule::is_polylang_active();
		$active_locale   = $polylang_active ? PolylangModule::current_language( 'locale' ) : '';

		$settings = $this->accounts->save_account_settings(
			$ctx['id'],
			self::sanitize_text_param( $request->get_param( 'locale' ) ),
			self::sanitize_text_param( $request->get_param( 'theme' ) )
		);

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$redirect_url = '';
		if (
			$polylang_active
			&& '' !== $settings['locale']
			&& strtolower( $settings['locale'] ) !== strtolower( $active_locale )
		) {
			$current_url = self::sanitize_text_param( $request->get_param( 'current_url' ) );
			if ( '' === $current_url && function_exists( 'wp_get_referer' ) ) {
				$referer     = wp_get_referer();
				$current_url = is_string( $referer ) ? $referer : '';
			}
			$redirect_url = PolylangModule::resolve_language_switch_url( $settings['locale'], $current_url );
		}

		return new WP_REST_Response(
			[
				'success'      => true,
				'message'      => __( 'Account settings saved.', 'neora-core' ),
				'settings'     => $settings,
				'redirect_url' => $redirect_url,
			],
			200
		);
	}

	public function handle_delete_send_otp(): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$res = $this->accounts->send_delete_step_up_otp( $ctx['id'], $ctx['user'] );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response( array_merge( [ 'success' => true ], $res ), 200 );
	}

	public function handle_delete_request( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$curr_pw  = is_string( $request->get_param( 'current_password' ) ) ? (string) $request->get_param( 'current_password' ) : '';
		$otp_code = self::sanitize_text_param( $request->get_param( 'otp_code' ) );

		$res = $this->accounts->request_account_deletion(
			$ctx['id'],
			$ctx['user'],
			self::sanitize_text_param( $request->get_param( 'confirmation' ) ),
			self::sanitize_text_param( $request->get_param( 'reason' ) ),
			[
				'enforce_step_up'  => true,
				'current_password' => $curr_pw,
				'otp_code'         => $otp_code,
			]
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response( array_merge( [ 'success' => true ], $res ), 200 );
	}

	/**
	 * Shortcode handler for `[neora_account]`.
	 *
	 * @param mixed $atts Shortcode attributes.
	 */
	public function render_shortcode( mixed $atts = [] ): string {
		$defaults = [
			'tab'      => '',
			'theme'    => '',
			'redirect' => '',
			'class'    => '',
		];

		$raw    = is_array( $atts ) ? $atts : [];
		$parsed = function_exists( 'shortcode_atts' )
			? shortcode_atts( $defaults, $raw, self::SHORTCODE_ACCOUNT )
			: array_merge( $defaults, $raw );

		return $this->render_panel( $parsed );
	}

	/**
	 * Return modular account tabs filtered by active site capabilities.
	 *
	 * @return array<string, array{label: string, subtitle?: string, icon?: string, group?: string, priority?: int, badge?: string, badge_key?: string, callback?: callable|null, content?: string}>
	 */
	public function get_tabs( int $user_id = 0 ): array {
		$unread = $user_id > 0 ? $this->accounts->get_unread_notifications_count( $user_id ) : 0;

		$tabs = [
			'dashboard' => [
				'label'    => __( 'Dashboard', 'neora-core' ),
				'subtitle' => __( 'Your personalized overview, recent activity, and quick actions.', 'neora-core' ),
				'icon'     => 'dashboard',
				'group'    => 'overview',
				'priority' => 10,
				'callback' => null,
			],
			'profile'   => [
				'label'    => __( 'My Profile', 'neora-core' ),
				'subtitle' => __( 'Manage your personal details, avatar, email, and verified mobile.', 'neora-core' ),
				'icon'     => 'user',
				'group'    => 'account',
				'priority' => 40,
				'callback' => null,
			],
			'security'  => [
				'label'    => __( 'Security & Privacy', 'neora-core' ),
				'subtitle' => __( 'Manage your password, active sessions, and personal data exports.', 'neora-core' ),
				'icon'     => 'shield',
				'group'    => 'account',
				'priority' => 45,
				'callback' => null,
			],
		];

		if ( $this->commerce->is_commerce_available() ) {
			$tabs['orders'] = [
				'label'    => __( 'Orders & Payments', 'neora-core' ),
				'subtitle' => __( 'Track order statuses, invoices, refunds, and payment history.', 'neora-core' ),
				'icon'     => 'orders',
				'group'    => 'commerce',
				'priority' => 20,
				'callback' => null,
			];
		}

		if ( $this->commerce->is_addresses_available( $user_id ) ) {
			$tabs['addresses'] = [
				'label'    => __( 'Addresses', 'neora-core' ),
				'subtitle' => __( 'Update your saved billing and shipping delivery addresses.', 'neora-core' ),
				'icon'     => 'map-pin',
				'group'    => 'commerce',
				'priority' => 30,
				'callback' => null,
			];
		}

		$tabs['notifications'] = [
			'label'     => __( 'Notifications', 'neora-core' ),
			'subtitle'  => __( 'Review recent alerts and configure your SMS and email preferences.', 'neora-core' ),
			'icon'      => 'bell',
			'group'     => 'account',
			'priority'  => 50,
			'badge'     => $unread > 0 ? (string) $unread : '',
			'badge_key' => 'notifications',
			'callback'  => null,
		];

		if ( $this->commerce->is_services_available( $user_id ) ) {
			$tabs['services'] = [
				'label'    => __( 'My Services & Content', 'neora-core' ),
				'subtitle' => __( 'Access purchased courses, subscriptions, bookings, and downloads.', 'neora-core' ),
				'icon'     => 'layers',
				'group'    => 'commerce',
				'priority' => 25,
				'callback' => null,
			];
		}

		$tabs['support'] = [
			'label'    => __( 'Support', 'neora-core' ),
			'subtitle' => __( 'Open customer support tickets and track replies from our team.', 'neora-core' ),
			'icon'     => 'support',
			'group'    => 'system',
			'priority' => 60,
			'callback' => null,
		];

		$tabs['settings'] = [
			'label'    => __( 'Account Settings', 'neora-core' ),
			'subtitle' => __( 'Configure language, appearance preferences, and account deletion.', 'neora-core' ),
			'icon'     => 'settings',
			'group'    => 'system',
			'priority' => 70,
			'callback' => null,
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_account_tabs', $tabs, $user_id );
			if ( is_array( $filtered ) ) {
				$sanitized = [];
				foreach ( $filtered as $slug => $item ) {
					if ( ! is_string( $slug ) || ! is_array( $item ) || empty( $item['label'] ) ) {
						continue;
					}
					$clean_slug = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $slug ) );
					if ( ! is_string( $clean_slug ) || '' === $clean_slug ) {
						continue;
					}
					$raw_label    = is_scalar( $item['label'] ) ? (string) $item['label'] : '';
					$clean_label  = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $raw_label ) : trim( strip_tags( $raw_label ) );
					if ( '' === $clean_label ) {
						continue;
					}
					$raw_subtitle   = isset( $item['subtitle'] ) && is_scalar( $item['subtitle'] ) ? (string) $item['subtitle'] : '';
					$clean_subtitle = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $raw_subtitle ) : trim( strip_tags( $raw_subtitle ) );
					$raw_badge      = isset( $item['badge'] ) && is_scalar( $item['badge'] ) ? (string) $item['badge'] : '';
					$clean_badge    = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $raw_badge ) : trim( strip_tags( $raw_badge ) );
					$raw_content    = isset( $item['content'] ) && is_string( $item['content'] ) ? $item['content'] : '';
					$clean_content  = '' !== $raw_content && function_exists( 'wp_kses_post' ) ? wp_kses_post( $raw_content ) : $raw_content;
					$clean_icon     = isset( $item['icon'] ) && is_scalar( $item['icon'] )
						? ( preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $item['icon'] ) ) ?: 'grid' )
						: 'grid';
					$raw_group      = isset( $item['group'] ) && is_scalar( $item['group'] )
						? strtolower( trim( (string) $item['group'] ) )
						: 'custom';
					$clean_group    = in_array( $raw_group, [ 'overview', 'commerce', 'account', 'system', 'custom' ], true ) ? $raw_group : 'custom';
					$clean_priority = isset( $item['priority'] ) && is_numeric( $item['priority'] ) ? (int) $item['priority'] : 50;
					$clean_bkey     = isset( $item['badge_key'] ) && is_scalar( $item['badge_key'] )
						? ( preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $item['badge_key'] ) ) ?: '' )
						: '';

					$sanitized[ $clean_slug ] = [
						'label'     => $clean_label,
						'subtitle'  => $clean_subtitle,
						'icon'      => $clean_icon,
						'group'     => $clean_group,
						'priority'  => $clean_priority,
						'badge'     => $clean_badge,
						'badge_key' => $clean_bkey,
						'callback'  => isset( $item['callback'] ) && ! is_string( $item['callback'] ) && is_callable( $item['callback'] ) ? $item['callback'] : null,
						'content'   => $clean_content,
					];
				}
				if ( ! empty( $sanitized ) ) {
					$tabs = $sanitized;
				}
			}
		}

		return $tabs;
	}

	/**
	 * Render a modular frontend account PHP template safely with buffered output.
	 *
	 * @param array<string, mixed> $data
	 */
	private function render_view( string $template, array $data = [] ): string {
		$plugin_path = defined( 'NEORA_CORE_PATH' ) ? NEORA_CORE_PATH : dirname( __DIR__, 3 ) . '/';
		$clean_rel   = ltrim( str_replace( '..', '', $template ), '/' );
		$file        = $plugin_path . 'views/frontend/account/' . $clean_rel . '.php';
		if ( ! is_file( $file ) ) {
			return '';
		}

		ob_start();
		extract( $data, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
		require $file;
		$output = ob_get_clean();

		return is_string( $output ) ? $output : '';
	}

	/**
	 * Render the modular glassmorphism user account panel.
	 *
	 * @param array<string, mixed> $args Optional rendering arguments.
	 */
	/**
	 * Build an immutable view model for the user account surface.
	 *
	 * @param array<string, mixed> $args Optional rendering arguments.
	 */
	public function build_account_view_model( array $args = [] ): AccountViewModel {
		$frontend_assets = neora_frontend_assets();
		$default_theme   = $frontend_assets->get_theme_variant();
		$is_rtl          = $frontend_assets->is_rtl();
		$direction       = $frontend_assets->get_direction();
		$branding        = neora_branding_service();
		$brand_name      = $branding->get_display_brand_name();
		$logo_url        = function_exists( 'neora_get_brand_logo_url' ) ? neora_get_brand_logo_url() : '';
		$logged_in       = function_exists( 'is_user_logged_in' ) && is_user_logged_in();

		if ( ! $logged_in ) {
			$auth_active = $this->is_auth_module_active();
			$guest_theme = (string) ( $args['theme'] ?? '' );
			$auth_model  = null;
			if ( $auth_active && class_exists( AuthModule::class ) ) {
				$auth_model = ( new AuthModule() )->build_auth_view_model(
					[
						'mode'     => 'card',
						'theme'    => $guest_theme,
						'redirect' => (string) ( $args['redirect'] ?? '' ),
						'title'    => __( 'Account', 'neora-core' ),
						'subtitle' => __( 'Sign in to view your account.', 'neora-core' ),
					]
				);
			}

			$guest_model = AccountViewModel::from_array(
				[
					'surface'        => 'account_guest',
					'logged_in'      => false,
					'visible'        => true,
					'guest_mode'     => $auth_active ? 'auth' : 'fallback',
					'auth_model'     => $auth_model,
					'theme'          => $guest_theme,
					'default_theme'  => $default_theme,
					'resolved_theme' => in_array( $guest_theme, [ 'light', 'dark' ], true ) ? $guest_theme : $default_theme,
					'direction'      => $direction,
					'is_rtl'         => $is_rtl,
					'brand'          => [
						'name'     => $brand_name,
						'monogram' => $branding->get_monogram( $brand_name ),
						'logo_url' => $logo_url,
					],
					'config'         => self::get_frontend_account_config(),
					'args'           => $args,
				]
			);

			if ( function_exists( 'apply_filters' ) ) {
				$filtered = apply_filters( 'neora_core_account_view_model', $guest_model, $args );
				if ( $filtered instanceof AccountViewModel ) {
					$guest_model = $filtered;
				}
			}

			return $guest_model;
		}

		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$user    = $user_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
		if ( $user_id <= 0 || ! is_object( $user ) ) {
			return AccountViewModel::from_array(
				[
					'surface'       => 'account',
					'logged_in'     => false,
					'visible'       => false,
					'guest_mode'    => 'none',
					'theme'         => (string) ( $args['theme'] ?? '' ),
					'default_theme' => $default_theme,
					'direction'     => $direction,
					'is_rtl'        => $is_rtl,
					'args'          => $args,
				]
			);
		}

		$tabs       = $this->get_tabs( $user_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_tab    = isset( $_GET['neora_tab'] ) && is_scalar( $_GET['neora_tab'] ) ? (string) $_GET['neora_tab'] : '';
		$req_tab    = '' !== $raw_tab && function_exists( 'wp_unslash' ) ? (string) wp_unslash( $raw_tab ) : $raw_tab;
		$arg_tab    = (string) ( $args['tab'] ?? '' );
		$candidate  = '' !== $req_tab ? $req_tab : $arg_tab;
		if ( '' === $candidate ) {
			$candidate = $this->detect_wc_endpoint_tab_slug();
		}
		$active_tab = $this->resolve_requested_tab_slug( $candidate, $tabs );

		$profile  = $this->accounts->get_profile( $user_id, $user );
		$settings = $this->accounts->get_account_settings( $user_id, $user );
		$theme    = (string) ( $args['theme'] ?? '' );
		if ( '' === $theme && in_array( $settings['theme'], [ 'light', 'dark' ], true ) ) {
			$theme = $settings['theme'];
		}
		$resolved_theme = in_array( $theme, [ 'light', 'dark' ], true ) ? $theme : $default_theme;

		$monogram   = $branding->get_monogram( $profile['display_name'] );
		$base_url   = function_exists( 'get_permalink' ) ? (string) get_permalink() : '';
		$logout_url = function_exists( 'wp_logout_url' ) ? (string) wp_logout_url( $base_url ) : '';

		foreach ( $tabs as $slug => &$tab_item ) {
			$tab_item['url'] = $this->build_tab_url( $slug, $base_url );
		}
		unset( $tab_item );

		$tab_data     = $this->build_tab_data( $active_tab, $tabs[ $active_tab ], $user_id, $user, $profile, $base_url, $tabs );
		$tab_title    = (string) ( $tabs[ $active_tab ]['label'] ?? __( 'Dashboard', 'neora-core' ) );
		$tab_subtitle = ! empty( $tabs[ $active_tab ]['subtitle'] )
			? (string) $tabs[ $active_tab ]['subtitle']
			: __( 'Manage your profile, verified mobile number, and account activity.', 'neora-core' );

		$clean_tabs = [];
		foreach ( $tabs as $slug => $item ) {
			$clean_item = $item;
			unset( $clean_item['callback'] );
			$clean_item['has_callback'] = ! empty( $item['callback'] ) && is_callable( $item['callback'] );
			$clean_tabs[ $slug ]        = $clean_item;
		}

		$model = AccountViewModel::from_array(
			[
				'surface'         => 'account',
				'logged_in'       => true,
				'visible'         => true,
				'guest_mode'      => 'none',
				'auth_model'      => null,
				'theme'           => $theme,
				'default_theme'   => $default_theme,
				'resolved_theme'  => $resolved_theme,
				'direction'       => $direction,
				'is_rtl'          => $is_rtl,
				'user_id'         => $user_id,
				'profile'         => $profile,
				'settings'        => $settings,
				'brand'           => [
					'name'     => $brand_name,
					'monogram' => $monogram,
					'logo_url' => $logo_url,
				],
				'base_url'        => $base_url,
				'logout_url'      => $logout_url,
				'tabs'            => $clean_tabs,
				'active_tab'      => $active_tab,
				'active_tab_meta' => $clean_tabs[ $active_tab ] ?? [],
				'tab_title'       => $tab_title,
				'tab_subtitle'    => $tab_subtitle,
				'tab_data'        => $tab_data,
				'config'          => self::get_frontend_account_config(),
				'args'            => $args,
			]
		);

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_core_account_view_model', $model, $args );
			if ( $filtered instanceof AccountViewModel ) {
				$model = $filtered;
			}
		}

		return $model;
	}

	public function render_panel( array $args = [] ): string {
		self::enqueue_frontend_assets();

		$registry = function_exists( 'neora_adapter_registry' ) ? neora_adapter_registry() : null;
		if ( $registry instanceof AdapterRegistry && $registry->has_active( 'account' ) ) {
			$adapter = $registry->get();
			if ( null !== $adapter ) {
				$model = $this->build_account_view_model( $args );
				if ( ! $model->visible ) {
					return '';
				}
				return $adapter->render_account( $model );
			}
		}

		$logged_in = function_exists( 'is_user_logged_in' ) && is_user_logged_in();

		if ( ! $logged_in ) {
			$auth_active = $this->is_auth_module_active();

			if ( $auth_active && class_exists( AuthModule::class ) ) {
				return ( new AuthModule() )->render_auth_surface(
					[
						'mode'     => 'card',
						'theme'    => (string) ( $args['theme'] ?? '' ),
						'redirect' => (string) ( $args['redirect'] ?? '' ),
						'title'    => __( 'Account', 'neora-core' ),
						'subtitle' => __( 'Sign in to view your account.', 'neora-core' ),
					]
				);
			}

			$root_attrs = neora_ui_root_attributes(
				[
					'surface' => 'account_guest',
					'theme'   => (string) ( $args['theme'] ?? '' ),
					'class'   => 'neora-account-wrap',
				]
			);

			return $this->render_view(
				'guest-fallback',
				[
					'root_attrs' => $root_attrs,
				]
			);
		}

		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$user    = $user_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
		if ( $user_id <= 0 || ! is_object( $user ) ) {
			return '';
		}

		$tabs       = $this->get_tabs( $user_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_tab    = isset( $_GET['neora_tab'] ) && is_scalar( $_GET['neora_tab'] ) ? (string) $_GET['neora_tab'] : '';
		$req_tab    = '' !== $raw_tab && function_exists( 'wp_unslash' ) ? (string) wp_unslash( $raw_tab ) : $raw_tab;
		$arg_tab    = (string) ( $args['tab'] ?? '' );
		$candidate  = '' !== $req_tab ? $req_tab : $arg_tab;
		if ( '' === $candidate ) {
			$candidate = $this->detect_wc_endpoint_tab_slug();
		}
		$active_tab = $this->resolve_requested_tab_slug( $candidate, $tabs );

		$profile  = $this->accounts->get_profile( $user_id, $user );
		$settings = $this->accounts->get_account_settings( $user_id, $user );
		$theme    = (string) ( $args['theme'] ?? '' );
		if ( '' === $theme && in_array( $settings['theme'], [ 'light', 'dark' ], true ) ) {
			$theme = $settings['theme'];
		}

		$branding      = neora_branding_service();
		$monogram      = $branding->get_monogram( $profile['display_name'] );
		$brand_name    = $branding->get_display_brand_name();
		$base_url      = function_exists( 'get_permalink' ) ? (string) get_permalink() : '';
		$logout_url    = function_exists( 'wp_logout_url' ) ? (string) wp_logout_url( $base_url ) : '';
		$default_theme = neora_frontend_assets()->get_theme_variant();
		$root_cls      = trim( 'alignwide neora-account-wrap ' . (string) ( $args['class'] ?? '' ) );
		$root_attrs    = neora_ui_root_attributes(
			[
				'surface' => 'account',
				'theme'   => $theme,
				'class'   => $root_cls,
			]
		);

		foreach ( $tabs as $slug => &$tab_item ) {
			$tab_item['url'] = $this->build_tab_url( $slug, $base_url );
		}
		unset( $tab_item );

		$main_body    = $this->render_tab_content( $active_tab, $tabs[ $active_tab ], $user_id, $user, $profile, $base_url, $tabs );
		$tab_title    = $tabs[ $active_tab ]['label'] ?? __( 'Dashboard', 'neora-core' );
		$tab_subtitle = ! empty( $tabs[ $active_tab ]['subtitle'] )
			? (string) $tabs[ $active_tab ]['subtitle']
			: __( 'Manage your profile, verified mobile number, and account activity.', 'neora-core' );

		return $this->render_view(
			'shell',
			[
				'root_attrs'    => $root_attrs,
				'default_theme' => $default_theme,
				'active_tab'    => $active_tab,
				'tab_title'     => $tab_title,
				'tab_subtitle'  => $tab_subtitle,
				'main_body'     => $main_body,
				'profile'       => $profile,
				'monogram'      => $monogram,
				'brand_name'    => $brand_name,
				'tabs'          => $tabs,
				'logout_url'    => $logout_url,
			]
		);
	}

	/**
	 * @param array{label: string, subtitle?: string, icon?: string, group?: string, priority?: int, badge?: string, badge_key?: string, callback?: callable|null, content?: string} $tab
	 * @param array<string, mixed>                                                                                $profile
	 * @param array<string, array<string, mixed>>                                                                 $all_tabs
	 */
	/**
	 * Build structured tab view-model payload for adapters and standalone templates.
	 *
	 * @param array{label: string, subtitle?: string, icon?: string, group?: string, priority?: int, badge?: string, badge_key?: string, callback?: callable|null, content?: string} $tab
	 * @param array<string, mixed>                                                                                $profile
	 * @param array<string, array<string, mixed>>                                                                 $all_tabs
	 * @return array<string, mixed>
	 */
	private function build_tab_data(
		string $slug,
		array $tab,
		int $user_id,
		object $user,
		array $profile,
		string $base_url,
		array $all_tabs
	): array {
		if ( ! empty( $tab['callback'] ) && is_callable( $tab['callback'] ) ) {
			$result = call_user_func( $tab['callback'], $user_id, $user, $profile );
			return [
				'type'        => 'custom',
				'custom_html' => is_string( $result ) ? $result : '',
			];
		}
		if ( ! empty( $tab['content'] ) && is_string( $tab['content'] ) ) {
			return [
				'type'        => 'custom',
				'custom_html' => $tab['content'],
			];
		}

		return match ( $slug ) {
			'profile'       => [ 'type' => 'profile' ] + $this->get_profile_tab_data( $profile ),
			'security'      => [ 'type' => 'security' ] + $this->get_security_tab_data( $user_id, $user ),
			'orders'        => [ 'type' => 'orders' ] + $this->get_orders_tab_data( $user_id ),
			'addresses'     => [ 'type' => 'addresses' ] + $this->get_addresses_tab_data( $user_id ),
			'notifications' => [ 'type' => 'notifications' ] + $this->get_notifications_tab_data( $user_id ),
			'services'      => [ 'type' => 'services' ] + $this->get_services_tab_data( $user_id ),
			'support'       => [ 'type' => 'support' ] + $this->get_support_tab_data( $user_id ),
			'settings'      => [ 'type' => 'settings' ] + $this->get_settings_tab_data( $user_id, $user ),
			default         => [ 'type' => 'dashboard' ] + $this->get_dashboard_tab_data( $user_id, $profile, $base_url, $all_tabs ),
		};
	}

	private function render_tab_content(
		string $slug,
		array $tab,
		int $user_id,
		object $user,
		array $profile,
		string $base_url,
		array $all_tabs
	): string {
		$data = $this->build_tab_data( $slug, $tab, $user_id, $user, $profile, $base_url, $all_tabs );
		$type = (string) ( $data['type'] ?? 'dashboard' );
		if ( 'custom' === $type ) {
			return (string) ( $data['custom_html'] ?? '' );
		}
		unset( $data['type'] );
		return $this->render_view( 'tabs/' . $type, $data );
	}

	/**
	 * Section 1: Dashboard.
	 *
	 * @param array<string, mixed>                $profile
	 * @param array<string, array<string, mixed>> $all_tabs
	 * @return array<string, mixed>
	 */
	private function get_dashboard_tab_data( int $user_id, array $profile, string $base_url, array $all_tabs ): array {
		$unread_count = $this->accounts->get_unread_notifications_count( $user_id );
		$sessions     = $this->accounts->get_active_sessions( $user_id );
		$ticket_count = $this->tickets->get_user_ticket_count( $user_id );
		$order_count  = isset( $all_tabs['orders'] ) ? $this->commerce->get_order_count( $user_id ) : 0;

		$cards = [
			[
				'label' => __( 'Unread Notifications', 'neora-core' ),
				'value' => (string) $unread_count,
				'ltr'   => true,
			],
			[
				'label' => __( 'Active Sessions', 'neora-core' ),
				'value' => (string) count( $sessions ),
				'ltr'   => true,
			],
			[
				'label' => __( 'Support Tickets', 'neora-core' ),
				'value' => (string) $ticket_count,
				'ltr'   => true,
			],
		];
		if ( isset( $all_tabs['orders'] ) ) {
			$cards[] = [
				'label' => __( 'Orders & Payments', 'neora-core' ),
				'value' => (string) $order_count,
				'ltr'   => true,
			];
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_account_overview_cards', $cards, $user_id, $profile );
			if ( is_array( $filtered ) && ! empty( $filtered ) ) {
				$cards = $filtered;
			}
		}

		$quick_slugs   = array_values( array_intersect( [ 'profile', 'security', 'orders', 'services', 'support', 'settings' ], array_keys( $all_tabs ) ) );
		$quick_actions = [];
		foreach ( $quick_slugs as $q_slug ) {
			$quick_actions[] = [
				'label' => (string) $all_tabs[ $q_slug ]['label'],
				'href'  => $this->build_tab_url( $q_slug, $base_url ),
			];
		}

		return [
			'profile'           => $profile,
			'cards'             => $cards,
			'quick_actions'     => $quick_actions,
			'notifications'     => array_slice( $this->accounts->get_notifications( $user_id ), 0, 3 ),
			'activity'          => array_slice( $this->accounts->get_activity_log( $user_id ), 0, 5 ),
			'notifications_url' => $this->build_tab_url( 'notifications', $base_url ),
		];
	}

	/**
	 * Section 2: My Profile.
	 *
	 * @param array<string, mixed> $profile
	 * @return array<string, mixed>
	 */
	private function get_profile_tab_data( array $profile ): array {
		$user_id = (int) ( $profile['id'] ?? 0 );

		return [
			'profile'                 => $profile,
			'has_custom_avatar'       => $user_id > 0 && $this->accounts->has_custom_avatar( $user_id ),
			'monogram'                => neora_branding_service()->get_monogram( (string) $profile['display_name'] ),
			'pw_initialized'          => $user_id > 0 && $this->accounts->is_password_initialized( $user_id ),
			'requires_mobile_step_up' => $user_id > 0 && $this->accounts->requires_mobile_change_step_up( $user_id ),
			'default_country'         => PhoneNumber::get_default_country(),
		];
	}

	/**
	 * Section 3: Security & Privacy.
	 *
	 * @param array<string, mixed> $profile
	 */
	private function is_auth_module_active(): bool {
		$app = class_exists( \NeoraStudio\NeoraCore\Core\Bootstrap::class )
			? \NeoraStudio\NeoraCore\Core\Bootstrap::app()
			: null;
		if ( null !== $app && null !== $app->module_manager() ) {
			return function_exists( 'neora_is_module_active' )
				? neora_is_module_active( AuthModule::KEY )
				: $app->module_manager()->is_active( AuthModule::KEY );
		}
		return class_exists( AuthModule::class );
	}

	/**
	 * Section 3: Security & Privacy.
	 *
	 * @return array<string, mixed>
	 */
	private function get_security_tab_data( int $user_id, object $user ): array {
		$auth_active   = $this->is_auth_module_active();
		$auth_settings = $auth_active && class_exists( AuthSettings::class ) ? AuthSettings::get_settings() : [];
		$passkeys_on   = $auth_active && ! empty( $auth_settings['enable_passkeys'] ) && class_exists( WebAuthnService::class );
		$passkeys      = $auth_active && class_exists( WebAuthnService::class )
			? ( new WebAuthnService() )->list_credentials( $user_id )
			: [];
		$show_passkeys = $passkeys_on || ( $auth_active && ! empty( $passkeys ) );
		$devices_on    = $auth_active && ! empty( $auth_settings['enable_risk_stepup'] ) && class_exists( AuthSecurityService::class );
		$devices       = $auth_active && class_exists( AuthSecurityService::class )
			? ( new AuthSecurityService() )->get_trusted_devices( $user_id )
			: [];
		$show_devices  = $devices_on || ( $auth_active && ! empty( $devices ) );

		return [
			'requires_otp_setup' => $this->accounts->requires_password_setup_otp( $user_id, $user ),
			'last_login'         => $this->accounts->get_last_login( $user_id ),
			'sessions'           => $this->accounts->get_active_sessions( $user_id ),
			'passkeys'           => $passkeys,
			'devices'            => $devices,
			'show_passkeys'      => $show_passkeys,
			'can_add_passkey'    => $passkeys_on,
			'show_devices'       => $show_devices,
		];
	}

	/**
	 * Section 4: Orders & Payments (Conditional).
	 *
	 * @return array<string, mixed>
	 */
	private function get_orders_tab_data( int $user_id ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw_order  = isset( $_GET['neora_order'] ) && is_scalar( $_GET['neora_order'] ) ? (string) $_GET['neora_order'] : '';
		$auto_order = '' !== $raw_order && function_exists( 'wp_unslash' ) ? max( 0, (int) wp_unslash( $raw_order ) ) : max( 0, (int) $raw_order );
		if ( $auto_order <= 0 && function_exists( 'get_query_var' ) ) {
			$endpoint_order = absint( get_query_var( 'view-order', 0 ) );
			if ( $endpoint_order > 0 ) {
				$auto_order = $endpoint_order;
			}
		}
		return [
			'paginated'  => $this->commerce->get_orders_paginated( $user_id, 'all', 1, 10 ),
			'auto_order' => $auto_order,
		];
	}

	/**
	 * Section 5: Addresses (Conditional).
	 *
	 * @return array<string, mixed>
	 */
	private function get_addresses_tab_data( int $user_id ): array {
		return [
			'addresses'       => $this->commerce->get_addresses( $user_id ),
			'country_choices' => $this->get_address_country_choices(),
		];
	}

	/**
	 * Section 6: Notifications.
	 *
	 * @return array<string, mixed>
	 */
	private function get_notifications_tab_data( int $user_id ): array {
		return [
			'items' => $this->accounts->get_notifications( $user_id ),
			'prefs' => $this->accounts->get_notification_preferences( $user_id ),
		];
	}

	/**
	 * Section 7: My Services & Content (Conditional).
	 *
	 * @return array<string, mixed>
	 */
	private function get_services_tab_data( int $user_id ): array {
		return [
			'items' => $this->commerce->get_services_and_content( $user_id ),
		];
	}

	/**
	 * Resolve ISO-3166 alpha-2 country list from WooCommerce or phone country defaults.
	 *
	 * @return array<string, string>
	 */
	private function get_address_country_choices(): array {
		if ( function_exists( 'WC' ) && is_object( WC() ) && isset( WC()->countries ) && method_exists( WC()->countries, 'get_countries' ) ) {
			$wc_countries = WC()->countries->get_countries();
			if ( is_array( $wc_countries ) && ! empty( $wc_countries ) ) {
				$clean = [];
				foreach ( $wc_countries as $iso => $name ) {
					$code = strtoupper( trim( (string) $iso ) );
					if ( 1 === preg_match( '/^[A-Z]{2}$/', $code ) ) {
						$clean[ $code ] = function_exists( 'wp_strip_all_tags' )
							? wp_strip_all_tags( (string) $name )
							: strip_tags( (string) $name );
					}
				}
				if ( ! empty( $clean ) ) {
					return $clean;
				}
			}
		}

		$known = [
			'IR' => __( 'Iran', 'neora-core' ),
			'AE' => __( 'United Arab Emirates', 'neora-core' ),
			'TR' => __( 'Turkey', 'neora-core' ),
			'DE' => __( 'Germany', 'neora-core' ),
			'GB' => __( 'United Kingdom', 'neora-core' ),
			'US' => __( 'United States', 'neora-core' ),
			'CA' => __( 'Canada', 'neora-core' ),
		];
		foreach ( array_keys( PhoneNumber::get_country_calling_codes() ) as $iso ) {
			$code = strtoupper( trim( (string) $iso ) );
			if ( 1 === preg_match( '/^[A-Z]{2}$/', $code ) && ! isset( $known[ $code ] ) ) {
				$known[ $code ] = $code;
			}
		}

		return $known;
	}

	public function register_admin_menu(): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( SupportTicketService::CAP_MANAGE_TICKETS ) ) {
			return;
		}

		if ( current_user_can( 'manage_options' ) && function_exists( 'add_submenu_page' ) ) {
			add_submenu_page(
				'neora-core',
				__( 'Support Tickets', 'neora-core' ),
				__( 'Support Tickets', 'neora-core' ),
				SupportTicketService::CAP_MANAGE_TICKETS,
				'neora-core-tickets',
				[ $this, 'render_admin_tickets_page' ]
			);
		} elseif ( function_exists( 'add_menu_page' ) ) {
			add_menu_page(
				__( 'Support Tickets', 'neora-core' ),
				__( 'Support Tickets', 'neora-core' ),
				SupportTicketService::CAP_MANAGE_TICKETS,
				'neora-core-tickets',
				[ $this, 'render_admin_tickets_page' ],
				'dashicons-tickets-alt',
				31
			);
		}
	}

	public function render_admin_tickets_page(): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( SupportTicketService::CAP_MANAGE_TICKETS ) ) {
			wp_die( esc_html__( 'You do not have permission to access support tickets.', 'neora-core' ) );
		}

		$branding          = function_exists( 'neora_branding_service' ) ? neora_branding_service() : new \NeoraStudio\NeoraCore\Services\Branding\BrandingService();
		$branding_settings = $branding->get_settings();
		$page_title        = __( 'Support Desk & Ticket Messaging', 'neora-core' );
		$brand_logo_url    = (string) ( $branding_settings['logo_url'] ?? '' );
		$brand_monogram    = $branding->get_monogram( $branding->get_display_brand_name() );
		$categories        = $this->tickets->get_categories();
		$priorities        = $this->tickets->get_priorities();
		$statuses          = $this->tickets->get_statuses();
		$inbox_stats       = $this->tickets->get_inbox_stats();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$initial_ticket_id = isset( $_GET['ticket_id'] ) ? absint( $_GET['ticket_id'] ) : 0;

		$plugin_path = defined( 'NEORA_CORE_PATH' ) ? NEORA_CORE_PATH : dirname( __DIR__, 3 ) . '/';
		$view        = $plugin_path . 'views/admin/tickets.php';
		if ( is_file( $view ) ) {
			require $view;
		}
	}

	/**
	 * Section 8: Support.
	 *
	 * @return array<string, mixed>
	 */
	private function get_support_tab_data( int $user_id ): array {
		$inbox = $this->tickets->get_tickets_inbox(
			$user_id,
			[
				'scope'    => 'mine',
				'page'     => 1,
				'per_page' => 15,
			]
		);

		return [
			'categories' => $this->tickets->get_categories(),
			'priorities' => $this->tickets->get_priorities(),
			'statuses'   => $this->tickets->get_statuses(),
			'is_staff'   => $this->tickets->is_ticket_staff( $user_id ),
			'paginated'  => is_array( $inbox ) ? $inbox : $this->tickets->get_user_tickets_paginated( $user_id, 1, 15 ),
		];
	}

	/**
	 * Section 9: Account Settings.
	 *
	 * @return array<string, mixed>
	 */
	private function get_settings_tab_data( int $user_id, object $user ): array {
		$settings = $this->accounts->get_account_settings( $user_id, $user );

		if ( PolylangModule::is_polylang_active() ) {
			$pll_langs       = PolylangModule::get_languages();
			$locales         = ! empty( $pll_langs )
				? $pll_langs
				: [
					'fa_IR' => __( 'Persian (فارسی)', 'neora-core' ),
					'en_US' => __( 'English', 'neora-core' ),
				];
			$active_locale   = PolylangModule::current_language( 'locale' );
			$selected_locale = '' !== $active_locale ? $active_locale : $settings['locale'];
			if ( '' !== $selected_locale && ! isset( $locales[ $selected_locale ] ) ) {
				$locales[ $selected_locale ] = $selected_locale;
			}
		} else {
			$locales = [
				''      => __( 'Site Default', 'neora-core' ),
				'fa_IR' => __( 'Persian (فارسی)', 'neora-core' ),
				'en_US' => __( 'English', 'neora-core' ),
			];
			if ( function_exists( 'get_available_languages' ) ) {
				$installed = (array) get_available_languages();
				if ( ! empty( $installed ) ) {
					$translations = function_exists( 'wp_get_available_translations' )
						? (array) wp_get_available_translations()
						: [];
					foreach ( $installed as $lang_code ) {
						$clean_code = trim( (string) $lang_code );
						if ( '' === $clean_code || isset( $locales[ $clean_code ] ) ) {
							continue;
						}
						$native                 = is_array( $translations[ $clean_code ] ?? null )
							? (string) ( $translations[ $clean_code ]['native_name'] ?? $clean_code )
							: $clean_code;
						$locales[ $clean_code ] = $native;
					}
				}
			}
			$selected_locale = $settings['locale'];
			if ( '' !== $selected_locale && ! isset( $locales[ $selected_locale ] ) ) {
				$locales[ $selected_locale ] = $selected_locale;
			}
		}

		return [
			'locales'         => $locales,
			'selected_locale' => $selected_locale,
			'selected_theme'  => (string) ( $settings['theme'] ?? 'auto' ),
			'is_admin'        => $this->accounts->is_privileged_user( $user_id ),
			'del_req'         => $this->accounts->get_deletion_request( $user_id ),
			'pw_initialized'  => $this->accounts->is_password_initialized( $user_id, $user ),
		];
	}

	/**
	 * @return array{id: int, user: object}|WP_Error
	 */
	private function resolve_current_user(): array|WP_Error {
		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$user    = $user_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : false;

		if ( $user_id <= 0 || ! is_object( $user ) || ( isset( $user->ID ) && (int) $user->ID > 0 && (int) $user->ID !== $user_id ) ) {
			return new WP_Error(
				'neora_account_unauthorized',
				__( 'Authentication required.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		return [
			'id'   => $user_id,
			'user' => $user,
		];
	}

	/**
	 * Normalize requested tab slug (including legacy and WooCommerce endpoint aliases) against active tabs.
	 *
	 * @param array<string, array<string, mixed>> $tabs
	 */
	/**
	 * Detect active WooCommerce My Account endpoint query var when no explicit tab is requested.
	 */
	private function detect_wc_endpoint_tab_slug(): string {
		if ( ! function_exists( 'is_wc_endpoint_url' ) ) {
			return '';
		}
		$map = [
			'orders'            => 'orders',
			'view-order'        => 'orders',
			'downloads'         => 'services',
			'subscriptions'     => 'services',
			'view-subscription' => 'services',
			'edit-address'      => 'addresses',
			'edit-account'      => 'profile',
		];
		foreach ( $map as $endpoint => $tab_slug ) {
			if ( is_wc_endpoint_url( $endpoint ) ) {
				return $tab_slug;
			}
		}
		return '';
	}

	private function resolve_requested_tab_slug( string $candidate, array $tabs ): string {
		$clean    = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $candidate ) ) ?? '';
		$tab_keys = array_keys( $tabs );

		$aliases = [
			'overview'          => 'dashboard',
			'downloads'         => 'services',
			'subscriptions'     => 'services',
			'view-subscription' => 'services',
			'courses'           => 'services',
			'edit-address'      => 'addresses',
			'billing'           => 'addresses',
			'shipping'          => 'addresses',
			'edit-account'      => 'profile',
			'view-order'        => 'orders',
		];

		if ( isset( $aliases[ $clean ] ) && isset( $tabs[ $aliases[ $clean ] ] ) ) {
			$clean = $aliases[ $clean ];
		}

		return in_array( $clean, $tab_keys, true ) ? $clean : ( $tab_keys[0] ?? 'dashboard' );
	}

	private function build_tab_url( string $slug, string $base_url ): string {
		return function_exists( 'add_query_arg' )
			? (string) add_query_arg( 'neora_tab', $slug, $base_url )
			: '?neora_tab=' . rawurlencode( $slug );
	}

	private static function sanitize_text_param( mixed $value ): string {
		$raw = is_scalar( $value ) ? (string) $value : '';
		return function_exists( 'sanitize_text_field' )
			? sanitize_text_field( $raw )
			: trim( strip_tags( $raw ) );
	}
}
