<?php
/**
 * OTP Generation, Rate-Limiting, and Verification Manager.
 *
 * @package NeoraStudio\NeoraCore
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Services\Sms;

use WP_Error;

/**
 * Manages OTP lifecycle using WordPress transients with hashed storage and brute-force protection.
 */
final class OtpManager {

	/**
	 * Transient prefix for OTP records.
	 */
	private const TRANSIENT_PREFIX = 'neora_otp_';

	/**
	 * Dedicated transient prefix for send cooldown state (never cleared by verify failures).
	 */
	private const COOLDOWN_TRANSIENT_PREFIX = 'neora_otp_cd_';

	/**
	 * Dedicated transient prefixes for sliding per-recipient send quotas.
	 */
	private const HOURLY_QUOTA_PREFIX        = 'neora_otp_qh_';
	private const DAILY_QUOTA_PREFIX         = 'neora_otp_qd_';
	private const GLOBAL_HOURLY_QUOTA_PREFIX = 'neora_otp_qgh_';
	private const GLOBAL_DAILY_QUOTA_PREFIX  = 'neora_otp_qgd_';

	/**
	 * OTP validity duration in seconds (5 minutes).
	 */
	public const EXPIRATION_SECONDS = 300;

	/**
	 * Minimum wait time between consecutive SMS requests in seconds (2 minutes).
	 */
	public const COOLDOWN_SECONDS = 120;

	/**
	 * Maximum failed verification attempts before invalidating the OTP.
	 */
	public const MAX_ATTEMPTS = 5;

	/**
	 * Default per-recipient OTP send limits and windows.
	 */
	public const DEFAULT_HOURLY_LIMIT        = 5;
	public const DEFAULT_DAILY_LIMIT         = 10;
	public const DEFAULT_GLOBAL_HOURLY_LIMIT = 8;
	public const DEFAULT_GLOBAL_DAILY_LIMIT  = 15;
	public const HOURLY_WINDOW_SECONDS       = 3600;
	public const DAILY_WINDOW_SECONDS        = 86400;

	/**
	 * SMS dispatcher (SmsManager or legacy MelipayamakClient).
	 */
	private SmsManager|MelipayamakClient $sms_client;

	/** @var callable(): string */
	private $code_generator;

	public function __construct( SmsManager|MelipayamakClient $sms_client, ?callable $code_generator = null ) {
		$this->sms_client     = $sms_client;
		$this->code_generator = $code_generator ?? static fn(): string => (string) random_int( 10000, 99999 );
	}

	/**
	 * Generate, store, and send a 5-digit OTP to the given mobile number.
	 *
	 * @param string      $recipient Raw local or international mobile number.
	 * @param string      $purpose   OTP purpose scope (e.g. 'login', 'change_mobile').
	 * @param string|null $country   Optional ISO-2 default country code override.
	 * @return true|WP_Error True on success, WP_Error on validation/cooldown/gateway failure.
	 */
	public function request_otp( string $recipient, string $purpose = 'login', ?string $country = null ): bool|WP_Error {
		$mobile = PhoneNumber::normalize_e164( $recipient, $country );
		if ( null === $mobile ) {
			return new WP_Error(
				'neora_otp_invalid_mobile',
				__( 'The provided mobile number is invalid.', 'neora-core' )
			);
		}

		$normalized_purpose = self::normalize_purpose( $purpose );
		$lock_key           = 'neora_lock_otp_req_' . md5( $normalized_purpose . '|' . $mobile );
		$lock_mode          = self::acquire_lock( $lock_key, 15 );

		if ( false === $lock_mode ) {
			return new WP_Error(
				'neora_otp_busy',
				__( 'Please wait a moment and try your verification again.', 'neora-core' )
			);
		}

		try {
			$transient_key     = self::get_transient_key( $mobile, $normalized_purpose );
			$cooldown_key      = self::get_cooldown_key( $mobile, $normalized_purpose );
			$hourly_key        = self::get_hourly_quota_key( $mobile, $normalized_purpose );
			$daily_key         = self::get_daily_quota_key( $mobile, $normalized_purpose );
			$global_hourly_key = self::get_global_hourly_quota_key( $mobile );
			$global_daily_key  = self::get_global_daily_quota_key( $mobile );
			$now               = time();

			// Enforce rate-limiting cooldown from dedicated storage unaffected by verify deletion.
			$cooldown_record = get_transient( $cooldown_key );
			$requested_at    = null;
			if ( is_array( $cooldown_record ) && isset( $cooldown_record['requested_at'] ) ) {
				$requested_at = (int) $cooldown_record['requested_at'];
			} elseif ( is_numeric( $cooldown_record ) ) {
				$requested_at = (int) $cooldown_record;
			} else {
				$existing = get_transient( $transient_key );
				if ( is_array( $existing ) && isset( $existing['requested_at'] ) ) {
					$requested_at = (int) $existing['requested_at'];
				}
			}

			if ( null !== $requested_at ) {
				$elapsed = max( 0, $now - $requested_at );
				if ( $elapsed < self::COOLDOWN_SECONDS ) {
					$remaining = self::COOLDOWN_SECONDS - $elapsed;
					return new WP_Error(
						'neora_otp_cooldown',
						sprintf(
							/* translators: %d: Remaining seconds before next OTP request. */
							__( 'Please wait %d seconds before requesting a new code.', 'neora-core' ),
							$remaining
						),
						[ 'retry_after' => $remaining ]
					);
				}
			}

			$daily_limit  = function_exists( 'apply_filters' )
				? (int) apply_filters( 'neora_otp_daily_limit', self::DEFAULT_DAILY_LIMIT, $mobile, $normalized_purpose )
				: self::DEFAULT_DAILY_LIMIT;
			$daily_check  = self::check_recipient_quota(
				$daily_key,
				$daily_limit,
				self::DAILY_WINDOW_SECONDS,
				$now,
				__( 'Daily verification code limit reached for this number. Please try again later.', 'neora-core' )
			);
			if ( is_wp_error( $daily_check ) ) {
				return $daily_check;
			}

			$hourly_limit = function_exists( 'apply_filters' )
				? (int) apply_filters( 'neora_otp_hourly_limit', self::DEFAULT_HOURLY_LIMIT, $mobile, $normalized_purpose )
				: self::DEFAULT_HOURLY_LIMIT;
			$hourly_check = self::check_recipient_quota(
				$hourly_key,
				$hourly_limit,
				self::HOURLY_WINDOW_SECONDS,
				$now,
				__( 'Too many verification codes requested for this number. Please try again later.', 'neora-core' )
			);
			if ( is_wp_error( $hourly_check ) ) {
				return $hourly_check;
			}

			$global_daily_limit = function_exists( 'apply_filters' )
				? (int) apply_filters( 'neora_otp_global_daily_limit', self::DEFAULT_GLOBAL_DAILY_LIMIT, $mobile, $normalized_purpose )
				: self::DEFAULT_GLOBAL_DAILY_LIMIT;
			$global_daily_check = self::check_recipient_quota(
				$global_daily_key,
				$global_daily_limit,
				self::DAILY_WINDOW_SECONDS,
				$now,
				__( 'Daily verification code limit reached for this number. Please try again later.', 'neora-core' )
			);
			if ( is_wp_error( $global_daily_check ) ) {
				return $global_daily_check;
			}

			$global_hourly_limit = function_exists( 'apply_filters' )
				? (int) apply_filters( 'neora_otp_global_hourly_limit', self::DEFAULT_GLOBAL_HOURLY_LIMIT, $mobile, $normalized_purpose )
				: self::DEFAULT_GLOBAL_HOURLY_LIMIT;
			$global_hourly_check = self::check_recipient_quota(
				$global_hourly_key,
				$global_hourly_limit,
				self::HOURLY_WINDOW_SECONDS,
				$now,
				__( 'Too many verification codes requested for this number. Please try again later.', 'neora-core' )
			);
			if ( is_wp_error( $global_hourly_check ) ) {
				return $global_hourly_check;
			}

			$otp_code = (string) ( $this->code_generator )();

			if ( $this->sms_client instanceof SmsManager ) {
				$send_result = $this->sms_client->send_pattern(
					$mobile,
					[ $otp_code ],
					null,
					$country,
					null,
					[
						'purpose' => $normalized_purpose,
						'is_otp'  => true,
					]
				);
			} else {
				$local       = PhoneNumber::to_iran_local( $mobile );
				$send_result = null !== $local
					? $this->sms_client->send_pattern( $local, [ $otp_code ] )
					: new WP_Error(
						'neora_sms_international_unsupported',
						__( 'The active SMS client only supports Iranian mobile numbers.', 'neora-core' )
					);
			}

			if ( is_wp_error( $send_result ) ) {
				return $send_result;
			}

			set_transient( $cooldown_key, [ 'requested_at' => $now ], self::COOLDOWN_SECONDS );
			self::increment_recipient_quota( $hourly_key, self::HOURLY_WINDOW_SECONDS, $now );
			self::increment_recipient_quota( $daily_key, self::DAILY_WINDOW_SECONDS, $now );
			self::increment_recipient_quota( $global_hourly_key, self::HOURLY_WINDOW_SECONDS, $now );
			self::increment_recipient_quota( $global_daily_key, self::DAILY_WINDOW_SECONDS, $now );

			$record = [
				'code_hash'    => wp_hash( self::build_hash_payload( $mobile, $otp_code, $normalized_purpose ) ),
				'attempts'     => 0,
				'requested_at' => $now,
			];

			set_transient( $transient_key, $record, self::EXPIRATION_SECONDS );

			return true;
		} finally {
			self::release_lock( $lock_key, $lock_mode );
		}
	}

	/**
	 * Verify a user-submitted OTP code against the stored transient.
	 *
	 * @param string      $recipient Raw local or international mobile number.
	 * @param string      $code      Raw OTP code (supports Persian/Arabic digits).
	 * @param string      $purpose   OTP purpose scope (must match request_otp).
	 * @param string|null $country   Optional ISO-2 default country code override.
	 * @return true|WP_Error True if valid, WP_Error if expired, invalid, or locked out.
	 */
	public function verify_otp( string $recipient, string $code, string $purpose = 'login', ?string $country = null ): bool|WP_Error {
		$mobile = PhoneNumber::normalize_e164( $recipient, $country );
		if ( null === $mobile ) {
			return new WP_Error(
				'neora_otp_invalid_mobile',
				__( 'The provided mobile number is invalid.', 'neora-core' )
			);
		}

		$normalized_code = self::normalize_digits( $code );
		if ( 1 !== preg_match( '/^[0-9]{5}$/D', $normalized_code ) ) {
			return new WP_Error(
				'neora_otp_invalid_format',
				__( 'The verification code must be a 5-digit number.', 'neora-core' )
			);
		}

		$normalized_purpose = self::normalize_purpose( $purpose );
		$lock_key           = 'neora_lock_otp_ver_' . md5( $normalized_purpose . '|' . $mobile );
		$lock_mode          = self::acquire_lock( $lock_key, 10 );

		if ( false === $lock_mode ) {
			return new WP_Error(
				'neora_otp_busy',
				__( 'Please wait a moment and try your verification again.', 'neora-core' )
			);
		}

		try {
			$transient_key = self::get_transient_key( $mobile, $normalized_purpose );
			$record        = get_transient( $transient_key );

			if ( ! is_array( $record ) || empty( $record['code_hash'] ) ) {
				return new WP_Error(
					'neora_otp_expired',
					__( 'Verification code has expired or does not exist. Please request a new code.', 'neora-core' )
				);
			}

			$attempts      = (int) ( $record['attempts'] ?? 0 );
			$code_hash     = (string) $record['code_hash'];
			$expected_hash = wp_hash( self::build_hash_payload( $mobile, $normalized_code, $normalized_purpose ) );

			if ( ! hash_equals( $code_hash, $expected_hash ) ) {
				++$attempts;

				if ( $attempts >= self::MAX_ATTEMPTS ) {
					delete_transient( $transient_key );
					return new WP_Error(
						'neora_otp_max_attempts',
						__( 'Too many failed attempts. Please request a new verification code.', 'neora-core' )
					);
				}

				$record['attempts'] = $attempts;
				$remaining_ttl      = max( 1, self::EXPIRATION_SECONDS - ( time() - (int) ( $record['requested_at'] ?? time() ) ) );
				set_transient( $transient_key, $record, $remaining_ttl );

				return new WP_Error(
					'neora_otp_mismatch',
					__( 'The verification code entered is incorrect.', 'neora-core' )
				);
			}

			// One-time use: consume and delete the transient immediately upon success.
			delete_transient( $transient_key );

			return true;
		} finally {
			self::release_lock( $lock_key, $lock_mode );
		}
	}

	private static function acquire_lock( string $lock_key, int $ttl = 10 ): string|false {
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

	private static function release_lock( string $lock_key, string $mode ): void {
		if ( 'ext' === $mode && function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $lock_key, 'neora_locks' );
			return;
		}

		if ( 'option' === $mode && function_exists( 'delete_option' ) ) {
			delete_option( $lock_key );
		}
	}

	/**
	 * Convert Persian/Arabic numerals in OTP input to Latin digits.
	 *
	 * @param string $raw Raw code input.
	 * @return string Trimmed string with Latin digits.
	 */
	public static function normalize_digits( string $raw ): string {
		return strtr(
			trim( $raw ),
			[
				'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
				'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
				'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
				'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
			]
		);
	}

	/**
	 * Build deterministic purpose-scoped transient key for a normalized mobile number.
	 */
	private static function get_transient_key( string $normalized_mobile, string $purpose ): string {
		return self::TRANSIENT_PREFIX . md5( $purpose . '|' . $normalized_mobile );
	}

	private static function get_cooldown_key( string $normalized_mobile, string $purpose ): string {
		return self::COOLDOWN_TRANSIENT_PREFIX . md5( $purpose . '|' . $normalized_mobile );
	}

	private static function get_hourly_quota_key( string $normalized_mobile, string $purpose ): string {
		return self::HOURLY_QUOTA_PREFIX . md5( $purpose . '|' . $normalized_mobile );
	}

	private static function get_daily_quota_key( string $normalized_mobile, string $purpose ): string {
		return self::DAILY_QUOTA_PREFIX . md5( $purpose . '|' . $normalized_mobile );
	}

	private static function get_global_hourly_quota_key( string $normalized_mobile ): string {
		return self::GLOBAL_HOURLY_QUOTA_PREFIX . md5( $normalized_mobile );
	}

	private static function get_global_daily_quota_key( string $normalized_mobile ): string {
		return self::GLOBAL_DAILY_QUOTA_PREFIX . md5( $normalized_mobile );
	}

	private static function check_recipient_quota(
		string $quota_key,
		int $max_requests,
		int $window_seconds,
		int $now,
		string $message
	): bool|WP_Error {
		if ( $max_requests <= 0 ) {
			return true;
		}

		$record = get_transient( $quota_key );
		if (
			is_array( $record )
			&& isset( $record['count'], $record['window_start'] )
			&& ( $now - (int) $record['window_start'] ) < $window_seconds
			&& (int) $record['count'] >= $max_requests
		) {
			$retry_after = max( 1, $window_seconds - ( $now - (int) $record['window_start'] ) );
			return new WP_Error(
				'neora_otp_rate_limited',
				$message,
				[ 'retry_after' => $retry_after ]
			);
		}

		return true;
	}

	private static function increment_recipient_quota( string $quota_key, int $window_seconds, int $now ): void {
		$record = get_transient( $quota_key );
		if (
			! is_array( $record )
			|| ! isset( $record['count'], $record['window_start'] )
			|| ( $now - (int) $record['window_start'] ) >= $window_seconds
		) {
			set_transient(
				$quota_key,
				[
					'count'        => 1,
					'window_start' => $now,
				],
				$window_seconds
			);
			return;
		}

		$elapsed       = max( 0, $now - (int) $record['window_start'] );
		$remaining_ttl = max( 1, $window_seconds - $elapsed );
		$record['count'] = (int) $record['count'] + 1;

		set_transient( $quota_key, $record, $remaining_ttl );
	}

	private static function build_hash_payload( string $normalized_mobile, string $code, string $purpose ): string {
		return $purpose . '|' . $normalized_mobile . '|' . $code;
	}

	private static function normalize_purpose( string $purpose ): string {
		$clean = preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $purpose ) ) ) ?? '';
		return '' !== $clean ? $clean : 'login';
	}
}
