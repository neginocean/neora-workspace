<?php
/**
 * Neora Core — SMS & Gateway Configuration Service.
 *
 * Owns SMS option defaults, wp-config.php secret constant overrides,
 * SecretBox encryption/decryption, and settings sanitization independently
 * of admin UI classes.
 *
 * @package NeoraStudio\NeoraCore\Services\Sms
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Services\Sms;

use NeoraStudio\NeoraCore\Support\SecretBox;

final class SmsSettings {

	public const OPTION_KEY = 'neora_sms_settings';

	/**
	 * Map of secret option keys to wp-config.php constant overrides.
	 *
	 * @var array<string, string>
	 */
	public const SECRET_CONSTANTS = [
		'password'          => 'NEORA_SMS_PASSWORD',
		'twilio_auth_token' => 'NEORA_TWILIO_AUTH_TOKEN',
		'webhook_secret'    => 'NEORA_WEBHOOK_SECRET',
	];

	/**
	 * @return array<string, mixed>
	 */
	public static function get_default_settings(): array {
		return [
			'sandbox_mode'           => true,
			'default_provider'       => 'melipayamak',
			'international_provider' => '',
			'async_queue_enabled'    => true,
			'username'               => '',
			'password'               => '',
			'sender_number'          => '',
			'pattern_code'           => '',
			'twilio_account_sid'     => '',
			'twilio_auth_token'      => '',
			'twilio_from'            => '',
			'twilio_otp_template'    => '',
			'webhook_url'            => '',
			'webhook_secret'         => '',
			'webhook_otp_template'   => '',
		];
	}

	/**
	 * Retrieve merged SMS configuration with wp-config overrides and decrypted secrets.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$saved = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, [] ) : [];
		if ( ! is_array( $saved ) ) {
			$saved = [];
		}

		$merged = array_merge( self::get_default_settings(), $saved );

		foreach ( self::SECRET_CONSTANTS as $key => $const_name ) {
			if ( self::is_secret_defined_in_config( $const_name ) ) {
				$merged[ $key ] = (string) constant( $const_name );
			} elseif ( '' !== (string) ( $merged[ $key ] ?? '' ) ) {
				$merged[ $key ] = SecretBox::decrypt( (string) $merged[ $key ] );
			}
		}

		return $merged;
	}

	public static function is_secret_defined_in_config( string $constant_name ): bool {
		return defined( $constant_name )
			&& is_string( constant( $constant_name ) )
			&& '' !== constant( $constant_name );
	}

	public static function is_password_defined_in_config(): bool {
		return self::is_secret_defined_in_config( 'NEORA_SMS_PASSWORD' );
	}

	/**
	 * Detect whether any persisted encrypted SMS secret fails decryption.
	 */
	public static function has_secret_decrypt_error(): bool {
		$raw = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, [] ) : [];
		if ( ! is_array( $raw ) ) {
			return false;
		}

		foreach ( self::SECRET_CONSTANTS as $key => $const_name ) {
			if ( self::is_secret_defined_in_config( $const_name ) ) {
				continue;
			}
			if ( empty( $raw[ $key ] ) || ! is_string( $raw[ $key ] ) ) {
				continue;
			}

			SecretBox::decrypt( $raw[ $key ] );
			if ( null !== SecretBox::get_last_error() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Encrypt secret fields immediately prior to option persistence.
	 */
	public function encrypt_secrets_before_save( mixed $value, mixed $old_value = null ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		foreach ( self::SECRET_CONSTANTS as $secret_key => $const_name ) {
			// Do not persist redundant secret copies when overridden via wp-config.php constants.
			if ( self::is_secret_defined_in_config( $const_name ) ) {
				$value[ $secret_key ] = '';
				continue;
			}

			if ( empty( $value[ $secret_key ] ) || ! is_string( $value[ $secret_key ] ) ) {
				continue;
			}

			$encrypted = SecretBox::encrypt( $value[ $secret_key ] );
			if ( '' === $encrypted && null !== SecretBox::get_last_error() ) {
				if ( function_exists( 'add_settings_error' ) ) {
					add_settings_error(
						self::OPTION_KEY,
						'neora_secretbox_encrypt_failed',
						__( 'Could not encrypt the SMS password because OpenSSL encryption is unavailable. Please define NEORA_SMS_PASSWORD in wp-config.php.', 'neora-core' ),
						'error'
					);
				}

				$value[ $secret_key ] = ( is_array( $old_value ) && isset( $old_value[ $secret_key ] ) && is_string( $old_value[ $secret_key ] ) )
					? $old_value[ $secret_key ]
					: '';
				continue;
			}

			$value[ $secret_key ] = $encrypted;
		}

		return $value;
	}

	/**
	 * Sanitize submitted SMS gateway configuration without losing existing or undecryptable secrets.
	 *
	 * @param mixed $input Raw form input.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( mixed $input ): array {
		$existing = self::get_settings();

		if ( ! is_array( $input ) ) {
			return $existing;
		}

		$output                        = [];
		$output['sandbox_mode']        = ! empty( $input['sandbox_mode'] );
		$output['async_queue_enabled'] = ! empty( $input['async_queue_enabled'] );

		$raw_primary                = isset( $input['default_provider'] ) && is_scalar( $input['default_provider'] )
			? preg_replace( '/[^a-z0-9_\-]/', '', strtolower( trim( (string) $input['default_provider'] ) ) )
			: '';
		$raw_primary                = substr( (string) ( $raw_primary ?? '' ), 0, 40 );
		$output['default_provider'] = '' !== $raw_primary ? $raw_primary : 'melipayamak';

		$raw_intl                         = isset( $input['international_provider'] ) && is_scalar( $input['international_provider'] )
			? preg_replace( '/[^a-z0-9_\-]/', '', strtolower( trim( (string) $input['international_provider'] ) ) )
			: '';
		$output['international_provider'] = substr( (string) ( $raw_intl ?? '' ), 0, 40 );

		$text_limits = [
			'username'             => 128,
			'sender_number'        => 64,
			'twilio_account_sid'   => 128,
			'twilio_from'          => 64,
			'twilio_otp_template'  => 500,
			'webhook_otp_template' => 500,
		];
		foreach ( $text_limits as $text_key => $max_len ) {
			$output[ $text_key ] = isset( $input[ $text_key ] )
				? self::cap_clean_text( $input[ $text_key ], $max_len )
				: '';
		}

		$raw_webhook_url = isset( $input['webhook_url'] ) && is_scalar( $input['webhook_url'] )
			? trim( (string) $input['webhook_url'] )
			: '';
		$cleaned_url     = '';
		$webhook_valid   = false;
		if ( '' !== $raw_webhook_url && strlen( $raw_webhook_url ) <= 2048 && false !== filter_var( $raw_webhook_url, FILTER_VALIDATE_URL ) ) {
			$cleaned_url    = function_exists( 'esc_url_raw' ) ? esc_url_raw( $raw_webhook_url, [ 'http', 'https' ] ) : $raw_webhook_url;
			$parts          = parse_url( $cleaned_url );
			$webhook_scheme = is_array( $parts ) && isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
			$webhook_valid  = is_array( $parts )
				&& in_array( $webhook_scheme, [ 'http', 'https' ], true )
				&& ! empty( $parts['host'] )
				&& ! isset( $parts['user'] )
				&& ! isset( $parts['pass'] )
				&& ! isset( $parts['fragment'] );
		}
		$output['webhook_url'] = $webhook_valid ? $cleaned_url : '';

		$raw_pattern        = isset( $input['pattern_code'] ) && is_scalar( $input['pattern_code'] ) ? trim( (string) $input['pattern_code'] ) : '';
		$normalized_pattern = strtr(
			$raw_pattern,
			[
				'۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
				'۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
				'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
				'٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
			]
		);
		$output['pattern_code'] = substr( (string) ( preg_replace( '/[^0-9]/', '', $normalized_pattern ) ?? '' ), 0, 32 );

		$raw_saved = null;
		foreach ( self::SECRET_CONSTANTS as $secret_key => $const_name ) {
			if ( self::is_secret_defined_in_config( $const_name ) ) {
				$output[ $secret_key ] = '';
				continue;
			}

			$submitted = isset( $input[ $secret_key ] ) && is_scalar( $input[ $secret_key ] )
				? trim( (string) $input[ $secret_key ] )
				: '';

			if ( '' !== $submitted ) {
				$output[ $secret_key ] = self::cap_clean_text( $submitted, 512 );
			} else {
				if ( null === $raw_saved ) {
					$raw_saved = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, [] ) : [];
				}
				// Preserve raw stored option value (including undecryptable ciphertext)
				// so a temporary decryption failure never wipes saved credentials.
				$output[ $secret_key ] = is_array( $raw_saved ) && isset( $raw_saved[ $secret_key ] ) && is_string( $raw_saved[ $secret_key ] )
					? $raw_saved[ $secret_key ]
					: '';
			}
		}

		return $output;
	}

	private static function cap_clean_text( mixed $raw, int $max_length ): string {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}

		$clean = sanitize_text_field( trim( (string) $raw ) );
		$clean = preg_replace( '/[\x00-\x1F\x7F]/', '', $clean ) ?? '';

		if ( function_exists( 'mb_substr' ) ) {
			return trim( mb_substr( $clean, 0, $max_length, 'UTF-8' ) );
		}

		return trim( substr( $clean, 0, $max_length ) );
	}
}
