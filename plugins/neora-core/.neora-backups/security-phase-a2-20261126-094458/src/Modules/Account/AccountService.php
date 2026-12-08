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

use NeoraStudio\NeoraCore\Services\Sms\OtpManager;
use NeoraStudio\NeoraCore\Services\Sms\PhoneNumber;
use WP_Error;
use WP_Session_Tokens;

final class AccountService {

	public const META_MOBILE_E164         = '_neora_mobile';
	public const META_MOBILE_COUNTRY      = '_neora_mobile_country';
	public const META_MOBILE_LOCAL        = '_neora_mobile_local';
	public const META_AVATAR_ID           = '_neora_avatar_id';
	public const META_AVATAR_URL          = '_neora_avatar_url';
	public const META_ACTIVITY            = '_neora_activity_log';
	public const META_NOTIFICATIONS       = '_neora_notifications';
	public const META_NOTIFICATION_PREFS  = '_neora_notification_prefs';
	public const META_LAST_LOGIN          = '_neora_last_login';
	public const META_THEME_PREFERENCE    = '_neora_theme_preference';
	public const META_DELETION_REQUEST    = '_neora_deletion_request';
	public const META_LOGIN_COUNT         = '_neora_login_count';

	private const MAX_ACTIVITY_ITEMS      = 25;
	private const MAX_NOTIFICATION_ITEMS  = 40;
	private const MAX_AVATAR_BYTES        = 2097152; // 2 MB.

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

		$avatar_url = $this->get_avatar_url( $user_id, $user_email );
		$roles      = isset( $user->roles ) && is_array( $user->roles ) ? array_values( $user->roles ) : [];

		return [
			'id'              => $user_id,
			'user_login'      => (string) ( $user->user_login ?? '' ),
			'first_name'      => $first_name,
			'last_name'       => $last_name,
			'display_name'    => $display_name,
			'user_email'      => $user_email,
			'email'           => $user_email,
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
		$custom_url = $this->get_user_meta_str( $user_id, self::META_AVATAR_URL );
		if ( '' !== $custom_url ) {
			return $custom_url;
		}

		$attachment_id = (int) ( function_exists( 'get_user_meta' ) ? get_user_meta( $user_id, self::META_AVATAR_ID, true ) : 0 );
		if ( $attachment_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
			$img = wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
			if ( is_string( $img ) && '' !== $img ) {
				return $img;
			}
		}

		if ( '' !== $user_email && function_exists( 'get_avatar_url' ) ) {
			$gravatar = get_avatar_url( $user_id, [ 'size' => 128 ] );
			if ( is_string( $gravatar ) && '' !== $gravatar ) {
				return $gravatar;
			}
		}

		return '';
	}

	public function has_custom_avatar( int $user_id ): bool {
		if ( $user_id <= 0 || ! function_exists( 'get_user_meta' ) ) {
			return false;
		}
		if ( '' !== $this->get_user_meta_str( $user_id, self::META_AVATAR_URL ) ) {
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

		$avatar_id  = 0;
		$avatar_url = '';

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

			if ( is_array( $upload ) && ! empty( $upload['url'] ) ) {
				$avatar_url = (string) $upload['url'];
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
					if ( is_numeric( $attach_id ) && (int) $attach_id > 0 ) {
						$avatar_id = (int) $attach_id;
						if ( function_exists( 'wp_generate_attachment_metadata' ) && function_exists( 'wp_update_attachment_metadata' ) ) {
							$meta = wp_generate_attachment_metadata( $avatar_id, (string) $upload['file'] );
							if ( is_array( $meta ) && ! empty( $meta ) ) {
								wp_update_attachment_metadata( $avatar_id, $meta );
							}
						}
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
		if ( function_exists( 'delete_user_meta' ) ) {
			delete_user_meta( $user_id, self::META_AVATAR_ID );
			delete_user_meta( $user_id, self::META_AVATAR_URL );
		} elseif ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, self::META_AVATAR_ID, 0 );
			update_user_meta( $user_id, self::META_AVATAR_URL, '' );
		}

		$this->record_activity( $user_id, 'avatar_removed', __( 'Removed profile picture', 'neora-core' ) );

		$email = isset( $user->user_email ) ? (string) $user->user_email : '';
		return [
			'avatar_url' => $this->get_avatar_url( $user_id, $email ),
		];
	}

	/**
	 * Send an OTP verification code to a new mobile number (`change_mobile`).
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function send_mobile_change_otp( int $user_id, string $raw_mobile, string $country = '' ): array|WP_Error {
		$country = '' !== trim( $country ) ? strtoupper( trim( $country ) ) : PhoneNumber::get_default_country();
		$e164    = PhoneNumber::normalize_e164( $raw_mobile, $country );

		if ( null === $e164 ) {
			return new WP_Error(
				'neora_mobile_invalid',
				__( 'Please enter a valid mobile number.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$local        = PhoneNumber::to_iran_local( $e164 ) ?? $e164;
		$current_e164 = $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );
		if ( '' !== $current_e164 && $current_e164 === $e164 ) {
			return new WP_Error(
				'neora_mobile_unchanged',
				__( 'This mobile number is already verified on your account.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		if ( $this->mobile_belongs_to_another_user( $user_id, $e164 ) ) {
			return new WP_Error(
				'neora_mobile_in_use',
				__( 'This mobile number is already linked to another account.', 'neora-core' ),
				[ 'status' => 409 ]
			);
		}

		$otp_manager = new OtpManager();
		$result      = $otp_manager->request_otp( $raw_mobile, 'change_mobile', $country );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return [
			'message'          => __( 'A verification code has been sent to your new mobile number.', 'neora-core' ),
			'e164'             => $e164,
			'local'            => $local,
			'cooldown'         => OtpManager::COOLDOWN_SECONDS,
			'cooldown_seconds' => OtpManager::COOLDOWN_SECONDS,
		];
	}

	/**
	 * Verify OTP code and bind the new verified mobile number to the account.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function verify_mobile_change_otp( int $user_id, string $raw_mobile, string $code, string $country = '' ): array|WP_Error {
		$country = '' !== trim( $country ) ? strtoupper( trim( $country ) ) : PhoneNumber::get_default_country();
		$e164    = PhoneNumber::normalize_e164( $raw_mobile, $country );

		if ( null === $e164 ) {
			return new WP_Error(
				'neora_mobile_invalid',
				__( 'Please enter a valid mobile number.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		if ( $this->mobile_belongs_to_another_user( $user_id, $e164 ) ) {
			return new WP_Error(
				'neora_mobile_in_use',
				__( 'This mobile number is already linked to another account.', 'neora-core' ),
				[ 'status' => 409 ]
			);
		}

		$otp_manager = new OtpManager();
		$verified    = $otp_manager->verify_otp( $raw_mobile, $code, 'change_mobile', $country );
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}

		$local            = PhoneNumber::to_iran_local( $e164 ) ?? $e164;
		$detected_country = PhoneNumber::detect_country( $e164 ) ?? $country;

		if ( function_exists( 'update_user_meta' ) ) {
			update_user_meta( $user_id, self::META_MOBILE_E164, $e164 );
			update_user_meta( $user_id, self::META_MOBILE_LOCAL, $local );
			update_user_meta( $user_id, self::META_MOBILE_COUNTRY, $detected_country );

			$billing_phone = $this->get_user_meta_str( $user_id, 'billing_phone' );
			if ( '' !== $billing_phone || class_exists( 'WooCommerce' ) ) {
				update_user_meta( $user_id, 'billing_phone', $local );
			}
		}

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

		return [
			'message'        => __( 'Mobile number verified and updated successfully.', 'neora-core' ),
			'mobile_e164'    => $e164,
			'mobile_local'   => $local,
			'mobile_country' => $detected_country,
		];
	}

	/**
	 * Change or initialize password securely.
	 */
	public function change_password( int $user_id, object $user, string $current_password, string $new_password, string $confirm_password ): bool|WP_Error {
		if ( strlen( $new_password ) < 8 ) {
			return new WP_Error(
				'neora_password_too_short',
				__( 'New password must be at least 8 characters long.', 'neora-core' ),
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

		$current_hash = isset( $user->user_pass ) ? (string) $user->user_pass : '';
		if ( '' !== $current_hash && '' !== $current_password && function_exists( 'wp_check_password' ) ) {
			if ( ! wp_check_password( $current_password, $current_hash, $user_id ) ) {
				return new WP_Error(
					'neora_password_incorrect',
					__( 'Current password is incorrect.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}
		} elseif ( '' !== $current_hash && '' === $current_password ) {
			$has_mobile = '' !== $this->get_user_meta_str( $user_id, self::META_MOBILE_E164 );
			if ( ! $has_mobile ) {
				return new WP_Error(
					'neora_password_required',
					__( 'Please enter your current password.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}
		}

		if ( function_exists( 'wp_set_password' ) ) {
			wp_set_password( $new_password, $user_id );
		}

		if ( function_exists( 'wp_set_auth_cookie' ) ) {
			wp_set_auth_cookie( $user_id, true );
		}

		$this->record_activity( $user_id, 'password_changed', __( 'Password updated', 'neora-core' ) );
		$this->add_notification(
			$user_id,
			__( 'Password updated', 'neora-core' ),
			__( 'Your account password was changed successfully.', 'neora-core' ),
			'security'
		);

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

		if ( '' === trim( $verifier ) ) {
			return new WP_Error(
				'neora_session_invalid',
				__( 'Session identifier is required.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$all = $manager->get_all();
		if ( ! is_array( $all ) || ! array_key_exists( $verifier, $all ) ) {
			return new WP_Error(
				'neora_session_not_found',
				__( 'Session not found.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$current_token = function_exists( 'wp_get_session_token' ) ? (string) wp_get_session_token() : '';
		$current_hash  = '' !== $current_token ? hash( 'sha256', $current_token ) : '';

		if ( '' !== $current_hash && hash_equals( $current_hash, $verifier ) ) {
			$manager->destroy( $current_token );
		} else {
			unset( $all[ $verifier ] );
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
			$req_id = wp_create_user_request( $email, 'export_personal_data', [], 'confirmed' );
			if ( is_int( $req_id ) && $req_id > 0 ) {
				wp_send_user_request( $req_id );
			}
		}

		$payload = [
			'exported_at'   => gmdate( 'c' ),
			'profile'       => $profile,
			'preferences'   => $this->get_notification_preferences( $user_id ),
			'settings'      => $this->get_account_settings( $user_id, $user ),
			'activity_log'  => $this->get_activity_log( $user_id ),
			'notifications' => $this->get_notifications( $user_id ),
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
			$available = function_exists( 'get_available_languages' ) ? get_available_languages() : [];
			if ( ! in_array( $clean_locale, (array) $available, true ) ) {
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
	 * Submit an account deletion / GDPR erasure request safely.
	 *
	 * Blocks site administrators from frontend self-deletion and logs
	 * structured erasure requests for non-admin users.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function request_account_deletion( int $user_id, object $user, string $confirmation, string $reason = '' ): array|WP_Error {
		if ( function_exists( 'user_can' ) && user_can( $user_id, 'manage_options' ) ) {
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

	private function mobile_belongs_to_another_user( int $user_id, string $e164 ): bool {
		if ( '' === $e164 || ! function_exists( 'get_users' ) ) {
			return false;
		}

		$found = get_users(
			[
				'meta_key'   => self::META_MOBILE_E164,
				'meta_value' => $e164,
				'number'     => 2,
				'fields'     => 'ID',
			]
		);

		foreach ( (array) $found as $other_id ) {
			if ( (int) $other_id > 0 && (int) $other_id !== $user_id ) {
				return true;
			}
		}

		return false;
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
		$raw = $_SERVER['REMOTE_ADDR'] ?? '';
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$clean = trim( $raw );
		return false !== filter_var( $clean, FILTER_VALIDATE_IP ) ? $clean : '';
	}

	private static function sanitize_text( mixed $value ): string {
		$raw = is_scalar( $value ) ? (string) $value : '';
		return function_exists( 'sanitize_text_field' )
			? sanitize_text_field( $raw )
			: trim( strip_tags( $raw ) );
	}
}
