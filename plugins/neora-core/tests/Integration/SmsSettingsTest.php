<?php
/**
 * Integration tests for SmsSettings domain configuration service.
 *
 * @package NeoraStudio\NeoraCore\Tests\Integration
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Tests\Integration;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NeoraStudio\NeoraCore\Core\Bootstrap;
use NeoraStudio\NeoraCore\Services\Sms\SmsSettings;
use NeoraStudio\NeoraCore\Support\SecretBox;
use PHPUnit\Framework\TestCase;

final class SmsSettingsTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'esc_url_raw' )->returnArg();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_container_registers_sms_settings_service(): void {
		$app = Bootstrap::create_application();
		$this->assertTrue( $app->container()->has( 'neora.sms_settings' ) );
		$this->assertInstanceOf( SmsSettings::class, $app->container()->get( 'neora.sms_settings' ) );
		$this->assertInstanceOf( SmsSettings::class, neora_sms_settings() );
	}

	public function test_get_settings_decrypts_persisted_secrets(): void {
		Functions\when( 'wp_salt' )->justReturn( 'test-site-auth-salt-value' );
		$cipher = SecretBox::encrypt( 'super-secret-api-key' );
		$this->assertStringStartsWith( 'neora_enc_v1:', $cipher );

		Functions\when( 'get_option' )->justReturn(
			[
				'sandbox_mode'     => false,
				'default_provider' => 'twilio',
				'twilio_auth_token' => $cipher,
			]
		);

		$settings = SmsSettings::get_settings();

		$this->assertFalse( $settings['sandbox_mode'] );
		$this->assertSame( 'twilio', $settings['default_provider'] );
		$this->assertSame( 'super-secret-api-key', $settings['twilio_auth_token'] );
	}

	public function test_has_secret_decrypt_error_detects_corrupted_twilio_or_webhook_secrets(): void {
		Functions\when( 'wp_salt' )->justReturn( 'rotated-salt' );
		$bad_cipher = 'neora_enc_v1:' . base64_encode( random_bytes( 64 ) );

		Functions\when( 'get_option' )->justReturn(
			[
				'password'          => '',
				'twilio_auth_token' => $bad_cipher,
				'webhook_secret'    => '',
			]
		);
		$this->assertTrue( SmsSettings::has_secret_decrypt_error() );

		Functions\when( 'get_option' )->justReturn(
			[
				'password'          => '',
				'twilio_auth_token' => '',
				'webhook_secret'    => $bad_cipher,
			]
		);
		$this->assertTrue( SmsSettings::has_secret_decrypt_error() );

		Functions\when( 'get_option' )->justReturn( [] );
		$this->assertFalse( SmsSettings::has_secret_decrypt_error() );
	}

	public function test_sanitize_settings_rejects_url_credentials_and_preserves_secrets(): void {
		Functions\when( 'get_option' )->justReturn(
			[
				'password'          => 'neora_enc_v1:stored',
				'twilio_auth_token' => 'neora_enc_v1:stored_twilio',
				'webhook_secret'    => 'neora_enc_v1:stored_webhook',
			]
		);

		$service = new SmsSettings();
		$clean   = $service->sanitize_settings(
			[
				'sandbox_mode' => '1',
				'pattern_code' => ' ۱۲۳۴۵ ',
				'webhook_url'  => 'https://user:pass@sms.example.test/hook',
			]
		);

		$this->assertSame( '12345', $clean['pattern_code'] );
		$this->assertSame( '', $clean['webhook_url'] );
		$this->assertSame( 'neora_enc_v1:stored', $clean['password'] );
		$this->assertSame( 'neora_enc_v1:stored_twilio', $clean['twilio_auth_token'] );
		$this->assertSame( 'neora_enc_v1:stored_webhook', $clean['webhook_secret'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_sanitize_settings_caps_field_lengths_and_clears_constant_backed_secrets(): void {
		if ( ! defined( 'NEORA_SMS_PASSWORD' ) ) {
			define( 'NEORA_SMS_PASSWORD', 'config-defined-secret' );
		}

		Functions\when( 'get_option' )->justReturn(
			[
				'password'          => 'neora_enc_v1:stale_db_password',
				'twilio_auth_token' => 'neora_enc_v1:stored_twilio',
				'webhook_secret'    => 'neora_enc_v1:stored_webhook',
			]
		);

		$service = new SmsSettings();
		$clean   = $service->sanitize_settings(
			[
				'username'          => str_repeat( 'a', 200 ),
				'sender_number'     => str_repeat( '5', 100 ),
				'webhook_url'       => 'https://sms.example.test/hook#fragment',
				'password'          => 'ignored-submitted-password',
				'twilio_auth_token' => '',
			]
		);

		$this->assertSame( 128, strlen( $clean['username'] ) );
		$this->assertSame( 64, strlen( $clean['sender_number'] ) );
		$this->assertSame( '', $clean['webhook_url'] );
		$this->assertSame( '', $clean['password'] );
		$this->assertSame( 'neora_enc_v1:stored_twilio', $clean['twilio_auth_token'] );

		$encoded = $service->encrypt_secrets_before_save(
			[
				'password'          => 'stale-value',
				'twilio_auth_token' => '',
			]
		);
		$this->assertSame( '', $encoded['password'] );
	}
}
