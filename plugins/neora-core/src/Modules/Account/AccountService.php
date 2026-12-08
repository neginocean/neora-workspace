<?php
/**
 * Neora Core — Core User Account Domain Service.
 *
 * Manages profile details, avatar uploads, OTP-verified mobile updates,
 * password changes, active session tokens, activity logs, notifications,
 * GDPR data exports, account preferences, and deletion requests.
 *
 * @package NeoraStudio\NeoraCore\Modules\Account
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Account;

use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Modules\Multilingual\PolylangModule;
use NeoraStudio\NeoraCore\Services\Sms\OtpManager;
use NeoraStudio\NeoraCore\Services\Sms\PhoneNumber;
use NeoraStudio\NeoraCore\Services\Sms\SmsManager;
use WP_Error;
use WP_Session_Tokens;

final class AccountService {

	public const META_MOBILE_E164          = '_neora_mobile';
	public const META_MOBILE_COUNTRY       = '_neora_mobile_country';
	public const META_MOBILE_LOCAL         = '_neora_mobile_local';
	public const META_PASSWORD_INITIALIZED = '_neora_password_initialized';
	public const META_PENDING_EMAIL        = '_neora_pending_email';
	public const META_AVATAR_ID            = '_neora_avatar_id';
	public const META_AVATAR_URL           = '_neora_avatar_url';
	public const META_ACTIVITY             = '_neora_activity_log';
	public const META_NOTIFICATIONS        = '_neora_notifications';
	public const META_NOTIFICATION_PREFS   = '_neora_notification_prefs';
	public const META_LAST_LOGIN           = '_neora_last_login';
	public const META_THEME_PREFERENCE     = '_neora_theme_preference';
	public const META_DELETION_REQUEST     = '_neora_deletion_request';
	public const META_LOGIN_COUNT          = '_neora_login_count';

	public const MOBILE_IP_SEND_LIMIT      = 10;
	public const MOBILE_IP_VERIFY_LIMIT    = 15;
	public const MOBILE_USER_SEND_LIMIT    = 5;
	public const MOBILE_USER_VERIFY_LIMIT  = 10;
	public const MOBILE_RATE_WINDOW        = 600;

	public const EMAIL_VERIFY_TTL          = 1800;
	public const EMAIL_MAX_ATTEMPTS        = 5;
	public const EMAIL_COOLDOWN_SECONDS    = 60;
	public const EMAIL_USER_SEND_LIMIT     = 5;
	public const EMAIL_USER_VERIFY_LIMIT   = 10;
	public const PASSWORD_FAIL_LIMIT       = 5;

	private const MAX_ACTIVITY_ITEMS      = 25;
	private const MAX_NOTIFICATION_ITEMS  = 40;
	private const MAX_AVATAR_BYTES        = 2097152; // 2 MB.

	private ?OtpManager $otp_manager;

	public function __construct( ?OtpManager $otp_manager = null ) {
		$this->otp_manager = $otp_manager;
	}

	public static function get_mobile_change_purpose( int $user_id ): string {
		return 'change_mobile_' . $user_id;
	}

	public static function get_password_setup_purpose( int $user_id ): string {
		return 'password_setup_' . $user_id;
	}

	public static function get_email_stepup_purpose( int $user_id ): string {
		return 'email_change_' . $user_id;
	}

	public static function get_delete_stepup_purpose( int $user_id ): string {
		return 'account_delete_' . $user_id;
	}

	/**
	 * Determine whether changing mobile requires step-up password confirmation.
	 */
	public function requires_mobile_change_step_up( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		$initialized = $this->get_user_meta_str( $user_id, self::META_PASSWORD_INITIALIZED );
		if ( '1' === $initialized || 'yes' === strtolower( $initialized ) ) {
			return true;
		}

		return $this->is_privileged_user( $user_id );
	}

	/**
	 * Determine whether the user already has a user-chosen/active password
	 * and must therefore prove possession of `current_password` (fail-closed).
	 */
	public function is_password_initialized( int $user_id, ?object $user = null ): bool {
		if ( $user_id <= 0 ) {
			return true;
		}

		if ( $this->is_privileged_user( $user_id ) ) {
			return true;
		}

		$initialized = $this->get_user_meta_str( $user_id, self::META_PASSWORD_INITIALIZED );
		if ( '1' === $initialized || 'yes' === strtolower( $initialized ) ) {
			return true;
		}

		if ( '0' === $initialized ) {
			return false;
		}

		$user_obj   = $user ?? ( function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null );
		$login      = is_object( $user_obj ) && isset( $user_obj->user_login ) ? (string) $user_obj->user_login : '';
		$email      = is_object( $user_obj ) && isset( $user_obj->user_email ) ? trim( (string) $user_obj->user_email ) : '';
		$has_mobile = '' !== $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );

		// Legacy pre-A3 pure OTP-provisioned account with no email or user-chosen password.
		if ( $has_mobile && '' === $email && 1 === preg_match( '/^neora_[0-9a-f]{12}$/', $login ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Whether the user is eligible for SMS-OTP-verified initial password setup.
	 */
	public function requires_password_setup_otp( int $user_id, ?object $user = null ): bool {
		return ! $this->is_password_initialized( $user_id, $user )
			&& '' !== $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );
	}

	/**
	 * Build normalized profile payload for a WordPress user.
	 *
	 * @param array<string, mixed> $overrides Optional freshly updated fields.
	 * @return array<string, mixed>
	 */
	public function get_profile( int $user_id, object $user, array $overrides = [] ): array {
		$first_name   = isset( $overrides['first_name'] )
			? (string) $overrides['first_name']
			: (string) ( $this->get_user_meta_str( $user_id, 'first_name' ) ?: ( $user->first_name ?? '' ) );
		$last_name    = isset( $overrides['last_name'] )
			? (string) $overrides['last_name']
			: (string) ( $this->get_user_meta_str( $user_id, 'last_name' ) ?: ( $user->last_name ?? '' ) );
		$display_name = isset( $overrides['display_name'] )
			? (string) $overrides['display_name']
			: (string) ( $user->display_name ?? trim( $first_name . ' ' . $last_name ) );
		if ( '' === $display_name ) {
			$display_name = (string) ( $user->user_login ?? __( 'Member', 'neora-core' ) );
		}

		$user_email = isset( $overrides['user_email'] )
			? (string) $overrides['user_email']
			: (string) ( $user->user_email ?? '' );

		$mobile_e164  = $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );
		$mobile_local = $this->get_user_meta_str( $user_id, self::META_MOBILE_LOCAL );
		if ( '' === $mobile_local && '' !== $mobile_e164 ) {
			if ( function_exists( 'neora_get_user_mobile' ) ) {
				$mobile_local = neora_get_user_mobile( $user_id, 'local' );
			}
			if ( '' === $mobile_local ) {
				$mobile_local = PhoneNumber::to_iran_local( $mobile_e164 ) ?? $mobile_e164;
			}
		}
		$country = $this->get_user_meta_str( $user_id, self::META_MOBILE_COUNTRY );
		if ( '' === $country ) {
			$country = '' !== $mobile_e164
				? ( PhoneNumber::detect_country( $mobile_e164 ) ?? PhoneNumber::get_default_country() )
				: PhoneNumber::get_default_country();
		}

		$avatar_url    = $this->get_avatar_url( $user_id, $user_email );
		$roles         = isset( $user->roles ) && is_array( $user->roles ) ? array_values( $user->roles ) : [];
		$pending       = $this->get_pending_email( $user_id );
		$pending_email = $pending ? (string) $pending['email'] : '';

		return [
			'id'              => $user_id,
			'user_login'      => (string) ( $user->user_login ?? '' ),
			'first_name'      => $first_name,
			'last_name'       => $last_name,
			'display_name'    => $display_name,
			'user_email'      => $user_email,
			'email'           => $user_email,
			'pending_email'   => $pending_email,
			'email_verified'  => '' !== $user_email && false !== filter_var( $user_email, FILTER_VALIDATE_EMAIL ),
			'mobile_e164'     => $mobile_e164,
			'mobile_local'    => $mobile_local,
			'mobile_country'  => $country,
			'mobile_verified' => '' !== $mobile_e164,
			'avatar_url'      => $avatar_url,
			'registered_at'   => (string) ( $user->user_registered ?? '' ),
			'roles'           => $roles,
		];
	}

	public function get_avatar_url( int $user_id, string $user_email = '' ): string {
		$attachment_id = (int) ( function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::META_AVATAR_ID, true ) : 0 );
		if ( $attachment_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
			$img = self::sanitize_http_url( wp_get_attachment_image_url( $attachment_id, 'thumbnail' ) );
			if ( '' !== $img ) {
				return $img;
			}
		}

		$custom_url = self::sanitize_http_url( $this->get_user_meta_str( $user_id, self::META_AVATAR_URL ) );
		if ( '' !== $custom_url ) {
			return $custom_url;
		}

		if ( '' !== $user_email && function_exists( 'get_avatar_url' ) ) {
			$gravatar = self::sanitize_http_url( get_avatar_url( $user_id, [ 'size' => 128 ] ) );
			if ( '' !== $gravatar ) {
				return $gravatar;
			}
		}

		return '';
	}

	public function has_custom_avatar( int $user_id ): bool {
		if ( $user_id <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return false;
		}
		if ( '' !== self::sanitize_http_url( $this->get_user_meta_str( $user_id, self::META_AVATAR_URL ) ) ) {
			return true;
		}
		return (int) get_user_meta( $user_id, self::META_AVATAR_ID, true ) > 0;
	}

	/**
	 * Upload and attach a validated avatar image for the user.
	 *
	 * @param array<string, mixed> $file Uploaded `$_FILES['avatar']` payload.
	 * @return array{avatar_id: int, avatar_url: string}|WP_Error
	 */
	public function update_avatar( int $user_id, array $file ): array|WP_Error {
		if ( $user_id <= 0 ) {
			return new WP_Error(
				'neora_avatar_unauthorized',
				__( 'You must be signed in to update your profile picture.', 'neora-core' ),
				[ 'status' => 401 ]
			);
		}

		$err_code = isset( $file['error'] ) ? (int) $file['error'] : ( empty( $file ) ? UPLOAD_ERR_NO_FILE : UPLOAD_ERR_OK );
		if ( UPLOAD_ERR_INI_SIZE === $err_code || UPLOAD_ERR_FORM_SIZE === $err_code ) {
			return new WP_Error(
				'neora_avatar_too_large',
				__( 'Profile image must be 2 MB or smaller.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		if ( empty( $file ) || empty( $file['name'] ) || UPLOAD_ERR_OK !== $err_code ) {
			return new WP_Error(
				'neora_avatar_missing',
				__( 'Please choose a valid image file.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		if ( $size <= 0 || $size > self::MAX_AVATAR_BYTES ) {
			return new WP_Error(
				'neora_avatar_too_large',
				__( 'Profile image must be 2 MB or smaller.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		// Ensure WordPress admin upload & media helpers are loaded inside REST API requests.
		if ( defined( 'ABSPATH' ) ) {
			$admin_inc = rtrim( (string) ABSPATH, '/\\' ) . '/wp-admin/includes/';
			if ( ! function_exists( 'wp_handle_upload' ) && is_file( $admin_inc . 'file.php' ) ) {
				require_once $admin_inc . 'file.php';
			}
			if ( ! function_exists( 'wp_generate_attachment_metadata' ) && is_file( $admin_inc . 'image.php' ) ) {
				require_once $admin_inc . 'image.php';
			}
			if ( ! function_exists( 'media_handle_upload' ) && is_file( $admin_inc . 'media.php' ) ) {
				require_once $admin_inc . 'media.php';
			}
		}

		$allowed_mimes = [
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
		];

		$filename = self::sanitize_text( $file['name'] );
		$tmp_name = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';

		if ( function_exists( 'wp_check_filetype_and_ext' ) && '' !== $tmp_name && is_file( $tmp_name ) ) {
			$checked = wp_check_filetype_and_ext( $tmp_name, $filename, $allowed_mimes );
			if ( empty( $checked['ext'] ) || empty( $checked['type'] ) ) {
				return new WP_Error(
					'neora_avatar_invalid_type',
					__( 'Only JPG, PNG, and WebP images are allowed.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}
		} else {
			$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
			if ( ! in_array( $ext, [ 'jpg', 'jpeg', 'jpe', 'png', 'webp' ], true ) ) {
				return new WP_Error(
					'neora_avatar_invalid_type',
					__( 'Only JPG, PNG, and WebP images are allowed.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}
		}

		if ( '' !== $tmp_name && is_file( $tmp_name ) ) {
			$image_info = function_exists( 'getimagesize' ) ? @getimagesize( $tmp_name ) : false;
			$allowed_types = array_filter(
				[
					defined( 'IMAGETYPE_JPEG' ) ? IMAGETYPE_JPEG : null,
					defined( 'IMAGETYPE_PNG' ) ? IMAGETYPE_PNG : null,
					defined( 'IMAGETYPE_WEBP' ) ? IMAGETYPE_WEBP : null,
				],
				static fn( mixed $t ): bool => is_int( $t )
			);
			$width  = is_array( $image_info ) ? (int) ( $image_info[0] ?? 0 ) : 0;
			$height = is_array( $image_info ) ? (int) ( $image_info[1] ?? 0 ) : 0;
			$itype  = is_array( $image_info ) ? (int) ( $image_info[2] ?? 0 ) : 0;

			if (
				! is_array( $image_info )
				|| $width <= 0
				|| $height <= 0
				|| $width > 8192
				|| $height > 8192
				|| ! in_array( $itype, $allowed_types, true )
			) {
				return new WP_Error(
					'neora_avatar_invalid_type',
					__( 'Only JPG, PNG, and WebP images are allowed.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}
		}

		$prev_avatar_id = function_exists( 'get_user_meta' ) ? (int) get_user_meta( $user_id, self::META_AVATAR_ID, true ) : 0;
		$avatar_id      = 0;
		$avatar_url     = '';

		if ( function_exists( 'wp_handle_upload' ) && '' !== $tmp_name && is_file( $tmp_name ) ) {
			$upload = wp_handle_upload(
				$file,
				[
					'test_form' => false,
					'mimes'     => $allowed_mimes,
				]
			);

			if ( is_array( $upload ) && ! empty( $upload['error'] ) ) {
				return new WP_Error( 'neora_avatar_upload_failed', (string) $upload['error'], [ 'status' => 400 ] );
			}

			$avatar_url = is_array( $upload ) ? self::sanitize_http_url( $upload['url'] ?? '' ) : '';
			if ( '' === $avatar_url ) {
				if ( is_array( $upload ) && ! empty( $upload['file'] ) && is_string( $upload['file'] ) ) {
					self::delete_local_file( $upload['file'] );
				}
				return new WP_Error(
					'neora_avatar_upload_failed',
					__( 'Failed to save uploaded profile image.', 'neora-core' ),
					[ 'status' => 500 ]
				);
			}

			if ( function_exists( 'wp_insert_attachment' ) && ! empty( $upload['file'] ) ) {
				$safe_title = function_exists( 'sanitize_file_name' )
					? sanitize_file_name( $filename )
					: (string) ( preg_replace( '/[^A-Za-z0-9._-]/', '-', $filename ) ?? 'avatar' );

				$attach_id = wp_insert_attachment(
					[
						'post_mime_type' => (string) ( $upload['type'] ?? 'image/jpeg' ),
						'post_title'     => $safe_title,
						'post_content'   => '',
						'post_status'    => 'inherit',
						'post_author'    => $user_id,
					],
					(string) $upload['file']
				);

				if ( is_wp_error( $attach_id ) || ! is_numeric( $attach_id ) || (int) $attach_id <= 0 ) {
					self::delete_local_file( (string) $upload['file'] );
					return new WP_Error(
						'neora_avatar_upload_failed',
						__( 'Failed to save uploaded profile image.', 'neora-core' ),
						[ 'status' => 500 ]
					);
				}

				$avatar_id = (int) $attach_id;
				if ( function_exists( 'wp_generate_attachment_metadata' ) && function_exists( 'wp_update_attachment_metadata' ) ) {
					$meta = wp_generate_attachment_metadata( $avatar_id, (string) $upload['file'] );
					if ( is_array( $meta ) && ! empty( $meta ) ) {
						wp_update_attachment_metadata( $avatar_id, $meta );
					}
				}
			}
		} else {
			return new WP_Error(
				'neora_avatar_upload_unavailable',
				__( 'File upload handler is unavailable.', 'neora-core' ),
				[ 'status' => 500 ]
			);
		}

		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, self::META_AVATAR_ID, $avatar_id );
			update_user_meta( $user_id, self::META_AVATAR_URL, $avatar_url );
		}

		if ( $prev_avatar_id > 0 && $prev_avatar_id !== $avatar_id ) {
			$this->delete_owned_avatar_attachment( $user_id, $prev_avatar_id );
		}

		$this->record_activity( $user_id, 'avatar_updated', __( 'Updated profile picture', 'neora-core' ) );

		return [
			'avatar_id'  => $avatar_id,
			'avatar_url' => $avatar_url,
		];
	}

	/**
	 * Remove custom profile picture and revert to default avatar/monogram.
	 *
	 * @return array{avatar_url: string}
	 */
	public function remove_avatar( int $user_id, object $user ): array {
		$prev_avatar_id = function_exists( 'get_user_meta' ) ? (int) get_user_meta( $user_id, self::META_AVATAR_ID, true ) : 0;

		if ( function_exists( 'delete_user_meta' ) ) {
			delete_user_meta( $user_id, self::META_AVATAR_ID );
			delete_user_meta( $user_id, self::META_AVATAR_URL );
		} elseif ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, self::META_AVATAR_ID, 0 );
			update_user_meta( $user_id, self::META_AVATAR_URL, '' );
		}

		if ( $prev_avatar_id > 0 ) {
			$this->delete_owned_avatar_attachment( $user_id, $prev_avatar_id );
		}

		$this->record_activity( $user_id, 'avatar_removed', __( 'Removed profile picture', 'neora-core' ) );

		$email = isset( $user->user_email ) ? (string) $user->user_email : '';
		return [
			'avatar_url' => $this->get_avatar_url( $user_id, $email ),
		];
	}

	private function delete_owned_avatar_attachment( int $user_id, int $attachment_id ): void {
		if ( $user_id <= 0 || $attachment_id <= 0 || ! function_exists( 'get_post' ) || ! function_exists( 'wp_delete_attachment' ) ) {
			return;
		}

		$post = get_post( $attachment_id );
		if (
			is_object( $post )
			&& 'attachment' === (string) ( $post->post_type ?? '' )
			&& (int) ( $post->post_author ?? 0 ) === $user_id
		) {
			wp_delete_attachment( $attachment_id, true );
		}
	}

	private static function delete_local_file( string $path ): void {
		if ( '' === $path || ! is_file( $path ) ) {
			return;
		}

		if ( function_exists( 'wp_delete_file' ) ) {
			wp_delete_file( $path );
		} else {
			@unlink( $path );
		}
	}

	private static function sanitize_http_url( mixed $url ): string {
		if ( ! is_scalar( $url ) ) {
			return '';
		}

		$raw = trim( (string) $url );
		if ( '' === $raw || 1 !== preg_match( '#^https?://#i', $raw ) ) {
			return '';
		}

		$cleaned = function_exists( 'esc_url_raw' ) ? esc_url_raw( $raw, [ 'http', 'https' ] ) : $raw;
		if ( '' === $cleaned || 1 !== preg_match( '#^https?://#i', $cleaned ) ) {
			return '';
		}

		return false !== filter_var( $cleaned, FILTER_VALIDATE_URL ) ? $cleaned : '';
	}

	/**
	 * Send an OTP verification code to a new mobile number (scoped to `$user_id`).
	 *
	 * @param array{
	 *     auth_compat?: bool,
	 *     current_password?: string,
	 * } $options Compatibility & step-up arguments.
	 * @return array<string, mixed>|WP_Error
	 */
	public function send_mobile_change_otp( int $user_id, string $raw_mobile, string $country = '', array $options = [] ): array|WP_Error {
		$auth_compat = ! empty( $options['auth_compat'] );
		$country     = '' !== trim( $country ) ? strtoupper( trim( $country ) ) : PhoneNumber::get_default_country();
		$e164        = PhoneNumber::normalize_e164( $raw_mobile, $country );

		if ( null === $e164 ) {
			return new WP_Error(
				$auth_compat ? 'neora_otp_invalid_mobile' : 'neora_mobile_invalid',
				$auth_compat
					? __( 'The provided mobile number is invalid.', 'neora-core' )
					: __( 'Please enter a valid mobile number.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$local        = PhoneNumber::to_iran_local( $e164 ) ?? $e164;
		$current_raw  = $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );
		$current_e164 = '' !== $current_raw ? ( PhoneNumber::normalize_e164( $current_raw ) ?? $current_raw ) : '';
		if ( '' !== $current_e164 && $current_e164 === $e164 ) {
			return new WP_Error(
				$auth_compat ? 'neora_auth_same_mobile' : 'neora_mobile_unchanged',
				$auth_compat
					? __( 'This mobile number is already linked to your account.', 'neora-core' )
					: __( 'This mobile number is already verified on your account.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$step_up = $this->verify_mobile_change_step_up( $user_id, (string) ( $options['current_password'] ?? '' ) );
		if ( is_wp_error( $step_up ) ) {
			return $step_up;
		}

		if ( $this->mobile_belongs_to_another_user( $user_id, $e164 ) ) {
			return new WP_Error(
				$auth_compat ? 'neora_auth_mobile_in_use' : 'neora_mobile_in_use',
				$auth_compat
					? __( 'This mobile number is already registered to another account.', 'neora-core' )
					: __( 'This mobile number is already linked to another account.', 'neora-core' ),
				[ 'status' => 409 ]
			);
		}

		$client_ip = self::resolve_rate_limit_ip();
		$ip_check  = $this->check_rate_limit(
			$client_ip,
			'change_send',
			'ip',
			self::MOBILE_IP_SEND_LIMIT,
			'neora_auth_ip_rate_limit_max',
			__( 'Too many requests from your IP address. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$user_scope_id = (string) $user_id;
		$user_check    = $this->check_rate_limit(
			$user_scope_id,
			'change_send',
			'user',
			self::MOBILE_USER_SEND_LIMIT,
			'neora_account_mobile_user_send_limit',
			__( 'Too many mobile verification requests for your account. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $user_check ) ) {
			return $user_check;
		}

		$this->increment_rate_limit( $client_ip, 'change_send', 'ip' );
		$this->increment_rate_limit( $user_scope_id, 'change_send', 'user' );

		$result = $this->get_otp_manager()->request_otp(
			$e164,
			self::get_mobile_change_purpose( $user_id ),
			$country
		);

		if ( is_wp_error( $result ) ) {
			$code = $result->get_error_code();
			$data = $result->get_error_data();
			$meta = is_array( $data ) ? $data : [];

			if ( in_array( $code, [ 'neora_otp_cooldown', 'neora_otp_rate_limited', 'neora_otp_invalid_mobile', 'neora_sms_invalid_mobile' ], true ) ) {
				$meta['status'] = in_array( $code, [ 'neora_otp_cooldown', 'neora_otp_rate_limited' ], true ) ? 429 : 400;
				return new WP_Error( $code, $result->get_error_message(), $meta );
			}

			if ( function_exists( 'do_action' ) ) {
				do_action( 'neora_auth_otp_send_failed', $e164, $result );
			}

			if ( $auth_compat ) {
				$status = in_array( $code, [ 'neora_sms_http_error', 'neora_sms_gateway_http_status', 'neora_sms_gateway_rejected' ], true )
					? 502
					: 500;

				return new WP_Error(
					'neora_otp_delivery_failed',
					__( 'Unable to send verification code at the moment. Please try again later.', 'neora-core' ),
					[ 'status' => $status ]
				);
			}

			return $result;
		}

		return [
			'message'          => __( 'A verification code has been sent to your new mobile number.', 'neora-core' ),
			'e164'             => $e164,
			'local'            => $local,
			'cooldown'         => OtpManager::COOLDOWN_SECONDS,
			'cooldown_seconds' => OtpManager::COOLDOWN_SECONDS,
			'expires_in'       => OtpManager::EXPIRATION_SECONDS,
		];
	}

	/**
	 * Verify user-scoped OTP code and atomically bind the new verified mobile number.
	 *
	 * @param array{
	 *     auth_compat?: bool,
	 *     sync_extended_meta?: bool,
	 *     current_password?: string,
	 * } $options Compatibility, meta-sync, & step-up arguments.
	 * @return array<string, mixed>|WP_Error
	 */
	public function verify_mobile_change_otp( int $user_id, string $raw_mobile, string $code, string $country = '', array $options = [] ): array|WP_Error {
		$auth_compat   = ! empty( $options['auth_compat'] );
		$sync_extended = array_key_exists( 'sync_extended_meta', $options ) ? (bool) $options['sync_extended_meta'] : true;
		$country       = '' !== trim( $country ) ? strtoupper( trim( $country ) ) : PhoneNumber::get_default_country();
		$e164          = PhoneNumber::normalize_e164( $raw_mobile, $country );

		if ( null === $e164 ) {
			return new WP_Error(
				$auth_compat ? 'neora_otp_invalid_mobile' : 'neora_mobile_invalid',
				$auth_compat
					? __( 'The provided mobile number is invalid.', 'neora-core' )
					: __( 'Please enter a valid mobile number.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$step_up = $this->verify_mobile_change_step_up( $user_id, (string) ( $options['current_password'] ?? '' ) );
		if ( is_wp_error( $step_up ) ) {
			return $step_up;
		}

		$client_ip = self::resolve_rate_limit_ip();
		$ip_check  = $this->check_rate_limit(
			$client_ip,
			'change_verify',
			'ip',
			self::MOBILE_IP_VERIFY_LIMIT,
			'neora_auth_verify_ip_rate_limit_max',
			__( 'Too many requests from your IP address. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$user_scope_id = (string) $user_id;
		$user_check    = $this->check_rate_limit(
			$user_scope_id,
			'change_verify',
			'user',
			self::MOBILE_USER_VERIFY_LIMIT,
			'neora_account_mobile_user_verify_limit',
			__( 'Too many mobile verification requests for your account. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $user_check ) ) {
			return $user_check;
		}

		$verified = $this->get_otp_manager()->verify_otp(
			$e164,
			$code,
			self::get_mobile_change_purpose( $user_id ),
			$country
		);
		if ( is_wp_error( $verified ) ) {
			$this->increment_rate_limit( $client_ip, 'change_verify', 'ip' );
			$this->increment_rate_limit( $user_scope_id, 'change_verify', 'user' );

			$err_code = $verified->get_error_code();
			$data     = $verified->get_error_data();
			$meta     = is_array( $data ) ? $data : [];
			$meta['status'] = in_array( $err_code, [ 'neora_otp_max_attempts', 'neora_otp_busy' ], true ) ? 429 : 400;

			return new WP_Error( $err_code, $verified->get_error_message(), $meta );
		}

		$user_lock_key  = 'neora_lock_otp_user_' . md5( $e164 );
		$user_lock_mode = self::acquire_atomic_lock( $user_lock_key, 10 );
		if ( false === $user_lock_mode ) {
			return new WP_Error(
				$auth_compat ? 'neora_auth_busy' : 'neora_mobile_busy',
				__( 'Please wait a moment and try your verification again.', 'neora-core' ),
				[ 'status' => 503 ]
			);
		}

		$local            = PhoneNumber::to_iran_local( $e164 ) ?? $e164;
		$detected_country = PhoneNumber::detect_country( $e164 ) ?? $country;
		$old_mobile       = '';

		try {
			if ( $this->mobile_belongs_to_another_user( $user_id, $e164 ) ) {
				return new WP_Error(
					$auth_compat ? 'neora_auth_mobile_in_use' : 'neora_mobile_in_use',
					$auth_compat
						? __( 'This mobile number is already registered to another account.', 'neora-core' )
						: __( 'This mobile number is already linked to another account.', 'neora-core' ),
					[ 'status' => 409 ]
				);
			}

			$old_mobile = $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );

			if ( function_exists( 'update_user_meta' ) ) {
				update_user_meta( $user_id, self::META_MOBILE_E164, $e164 );

				if ( $sync_extended ) {
					update_user_meta( $user_id, self::META_MOBILE_LOCAL, $local );
					update_user_meta( $user_id, self::META_MOBILE_COUNTRY, $detected_country );

					$billing_phone = $this->get_user_meta_str( $user_id, 'billing_phone' );
					if ( '' !== $billing_phone || class_exists( 'WooCommerce' ) ) {
						update_user_meta( $user_id, 'billing_phone', $local );
					}
				}
			}
		} finally {
			self::release_atomic_lock( $user_lock_key, $user_lock_mode );
		}

		if ( $sync_extended ) {
			$this->record_activity( $user_id, 'mobile_changed', __( 'Verified and updated mobile number', 'neora-core' ) );
			$this->add_notification(
				$user_id,
				__( 'Mobile number updated', 'neora-core' ),
				sprintf(
					/* translators: %s: masked or local phone number */
					__( 'Your verified mobile number has been updated to %s.', 'neora-core' ),
					$local
				),
				'security'
			);
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_auth_mobile_changed', $user_id, $e164, $old_mobile );
		}

		return [
			'message'        => __( 'Mobile number verified and updated successfully.', 'neora-core' ),
			'mobile_e164'    => $e164,
			'mobile_local'   => $local,
			'mobile_country' => $detected_country,
		];
	}

	/**
	 * Send an SMS OTP to verify initial password setup for uninitialized OTP-only accounts.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function send_password_setup_otp( int $user_id, ?object $user = null ): array|WP_Error {
		if ( $this->is_password_initialized( $user_id, $user ) ) {
			return new WP_Error(
				'neora_password_already_set',
				__( 'Your account already has a password. Use your current password to change it.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$mobile_e164 = $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );
		if ( '' === $mobile_e164 ) {
			return new WP_Error(
				'neora_mobile_required',
				__( 'A verified mobile number is required to set up an initial password.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$client_ip = self::resolve_rate_limit_ip();
		$ip_check  = $this->check_rate_limit(
			$client_ip,
			'pw_setup_send',
			'ip',
			self::MOBILE_IP_SEND_LIMIT,
			'neora_auth_ip_rate_limit_max',
			__( 'Too many requests from your IP address. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$user_scope_id = (string) $user_id;
		$user_check    = $this->check_rate_limit(
			$user_scope_id,
			'pw_setup_send',
			'user',
			self::MOBILE_USER_SEND_LIMIT,
			'neora_account_password_otp_limit',
			__( 'Too many verification requests for your account. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $user_check ) ) {
			return $user_check;
		}

		$this->increment_rate_limit( $client_ip, 'pw_setup_send', 'ip' );
		$this->increment_rate_limit( $user_scope_id, 'pw_setup_send', 'user' );

		$result = $this->get_otp_manager()->request_otp(
			$mobile_e164,
			self::get_password_setup_purpose( $user_id ),
			PhoneNumber::detect_country( $mobile_e164 ) ?? PhoneNumber::get_default_country()
		);
		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array_merge(
					is_array( $result->get_error_data() ) ? $result->get_error_data() : [],
					[ 'status' => 'neora_otp_cooldown' === $result->get_error_code() || 'neora_otp_rate_limited' === $result->get_error_code() ? 429 : 500 ]
				)
			);
		}

		return [
			'message'       => __( 'A verification code has been sent to your registered mobile number.', 'neora-core' ),
			'cooldown'      => (int) ( $result['cooldown'] ?? OtpManager::COOLDOWN_SECONDS ),
			'mobile_masked' => PhoneNumber::mask( $mobile_e164 ),
		];
	}

	/**
	 * Change or initialize password securely.
	 *
	 * @param array{otp_code?: string} $options Optional OTP verification code for initial password setup.
	 */
	public function change_password( int $user_id, object $user, string $current_password, string $new_password, string $confirm_password, array $options = [] ): bool|WP_Error {
		$pw_len = function_exists( 'mb_strlen' ) ? mb_strlen( $new_password, 'UTF-8' ) : strlen( $new_password );
		if ( $pw_len < 8 ) {
			return new WP_Error(
				'neora_password_too_short',
				__( 'New password must be at least 8 characters long.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		if ( $pw_len > 128 ) {
			return new WP_Error(
				'neora_password_too_long',
				__( 'New password must not exceed 128 characters.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		if ( ! hash_equals( $new_password, $confirm_password ) ) {
			return new WP_Error(
				'neora_password_mismatch',
				__( 'New password and confirmation do not match.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$client_ip     = self::resolve_rate_limit_ip();
		$user_scope_id = (string) $user_id;

		$ip_check = $this->check_rate_limit(
			$client_ip,
			'pw_change',
			'ip',
			self::MOBILE_IP_VERIFY_LIMIT,
			'neora_auth_verify_ip_rate_limit_max',
			__( 'Too many password verification attempts. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$user_check = $this->check_rate_limit(
			$user_scope_id,
			'pw_change',
			'user',
			self::PASSWORD_FAIL_LIMIT,
			'neora_account_password_fail_limit',
			__( 'Too many password verification attempts. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $user_check ) ) {
			return $user_check;
		}

		$initialized  = $this->is_password_initialized( $user_id, $user );
		$current_hash = isset( $user->user_pass ) ? (string) $user->user_pass : '';

		if ( $initialized ) {
			if ( '' === $current_password ) {
				return new WP_Error(
					'neora_password_required',
					__( 'Please enter your current password.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}

			if (
				'' === $current_hash
				|| ! function_exists( 'wp_check_password' )
				|| ! wp_check_password( $current_password, $current_hash, $user_id )
			) {
				$this->increment_rate_limit( $client_ip, 'pw_change', 'ip' );
				$this->increment_rate_limit( $user_scope_id, 'pw_change', 'user' );
				return new WP_Error(
					'neora_password_incorrect',
					__( 'Current password is incorrect.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}
		} elseif ( '' !== $current_password ) {
			if (
				'' === $current_hash
				|| ! function_exists( 'wp_check_password' )
				|| ! wp_check_password( $current_password, $current_hash, $user_id )
			) {
				$this->increment_rate_limit( $client_ip, 'pw_change', 'ip' );
				$this->increment_rate_limit( $user_scope_id, 'pw_change', 'user' );
				return new WP_Error(
					'neora_password_incorrect',
					__( 'Current password is incorrect.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}
		} else {
			$mobile_e164 = $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );
			if ( '' === $mobile_e164 ) {
				return new WP_Error(
					'neora_password_required',
					__( 'Please enter your current password.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}

			$otp_code = self::normalize_digits( self::sanitize_text( $options['otp_code'] ?? '' ) );
			if ( '' === $otp_code ) {
				return new WP_Error(
					'neora_step_up_required',
					__( 'Please verify the SMS code sent to your mobile number to set your initial password.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}

			$verified = $this->get_otp_manager()->verify_otp(
				$mobile_e164,
				$otp_code,
				self::get_password_setup_purpose( $user_id ),
				PhoneNumber::detect_country( $mobile_e164 ) ?? PhoneNumber::get_default_country()
			);
			if ( is_wp_error( $verified ) ) {
				$this->increment_rate_limit( $client_ip, 'pw_change', 'ip' );
				$this->increment_rate_limit( $user_scope_id, 'pw_change', 'user' );

				$err_code       = $verified->get_error_code();
				$data           = $verified->get_error_data();
				$meta           = is_array( $data ) ? $data : [];
				$meta['status'] = in_array( $err_code, [ 'neora_otp_max_attempts', 'neora_otp_busy' ], true ) ? 429 : 400;

				return new WP_Error( $err_code, $verified->get_error_message(), $meta );
			}
		}

		if ( function_exists( 'wp_set_password' ) ) {
			wp_set_password( $new_password, $user_id );
		}

		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, self::META_PASSWORD_INITIALIZED, '1' );
		}

		if ( class_exists( 'WP_Session_Tokens' ) ) {
			$manager = WP_Session_Tokens::get_instance( $user_id );
			// Destroy ALL pre-change sessions (including current) before minting a fresh auth cookie.
			$manager->destroy_all();
		}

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

		if ( function_exists( 'wp_set_auth_cookie' ) ) {
			wp_set_auth_cookie( $user_id, true );
		}

		if ( null !== $cookie_sync && function_exists( 'remove_action' ) ) {
			remove_action( 'set_logged_in_cookie', $cookie_sync, 10 );
		}

		$this->record_activity(
			$user_id,
			'password_changed',
			$initialized
				? __( 'Password updated', 'neora-core' )
				: __( 'Initial password set', 'neora-core' )
		);
		$this->add_notification(
			$user_id,
			__( 'Password updated', 'neora-core' ),
			__( 'Your account password was changed successfully.', 'neora-core' ),
			'security'
		);

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_account_password_changed', $user_id, ! $initialized );
		}

		return true;
	}

	/**
	 * Send an SMS OTP step-up code for an uninitialized OTP-only account requesting an email change.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function send_email_step_up_otp( int $user_id, ?object $user = null ): array|WP_Error {
		if ( $this->is_password_initialized( $user_id, $user ) ) {
			return new WP_Error(
				'neora_password_required',
				__( 'Please enter your current password to verify your identity before changing your email address.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$mobile_e164 = $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );
		if ( '' === $mobile_e164 ) {
			return new WP_Error(
				'neora_mobile_required',
				__( 'A verified mobile number is required to verify your identity.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$client_ip = self::resolve_rate_limit_ip();
		$ip_check  = $this->check_rate_limit(
			$client_ip,
			'email_stepup_send',
			'ip',
			self::MOBILE_IP_SEND_LIMIT,
			'neora_auth_ip_rate_limit_max',
			__( 'Too many requests from your IP address. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$user_scope_id = (string) $user_id;
		$user_check    = $this->check_rate_limit(
			$user_scope_id,
			'email_stepup_send',
			'user',
			self::MOBILE_USER_SEND_LIMIT,
			'neora_account_email_otp_limit',
			__( 'Too many verification requests for your account. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $user_check ) ) {
			return $user_check;
		}

		$this->increment_rate_limit( $client_ip, 'email_stepup_send', 'ip' );
		$this->increment_rate_limit( $user_scope_id, 'email_stepup_send', 'user' );

		$result = $this->get_otp_manager()->request_otp(
			$mobile_e164,
			self::get_email_stepup_purpose( $user_id ),
			PhoneNumber::detect_country( $mobile_e164 ) ?? PhoneNumber::get_default_country()
		);
		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array_merge(
					is_array( $result->get_error_data() ) ? $result->get_error_data() : [],
					[ 'status' => 'neora_otp_cooldown' === $result->get_error_code() || 'neora_otp_rate_limited' === $result->get_error_code() ? 429 : 500 ]
				)
			);
		}

		return [
			'message'       => __( 'A verification code has been sent to your registered mobile number.', 'neora-core' ),
			'cooldown'      => (int) ( $result['cooldown'] ?? OtpManager::COOLDOWN_SECONDS ),
			'mobile_masked' => PhoneNumber::mask( $mobile_e164 ),
		];
	}

	/**
	 * Read valid non-expired pending email record (without mutating state).
	 *
	 * @return array{email: string, code_hash: string, expires_at: int, requested_at: int, attempts: int}|null
	 */
	public function get_pending_email( int $user_id ): ?array {
		if ( $user_id <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return null;
		}

		$raw = get_user_meta( $user_id, self::META_PENDING_EMAIL, true );
		if ( ! is_array( $raw ) || empty( $raw['email'] ) || empty( $raw['code_hash'] ) ) {
			return null;
		}

		$expires_at = isset( $raw['expires_at'] ) ? (int) $raw['expires_at'] : 0;
		if ( $expires_at <= 0 || time() > $expires_at ) {
			return null;
		}

		return [
			'email'        => (string) $raw['email'],
			'code_hash'    => (string) $raw['code_hash'],
			'expires_at'   => $expires_at,
			'requested_at' => (int) ( $raw['requested_at'] ?? 0 ),
			'attempts'     => (int) ( $raw['attempts'] ?? 0 ),
		];
	}

	/**
	 * Initiate a pending email change after re-authentication and uniqueness checks.
	 *
	 * Never updates `user_email` directly; stores a hashed 6-digit code in
	 * `_neora_pending_email` and sends the code to the candidate address via `wp_mail`.
	 *
	 * @param array{current_password?: string, otp_code?: string} $options
	 * @return array<string, mixed>|WP_Error
	 */
	public function request_email_change( int $user_id, object $user, string $raw_email, array $options = [] ): array|WP_Error {
		$trimmed       = trim( $raw_email );
		$cleaned_email = function_exists( 'sanitize_email' ) ? (string) sanitize_email( $trimmed ) : $trimmed;
		$is_valid      = '' !== $cleaned_email
			&& ( function_exists( 'is_email' )
				? (bool) is_email( $cleaned_email )
				: ( false !== filter_var( $cleaned_email, FILTER_VALIDATE_EMAIL ) ) );

		if ( ! $is_valid ) {
			return new WP_Error(
				'neora_account_invalid_email',
				__( 'Please enter a valid email address.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$current_email = isset( $user->user_email ) ? trim( (string) $user->user_email ) : '';
		if ( '' !== $current_email && 0 === strcasecmp( $cleaned_email, $current_email ) ) {
			return [
				'unchanged' => true,
				'email'     => $current_email,
			];
		}

		if ( function_exists( 'email_exists' ) ) {
			$owner_id = email_exists( $cleaned_email );
			if ( is_numeric( $owner_id ) && (int) $owner_id > 0 && (int) $owner_id !== $user_id ) {
				return new WP_Error(
					'neora_account_email_exists',
					__( 'This email address is already linked to another account.', 'neora-core' ),
					[ 'status' => 409 ]
				);
			}
		}

		// Cooldown and rate-limit checks run BEFORE step-up verification so throttling never burns a valid SMS OTP.
		$existing_raw = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::META_PENDING_EMAIL, true ) : null;
		if ( is_array( $existing_raw ) && isset( $existing_raw['requested_at'] ) ) {
			$elapsed = time() - (int) $existing_raw['requested_at'];
			if ( $elapsed >= 0 && $elapsed < self::EMAIL_COOLDOWN_SECONDS ) {
				$wait = self::EMAIL_COOLDOWN_SECONDS - $elapsed;
				return new WP_Error(
					'neora_email_cooldown',
					sprintf(
						/* translators: %d: seconds remaining */
						__( 'Please wait %d seconds before requesting another email verification code.', 'neora-core' ),
						$wait
					),
					[
						'status'      => 429,
						'retry_after' => $wait,
					]
				);
			}
		}

		$client_ip     = self::resolve_rate_limit_ip();
		$user_scope_id = (string) $user_id;

		$ip_check = $this->check_rate_limit(
			$client_ip,
			'email_send',
			'ip',
			self::MOBILE_IP_SEND_LIMIT,
			'neora_auth_ip_rate_limit_max',
			__( 'Too many requests from your IP address. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$user_check = $this->check_rate_limit(
			$user_scope_id,
			'email_send',
			'user',
			self::EMAIL_USER_SEND_LIMIT,
			'neora_account_email_send_limit',
			__( 'Too many email verification requests for your account. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $user_check ) ) {
			return $user_check;
		}

		$step_up = $this->verify_email_change_step_up( $user_id, $user, $options );
		if ( is_wp_error( $step_up ) ) {
			return $step_up;
		}

		$code      = (string) ( function_exists( 'wp_rand' ) ? wp_rand( 100000, 999999 ) : random_int( 100000, 999999 ) );
		$code_hash = self::hash_email_verification_code( $user_id, $cleaned_email, $code );
		$record    = [
			'email'        => $cleaned_email,
			'code_hash'    => $code_hash,
			'expires_at'   => time() + self::EMAIL_VERIFY_TTL,
			'requested_at' => time(),
			'attempts'     => 0,
		];

		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, self::META_PENDING_EMAIL, $record );
		}

		$site_name = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'Neora';
		if ( '' === trim( $site_name ) ) {
			$site_name = 'Neora';
		}

		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] Verify your new email address', 'neora-core' ),
			$site_name
		);
		$body = sprintf(
			/* translators: 1: 6-digit verification code, 2: expiry minutes */
			__( "Your email verification code is: %1\$s\n\nThis code expires in %2\$d minutes. If you did not request this email change, you can ignore this message and review your account security.", 'neora-core' ),
			$code,
			(int) ceil( self::EMAIL_VERIFY_TTL / 60 )
		);

		if ( function_exists( 'wp_mail' ) ) {
			$sent = wp_mail( $cleaned_email, $subject, $body );
			if ( false === $sent ) {
				if ( function_exists( 'delete_user_meta' ) ) {
					delete_user_meta( $user_id, self::META_PENDING_EMAIL );
				}
				return new WP_Error(
					'neora_email_send_failed',
					__( 'Failed to send verification email. Please try again later.', 'neora-core' ),
					[ 'status' => 500 ]
				);
			}
		}

		$this->increment_rate_limit( $client_ip, 'email_send', 'ip' );
		$this->increment_rate_limit( $user_scope_id, 'email_send', 'user' );

		$this->record_activity( $user_id, 'email_verification_sent', __( 'Requested email address change verification', 'neora-core' ) );

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_account_email_verification_requested', $user_id, $cleaned_email );
		}

		return [
			'unchanged'     => false,
			'pending_email' => $cleaned_email,
			'expires_in'    => self::EMAIL_VERIFY_TTL,
			'message'       => __( 'A verification code has been sent to your new email address.', 'neora-core' ),
		];
	}

	/**
	 * Verify the 6-digit email verification code and commit the pending `user_email`.
	 *
	 * @return array{message: string, user_email: string}|WP_Error
	 */
	public function confirm_email_change( int $user_id, object $user, string $raw_code ): array|WP_Error {
		$code = preg_replace( '/\D+/', '', self::normalize_digits( trim( $raw_code ) ) ) ?? '';
		if ( 6 !== strlen( $code ) ) {
			return new WP_Error(
				'neora_email_code_invalid',
				__( 'Please enter the 6-digit email verification code.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$client_ip     = self::resolve_rate_limit_ip();
		$user_scope_id = (string) $user_id;

		$ip_check = $this->check_rate_limit(
			$client_ip,
			'email_verify',
			'ip',
			self::MOBILE_IP_VERIFY_LIMIT,
			'neora_auth_verify_ip_rate_limit_max',
			__( 'Too many requests from your IP address. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$user_check = $this->check_rate_limit(
			$user_scope_id,
			'email_verify',
			'user',
			self::EMAIL_USER_VERIFY_LIMIT,
			'neora_account_email_verify_limit',
			__( 'Too many email verification attempts. Please request a new code.', 'neora-core' )
		);
		if ( is_wp_error( $user_check ) ) {
			return $user_check;
		}

		$raw = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::META_PENDING_EMAIL, true ) : null;
		if ( ! is_array( $raw ) || empty( $raw['email'] ) || empty( $raw['code_hash'] ) ) {
			return new WP_Error(
				'neora_email_pending_not_found',
				__( 'No pending email verification found. Please request a new verification code.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$expires_at = isset( $raw['expires_at'] ) ? (int) $raw['expires_at'] : 0;
		if ( $expires_at <= 0 || time() > $expires_at ) {
			if ( function_exists( 'delete_user_meta' ) ) {
				delete_user_meta( $user_id, self::META_PENDING_EMAIL );
			}
			return new WP_Error(
				'neora_email_token_expired',
				__( 'Your email verification code has expired. Please request a new code.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$attempts = isset( $raw['attempts'] ) ? (int) $raw['attempts'] : 0;
		if ( $attempts >= self::EMAIL_MAX_ATTEMPTS ) {
			if ( function_exists( 'delete_user_meta' ) ) {
				delete_user_meta( $user_id, self::META_PENDING_EMAIL );
			}
			return new WP_Error(
				'neora_email_max_attempts',
				__( 'Maximum email verification attempts exceeded. Please request a new code.', 'neora-core' ),
				[ 'status' => 429 ]
			);
		}

		$pending_email = (string) $raw['email'];
		$expected_hash = self::hash_email_verification_code( $user_id, $pending_email, $code );

		if ( ! hash_equals( (string) $raw['code_hash'], $expected_hash ) ) {
			$this->increment_rate_limit( $client_ip, 'email_verify', 'ip' );
			$this->increment_rate_limit( $user_scope_id, 'email_verify', 'user' );

			++$attempts;
			if ( $attempts >= self::EMAIL_MAX_ATTEMPTS ) {
				if ( function_exists( 'delete_user_meta' ) ) {
					delete_user_meta( $user_id, self::META_PENDING_EMAIL );
				}
				return new WP_Error(
					'neora_email_max_attempts',
					__( 'Maximum email verification attempts exceeded. Please request a new code.', 'neora-core' ),
					[ 'status' => 429 ]
				);
			}

			$raw['attempts'] = $attempts;
			if ( function_exists( 'update_user_meta' ) ) {
				update_user_meta( $user_id, self::META_PENDING_EMAIL, $raw );
			}

			return new WP_Error(
				'neora_email_code_mismatch',
				__( 'The email verification code is incorrect.', 'neora-core' ),
				[
					'status'             => 400,
					'attempts_remaining' => max( 0, self::EMAIL_MAX_ATTEMPTS - $attempts ),
				]
			);
		}

		$lock_key  = 'neora_lock_email_user_' . md5( strtolower( $pending_email ) );
		$lock_mode = self::acquire_atomic_lock( $lock_key, 10 );
		if ( false === $lock_mode ) {
			return new WP_Error(
				'neora_email_busy',
				__( 'Please wait a moment and try confirming your email again.', 'neora-core' ),
				[ 'status' => 503 ]
			);
		}

		$old_email = isset( $user->user_email ) ? (string) $user->user_email : '';

		try {
			if ( function_exists( 'email_exists' ) ) {
				$owner_id = email_exists( $pending_email );
				if ( is_numeric( $owner_id ) && (int) $owner_id > 0 && (int) $owner_id !== $user_id ) {
					if ( function_exists( 'delete_user_meta' ) ) {
						delete_user_meta( $user_id, self::META_PENDING_EMAIL );
					}
					return new WP_Error(
						'neora_account_email_exists',
						__( 'This email address is already linked to another account.', 'neora-core' ),
						[ 'status' => 409 ]
					);
				}
			}

			if ( function_exists( 'wp_update_user' ) ) {
				$updated = wp_update_user(
					[
						'ID'         => $user_id,
						'user_email' => $pending_email,
					]
				);
				if ( is_wp_error( $updated ) ) {
					return $updated;
				}
			}

			if ( function_exists( 'delete_user_meta' ) ) {
				delete_user_meta( $user_id, self::META_PENDING_EMAIL );
			}
		} finally {
			self::release_atomic_lock( $lock_key, $lock_mode );
		}

		$this->record_activity( $user_id, 'email_changed', __( 'Verified and updated email address', 'neora-core' ) );
		$this->add_notification(
			$user_id,
			__( 'Email address updated', 'neora-core' ),
			sprintf(
				/* translators: %s: new verified email address */
				__( 'Your verified email address has been updated to %s.', 'neora-core' ),
				$pending_email
			),
			'security'
		);

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_account_email_updated', $user_id, $pending_email, $old_email );
		}

		return [
			'message'    => __( 'Email address verified and updated successfully.', 'neora-core' ),
			'user_email' => $pending_email,
		];
	}

	/**
	 * Cancel and delete any pending email change for the user.
	 */
	public function cancel_email_change( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		if ( function_exists( 'delete_user_meta' ) ) {
			return (bool) delete_user_meta( $user_id, self::META_PENDING_EMAIL );
		}

		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, self::META_PENDING_EMAIL, '' );
		}

		return true;
	}

	/**
	 * List active WordPress session tokens for the user.
	 *
	 * @return list<array{verifier: string, ip: string, ua: string, login_time: string, expiration: string, is_current: bool}>
	 */
	public function get_active_sessions( int $user_id ): array {
		if ( ! class_exists( 'WP_Session_Tokens' ) ) {
			return [];
		}

		$manager = WP_Session_Tokens::get_instance( $user_id );
		$tokens  = $manager->get_all();
		if ( ! is_array( $tokens ) || empty( $tokens ) ) {
			return [];
		}

		$current_token = function_exists( 'wp_get_session_token' ) ? (string) wp_get_session_token() : '';
		$current_hash  = '' !== $current_token ? hash( 'sha256', $current_token ) : '';

		$list = [];
		foreach ( $tokens as $verifier => $meta ) {
			if ( ! is_array( $meta ) ) {
				continue;
			}
			$login_ts   = isset( $meta['login'] ) ? (int) $meta['login'] : 0;
			$exp_ts     = isset( $meta['expiration'] ) ? (int) $meta['expiration'] : 0;
			$is_current = ( '' !== $current_hash && hash_equals( $current_hash, (string) $verifier ) );

			$list[] = [
				'verifier'   => (string) $verifier,
				'ip'         => self::sanitize_text( $meta['ip'] ?? '' ),
				'ua'         => $this->summarize_user_agent( (string) ( $meta['ua'] ?? '' ) ),
				'login_time' => $login_ts > 0 ? gmdate( 'Y-m-d H:i', $login_ts ) : '',
				'expiration' => $exp_ts > 0 ? gmdate( 'Y-m-d H:i', $exp_ts ) : '',
				'is_current' => $is_current,
			];
		}

		return $list;
	}

	/**
	 * Revoke one session verifier or all other sessions.
	 */
	public function revoke_session( int $user_id, string $verifier = '', bool $all_others = false ): bool|WP_Error {
		if ( ! class_exists( 'WP_Session_Tokens' ) ) {
			return new WP_Error(
				'neora_sessions_unavailable',
				__( 'Session management is unavailable.', 'neora-core' ),
				[ 'status' => 500 ]
			);
		}

		$manager = WP_Session_Tokens::get_instance( $user_id );

		if ( $all_others ) {
			$current = function_exists( 'wp_get_session_token' ) ? (string) wp_get_session_token() : '';
			if ( '' !== $current ) {
				$manager->destroy_others( $current );
			} else {
				$manager->destroy_all();
			}
			$this->record_activity( $user_id, 'sessions_revoked', __( 'Signed out of all other devices', 'neora-core' ) );
			return true;
		}

		$clean_verifier = trim( $verifier );
		if ( '' === $clean_verifier || 1 !== preg_match( '/^[a-f0-9]{64}$/iD', $clean_verifier ) ) {
			return new WP_Error(
				'neora_session_invalid',
				__( 'Invalid session identifier.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$lock_key  = 'neora_lock_sess_user_' . $user_id;
		$lock_mode = self::acquire_atomic_lock( $lock_key, 10 );
		if ( false === $lock_mode ) {
			return new WP_Error(
				'neora_auth_busy',
				__( 'Please wait a moment and try your verification again.', 'neora-core' ),
				[ 'status' => 503 ]
			);
		}

		try {
			$all         = $manager->get_all();
			$matched_key = null;
			if ( is_array( $all ) ) {
				foreach ( array_keys( $all ) as $stored_key ) {
					$key_str = (string) $stored_key;
					if ( hash_equals( strtolower( $key_str ), strtolower( $clean_verifier ) ) ) {
						$matched_key = $stored_key;
						break;
					}
				}
			}

			if ( null === $matched_key ) {
				return new WP_Error(
					'neora_session_not_found',
					__( 'Session not found.', 'neora-core' ),
					[ 'status' => 404 ]
				);
			}

			$current_token = function_exists( 'wp_get_session_token' ) ? (string) wp_get_session_token() : '';
			$current_hash  = '' !== $current_token ? hash( 'sha256', $current_token ) : '';

			if ( '' !== $current_hash && hash_equals( strtolower( $current_hash ), strtolower( $clean_verifier ) ) ) {
				$manager->destroy( $current_token );
			} else {
				unset( $all[ $matched_key ] );
				if ( function_exists( 'update_user_meta' ) ) {
					if ( empty( $all ) && function_exists( 'delete_user_meta' ) ) {
						delete_user_meta( $user_id, 'session_tokens' );
					} else {
						update_user_meta( $user_id, 'session_tokens', $all );
					}
				}
			}

			$this->record_activity( $user_id, 'session_revoked', __( 'Revoked an active device session', 'neora-core' ) );

			return true;
		} finally {
			self::release_atomic_lock( $lock_key, $lock_mode );
		}
	}

	/**
	 * Record login timestamp, IP, and activity log entry.
	 */
	public function record_login( int $user_id ): void {
		if ( $user_id <= 0 || ! function_exists( 'update_user_meta' ) ) {
			return;
		}

		$ip  = self::resolve_client_ip();
		$now = gmdate( 'Y-m-d H:i:s' );

		update_user_meta(
			$user_id,
			self::META_LAST_LOGIN,
			[
				'at' => $now,
				'ip' => $ip,
			]
		);

		$count = (int) ( function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::META_LOGIN_COUNT, true ) : 0 );
		update_user_meta( $user_id, self::META_LOGIN_COUNT, $count + 1 );

		$this->record_activity(
			$user_id,
			'login',
			'' !== $ip
				/* translators: %s: client IP address */
				? sprintf( __( 'Signed in from %s', 'neora-core' ), $ip )
				: __( 'Signed in to account', 'neora-core' )
		);
	}

	/**
	 * Return last login info.
	 *
	 * @return array{at: string, ip: string}
	 */
	public function get_last_login( int $user_id ): array {
		$raw = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::META_LAST_LOGIN, true ) : [];
		if ( ! is_array( $raw ) ) {
			return [ 'at' => '', 'ip' => '' ];
		}

		return [
			'at' => self::sanitize_text( $raw['at'] ?? '' ),
			'ip' => self::sanitize_text( $raw['ip'] ?? '' ),
		];
	}

	public function record_activity( int $user_id, string $type, string $description ): void {
		if ( $user_id <= 0 || ! function_exists( 'update_user_meta' ) ) {
			return;
		}

		$lock_key  = 'neora_lock_act_user_' . $user_id;
		$lock_mode = self::acquire_atomic_lock( $lock_key, 5 );

		try {
			$items = $this->get_activity_log( $user_id );
			array_unshift(
				$items,
				[
					'type'        => self::sanitize_text( $type ),
					'description' => self::sanitize_text( $description ),
					'ip'          => self::resolve_client_ip(),
					'at'          => gmdate( 'Y-m-d H:i' ),
				]
			);

			$items = array_slice( $items, 0, self::MAX_ACTIVITY_ITEMS );
			update_user_meta( $user_id, self::META_ACTIVITY, $items );
		} finally {
			if ( is_string( $lock_mode ) ) {
				self::release_atomic_lock( $lock_key, $lock_mode );
			}
		}
	}

	/**
	 * @return list<array{type: string, description: string, ip: string, at: string}>
	 */
	public function get_activity_log( int $user_id ): array {
		$raw = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::META_ACTIVITY, true ) : [];
		if ( ! is_array( $raw ) ) {
			return [];
		}

		$clean = [];
		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['description'] ) ) {
				continue;
			}
			$clean[] = [
				'type'        => (string) ( $entry['type'] ?? 'activity' ),
				'description' => (string) $entry['description'],
				'ip'          => (string) ( $entry['ip'] ?? '' ),
				'at'          => (string) ( $entry['at'] ?? '' ),
			];
		}

		return $clean;
	}

	public function add_notification( int $user_id, string $title, string $message, string $category = 'system' ): void {
		if ( $user_id <= 0 || ! function_exists( 'update_user_meta' ) ) {
			return;
		}

		$lock_key  = 'neora_lock_ntf_user_' . $user_id;
		$lock_mode = self::acquire_atomic_lock( $lock_key, 5 );

		try {
			$items = $this->get_raw_notifications( $user_id );
			array_unshift(
				$items,
				[
					'id'         => 'ntf_' . substr( md5( $title . microtime( true ) . $user_id ), 0, 10 ),
					'title'      => self::sanitize_text( $title ),
					'message'    => self::sanitize_text( $message ),
					'category'   => self::sanitize_text( $category ),
					'read'       => false,
					'created_at' => gmdate( 'Y-m-d H:i' ),
				]
			);

			update_user_meta( $user_id, self::META_NOTIFICATIONS, array_slice( $items, 0, self::MAX_NOTIFICATION_ITEMS ) );
		} finally {
			if ( is_string( $lock_mode ) ) {
				self::release_atomic_lock( $lock_key, $lock_mode );
			}
		}
	}

	/**
	 * @return list<array{id: string, title: string, message: string, category: string, read: bool, created_at: string}>
	 */
	public function get_notifications( int $user_id ): array {
		$items = $this->get_raw_notifications( $user_id );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_account_notifications', $items, $user_id );
			if ( is_array( $filtered ) ) {
				$items = $filtered;
			}
		}

		$clean = [];
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['title'] ) ) {
				continue;
			}
			$clean[] = [
				'id'         => (string) ( $item['id'] ?? '' ),
				'title'      => (string) $item['title'],
				'message'    => (string) ( $item['message'] ?? '' ),
				'category'   => (string) ( $item['category'] ?? 'system' ),
				'read'       => ! empty( $item['read'] ),
				'created_at' => (string) ( $item['created_at'] ?? '' ),
			];
		}

		return $clean;
	}

	public function get_unread_notifications_count( int $user_id ): int {
		$count = 0;
		foreach ( $this->get_notifications( $user_id ) as $item ) {
			if ( empty( $item['read'] ) ) {
				$count++;
			}
		}

		return $count;
	}

	public function mark_notifications_read( int $user_id, string $notification_id = '' ): int {
		$lock_key  = 'neora_lock_ntf_user_' . $user_id;
		$lock_mode = self::acquire_atomic_lock( $lock_key, 5 );

		try {
			$items   = $this->get_raw_notifications( $user_id );
			$updated = false;
			$unread  = 0;

			foreach ( $items as $idx => $item ) {
				if ( '' === $notification_id || ( $item['id'] ?? '' ) === $notification_id ) {
					if ( empty( $item['read'] ) ) {
						$items[ $idx ]['read'] = true;
						$updated               = true;
					}
				}
				if ( empty( $items[ $idx ]['read'] ) ) {
					$unread++;
				}
			}

			if ( $updated && function_exists( 'update_user_meta' ) ) {
				update_user_meta( $user_id, self::META_NOTIFICATIONS, $items );
			}

			return $unread;
		} finally {
			if ( is_string( $lock_mode ) ) {
				self::release_atomic_lock( $lock_key, $lock_mode );
			}
		}
	}

	/**
	 * @return array{sms_security: bool, sms_orders: bool, email_updates: bool, email_digest: bool}
	 */
	public function get_notification_preferences( int $user_id ): array {
		$defaults = [
			'sms_security'  => true,
			'sms_orders'    => true,
			'email_updates' => true,
			'email_digest'  => false,
		];

		$saved = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::META_NOTIFICATION_PREFS, true ) : [];
		if ( ! is_array( $saved ) ) {
			return $defaults;
		}

		return [
			'sms_security'  => array_key_exists( 'sms_security', $saved ) ? (bool) $saved['sms_security'] : true,
			'sms_orders'    => array_key_exists( 'sms_orders', $saved ) ? (bool) $saved['sms_orders'] : true,
			'email_updates' => array_key_exists( 'email_updates', $saved ) ? (bool) $saved['email_updates'] : true,
			'email_digest'  => array_key_exists( 'email_digest', $saved ) ? (bool) $saved['email_digest'] : false,
		];
	}

	/**
	 * @param array<string, mixed> $prefs
	 * @return array{sms_security: bool, sms_orders: bool, email_updates: bool, email_digest: bool}
	 */
	public function save_notification_preferences( int $user_id, array $prefs ): array {
		$clean = [
			'sms_security'  => ! empty( $prefs['sms_security'] ),
			'sms_orders'    => ! empty( $prefs['sms_orders'] ),
			'email_updates' => ! empty( $prefs['email_updates'] ),
			'email_digest'  => ! empty( $prefs['email_digest'] ),
		];

		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, self::META_NOTIFICATION_PREFS, $clean );
		}

		$this->record_activity( $user_id, 'notification_prefs', __( 'Updated communication preferences', 'neora-core' ) );

		return $clean;
	}

	/**
	 * Export personal account data or initiate a WordPress GDPR export request.
	 *
	 * @return array<string, mixed>
	 */
	public function export_personal_data( int $user_id, object $user ): array {
		$profile = $this->get_profile( $user_id, $user );
		$email   = (string) ( $profile['user_email'] ?? '' );

		if ( '' !== $email && function_exists( 'wp_create_user_request' ) && function_exists( 'wp_send_user_request' ) ) {
			$req_id = wp_create_user_request( $email, 'export_personal_data', [], 'pending' );
			if ( is_int( $req_id ) && $req_id > 0 ) {
				wp_send_user_request( $req_id );
			}
		}

		$ticket_service = new SupportTicketService();
		$payload        = [
			'exported_at'   => gmdate( 'c' ),
			'profile'       => $profile,
			'preferences'   => $this->get_notification_preferences( $user_id ),
			'settings'      => $this->get_account_settings( $user_id, $user ),
			'activity_log'  => $this->get_activity_log( $user_id ),
			'notifications' => $this->get_notifications( $user_id ),
			'tickets'       => $ticket_service->get_user_tickets( $user_id, 50 ),
		];

		$this->record_activity( $user_id, 'data_export', __( 'Requested personal data export', 'neora-core' ) );

		return [
			'message'        => __( 'Personal data export prepared.', 'neora-core' ),
			'export_payload' => $payload,
		];
	}

	/**
	 * @return array{locale: string, theme: string}
	 */
	public function get_account_settings( int $user_id, object $user ): array {
		$locale = isset( $user->locale ) && is_scalar( $user->locale ) ? trim( (string) $user->locale ) : '';
		if ( '' === $locale ) {
			$locale = $this->get_user_meta_str( $user_id, 'locale' );
		}

		$theme = $this->get_user_meta_str( $user_id, self::META_THEME_PREFERENCE );
		if ( ! in_array( $theme, [ 'auto', 'light', 'dark' ], true ) ) {
			$theme = 'auto';
		}

		return [
			'locale' => $locale,
			'theme'  => $theme,
		];
	}

	/**
	 * @return array{locale: string, theme: string}|WP_Error
	 */
	public function save_account_settings( int $user_id, string $locale, string $theme ): array|WP_Error {
		$clean_theme  = in_array( $theme, [ 'auto', 'light', 'dark' ], true ) ? $theme : 'auto';
		$clean_locale = self::sanitize_text( $locale );

		if ( '' !== $clean_locale && ! in_array( $clean_locale, [ 'fa_IR', 'en_US' ], true ) ) {
			$available = function_exists( 'get_available_languages' ) ? (array) get_available_languages() : [];
			if ( PolylangModule::is_polylang_active() ) {
				$available = array_values( array_unique( array_merge( $available, array_keys( PolylangModule::get_languages() ) ) ) );
			}
			if ( ! in_array( $clean_locale, $available, true ) ) {
				$clean_locale = '';
			}
		}

		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, self::META_THEME_PREFERENCE, $clean_theme );
			update_user_meta( $user_id, 'locale', $clean_locale );
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_account_settings_updated', $user_id, $clean_locale, $clean_theme );
		}

		$this->record_activity( $user_id, 'settings_updated', __( 'Updated account settings', 'neora-core' ) );

		return [
			'locale' => $clean_locale,
			'theme'  => $clean_theme,
		];
	}

	/**
	 * Send an SMS OTP step-up code for an uninitialized account requesting deletion.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function send_delete_step_up_otp( int $user_id, ?object $user = null ): array|WP_Error {
		if ( $this->is_privileged_user( $user_id ) ) {
			return new WP_Error(
				'neora_delete_admin_blocked',
				__( 'Administrator accounts cannot be deleted from the frontend portal.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		if ( $this->is_password_initialized( $user_id, $user ) ) {
			return new WP_Error(
				'neora_password_required',
				__( 'Please enter your current password to confirm account deletion.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$mobile_e164 = $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );
		if ( '' === $mobile_e164 ) {
			return new WP_Error(
				'neora_mobile_required',
				__( 'A verified mobile number is required to verify your identity.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$client_ip = self::resolve_rate_limit_ip();
		$ip_check  = $this->check_rate_limit(
			$client_ip,
			'delete_stepup_send',
			'ip',
			self::MOBILE_IP_SEND_LIMIT,
			'neora_auth_ip_rate_limit_max',
			__( 'Too many requests from your IP address. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$user_scope_id = (string) $user_id;
		$user_check    = $this->check_rate_limit(
			$user_scope_id,
			'delete_stepup_send',
			'user',
			self::MOBILE_USER_SEND_LIMIT,
			'neora_account_delete_otp_limit',
			__( 'Too many verification requests for your account. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $user_check ) ) {
			return $user_check;
		}

		$this->increment_rate_limit( $client_ip, 'delete_stepup_send', 'ip' );
		$this->increment_rate_limit( $user_scope_id, 'delete_stepup_send', 'user' );

		$result = $this->get_otp_manager()->request_otp(
			$mobile_e164,
			self::get_delete_stepup_purpose( $user_id ),
			PhoneNumber::detect_country( $mobile_e164 ) ?? PhoneNumber::get_default_country()
		);
		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				$result->get_error_code(),
				$result->get_error_message(),
				array_merge(
					is_array( $result->get_error_data() ) ? $result->get_error_data() : [],
					[ 'status' => in_array( $result->get_error_code(), [ 'neora_otp_cooldown', 'neora_otp_rate_limited' ], true ) ? 429 : 500 ]
				)
			);
		}

		return [
			'message'       => __( 'A verification code has been sent to your registered mobile number.', 'neora-core' ),
			'cooldown'      => (int) ( $result['cooldown'] ?? OtpManager::COOLDOWN_SECONDS ),
			'mobile_masked' => PhoneNumber::mask( $mobile_e164 ),
		];
	}

	/**
	 * Submit an account deletion / GDPR erasure request safely.
	 *
	 * Blocks site administrators from frontend self-deletion and logs
	 * structured erasure requests for non-admin users.
	 *
	 * @param array{enforce_step_up?: bool, current_password?: string, otp_code?: string} $options
	 * @return array<string, mixed>|WP_Error
	 */
	public function request_account_deletion( int $user_id, object $user, string $confirmation, string $reason = '', array $options = [] ): array|WP_Error {
		// Block all privileged staff/admin accounts from frontend self-deletion.
		if ( $this->is_privileged_user( $user_id ) ) {
			return new WP_Error(
				'neora_delete_admin_blocked',
				__( 'Administrator accounts cannot be deleted from the frontend portal.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		if ( 'DELETE' !== strtoupper( trim( $confirmation ) ) ) {
			return new WP_Error(
				'neora_delete_confirmation_invalid',
				__( 'Please type DELETE to confirm your account deletion request.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$should_step_up = ! empty( $options['enforce_step_up'] )
			|| '' !== (string) ( $options['current_password'] ?? '' )
			|| '' !== (string) ( $options['otp_code'] ?? '' );

		if ( $should_step_up ) {
			$step_up = $this->verify_delete_step_up( $user_id, $user, $options );
			if ( is_wp_error( $step_up ) ) {
				return $step_up;
			}
		}

		$clean_reason = self::sanitize_text( $reason );
		$record       = [
			'status'       => 'pending',
			'requested_at' => gmdate( 'Y-m-d H:i:s' ),
			'reason'       => $clean_reason,
		];

		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, self::META_DELETION_REQUEST, $record );
		}

		$email = (string) ( $user->user_email ?? '' );
		if ( '' !== $email && function_exists( 'wp_create_user_request' ) ) {
			$req_id = wp_create_user_request( $email, 'remove_personal_data', [ 'reason' => $clean_reason ] );
			if ( is_int( $req_id ) && $req_id > 0 && function_exists( 'wp_send_user_request' ) ) {
				wp_send_user_request( $req_id );
			}
		}

		$this->record_activity( $user_id, 'deletion_requested', __( 'Submitted account deletion request', 'neora-core' ) );

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_account_deletion_requested', $user_id, $record );
		}

		return [
			'message' => __( 'Your account deletion request has been recorded for review.', 'neora-core' ),
			'request' => $record,
		];
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function get_deletion_request( int $user_id ): ?array {
		$raw = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::META_DELETION_REQUEST, true ) : null;
		return is_array( $raw ) && ! empty( $raw['status'] ) ? $raw : null;
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function get_raw_notifications( int $user_id ): array {
		$raw = function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::META_NOTIFICATIONS, true ) : [];
		return is_array( $raw ) ? array_values( $raw ) : [];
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

	public function is_privileged_user( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		if ( function_exists( 'user_can' ) ) {
			$privileged_caps = [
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
			foreach ( $privileged_caps as $cap ) {
				if ( user_can( $user_id, $cap ) ) {
					return true;
				}
			}
		}

		if ( function_exists( 'get_userdata' ) ) {
			$user = get_userdata( $user_id );
			if ( is_object( $user ) && isset( $user->roles ) && is_array( $user->roles ) && ! empty( $user->roles ) ) {
				$standard_roles = [ 'subscriber', 'customer' ];
				if ( function_exists( 'apply_filters' ) ) {
					$filtered = apply_filters( 'neora_auth_allowed_roles', $standard_roles );
					if ( is_array( $filtered ) ) {
						$standard_roles = $filtered;
					}
				}

				$standard_roles = array_values(
					array_unique(
						array_filter(
							array_map(
								static fn( mixed $r ): string => is_string( $r ) ? trim( $r ) : '',
								$standard_roles
							),
							static fn( string $r ): bool => '' !== $r
						)
					)
				);

				foreach ( $user->roles as $role ) {
					$clean_role = is_string( $role ) ? trim( $role ) : '';
					if ( '' === $clean_role || ! in_array( $clean_role, $standard_roles, true ) ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	private function verify_mobile_change_step_up( int $user_id, string $current_password ): true|WP_Error {
		if ( ! $this->requires_mobile_change_step_up( $user_id ) ) {
			return true;
		}

		if ( '' === $current_password ) {
			return new WP_Error(
				'neora_step_up_required',
				__( 'Please enter your current password to verify your identity before changing your mobile number.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		$client_ip     = self::resolve_rate_limit_ip();
		$user_scope_id = (string) $user_id;

		$ip_check = $this->check_rate_limit(
			$client_ip,
			'mobile_stepup',
			'ip',
			self::MOBILE_IP_VERIFY_LIMIT,
			'neora_auth_verify_ip_rate_limit_max',
			__( 'Too many verification attempts. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$user_check = $this->check_rate_limit(
			$user_scope_id,
			'mobile_stepup',
			'user',
			self::PASSWORD_FAIL_LIMIT,
			'neora_account_password_fail_limit',
			__( 'Too many verification attempts. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $user_check ) ) {
			return $user_check;
		}

		$user = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
		$hash = is_object( $user ) && isset( $user->user_pass ) ? (string) $user->user_pass : '';

		if (
			'' === $hash
			|| ! function_exists( 'wp_check_password' )
			|| ! wp_check_password( $current_password, $hash, $user_id )
		) {
			$this->increment_rate_limit( $client_ip, 'mobile_stepup', 'ip' );
			$this->increment_rate_limit( $user_scope_id, 'mobile_stepup', 'user' );
			return new WP_Error(
				'neora_password_incorrect',
				__( 'Current password is incorrect.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		return true;
	}

	/**
	 * Verify re-authentication before allowing a pending email change request.
	 *
	 * @param array{current_password?: string, otp_code?: string} $options
	 */
	private function verify_email_change_step_up( int $user_id, object $user, array $options ): true|WP_Error {
		$client_ip     = self::resolve_rate_limit_ip();
		$user_scope_id = (string) $user_id;

		$ip_check = $this->check_rate_limit(
			$client_ip,
			'email_stepup',
			'ip',
			self::MOBILE_IP_VERIFY_LIMIT,
			'neora_auth_verify_ip_rate_limit_max',
			__( 'Too many verification attempts. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$user_check = $this->check_rate_limit(
			$user_scope_id,
			'email_stepup',
			'user',
			self::PASSWORD_FAIL_LIMIT,
			'neora_account_password_fail_limit',
			__( 'Too many verification attempts. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $user_check ) ) {
			return $user_check;
		}

		$curr_pw     = (string) ( $options['current_password'] ?? '' );
		$otp_code    = self::normalize_digits( self::sanitize_text( $options['otp_code'] ?? '' ) );
		$initialized = $this->is_password_initialized( $user_id, $user );
		$hash        = isset( $user->user_pass ) ? (string) $user->user_pass : '';

		if ( $initialized ) {
			if ( '' === $curr_pw ) {
				return new WP_Error(
					'neora_step_up_required',
					__( 'Please enter your current password to verify your identity before changing your email address.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}

			if (
				'' === $hash
				|| ! function_exists( 'wp_check_password' )
				|| ! wp_check_password( $curr_pw, $hash, $user_id )
			) {
				$this->increment_rate_limit( $client_ip, 'email_stepup', 'ip' );
				$this->increment_rate_limit( $user_scope_id, 'email_stepup', 'user' );
				return new WP_Error(
					'neora_password_incorrect',
					__( 'Current password is incorrect.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}

			return true;
		}

		if ( '' !== $curr_pw ) {
			if (
				'' === $hash
				|| ! function_exists( 'wp_check_password' )
				|| ! wp_check_password( $curr_pw, $hash, $user_id )
			) {
				$this->increment_rate_limit( $client_ip, 'email_stepup', 'ip' );
				$this->increment_rate_limit( $user_scope_id, 'email_stepup', 'user' );
				return new WP_Error(
					'neora_password_incorrect',
					__( 'Current password is incorrect.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}

			return true;
		}

		$mobile_e164 = $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );
		if ( '' === $mobile_e164 || '' === $otp_code ) {
			return new WP_Error(
				'neora_step_up_required',
				__( 'Please verify your identity before changing your email address.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		$verified = $this->get_otp_manager()->verify_otp(
			$mobile_e164,
			$otp_code,
			self::get_email_stepup_purpose( $user_id ),
			PhoneNumber::detect_country( $mobile_e164 ) ?? PhoneNumber::get_default_country()
		);
		if ( is_wp_error( $verified ) ) {
			$this->increment_rate_limit( $client_ip, 'email_stepup', 'ip' );
			$this->increment_rate_limit( $user_scope_id, 'email_stepup', 'user' );

			$err_code       = $verified->get_error_code();
			$data           = $verified->get_error_data();
			$meta           = is_array( $data ) ? $data : [];
			$meta['status'] = in_array( $err_code, [ 'neora_otp_max_attempts', 'neora_otp_busy' ], true ) ? 429 : 400;

			return new WP_Error( $err_code, $verified->get_error_message(), $meta );
		}

		return true;
	}

	/**
	 * Verify password or SMS OTP re-authentication before submitting account deletion.
	 *
	 * @param array{current_password?: string, otp_code?: string} $options
	 */
	private function verify_delete_step_up( int $user_id, object $user, array $options ): true|WP_Error {
		$client_ip     = self::resolve_rate_limit_ip();
		$user_scope_id = (string) $user_id;

		$ip_check = $this->check_rate_limit(
			$client_ip,
			'delete_stepup',
			'ip',
			self::MOBILE_IP_VERIFY_LIMIT,
			'neora_auth_verify_ip_rate_limit_max',
			__( 'Too many verification attempts. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $ip_check ) ) {
			return $ip_check;
		}

		$user_check = $this->check_rate_limit(
			$user_scope_id,
			'delete_stepup',
			'user',
			self::PASSWORD_FAIL_LIMIT,
			'neora_account_password_fail_limit',
			__( 'Too many verification attempts. Please try again later.', 'neora-core' )
		);
		if ( is_wp_error( $user_check ) ) {
			return $user_check;
		}

		$curr_pw     = (string) ( $options['current_password'] ?? '' );
		$otp_code    = self::normalize_digits( self::sanitize_text( $options['otp_code'] ?? '' ) );
		$initialized = $this->is_password_initialized( $user_id, $user );
		$hash        = isset( $user->user_pass ) ? (string) $user->user_pass : '';

		if ( $initialized ) {
			if ( '' === $curr_pw ) {
				return new WP_Error(
					'neora_step_up_required',
					__( 'Please enter your current password to confirm account deletion.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}

			if (
				'' === $hash
				|| ! function_exists( 'wp_check_password' )
				|| ! wp_check_password( $curr_pw, $hash, $user_id )
			) {
				$this->increment_rate_limit( $client_ip, 'delete_stepup', 'ip' );
				$this->increment_rate_limit( $user_scope_id, 'delete_stepup', 'user' );
				return new WP_Error(
					'neora_password_incorrect',
					__( 'Current password is incorrect.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}

			return true;
		}

		if ( '' !== $curr_pw ) {
			if (
				'' === $hash
				|| ! function_exists( 'wp_check_password' )
				|| ! wp_check_password( $curr_pw, $hash, $user_id )
			) {
				$this->increment_rate_limit( $client_ip, 'delete_stepup', 'ip' );
				$this->increment_rate_limit( $user_scope_id, 'delete_stepup', 'user' );
				return new WP_Error(
					'neora_password_incorrect',
					__( 'Current password is incorrect.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}

			return true;
		}

		$mobile_e164 = $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );
		if ( '' === $mobile_e164 || '' === $otp_code ) {
			return new WP_Error(
				'neora_step_up_required',
				__( 'Please verify your identity before submitting an account deletion request.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		$verified = $this->get_otp_manager()->verify_otp(
			$mobile_e164,
			$otp_code,
			self::get_delete_stepup_purpose( $user_id ),
			PhoneNumber::detect_country( $mobile_e164 ) ?? PhoneNumber::get_default_country()
		);
		if ( is_wp_error( $verified ) ) {
			$this->increment_rate_limit( $client_ip, 'delete_stepup', 'ip' );
			$this->increment_rate_limit( $user_scope_id, 'delete_stepup', 'user' );

			$err_code       = $verified->get_error_code();
			$data           = $verified->get_error_data();
			$meta           = is_array( $data ) ? $data : [];
			$meta['status'] = in_array( $err_code, [ 'neora_otp_max_attempts', 'neora_otp_busy' ], true ) ? 429 : 400;

			return new WP_Error( $err_code, $verified->get_error_message(), $meta );
		}

		return true;
	}

	private static function hash_email_verification_code( int $user_id, string $email, string $code ): string {
		$payload = 'email_verify|' . $user_id . '|' . strtolower( trim( $email ) ) . '|' . $code;
		return function_exists( 'wp_hash' )
			? (string) wp_hash( $payload )
			: hash( 'sha256', 'neora_salt_' . $payload );
	}

	private static function normalize_digits( string $value ): string {
		$persian = [ '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ];
		$arabic  = [ '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' ];
		$latin   = [ '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ];
		return str_replace( $arabic, $latin, str_replace( $persian, $latin, $value ) );
	}

	private function mobile_belongs_to_another_user( int $user_id, string $e164 ): bool {
		if ( '' === $e164 || ! function_exists( 'get_users' ) ) {
			return false;
		}

		$candidates = [ $e164 ];
		$iran_local = PhoneNumber::to_iran_local( $e164 );
		if ( null !== $iran_local && '' !== $iran_local ) {
			$candidates[] = $iran_local;
		}
		$candidates = array_values( array_unique( $candidates ) );

		$query_args = 1 === count( $candidates )
			? [
				'meta_key'   => self::META_MOBILE_E164,
				'meta_value' => $e164,
				'exclude'    => [ $user_id ],
				'number'     => 2,
				'fields'     => 'ID',
			]
			: [
				'meta_query' => [
					[
						'key'     => self::META_MOBILE_E164,
						'value'   => $candidates,
						'compare' => 'IN',
					],
				],
				'exclude'    => [ $user_id ],
				'number'     => 2,
				'fields'     => 'ID',
			];

		$found = get_users( $query_args );

		foreach ( (array) $found as $other ) {
			$other_id = is_object( $other ) && isset( $other->ID ) ? (int) $other->ID : (int) $other;
			if ( $other_id > 0 && $other_id !== $user_id ) {
				return true;
			}
		}

		return false;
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

	private static function resolve_rate_limit_ip(): string {
		return self::resolve_client_ip();
	}

	private static function normalize_rate_limit_ip( string $ip ): string {
		if ( class_exists( \NeoraStudio\NeoraCore\Modules\Auth\AuthModule::class ) ) {
			return \NeoraStudio\NeoraCore\Modules\Auth\AuthModule::normalize_rate_limit_ip( $ip );
		}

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

	private static function get_rate_limit_key( string $identifier, string $scope, string $prefix ): string {
		if ( 'ip' === $prefix ) {
			$bucket = self::normalize_rate_limit_ip( $identifier );
			return 'send' === $scope
				? 'neora_otp_ip_' . md5( $bucket )
				: 'neora_otp_ip_' . $scope . '_' . md5( $bucket );
		}

		return 'neora_otp_' . $prefix . '_' . $scope . '_' . md5( $identifier );
	}

	private function check_rate_limit(
		string $identifier,
		string $scope,
		string $prefix,
		int $default_max,
		string $filter_name,
		string $message
	): true|WP_Error {
		if ( '' === $identifier || ! function_exists( 'get_transient' ) ) {
			return true;
		}

		$max_requests = function_exists( 'apply_filters' )
			? (int) apply_filters( $filter_name, $default_max )
			: $default_max;

		if ( $max_requests <= 0 ) {
			return true;
		}

		$key    = self::get_rate_limit_key( $identifier, $scope, $prefix );
		$record = get_transient( $key );
		$now    = time();

		if (
			is_array( $record )
			&& isset( $record['count'], $record['window_start'] )
			&& ( $now - (int) $record['window_start'] ) < self::MOBILE_RATE_WINDOW
			&& (int) $record['count'] >= $max_requests
		) {
			$retry_after = self::MOBILE_RATE_WINDOW - ( $now - (int) $record['window_start'] );

			return new WP_Error(
				'neora_auth_rate_limited',
				$message,
				[
					'status'      => 429,
					'retry_after' => max( 1, $retry_after ),
				]
			);
		}

		return true;
	}

	private function increment_rate_limit( string $identifier, string $scope, string $prefix ): void {
		if ( '' === $identifier || ! function_exists( 'get_transient' ) || ! function_exists( 'set_transient' ) ) {
			return;
		}

		$key    = self::get_rate_limit_key( $identifier, $scope, $prefix );
		$record = get_transient( $key );
		$now    = time();

		if (
			! is_array( $record )
			|| ! isset( $record['count'], $record['window_start'] )
			|| ( $now - (int) $record['window_start'] ) >= self::MOBILE_RATE_WINDOW
		) {
			set_transient(
				$key,
				[
					'count'        => 1,
					'window_start' => $now,
				],
				self::MOBILE_RATE_WINDOW
			);
			return;
		}

		$elapsed         = max( 0, $now - (int) $record['window_start'] );
		$remaining_ttl   = max( 1, self::MOBILE_RATE_WINDOW - $elapsed );
		$record['count'] = (int) $record['count'] + 1;

		set_transient( $key, $record, $remaining_ttl );
	}

	private function get_user_meta_str( int $user_id, string $key ): string {
		if ( $user_id <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return '';
		}

		$val = get_user_meta( $user_id, $key, true );
		return is_scalar( $val ) ? trim( (string) $val ) : '';
	}

	private function summarize_user_agent( string $ua ): string {
		$clean = trim( $ua );
		if ( '' === $clean ) {
			return __( 'Web Browser', 'neora-core' );
		}

		$browser = str_contains( $clean, 'Edg' ) ? 'Edge'
			: ( str_contains( $clean, 'Chrome' ) ? 'Chrome'
			: ( str_contains( $clean, 'Firefox' ) ? 'Firefox'
			: ( str_contains( $clean, 'Safari' ) ? 'Safari' : __( 'Browser', 'neora-core' ) ) ) );

		$os = str_contains( $clean, 'Windows' ) ? 'Windows'
			: ( str_contains( $clean, 'Android' ) ? 'Android'
			: ( str_contains( $clean, 'iPhone' ) || str_contains( $clean, 'iPad' ) ? 'iOS'
			: ( str_contains( $clean, 'Mac OS' ) ? 'macOS'
			: ( str_contains( $clean, 'Linux' ) ? 'Linux' : '' ) ) ) );

		return '' !== $os ? $browser . ' · ' . $os : $browser;
	}

	private static function resolve_client_ip(): string {
		if ( class_exists( \NeoraStudio\NeoraCore\Modules\Auth\AuthModule::class ) ) {
			return \NeoraStudio\NeoraCore\Modules\Auth\AuthModule::resolve_client_ip();
		}

		$raw = $_SERVER['REMOTE_ADDR'] ?? '';
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$candidate = trim( $raw );
		if ( '' !== $candidate && str_starts_with( $candidate, '[' ) ) {
			$closing = strpos( $candidate, ']' );
			if ( false !== $closing ) {
				$candidate = substr( $candidate, 1, $closing - 1 );
			}
		}
		if ( function_exists( 'filter_var' ) && false !== filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
			return $candidate;
		}
		return '';
	}

	private static function sanitize_text( mixed $value ): string {
		$raw = is_scalar( $value ) ? (string) $value : '';
		return function_exists( 'sanitize_text_field' )
			? sanitize_text_field( $raw )
			: trim( strip_tags( $raw ) );
	}
}
