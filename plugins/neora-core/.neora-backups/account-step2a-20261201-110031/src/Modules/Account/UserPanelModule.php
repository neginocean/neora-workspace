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

use NeoraStudio\NeoraCore\Core\Container;
use NeoraStudio\NeoraCore\Core\HookRegistry;
use NeoraStudio\NeoraCore\Core\ModuleMetadataInterface;
use NeoraStudio\NeoraCore\Modules\Auth\AuthModule;
use NeoraStudio\NeoraCore\Services\Frontend\UiComponents;
use NeoraStudio\NeoraCore\Services\Sms\PhoneNumber;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

final class UserPanelModule implements ModuleMetadataInterface {

	public const KEY               = 'neora/account';
	public const SHORTCODE_ACCOUNT = 'neora_account';
	public const REST_NAMESPACE    = 'neora/v1';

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
		$hooks->action( 'init', [ $this, 'register_shortcodes' ], 10 );
		$hooks->action( 'rest_api_init', [ $this, 'register_rest_routes' ], 10 );
		$hooks->action( 'wp_login', [ $this, 'handle_wp_login' ], 10, 2 );
		$hooks->action( 'neora_auth_user_logged_in', [ $this, 'handle_otp_login' ], 10, 1 );
		$hooks->action( 'neora_auth_user_registered', [ $this, 'handle_otp_register' ], 10, 1 );
		$hooks->action( 'after_password_reset', [ $this, 'handle_wp_password_reset' ], 10, 1 );
		$hooks->filter( 'pre_get_avatar_data', [ $this, 'filter_avatar_data' ], 10, 2 );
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
		} elseif ( is_object( $id_or_email ) && isset( $id_or_email->user_id ) ) {
			$user_id = (int) $id_or_email->user_id;
		} elseif ( is_object( $id_or_email ) && isset( $id_or_email->ID ) ) {
			$user_id = (int) $id_or_email->ID;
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
			]
		);

		// 11b. Single WooCommerce order detail + invoice + refunds.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/orders/(?P<id>\d+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_get_order' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
			]
		);

		// 11c. Cancel eligible customer order.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/orders/(?P<id>\d+)/cancel',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_cancel_order' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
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
			]
		);

		// 13. Create support ticket.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/tickets',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_create_ticket' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
			]
		);

		// 14. View support ticket detail + thread.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/tickets/(?P<id>\d+)',
			[
				'methods'             => 'GET',
				'callback'            => [ $this, 'handle_get_ticket' ],
				'permission_callback' => [ $this, 'check_ticket_access_permission' ],
			]
		);

		// 15. Reply to support ticket.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/tickets/(?P<id>\d+)/reply',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_reply_ticket' ],
				'permission_callback' => [ $this, 'check_ticket_access_permission' ],
			]
		);

		// 16. Change support ticket status.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/tickets/(?P<id>\d+)/status',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_status_ticket' ],
				'permission_callback' => [ $this, 'check_ticket_access_permission' ],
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
			]
		);

		// 18. Request account deletion.
		register_rest_route(
			self::REST_NAMESPACE,
			'/account/delete-request',
			[
				'methods'             => 'POST',
				'callback'            => [ $this, 'handle_delete_request' ],
				'permission_callback' => [ $this, 'check_logged_in_permission' ],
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

	public function handle_create_ticket( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$ticket = $this->tickets->create_ticket(
			$ctx['id'],
			self::sanitize_text_param( $request->get_param( 'subject' ) ),
			is_string( $request->get_param( 'message' ) ) ? (string) $request->get_param( 'message' ) : '',
			self::sanitize_text_param( $request->get_param( 'category' ) ),
			self::sanitize_text_param( $request->get_param( 'priority' ) )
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

		$ticket = $this->tickets->add_reply(
			$ctx['id'],
			(int) $request->get_param( 'id' ),
			is_string( $request->get_param( 'message' ) ) ? (string) $request->get_param( 'message' ) : ''
		);

		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}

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

		$ticket = $this->tickets->update_status(
			$ctx['id'],
			(int) $request->get_param( 'id' ),
			self::sanitize_text_param( $request->get_param( 'status' ) )
		);

		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}

		return new WP_REST_Response(
			[
				'success' => true,
				'message' => __( 'Ticket status updated.', 'neora-core' ),
				'ticket'  => $ticket,
			],
			200
		);
	}

	public function handle_save_settings( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$settings = $this->accounts->save_account_settings(
			$ctx['id'],
			self::sanitize_text_param( $request->get_param( 'locale' ) ),
			self::sanitize_text_param( $request->get_param( 'theme' ) )
		);

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		return new WP_REST_Response(
			[
				'success'  => true,
				'message'  => __( 'Account settings saved.', 'neora-core' ),
				'settings' => $settings,
			],
			200
		);
	}

	public function handle_delete_request( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$ctx = $this->resolve_current_user();
		if ( is_wp_error( $ctx ) ) {
			return $ctx;
		}

		$res = $this->accounts->request_account_deletion(
			$ctx['id'],
			$ctx['user'],
			self::sanitize_text_param( $request->get_param( 'confirmation' ) ),
			self::sanitize_text_param( $request->get_param( 'reason' ) )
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
	 * @return array<string, array{label: string, subtitle?: string, badge?: string, callback?: callable|null, content?: string}>
	 */
	public function get_tabs( int $user_id = 0 ): array {
		$unread = $user_id > 0 ? $this->accounts->get_unread_notifications_count( $user_id ) : 0;

		$tabs = [
			'dashboard' => [
				'label'    => __( 'Dashboard', 'neora-core' ),
				'subtitle' => __( 'Your personalized overview, recent activity, and quick actions.', 'neora-core' ),
				'callback' => null,
			],
			'profile'   => [
				'label'    => __( 'My Profile', 'neora-core' ),
				'subtitle' => __( 'Manage your personal details, avatar, email, and verified mobile.', 'neora-core' ),
				'callback' => null,
			],
			'security'  => [
				'label'    => __( 'Security & Privacy', 'neora-core' ),
				'subtitle' => __( 'Manage your password, active sessions, and personal data exports.', 'neora-core' ),
				'callback' => null,
			],
		];

		if ( $this->commerce->is_commerce_available() ) {
			$tabs['orders'] = [
				'label'    => __( 'Orders & Payments', 'neora-core' ),
				'subtitle' => __( 'Track order statuses, invoices, refunds, and payment history.', 'neora-core' ),
				'callback' => null,
			];
		}

		if ( $this->commerce->is_addresses_available( $user_id ) ) {
			$tabs['addresses'] = [
				'label'    => __( 'Addresses', 'neora-core' ),
				'subtitle' => __( 'Update your saved billing and shipping delivery addresses.', 'neora-core' ),
				'callback' => null,
			];
		}

		$tabs['notifications'] = [
			'label'    => __( 'Notifications', 'neora-core' ),
			'subtitle' => __( 'Review recent alerts and configure your SMS and email preferences.', 'neora-core' ),
			'badge'    => $unread > 0 ? (string) $unread : '',
			'callback' => null,
		];

		if ( $this->commerce->is_services_available( $user_id ) ) {
			$tabs['services'] = [
				'label'    => __( 'My Services & Content', 'neora-core' ),
				'subtitle' => __( 'Access purchased courses, subscriptions, bookings, and downloads.', 'neora-core' ),
				'callback' => null,
			];
		}

		$tabs['support'] = [
			'label'    => __( 'Support', 'neora-core' ),
			'subtitle' => __( 'Open customer support tickets and track replies from our team.', 'neora-core' ),
			'callback' => null,
		];

		$tabs['settings'] = [
			'label'    => __( 'Account Settings', 'neora-core' ),
			'subtitle' => __( 'Configure language, appearance preferences, and account deletion.', 'neora-core' ),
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

					$sanitized[ $clean_slug ] = [
						'label'    => $clean_label,
						'subtitle' => $clean_subtitle,
						'badge'    => $clean_badge,
						'callback' => isset( $item['callback'] ) && ! is_string( $item['callback'] ) && is_callable( $item['callback'] ) ? $item['callback'] : null,
						'content'  => $clean_content,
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
	 * Render the modular glassmorphism user account panel.
	 *
	 * @param array<string, mixed> $args Optional rendering arguments.
	 */
	public function render_panel( array $args = [] ): string {
		AuthModule::enqueue_frontend_assets();

		$logged_in = function_exists( 'is_user_logged_in' ) && is_user_logged_in();
		if ( ! $logged_in ) {
			if ( neora_is_module_active( AuthModule::KEY ) || class_exists( AuthModule::class ) ) {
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

			return '<div ' . $root_attrs . '><div class="neora-ui-ambient"><div class="neora-ui-card">'
				. UiComponents::empty_state(
					[
						'title'        => __( 'Account', 'neora-core' ),
						'description'  => __( 'Sign in to view your account.', 'neora-core' ),
						'action_label' => __( 'Sign In or Register', 'neora-core' ),
						'action_href'  => function_exists( 'wp_login_url' ) ? (string) wp_login_url() : '',
					]
				)
				. '</div></div></div>';
		}

		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$user    = $user_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
		if ( $user_id <= 0 || ! is_object( $user ) ) {
			return '';
		}

		$tabs      = $this->get_tabs( $user_id );
		$tab_keys  = array_keys( $tabs );
		$req_tab   = isset( $_GET['neora_tab'] ) && is_scalar( $_GET['neora_tab'] ) ? (string) $_GET['neora_tab'] : '';
		$arg_tab   = (string) ( $args['tab'] ?? '' );
		$candidate = '' !== $req_tab ? $req_tab : $arg_tab;
		$candidate = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $candidate ) ) ?? '';
		if ( 'overview' === $candidate && isset( $tabs['dashboard'] ) ) {
			$candidate = 'dashboard';
		}
		$active_tab = in_array( $candidate, $tab_keys, true ) ? $candidate : ( $tab_keys[0] ?? 'dashboard' );

		$profile  = $this->accounts->get_profile( $user_id, $user );
		$settings = $this->accounts->get_account_settings( $user_id, $user );
		$theme    = (string) ( $args['theme'] ?? '' );
		if ( '' === $theme && in_array( $settings['theme'], [ 'light', 'dark' ], true ) ) {
			$theme = $settings['theme'];
		}

		$monogram      = neora_branding_service()->get_monogram( $profile['display_name'] );
		$base_url      = function_exists( 'get_permalink' ) ? (string) get_permalink() : '';
		$logout        = function_exists( 'wp_logout_url' ) ? (string) wp_logout_url( $base_url ) : '';
		$default_theme = neora_frontend_assets()->get_theme_variant();
		$root_cls      = trim( 'alignwide neora-account-wrap ' . (string) ( $args['class'] ?? '' ) );
		$root_attrs    = neora_ui_root_attributes(
			[
				'surface' => 'account',
				'theme'   => $theme,
				'class'   => $root_cls,
			]
		);

		$nav_html = '';
		foreach ( $tabs as $slug => $tab ) {
			$tab_url   = $this->build_tab_url( $slug, $base_url );
			$is_active = $slug === $active_tab;
			$cls       = 'neora-ui-nav__item' . ( $is_active ? ' is-active' : '' );
			$aria_cur  = $is_active ? ' aria-current="page"' : '';
			$badge     = ! empty( $tab['badge'] )
				? '<span class="neora-account-nav__badge">' . esc_html( (string) $tab['badge'] ) . '</span>'
				: '';

			$nav_html .= '<a href="' . esc_url( $tab_url ) . '" class="' . esc_attr( $cls ) . '"' . $aria_cur . '>'
				. '<span>' . esc_html( $tab['label'] ) . '</span>'
				. $badge
				. '</a>';
		}

		if ( '' !== $logout ) {
			$nav_html .= '<a href="' . esc_url( $logout ) . '" class="neora-ui-nav__item neora-ui-nav__item--logout">'
				. '<span>' . esc_html__( 'Sign Out', 'neora-core' ) . '</span>'
				. '</a>';
		}

		$mobile_display = '' !== $profile['mobile_local'] ? $profile['mobile_local'] : $profile['mobile_e164'];
		$mobile_html    = '<span class="neora-account-user__mobile neora-ui-ltr" data-neora-account-mobile="1"'
			. ( '' === $mobile_display ? ' hidden="hidden"' : '' ) . '>'
			. esc_html( $mobile_display )
			. '</span>';
		$email_html     = '' !== (string) $profile['user_email'] && '' === $mobile_display
			? '<p class="neora-account-user__email neora-ui-ltr">' . esc_html( (string) $profile['user_email'] ) . '</p>'
			: '';

		$avatar_inner = '' !== $profile['avatar_url']
			? '<img src="' . esc_url( $profile['avatar_url'] ) . '" alt="' . esc_attr( $profile['display_name'] ) . '" />'
			: '<span data-neora-account-monogram="1">' . esc_html( $monogram ) . '</span>';

		$sidebar_html = '<aside class="neora-ui-card neora-ui-card--compact neora-account-sidebar">'
			. '<div class="neora-account-user">'
			. '<span class="neora-account-avatar" aria-hidden="true" data-neora-avatar-preview="1">' . $avatar_inner . '</span>'
			. '<div class="neora-account-user__meta">'
			. '<p class="neora-account-user__name" data-neora-account-display-name="1">' . esc_html( $profile['display_name'] ) . '</p>'
			. $mobile_html
			. $email_html
			. '</div>'
			. '</div>'
			. '<nav class="neora-ui-nav" aria-label="' . esc_attr__( 'Account panel', 'neora-core' ) . '">'
			. $nav_html
			. '</nav>'
			. '</aside>';

		$main_body    = $this->render_tab_content( $active_tab, $tabs[ $active_tab ], $user_id, $user, $profile, $base_url, $tabs );
		$tab_title    = $tabs[ $active_tab ]['label'] ?? __( 'Dashboard', 'neora-core' );
		$tab_subtitle = ! empty( $tabs[ $active_tab ]['subtitle'] )
			? (string) $tabs[ $active_tab ]['subtitle']
			: __( 'Manage your profile, verified mobile number, and account activity.', 'neora-core' );

		$main_html = '<section class="neora-ui-card neora-ui-card--elevated neora-account-main">'
			. '<header class="neora-ui-card__header">'
			. '<div>'
			. '<h2 class="neora-ui-card__title">' . esc_html( $tab_title ) . '</h2>'
			. '<p class="neora-ui-card__subtitle">' . esc_html( $tab_subtitle ) . '</p>'
			. '</div>'
			. ( ! empty( $profile['mobile_verified'] ) ? UiComponents::badge( __( 'Verified Mobile', 'neora-core' ), 'success' ) : '' )
			. '</header>'
			. '<div class="neora-ui-card__body">'
			. $main_body
			. '</div>'
			. '</section>';

		return '<div ' . $root_attrs . ' data-neora-account="1" data-neora-default-theme="' . esc_attr( $default_theme ) . '">'
			. '<div class="neora-ui-ambient">'
			. '<div class="neora-ui-shell">'
			. $sidebar_html
			. $main_html
			. '</div>'
			. '</div>'
			. '</div>';
	}

	/**
	 * @param array{label: string, subtitle?: string, badge?: string, callback?: callable|null, content?: string} $tab
	 * @param array<string, mixed>                                                                                $profile
	 * @param array<string, array<string, mixed>>                                                                 $all_tabs
	 */
	private function render_tab_content(
		string $slug,
		array $tab,
		int $user_id,
		object $user,
		array $profile,
		string $base_url,
		array $all_tabs
	): string {
		if ( ! empty( $tab['callback'] ) && is_callable( $tab['callback'] ) ) {
			$result = call_user_func( $tab['callback'], $user_id, $user, $profile );
			return is_string( $result ) ? $result : '';
		}

		if ( ! empty( $tab['content'] ) && is_string( $tab['content'] ) ) {
			return $tab['content'];
		}

		return match ( $slug ) {
			'profile'       => $this->render_profile_tab( $profile ),
			'security'      => $this->render_security_tab( $user_id, $user, $profile ),
			'orders'        => $this->render_orders_tab( $user_id ),
			'addresses'     => $this->render_addresses_tab( $user_id ),
			'notifications' => $this->render_notifications_tab( $user_id ),
			'services'      => $this->render_services_tab( $user_id ),
			'support'       => $this->render_support_tab( $user_id ),
			'settings'      => $this->render_settings_tab( $user_id, $user ),
			default         => $this->render_dashboard_tab( $user_id, $profile, $base_url, $all_tabs ),
		};
	}

	/**
	 * Section 1: Dashboard.
	 *
	 * @param array<string, mixed>                $profile
	 * @param array<string, array<string, mixed>> $all_tabs
	 */
	private function render_dashboard_tab( int $user_id, array $profile, string $base_url, array $all_tabs ): string {
		$unread_count = $this->accounts->get_unread_notifications_count( $user_id );
		$sessions     = $this->accounts->get_active_sessions( $user_id );
		$tickets      = $this->tickets->get_user_tickets( $user_id );
		$orders       = isset( $all_tabs['orders'] ) ? $this->commerce->get_orders( $user_id, 5 ) : [];

		$welcome_html = '<div class="neora-account-welcome">'
			. '<div><h3 class="neora-account-subpanel__title">'
			. esc_html( sprintf( __( 'Welcome back, %s', 'neora-core' ), (string) $profile['display_name'] ) )
			. '</h3><p class="neora-account-subpanel__desc">'
			. esc_html__( 'Your personalized overview, recent activity, and quick actions.', 'neora-core' )
			. '</p></div>'
			. ( ! empty( $profile['mobile_verified'] )
				? UiComponents::badge( __( 'Mobile Verified', 'neora-core' ), 'success' )
				: UiComponents::badge( __( 'Account Active', 'neora-core' ), 'primary' ) )
			. '</div>';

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
				'value' => (string) count( $tickets ),
				'ltr'   => true,
			],
		];

		if ( isset( $all_tabs['orders'] ) ) {
			$cards[] = [
				'label' => __( 'Orders & Payments', 'neora-core' ),
				'value' => (string) count( $orders ),
				'ltr'   => true,
			];
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_account_overview_cards', $cards, $user_id, $profile );
			if ( is_array( $filtered ) && ! empty( $filtered ) ) {
				$cards = $filtered;
			}
		}

		$stats_html = '<div class="neora-account-stats">';
		foreach ( $cards as $card ) {
			if ( ! is_array( $card ) || empty( $card['label'] ) ) {
				continue;
			}
			$val_cls     = 'neora-account-stat__value' . ( ! empty( $card['ltr'] ) ? ' neora-ui-ltr neora-ui-nums' : '' );
			$stats_html .= '<div class="neora-account-stat">'
				. '<span class="neora-account-stat__label">' . esc_html( (string) $card['label'] ) . '</span>'
				. '<p class="' . esc_attr( $val_cls ) . '">' . esc_html( (string) ( $card['value'] ?? '' ) ) . '</p>'
				. '</div>';
		}
		$stats_html .= '</div>';

		// Quick actions.
		$quick_slugs = array_values( array_intersect( [ 'profile', 'security', 'orders', 'support', 'settings' ], array_keys( $all_tabs ) ) );
		$actions     = '<div class="neora-account-actions">';
		foreach ( $quick_slugs as $q_slug ) {
			$actions .= UiComponents::button(
				[
					'label'   => (string) $all_tabs[ $q_slug ]['label'],
					'href'    => $this->build_tab_url( $q_slug, $base_url ),
					'variant' => 'glass',
					'size'    => 'sm',
				]
			);
		}
		$actions .= '</div>';

		$quick_panel = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head"><h3 class="neora-account-subpanel__title">' . esc_html__( 'Quick Actions', 'neora-core' ) . '</h3></div>'
			. $actions
			. '</div>';

		// Unread notifications preview.
		$notifications = array_slice( $this->accounts->get_notifications( $user_id ), 0, 3 );
		$notif_html    = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head">'
			. '<h3 class="neora-account-subpanel__title">' . esc_html__( 'Important Notifications', 'neora-core' ) . '</h3>'
			. UiComponents::button(
				[
					'label'   => __( 'View All', 'neora-core' ),
					'href'    => $this->build_tab_url( 'notifications', $base_url ),
					'variant' => 'ghost',
					'size'    => 'sm',
				]
			)
			. '</div>';

		if ( empty( $notifications ) ) {
			$notif_html .= '<p class="neora-account-subpanel__desc">' . esc_html__( 'You have no unread alerts right now.', 'neora-core' ) . '</p>';
		} else {
			$notif_html .= '<div class="neora-account-list">';
			foreach ( $notifications as $nt ) {
				$item_cls    = 'neora-account-list-item' . ( empty( $nt['read'] ) ? ' is-unread' : '' );
				$notif_html .= '<div class="' . esc_attr( $item_cls ) . '">'
					. '<div><p class="neora-account-list-item__title">' . esc_html( $nt['title'] ) . '</p>'
					. '<p class="neora-account-list-item__meta">' . esc_html( $nt['message'] ) . '</p></div>'
					. '<span class="neora-ui-ltr neora-account-list-item__meta">' . esc_html( $nt['created_at'] ) . '</span>'
					. '</div>';
			}
			$notif_html .= '</div>';
		}
		$notif_html .= '</div>';

		// Recent activity feed.
		$activity      = array_slice( $this->accounts->get_activity_log( $user_id ), 0, 5 );
		$activity_html = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head"><h3 class="neora-account-subpanel__title">' . esc_html__( 'Recent Activity', 'neora-core' ) . '</h3></div>';
		if ( empty( $activity ) ) {
			$activity_html .= '<p class="neora-account-subpanel__desc">' . esc_html__( 'Your recent account actions will appear here.', 'neora-core' ) . '</p>';
		} else {
			$activity_html .= '<div class="neora-account-list">';
			foreach ( $activity as $act ) {
				$activity_html .= '<div class="neora-account-list-item">'
					. '<p class="neora-account-list-item__title">' . esc_html( $act['description'] ) . '</p>'
					. '<span class="neora-ui-ltr neora-account-list-item__meta">' . esc_html( $act['at'] ) . '</span>'
					. '</div>';
			}
			$activity_html .= '</div>';
		}
		$activity_html .= '</div>';

		return '<div class="neora-account-section-stack">' . $welcome_html . $stats_html . $quick_panel . $notif_html . $activity_html . '</div>';
	}

	/**
	 * Section 2: My Profile.
	 *
	 * @param array<string, mixed> $profile
	 */
	private function render_profile_tab( array $profile ): string {
		$user_id      = (int) ( $profile['id'] ?? 0 );
		$has_custom   = $user_id > 0 && $this->accounts->has_custom_avatar( $user_id );
		$monogram     = neora_branding_service()->get_monogram( (string) $profile['display_name'] );
		$avatar_inner = '' !== (string) $profile['avatar_url']
			? '<img src="' . esc_url( (string) $profile['avatar_url'] ) . '" alt="' . esc_attr( (string) $profile['display_name'] ) . '" />'
			: '<span data-neora-account-monogram="1">' . esc_html( $monogram ) . '</span>';

		$verification_badges = '<div class="neora-account-actions">'
			. ( ! empty( $profile['mobile_verified'] )
				? UiComponents::badge( __( 'Mobile Verified', 'neora-core' ), 'success' )
				: UiComponents::badge( __( 'Mobile Unverified', 'neora-core' ), 'warning' ) )
			. ( ! empty( $profile['email_verified'] )
				? UiComponents::badge( __( 'Email Verified', 'neora-core' ), 'success' )
				: UiComponents::badge( __( 'No Email Added', 'neora-core' ), 'neutral' ) )
			. ( ! empty( $profile['pending_email'] )
				? UiComponents::badge( __( 'Email Verification Pending', 'neora-core' ), 'warning' )
				: '' )
			. '</div>';

		$remove_attrs = [
			'data-neora-avatar-remove' => '1',
			'data-neora-monogram'      => $monogram,
		];
		if ( ! $has_custom ) {
			$remove_attrs['hidden'] = 'hidden';
		}

		$avatar_panel = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head">'
			. '<div><h3 class="neora-account-subpanel__title">' . esc_html__( 'Profile Picture & Verification', 'neora-core' ) . '</h3>'
			. '<p class="neora-account-subpanel__desc">' . esc_html__( 'Upload a JPG, PNG, or WebP avatar up to 2 MB.', 'neora-core' ) . '</p></div>'
			. $verification_badges
			. '</div>'
			. '<form class="neora-auth-form" data-neora-avatar-form="1" enctype="multipart/form-data">'
			. '<div class="neora-account-avatar-row">'
			. '<span class="neora-account-avatar neora-account-avatar--lg" data-neora-avatar-preview="1">' . $avatar_inner . '</span>'
			. '<div class="neora-account-avatar-controls">'
			. '<input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" class="neora-ui-input neora-account-file-input" />'
			. UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Upload Picture', 'neora-core' ), 'variant' => 'glass', 'size' => 'sm' ] )
			. UiComponents::button( [ 'type' => 'button', 'label' => __( 'Remove Picture', 'neora-core' ), 'variant' => 'ghost', 'size' => 'sm', 'attrs' => $remove_attrs ] )
			. '</div>'
			. '</div>'
			. '<div data-neora-avatar-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
			. '</form>'
			. '</div>';

		$pw_initialized    = $user_id > 0 && $this->accounts->is_password_initialized( $user_id );
		$pending_email_val = (string) ( $profile['pending_email'] ?? '' );

		if ( $pw_initialized ) {
			$email_step_up_html = '<div class="neora-ui-field neora-account-form-grid__full" data-neora-email-step-up="1" hidden="hidden">'
				. '<label class="neora-ui-label" for="neora-email-curr-pw">' . esc_html__( 'Current Password', 'neora-core' ) . '</label>'
				. '<input type="password" id="neora-email-curr-pw" name="current_password" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="current-password" />'
				. '<p class="neora-ui-hint">' . esc_html__( 'Required to confirm your identity when changing your email address.', 'neora-core' ) . '</p>'
				. '</div>';
		} else {
			$email_step_up_html = '<div class="neora-ui-field neora-account-form-grid__full" data-neora-email-step-up="1" hidden="hidden">'
				. '<label class="neora-ui-label" for="neora-email-stepup-otp">' . esc_html__( 'Mobile Verification Code', 'neora-core' ) . '</label>'
				. '<div class="neora-account-actions">'
				. '<input type="text" id="neora-email-stepup-otp" name="otp_code" inputmode="numeric" maxlength="6" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="one-time-code" />'
				. UiComponents::button(
					[
						'type'    => 'button',
						'label'   => __( 'Send SMS Code', 'neora-core' ),
						'variant' => 'glass',
						'size'    => 'sm',
						'attrs'   => [ 'data-neora-email-send-otp' => '1' ],
					]
				)
				. '</div>'
				. '<p class="neora-ui-hint">' . esc_html__( 'Verify with an SMS code before adding or changing your email address.', 'neora-core' ) . '</p>'
				. '</div>';
		}

		$pending_email_box = '<div class="neora-account-subpanel" data-neora-pending-email-box="1"'
			. ( '' === $pending_email_val ? ' hidden="hidden"' : '' ) . '>'
			. '<div class="neora-account-subpanel__head">'
			. '<div><h3 class="neora-account-subpanel__title">' . esc_html__( 'Pending Email Verification', 'neora-core' ) . '</h3>'
			. '<p class="neora-account-subpanel__desc">'
			. esc_html__( 'Enter the 6-digit verification code sent to:', 'neora-core' )
			. ' <strong class="neora-ui-ltr" data-neora-pending-email-label="1">' . esc_html( $pending_email_val ) . '</strong>'
			. '</p></div>'
			. '</div>'
			. '<div class="neora-auth-form">'
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-pending-email-code">' . esc_html__( 'Email Verification Code', 'neora-core' ) . '</label>'
			. '<input type="text" id="neora-pending-email-code" name="email_verification_code" inputmode="numeric" maxlength="6" class="neora-ui-input neora-ui-ltr" dir="ltr" autocomplete="one-time-code" />'
			. '</div>'
			. '<div data-neora-email-confirm-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
			. '<div class="neora-account-actions">'
			. UiComponents::button(
				[
					'type'    => 'button',
					'label'   => __( 'Verify & Update Email', 'neora-core' ),
					'variant' => 'primary',
					'attrs'   => [ 'data-neora-email-confirm' => '1' ],
				]
			)
			. UiComponents::button(
				[
					'type'    => 'button',
					'label'   => __( 'Cancel Change', 'neora-core' ),
					'variant' => 'ghost',
					'size'    => 'sm',
					'attrs'   => [ 'data-neora-email-cancel' => '1' ],
				]
			)
			. '</div>'
			. '</div>'
			. '</div>';

		$profile_form = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head"><h3 class="neora-account-subpanel__title">' . esc_html__( 'Personal Information', 'neora-core' ) . '</h3></div>'
			. '<form class="neora-auth-form" data-neora-profile-form="1" data-neora-initial-email="' . esc_attr( (string) $profile['user_email'] ) . '" novalidate="novalidate">'
			. '<div class="neora-account-form-grid">'
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-acc-first-name">' . esc_html__( 'First Name', 'neora-core' ) . '</label>'
			. '<input type="text" id="neora-acc-first-name" name="first_name" class="neora-ui-input" value="' . esc_attr( (string) $profile['first_name'] ) . '" />'
			. '</div>'
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-acc-last-name">' . esc_html__( 'Last Name', 'neora-core' ) . '</label>'
			. '<input type="text" id="neora-acc-last-name" name="last_name" class="neora-ui-input" value="' . esc_attr( (string) $profile['last_name'] ) . '" />'
			. '</div>'
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-acc-display-name">' . esc_html__( 'Display Name', 'neora-core' ) . '</label>'
			. '<input type="text" id="neora-acc-display-name" name="display_name" class="neora-ui-input" value="' . esc_attr( (string) $profile['display_name'] ) . '" />'
			. '</div>'
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-acc-email">' . esc_html__( 'Email Address', 'neora-core' ) . '</label>'
			. '<input type="email" id="neora-acc-email" name="user_email" class="neora-ui-input neora-ui-ltr" dir="ltr" value="' . esc_attr( (string) $profile['user_email'] ) . '" />'
			. '</div>'
			. $email_step_up_html
			. '</div>'
			. '<div data-neora-profile-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
			. '<div>' . UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Save Profile', 'neora-core' ), 'variant' => 'primary' ] ) . '</div>'
			. '</form>'
			. '</div>'
			. $pending_email_box;

		$mobile_value  = '' !== (string) $profile['mobile_local'] ? (string) $profile['mobile_local'] : (string) $profile['mobile_e164'];
		$profile_uid   = isset( $profile['id'] ) ? (int) $profile['id'] : 0;
		$step_up_field = '';
		if ( $profile_uid > 0 && $this->accounts->requires_mobile_change_step_up( $profile_uid ) ) {
			$step_up_field = '<div class="neora-ui-field" data-neora-mobile-step-up="1">'
				. '<label class="neora-ui-label" for="neora-mobile-curr-pw">' . esc_html__( 'Current Password', 'neora-core' ) . '</label>'
				. '<input type="password" id="neora-mobile-curr-pw" name="current_password" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" autocomplete="current-password" />'
				. '<p class="neora-ui-hint">' . esc_html__( 'Enter your current password to confirm this change.', 'neora-core' ) . '</p>'
				. '</div>';
		}

		$mobile_panel = '<div class="neora-account-subpanel" data-neora-mobile-change="1">'
			. '<div class="neora-account-subpanel__head">'
			. '<div><h3 class="neora-account-subpanel__title">' . esc_html__( 'Change Verified Mobile Number', 'neora-core' ) . '</h3>'
			. '<p class="neora-account-subpanel__desc">' . esc_html__( 'Verify ownership of your new number with a one-time SMS code.', 'neora-core' ) . '</p></div>'
			. '<span class="neora-ui-ltr neora-ui-badge neora-ui-badge--neutral" data-neora-account-mobile="1"'
			. ( '' === $mobile_value ? ' hidden="hidden"' : '' ) . '>' . esc_html( $mobile_value ) . '</span>'
			. '</div>'
			. '<div class="neora-auth-form">'
			. $step_up_field
			. UiComponents::phone_field(
				[
					'id'           => 'neora-new-mobile',
					'mobile_name'  => 'new_mobile',
					'country_name' => 'new_country',
					'label'        => __( 'New Mobile Number', 'neora-core' ),
					'country'      => (string) ( $profile['mobile_country'] ?: PhoneNumber::get_default_country() ),
				]
			)
			. '<div>' . UiComponents::button(
				[
					'type'    => 'button',
					'label'   => __( 'Send Verification Code', 'neora-core' ),
					'variant' => 'glass',
					'attrs'   => [ 'data-neora-mobile-send' => '1' ],
				]
			) . '</div>'
			. '<div class="neora-auth-form" data-neora-mobile-otp-step="1" hidden="hidden">'
			. UiComponents::otp_field( [ 'id' => 'neora-mobile-otp', 'name' => 'new_mobile_otp' ] )
			. '<div>' . UiComponents::button(
				[
					'type'    => 'button',
					'label'   => __( 'Verify & Update Mobile', 'neora-core' ),
					'variant' => 'primary',
					'attrs'   => [ 'data-neora-mobile-verify' => '1' ],
				]
			) . '</div>'
			. '</div>'
			. '<div data-neora-mobile-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
			. '</div>'
			. '</div>';

		return '<div class="neora-account-section-stack">' . $avatar_panel . $profile_form . $mobile_panel . '</div>';
	}

	/**
	 * Section 3: Security & Privacy.
	 *
	 * @param array<string, mixed> $profile
	 */
	private function render_security_tab( int $user_id, object $user, array $profile ): string {
		$last_login = $this->accounts->get_last_login( $user_id );
		$sessions   = $this->accounts->get_active_sessions( $user_id );

		$requires_otp_setup = $this->accounts->requires_password_setup_otp( $user_id, $user );
		if ( $requires_otp_setup ) {
			$pw_verify_field = '<div class="neora-ui-field neora-account-form-grid__full" data-neora-pw-setup-otp="1">'
				. '<label class="neora-ui-label" for="neora-pw-setup-otp">' . esc_html__( 'SMS Verification Code', 'neora-core' ) . '</label>'
				. '<div class="neora-account-actions">'
				. '<input type="text" id="neora-pw-setup-otp" name="otp_code" inputmode="numeric" maxlength="6" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" autocomplete="one-time-code" />'
				. UiComponents::button(
					[
						'type'    => 'button',
						'label'   => __( 'Send Verification Code', 'neora-core' ),
						'variant' => 'glass',
						'size'    => 'sm',
						'attrs'   => [ 'data-neora-pw-send-otp' => '1' ],
					]
				)
				. '</div>'
				. '<p class="neora-ui-hint">' . esc_html__( 'Verify ownership of your mobile number before setting an initial password.', 'neora-core' ) . '</p>'
				. '</div>';
			$pw_submit_label = __( 'Set Initial Password', 'neora-core' );
		} else {
			$pw_verify_field = '<div class="neora-ui-field neora-account-form-grid__full">'
				. '<label class="neora-ui-label" for="neora-curr-pw">' . esc_html__( 'Current Password', 'neora-core' ) . '</label>'
				. '<input type="password" id="neora-curr-pw" name="current_password" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" autocomplete="current-password" />'
				. '</div>';
			$pw_submit_label = __( 'Update Password', 'neora-core' );
		}

		$pw_panel = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head"><h3 class="neora-account-subpanel__title">' . esc_html__( 'Password Management', 'neora-core' ) . '</h3></div>'
			. '<form class="neora-auth-form" data-neora-password-form="1" novalidate="novalidate">'
			. '<div class="neora-account-form-grid">'
			. $pw_verify_field
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-new-pw">' . esc_html__( 'New Password', 'neora-core' ) . '</label>'
			. '<input type="password" id="neora-new-pw" name="new_password" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" minlength="8" autocomplete="new-password" />'
			. '</div>'
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-conf-pw">' . esc_html__( 'Confirm New Password', 'neora-core' ) . '</label>'
			. '<input type="password" id="neora-conf-pw" name="confirm_password" class="neora-ui-input neora-ui-ltr" dir="ltr" required="required" minlength="8" autocomplete="new-password" />'
			. '</div>'
			. '</div>'
			. '<div data-neora-password-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
			. '<div>' . UiComponents::button( [ 'type' => 'submit', 'label' => $pw_submit_label, 'variant' => 'primary' ] ) . '</div>'
			. '</form>'
			. '</div>';

		$login_meta = '' !== $last_login['at']
			? '<p class="neora-account-subpanel__desc">' . esc_html__( 'Last sign-in:', 'neora-core' ) . ' <span class="neora-ui-ltr">' . esc_html( $last_login['at'] . ( '' !== $last_login['ip'] ? ' (' . $last_login['ip'] . ')' : '' ) ) . '</span></p>'
			: '<p class="neora-account-subpanel__desc">' . esc_html__( 'Review devices currently signed in to your account.', 'neora-core' ) . '</p>';

		$sessions_html = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head">'
			. '<div><h3 class="neora-account-subpanel__title">' . esc_html__( 'Active Sessions & Login Security', 'neora-core' ) . '</h3>' . $login_meta . '</div>'
			. ( count( $sessions ) > 1 ? UiComponents::button(
				[
					'label'   => __( 'Sign Out Other Devices', 'neora-core' ),
					'variant' => 'glass',
					'size'    => 'sm',
					'attrs'   => [ 'data-neora-revoke-session' => '__others__' ],
				]
			) : '' )
			. '</div>';

		if ( empty( $sessions ) ) {
			$sessions_html .= '<p class="neora-account-subpanel__desc">' . esc_html__( 'No session metadata available.', 'neora-core' ) . '</p>';
		} else {
			$sessions_html .= '<div class="neora-account-list">';
			foreach ( $sessions as $s ) {
				$badge = ! empty( $s['is_current'] )
					? UiComponents::badge( __( 'Current Device', 'neora-core' ), 'success' )
					: UiComponents::button(
						[
							'label'   => __( 'Revoke', 'neora-core' ),
							'variant' => 'ghost',
							'size'    => 'sm',
							'attrs'   => [ 'data-neora-revoke-session' => (string) $s['verifier'] ],
						]
					);

				$sessions_html .= '<div class="neora-account-list-item">'
					. '<div><p class="neora-account-list-item__title">' . esc_html( $s['ua'] ) . '</p>'
					. '<p class="neora-account-list-item__meta neora-ui-ltr">' . esc_html( trim( $s['ip'] . ' · ' . $s['login_time'], ' ·' ) ) . '</p></div>'
					. $badge
					. '</div>';
			}
			$sessions_html .= '</div>';
		}
		$sessions_html .= '</div>';

		$privacy_panel = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head">'
			. '<div><h3 class="neora-account-subpanel__title">' . esc_html__( 'Personal Data & Privacy Export', 'neora-core' ) . '</h3>'
			. '<p class="neora-account-subpanel__desc">' . esc_html__( 'Download a structured JSON copy of your profile, settings, and activity log.', 'neora-core' ) . '</p></div>'
			. UiComponents::button(
				[
					'label'   => __( 'Export Personal Data', 'neora-core' ),
					'variant' => 'glass',
					'size'    => 'sm',
					'attrs'   => [ 'data-neora-privacy-export' => '1' ],
				]
			)
			. '</div>'
			. '<div data-neora-privacy-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
			. '</div>';

		return '<div class="neora-account-section-stack">' . $pw_panel . $sessions_html . $privacy_panel . '</div>';
	}

	/**
	 * Section 4: Orders & Payments (Conditional).
	 */
	private function render_orders_tab( int $user_id ): string {
		$paginated = $this->commerce->get_orders_paginated( $user_id, 'all', 1, 10 );
		$orders    = $paginated['items'];
		$counts    = $paginated['counts'];

		if ( empty( $orders ) && empty( $counts['all'] ) ) {
			return UiComponents::empty_state(
				[
					'title'       => __( 'No orders yet', 'neora-core' ),
					'description' => __( 'Your recent orders will appear here once you place an order.', 'neora-core' ),
				]
			);
		}

		$filters = [
			'all'       => __( 'All', 'neora-core' ),
			'active'    => __( 'Active / Processing', 'neora-core' ),
			'pending'   => __( 'Pending Payment', 'neora-core' ),
			'completed' => __( 'Completed', 'neora-core' ),
			'cancelled' => __( 'Cancelled / Refunded', 'neora-core' ),
		];

		$pills = '';
		foreach ( $filters as $key => $label ) {
			$active_cls = 'all' === $key ? ' is-active' : '';
			$pills     .= '<button type="button" class="neora-order-pill' . $active_cls . '" data-neora-order-filter="' . esc_attr( $key ) . '">'
				. '<span>' . esc_html( $label ) . '</span>'
				. '<span class="neora-order-pill__count neora-ui-nums" data-neora-order-count="' . esc_attr( $key ) . '">' . esc_html( (string) ( $counts[ $key ] ?? 0 ) ) . '</span>'
				. '</button>';
		}

		$total_label = sprintf(
			/* translators: %d: total matching orders count */
			__( '%d order(s)', 'neora-core' ),
			(int) $paginated['total']
		);

		$toolbar = '<div class="neora-orders-toolbar">'
			. '<div class="neora-order-filters" role="tablist" aria-label="' . esc_attr__( 'Orders & Payments', 'neora-core' ) . '">' . $pills . '</div>'
			. '<span class="neora-orders-total neora-ui-nums" data-neora-order-total="1">' . esc_html( $total_label ) . '</span>'
			. '</div>';

		$rows = '';
		foreach ( $orders as $o ) {
			$thumbs_html = '';
			$preview     = isset( $o['preview_items'] ) && is_array( $o['preview_items'] ) ? $o['preview_items'] : [];
			$first_title = '';
			$shown_qty   = 0;

			foreach ( $preview as $idx => $it ) {
				if ( 0 === $idx ) {
					$first_title = (string) ( $it['name'] ?? '' );
				}
				$shown_qty += (int) ( $it['qty'] ?? 1 );
				$img_url    = ! empty( $it['image_url'] ) ? CommerceAccountService::sanitize_action_url( $it['image_url'] ) : '';
				if ( '' !== $img_url ) {
					$thumbs_html .= '<span class="neora-order-thumb"><img src="' . esc_url( $img_url ) . '" alt="" /></span>';
				} else {
					$thumbs_html .= '<span class="neora-order-thumb neora-order-thumb--placeholder" aria-hidden="true">'
						. '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>'
						. '</span>';
				}
			}

			$total_qty = max( $shown_qty, (int) ( $o['item_count'] ?? 0 ) );
			$extra_qty = max( 0, $total_qty - $shown_qty );
			if ( $extra_qty > 0 ) {
				$thumbs_html .= '<span class="neora-order-thumb neora-order-thumb--more neora-ui-nums">' . esc_html( sprintf( __( '+%d more', 'neora-core' ), $extra_qty ) ) . '</span>';
			}

			$qty_label = $total_qty > 0
				? ( 1 === $total_qty
					? sprintf( __( '%d item', 'neora-core' ), $total_qty )
					: sprintf( __( '%d items', 'neora-core' ), $total_qty ) )
				: '';

			$summary_line = '' !== $first_title
				? $first_title . ( '' !== $qty_label ? ' · ' . $qty_label : '' )
				: $qty_label;

			$actions = '';
			if ( ! empty( $o['can_pay'] ) && ! empty( $o['pay_url'] ) ) {
				$actions .= UiComponents::button(
					[
						'label'   => __( 'Pay Now', 'neora-core' ),
						'href'    => (string) $o['pay_url'],
						'variant' => 'primary',
						'size'    => 'sm',
					]
				);
			}
			$actions .= UiComponents::button(
				[
					'label'   => __( 'Details & Invoice', 'neora-core' ),
					'variant' => 'glass',
					'size'    => 'sm',
					'attrs'   => [ 'data-neora-order-view' => (string) $o['id'] ],
				]
			);
			if ( ! empty( $o['can_reorder'] ) && ! empty( $o['reorder_url'] ) ) {
				$actions .= UiComponents::button(
					[
						'label'   => __( 'Order Again', 'neora-core' ),
						'href'    => (string) $o['reorder_url'],
						'variant' => 'ghost',
						'size'    => 'sm',
					]
				);
			}
			if ( ! empty( $o['can_cancel'] ) ) {
				$actions .= UiComponents::button(
					[
						'label'   => __( 'Cancel Order', 'neora-core' ),
						'variant' => 'danger',
						'size'    => 'sm',
						'attrs'   => [ 'data-neora-order-cancel' => (string) $o['id'] ],
					]
				);
			}

			$meta_pieces = [];
			if ( '' !== (string) ( $o['date'] ?? '' ) ) {
				$meta_pieces[] = '<span class="neora-ui-ltr">' . esc_html( (string) $o['date'] ) . '</span>';
			}
			if ( '' !== (string) ( $o['payment_method'] ?? '' ) ) {
				$meta_pieces[] = '<span>' . esc_html( (string) $o['payment_method'] ) . '</span>';
			}

			$rows .= '<article class="neora-order-card neora-account-order" data-neora-order-card="' . esc_attr( (string) $o['id'] ) . '">'
				. '<div class="neora-order-card__head">'
				. '<div class="neora-order-card__id-group">'
				. '<p class="neora-account-order__id">' . esc_html( sprintf( __( 'Order #%s', 'neora-core' ), (string) $o['number'] ) ) . '</p>'
				. ( ! empty( $meta_pieces ) ? '<p class="neora-account-order__meta">' . implode( ' · ', $meta_pieces ) . '</p>' : '' )
				. '</div>'
				. UiComponents::badge( (string) $o['status_label'], (string) ( $o['status_variant'] ?? 'primary' ) )
				. '</div>'
				. ( '' !== $thumbs_html || '' !== $summary_line
					? '<div class="neora-order-card__body">'
						. ( '' !== $thumbs_html ? '<div class="neora-order-thumbs">' . $thumbs_html . '</div>' : '' )
						. ( '' !== $summary_line ? '<p class="neora-order-card__summary">' . esc_html( $summary_line ) . '</p>' : '' )
						. '</div>'
					: '' )
				. '<div class="neora-order-card__foot">'
				. '<div class="neora-order-card__total"><span class="neora-order-card__total-label">' . esc_html__( 'Total', 'neora-core' ) . '</span><strong class="neora-ui-nums">' . esc_html( (string) $o['total_formatted'] ) . '</strong></div>'
				. '<div class="neora-order-card__actions">' . $actions . '</div>'
				. '</div>'
				. '</article>';
		}

		$has_more = (int) $paginated['page'] < (int) $paginated['pages'];
		$more_btn = '<div class="neora-orders-pagination"' . ( $has_more ? '' : ' hidden="hidden"' ) . ' data-neora-orders-more-wrap="1">'
			. UiComponents::button(
				[
					'label'   => __( 'Load More Orders', 'neora-core' ),
					'variant' => 'glass',
					'attrs'   => [ 'data-neora-orders-load-more' => '1' ],
				]
			)
			. '</div>';

		$auto_order = isset( $_GET['neora_order'] ) && is_scalar( $_GET['neora_order'] ) ? max( 0, (int) $_GET['neora_order'] ) : 0;

		$modal = '<div id="neora-order-detail-modal" class="neora-ui-modal" hidden="hidden" aria-hidden="true" role="dialog" aria-modal="true">'
			. '<div class="neora-ui-modal__backdrop" data-neora-modal-close="1"></div>'
			. '<div class="neora-ui-modal__dialog neora-ui-modal__dialog--lg">'
			. '<div class="neora-ui-card neora-ui-card--elevated neora-invoice-printable">'
			. '<div class="neora-ui-modal__header">'
			. '<div class="neora-ui-modal__heading">'
			. '<h3 class="neora-ui-modal__title" data-neora-modal-title="1"></h3>'
			. '<p class="neora-ui-modal__subtitle" data-neora-modal-subtitle="1" hidden="hidden"></p>'
			. '</div>'
			. '<div class="neora-ui-modal__header-actions">'
			. '<span class="neora-ui-badge neora-ui-badge--primary" data-neora-modal-status="1" hidden="hidden"></span>'
			. '<button type="button" class="neora-ui-btn neora-ui-btn--glass neora-ui-btn--sm neora-ui-modal__close" data-neora-modal-close="1" aria-label="' . esc_attr__( 'Close', 'neora-core' ) . '">&times;</button>'
			. '</div>'
			. '</div>'
			. '<div class="neora-ui-modal__body" data-neora-order-detail-body="1"></div>'
			. '</div>'
			. '</div>'
			. '</div>';

		return '<div class="neora-orders-shell" data-neora-orders-page="1" data-neora-order-page="1"'
			. ( $auto_order > 0 ? ' data-neora-auto-order="' . esc_attr( (string) $auto_order ) . '"' : '' ) . '>'
			. $toolbar
			. '<div class="neora-account-orders" data-neora-order-list="1">' . $rows . '</div>'
			. $more_btn
			. '</div>'
			. $modal;
	}

	/**
	 * Section 5: Addresses (Conditional).
	 */
	private function render_addresses_tab( int $user_id ): string {
		$addresses = $this->commerce->get_addresses( $user_id );
		$blocks    = '';

		foreach ( [ 'billing' => __( 'Billing Address', 'neora-core' ), 'shipping' => __( 'Shipping Address', 'neora-core' ) ] as $type => $title ) {
			$addr   = $addresses[ $type ] ?? [];
			$fields = [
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
			if ( 'billing' === $type ) {
				$fields['phone'] = __( 'Phone', 'neora-core' );
				$fields['email'] = __( 'Email Address', 'neora-core' );
			}

			$inputs = '';
			foreach ( $fields as $key => $label ) {
				$is_ltr  = in_array( $key, [ 'postcode', 'phone', 'email' ], true );
				$cls     = 'neora-ui-input' . ( $is_ltr ? ' neora-ui-ltr' : '' );
				$dir     = $is_ltr ? ' dir="ltr"' : '';
				$inp_id  = 'neora-addr-' . $type . '-' . $key;
				$inputs .= '<div class="neora-ui-field">'
					. '<label class="neora-ui-label" for="' . esc_attr( $inp_id ) . '">' . esc_html( $label ) . '</label>'
					. '<input type="text" id="' . esc_attr( $inp_id ) . '" name="' . esc_attr( $key ) . '" class="' . esc_attr( $cls ) . '"' . $dir . ' value="' . esc_attr( (string) ( $addr[ $key ] ?? '' ) ) . '" />'
					. '</div>';
			}

			$blocks .= '<div class="neora-account-subpanel">'
				. '<div class="neora-account-subpanel__head"><h3 class="neora-account-subpanel__title">' . esc_html( $title ) . '</h3></div>'
				. '<form class="neora-auth-form" data-neora-address-form="' . esc_attr( $type ) . '" novalidate="novalidate">'
				. '<div class="neora-account-form-grid">' . $inputs . '</div>'
				. '<div data-neora-address-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
				. '<div>' . UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Save Address', 'neora-core' ), 'variant' => 'primary' ] ) . '</div>'
				. '</form>'
				. '</div>';
		}

		return '<div class="neora-account-section-stack">' . $blocks . '</div>';
	}

	/**
	 * Section 6: Notifications.
	 */
	private function render_notifications_tab( int $user_id ): string {
		$items = $this->accounts->get_notifications( $user_id );
		$prefs = $this->accounts->get_notification_preferences( $user_id );

		$inbox = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head">'
			. '<h3 class="neora-account-subpanel__title">' . esc_html__( 'Notification Inbox', 'neora-core' ) . '</h3>'
			. ( ! empty( $items ) ? UiComponents::button(
				[
					'label'   => __( 'Mark All Read', 'neora-core' ),
					'variant' => 'glass',
					'size'    => 'sm',
					'attrs'   => [ 'data-neora-notif-read' => 'all' ],
				]
			) : '' )
			. '</div>';

		if ( empty( $items ) ) {
			$inbox .= UiComponents::empty_state(
				[
					'title'       => __( 'All caught up', 'neora-core' ),
					'description' => __( 'Important security, order, and support alerts will appear here.', 'neora-core' ),
				]
			);
		} else {
			$inbox .= '<div class="neora-account-list">';
			foreach ( $items as $nt ) {
				$is_unread = empty( $nt['read'] );
				$cls       = 'neora-account-list-item' . ( $is_unread ? ' is-unread' : '' );
				$action    = $is_unread
					? UiComponents::button(
						[
							'label'   => __( 'Mark Read', 'neora-core' ),
							'variant' => 'ghost',
							'size'    => 'sm',
							'attrs'   => [ 'data-neora-notif-read' => (string) $nt['id'] ],
						]
					)
					: '';

				$inbox .= '<div class="' . esc_attr( $cls ) . '">'
					. '<div><p class="neora-account-list-item__title">' . esc_html( $nt['title'] ) . '</p>'
					. '<p class="neora-account-list-item__meta">' . esc_html( $nt['message'] ) . ' · <span class="neora-ui-ltr">' . esc_html( $nt['created_at'] ) . '</span></p></div>'
					. $action
					. '</div>';
			}
			$inbox .= '</div>';
		}
		$inbox .= '</div>';

		$pref_defs = [
			'sms_security'  => [ __( 'SMS Security Alerts', 'neora-core' ), __( 'Receive SMS notifications for login and mobile verification updates.', 'neora-core' ) ],
			'sms_orders'    => [ __( 'SMS Order & Service Updates', 'neora-core' ), __( 'Receive order and booking status changes via SMS.', 'neora-core' ) ],
			'email_updates' => [ __( 'Email Account Alerts', 'neora-core' ), __( 'Receive important account and support ticket replies by email.', 'neora-core' ) ],
			'email_digest'  => [ __( 'Product & Platform Announcements', 'neora-core' ), __( 'Occasional platform news and service announcements.', 'neora-core' ) ],
		];

		$switches = '<div class="neora-account-list">';
		foreach ( $pref_defs as $key => $copy ) {
			$checked   = ! empty( $prefs[ $key ] ) ? ' checked="checked"' : '';
			$switches .= '<label class="neora-account-switch">'
				. '<div><strong class="neora-account-switch__title">' . esc_html( $copy[0] ) . '</strong>'
				. '<p class="neora-account-switch__desc">' . esc_html( $copy[1] ) . '</p></div>'
				. '<input type="checkbox" name="' . esc_attr( $key ) . '" value="1"' . $checked . ' />'
				. '</label>';
		}
		$switches .= '</div>';

		$prefs_panel = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head"><h3 class="neora-account-subpanel__title">' . esc_html__( 'Communication Preferences', 'neora-core' ) . '</h3></div>'
			. '<form class="neora-auth-form" data-neora-notif-prefs-form="1">'
			. $switches
			. '<div data-neora-notif-prefs-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
			. '<div>' . UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Save Preferences', 'neora-core' ), 'variant' => 'primary' ] ) . '</div>'
			. '</form>'
			. '</div>';

		return '<div class="neora-account-section-stack">' . $inbox . $prefs_panel . '</div>';
	}

	/**
	 * Section 7: My Services & Content (Conditional).
	 */
	private function render_services_tab( int $user_id ): string {
		$items = $this->commerce->get_services_and_content( $user_id );
		if ( empty( $items ) ) {
			return UiComponents::empty_state(
				[
					'title'       => __( 'No active services yet', 'neora-core' ),
					'description' => __( 'Your purchased courses, subscriptions, bookings, and digital downloads will appear here.', 'neora-core' ),
				]
			);
		}

		$list = '<div class="neora-account-list">';
		foreach ( $items as $it ) {
			$safe_href = ! empty( $it['action_url'] )
				? CommerceAccountService::sanitize_action_url( $it['action_url'] )
				: '';
			$cta       = '' !== $safe_href
				? UiComponents::button(
					[
						'label'   => (string) ( $it['action_label'] ?? __( 'Open', 'neora-core' ) ),
						'href'    => $safe_href,
						'variant' => 'glass',
						'size'    => 'sm',
					]
				)
				: UiComponents::badge( (string) ( $it['status'] ?? '' ), 'primary' );

			$list .= '<div class="neora-account-list-item">'
				. '<div><p class="neora-account-list-item__title">' . esc_html( (string) $it['title'] ) . '</p>'
				. '<p class="neora-account-list-item__meta">' . esc_html( (string) $it['type'] ) . ( ! empty( $it['subtitle'] ) ? ' · ' . esc_html( (string) $it['subtitle'] ) : '' ) . '</p></div>'
				. $cta
				. '</div>';
		}
		$list .= '</div>';

		return $list;
	}

	/**
	 * Section 8: Support.
	 */
	private function render_support_tab( int $user_id ): string {
		$categories = $this->tickets->get_categories();
		$priorities = $this->tickets->get_priorities();
		$my_tickets = $this->tickets->get_user_tickets( $user_id );

		$cat_opts = '';
		foreach ( $categories as $k => $lbl ) {
			$cat_opts .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $lbl ) . '</option>';
		}
		$pri_opts = '';
		foreach ( $priorities as $k => $lbl ) {
			$sel       = 'normal' === $k ? ' selected="selected"' : '';
			$pri_opts .= '<option value="' . esc_attr( $k ) . '"' . $sel . '>' . esc_html( $lbl ) . '</option>';
		}

		$create_panel = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head"><h3 class="neora-account-subpanel__title">' . esc_html__( 'New Support Ticket', 'neora-core' ) . '</h3></div>'
			. '<form class="neora-auth-form" data-neora-ticket-form="1" novalidate="novalidate">'
			. '<div class="neora-account-form-grid">'
			. '<div class="neora-ui-field neora-account-form-grid__full">'
			. '<label class="neora-ui-label" for="neora-ticket-subject">' . esc_html__( 'Subject', 'neora-core' ) . '</label>'
			. '<input type="text" id="neora-ticket-subject" name="subject" class="neora-ui-input" required="required" />'
			. '</div>'
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-ticket-cat">' . esc_html__( 'Department', 'neora-core' ) . '</label>'
			. '<select id="neora-ticket-cat" name="category" class="neora-ui-select">' . $cat_opts . '</select>'
			. '</div>'
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-ticket-pri">' . esc_html__( 'Priority', 'neora-core' ) . '</label>'
			. '<select id="neora-ticket-pri" name="priority" class="neora-ui-select">' . $pri_opts . '</select>'
			. '</div>'
			. '<div class="neora-ui-field neora-account-form-grid__full">'
			. '<label class="neora-ui-label" for="neora-ticket-msg">' . esc_html__( 'Message', 'neora-core' ) . '</label>'
			. '<textarea id="neora-ticket-msg" name="message" class="neora-ui-textarea" required="required"></textarea>'
			. '</div>'
			. '</div>'
			. '<div data-neora-ticket-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
			. '<div>' . UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Submit Ticket', 'neora-core' ), 'variant' => 'primary' ] ) . '</div>'
			. '</form>'
			. '</div>';

		$list_panel = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head"><h3 class="neora-account-subpanel__title">' . esc_html__( 'My Support Tickets', 'neora-core' ) . '</h3></div>';

		if ( empty( $my_tickets ) ) {
			$list_panel .= UiComponents::empty_state(
				[
					'title'       => __( 'No support tickets yet', 'neora-core' ),
					'description' => __( 'Need help? Submit a ticket above and our support team will respond.', 'neora-core' ),
				]
			);
		} else {
			$list_panel .= '<div class="neora-account-list">';
			foreach ( $my_tickets as $tk ) {
				$badge_var   = 'closed' === $tk['status'] ? 'neutral' : ( 'answered' === $tk['status'] ? 'success' : 'primary' );
				$list_panel .= '<div class="neora-account-list-item">'
					. '<div><p class="neora-account-list-item__title">#' . esc_html( (string) $tk['id'] ) . ' — ' . esc_html( (string) $tk['subject'] ) . '</p>'
					. '<p class="neora-account-list-item__meta">' . esc_html( (string) $tk['category_label'] ) . ' · ' . esc_html( (string) $tk['priority_label'] ) . ' · <span class="neora-ui-ltr">' . esc_html( (string) $tk['date'] ) . '</span></p></div>'
					. '<div class="neora-account-order__end">'
					. '<span class="' . esc_attr( 'neora-ui-badge neora-ui-badge--' . $badge_var ) . '" data-neora-ticket-status-badge="' . esc_attr( (string) $tk['id'] ) . '">' . esc_html( (string) $tk['status_label'] ) . '</span>'
					. UiComponents::button(
						[
							'label'   => __( 'View Thread', 'neora-core' ),
							'variant' => 'glass',
							'size'    => 'sm',
							'attrs'   => [ 'data-neora-ticket-open' => (string) $tk['id'] ],
						]
					)
					. '</div>'
					. '</div>';
			}
			$list_panel .= '</div>';
		}
		$list_panel .= '</div>';

		$modal = '<div id="neora-ticket-detail-modal" class="neora-ui-modal" hidden="hidden" aria-hidden="true" role="dialog" aria-modal="true">'
			. '<div class="neora-ui-modal__backdrop" data-neora-modal-close="1"></div>'
			. '<div class="neora-ui-modal__dialog neora-ui-modal__dialog--lg">'
			. '<div class="neora-ui-card neora-ui-card--elevated">'
			. '<div class="neora-ui-modal__header">'
			. '<div class="neora-ui-modal__heading">'
			. '<h3 class="neora-ui-modal__title" data-neora-modal-title="1"></h3>'
			. '<p class="neora-ui-modal__subtitle" data-neora-modal-subtitle="1" hidden="hidden"></p>'
			. '</div>'
			. '<div class="neora-ui-modal__header-actions">'
			. '<span class="neora-ui-badge neora-ui-badge--primary" data-neora-modal-status="1" hidden="hidden"></span>'
			. '<button type="button" class="neora-ui-btn neora-ui-btn--glass neora-ui-btn--sm neora-ui-modal__close" data-neora-modal-close="1" aria-label="' . esc_attr__( 'Close', 'neora-core' ) . '">&times;</button>'
			. '</div>'
			. '</div>'
			. '<div class="neora-ui-modal__body" data-neora-ticket-detail-body="1"></div>'
			. '</div>'
			. '</div>'
			. '</div>';

		return '<div class="neora-account-section-stack">' . $create_panel . $list_panel . '</div>' . $modal;
	}

	/**
	 * Section 9: Account Settings.
	 */
	private function render_settings_tab( int $user_id, object $user ): string {
		$settings = $this->accounts->get_account_settings( $user_id, $user );
		$del_req  = $this->accounts->get_deletion_request( $user_id );
		$is_admin = $this->accounts->is_privileged_user( $user_id );

		$locales = [
			''      => __( 'Site Default', 'neora-core' ),
			'fa_IR' => __( 'Persian (فارسی)', 'neora-core' ),
			'en_US' => __( 'English', 'neora-core' ),
		];
		$locale_opts = '';
		foreach ( $locales as $val => $lbl ) {
			$sel          = $settings['locale'] === $val ? ' selected="selected"' : '';
			$locale_opts .= '<option value="' . esc_attr( $val ) . '"' . $sel . '>' . esc_html( $lbl ) . '</option>';
		}

		$themes = [
			'auto'  => __( 'Match Site Theme', 'neora-core' ),
			'light' => __( 'Light Glass', 'neora-core' ),
			'dark'  => __( 'Dark Glass', 'neora-core' ),
		];
		$theme_opts = '';
		foreach ( $themes as $val => $lbl ) {
			$sel         = $settings['theme'] === $val ? ' selected="selected"' : '';
			$theme_opts .= '<option value="' . esc_attr( $val ) . '"' . $sel . '>' . esc_html( $lbl ) . '</option>';
		}

		$prefs_panel = '<div class="neora-account-subpanel">'
			. '<div class="neora-account-subpanel__head"><h3 class="neora-account-subpanel__title">' . esc_html__( 'Language & Display Preferences', 'neora-core' ) . '</h3></div>'
			. '<form class="neora-auth-form" data-neora-settings-form="1">'
			. '<div class="neora-account-form-grid">'
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-pref-locale">' . esc_html__( 'Language Preference', 'neora-core' ) . '</label>'
			. '<select id="neora-pref-locale" name="locale" class="neora-ui-select">' . $locale_opts . '</select>'
			. '</div>'
			. '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="neora-pref-theme">' . esc_html__( 'Panel Appearance', 'neora-core' ) . '</label>'
			. '<select id="neora-pref-theme" name="theme" class="neora-ui-select">' . $theme_opts . '</select>'
			. '</div>'
			. '</div>'
			. '<div data-neora-settings-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
			. '<div>' . UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Save Settings', 'neora-core' ), 'variant' => 'primary' ] ) . '</div>'
			. '</form>'
			. '</div>';

		$danger_body = '';
		if ( $is_admin ) {
			$danger_body = UiComponents::alert( __( 'Administrator accounts cannot be deleted from the frontend portal.', 'neora-core' ), 'warning' );
		} elseif ( is_array( $del_req ) ) {
			$danger_body = UiComponents::alert(
				sprintf(
					/* translators: %s: request timestamp */
					__( 'An account deletion request submitted on %s is currently pending review.', 'neora-core' ),
					(string) ( $del_req['requested_at'] ?? '' )
				),
				'warning'
			);
		} else {
			$danger_body = '<form class="neora-auth-form" data-neora-delete-form="1">'
				. '<div class="neora-account-form-grid">'
				. '<div class="neora-ui-field">'
				. '<label class="neora-ui-label" for="neora-del-confirm">' . esc_html__( 'Type DELETE to confirm', 'neora-core' ) . '</label>'
				. '<input type="text" id="neora-del-confirm" name="confirmation" class="neora-ui-input neora-ui-ltr" dir="ltr" placeholder="DELETE" required="required" />'
				. '</div>'
				. '<div class="neora-ui-field">'
				. '<label class="neora-ui-label" for="neora-del-reason">' . esc_html__( 'Reason (optional)', 'neora-core' ) . '</label>'
				. '<input type="text" id="neora-del-reason" name="reason" class="neora-ui-input" />'
				. '</div>'
				. '</div>'
				. '<div data-neora-delete-alert="1" class="neora-ui-alert" hidden="hidden"><p class="neora-ui-alert__message"></p></div>'
				. '<div>' . UiComponents::button( [ 'type' => 'submit', 'label' => __( 'Request Account Deletion', 'neora-core' ), 'variant' => 'danger' ] ) . '</div>'
				. '</form>';
		}

		$danger_panel = '<div class="neora-account-subpanel neora-account-subpanel--danger">'
			. '<div class="neora-account-subpanel__head">'
			. '<div><h3 class="neora-account-subpanel__title">' . esc_html__( 'Account Deletion', 'neora-core' ) . '</h3>'
			. '<p class="neora-account-subpanel__desc">' . esc_html__( 'Submit a personal data erasure request in accordance with site privacy policies.', 'neora-core' ) . '</p></div>'
			. '</div>'
			. $danger_body
			. '</div>';

		return '<div class="neora-account-section-stack">' . $prefs_panel . $danger_panel . '</div>';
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
