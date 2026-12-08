<?php

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Tests\Integration;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NeoraStudio\NeoraCore\Modules\Account\UserPanelModule;
use NeoraStudio\NeoraCore\Modules\Multilingual\PolylangModule;
use NeoraStudio\NeoraCore\Modules\Portfolio\PortfolioModule;
use NeoraStudio\NeoraCore\Modules\Services\ServicesModule;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;

final class PolylangModuleTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		PolylangModule::reset_rest_locale_state();
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_reports_missing_dependency_when_polylang_is_not_active(): void {
		$module = new PolylangModule();

		if ( PolylangModule::is_polylang_active() ) {
			$this->assertSame( [], $module->get_missing_dependencies() );
		} else {
			$this->assertNotEmpty( $module->get_missing_dependencies() );
		}
	}

	public function test_registers_active_cpts_and_taxonomies_with_polylang(): void {
		Functions\when( 'post_type_exists' )->alias(
			static fn( string $pt ): bool => in_array( $pt, [ ServicesModule::CPT, PortfolioModule::CPT ], true )
		);
		Functions\when( 'taxonomy_exists' )->alias(
			static fn( string $tax ): bool => in_array( $tax, [ ServicesModule::TAX, PortfolioModule::TAX ], true )
		);

		$module = new PolylangModule();

		$post_types = $module->filter_post_types( [ 'post' => 'post' ] );
		$this->assertArrayHasKey( ServicesModule::CPT, $post_types );
		$this->assertArrayHasKey( PortfolioModule::CPT, $post_types );

		$taxonomies = $module->filter_taxonomies( [ 'category' => 'category' ] );
		$this->assertArrayHasKey( ServicesModule::TAX, $taxonomies );
		$this->assertArrayHasKey( PortfolioModule::TAX, $taxonomies );
	}

	public function test_syncs_structured_neora_metas_without_duplication(): void {
		$module = new PolylangModule();
		$metas  = $module->filter_copy_post_metas( [ '_neora_service_code', '_thumbnail_id' ] );

		$this->assertContains( '_neora_service_code', $metas );
		$this->assertContains( '_neora_service_price', $metas );
		$this->assertContains( '_neora_portfolio_completion_year', $metas );
		$this->assertCount( 1, array_keys( $metas, '_neora_service_code', true ) );
	}

	public function test_switches_and_restores_locale_for_neora_rest_routes(): void {
		Functions\when( 'sanitize_key' )->alias( static fn( string $k ): string => strtolower( trim( $k ) ) );

		Functions\expect( 'switch_to_locale' )
			->once()
			->with( 'fa_IR' )
			->andReturn( true );

		Functions\expect( 'restore_previous_locale' )
			->once()
			->andReturn( true );

		$module  = new PolylangModule();
		$request = new WP_REST_Request( [ 'lang' => 'fa' ], '/neora/v1/auth/send-otp' );

		$module->maybe_switch_rest_locale( null, null, $request );
		$module->maybe_restore_rest_locale( [ 'ok' => true ], null, $request );

		$this->addToAssertionCount( 1 );
	}

	public function test_ignores_locale_switch_for_non_neora_rest_routes(): void {
		Functions\expect( 'switch_to_locale' )->never();

		$module  = new PolylangModule();
		$request = new WP_REST_Request( [ 'lang' => 'fa' ], '/wp/v2/posts' );

		$module->maybe_switch_rest_locale( null, null, $request );
		$this->addToAssertionCount( 1 );
	}

	public function test_filter_login_redirect_uses_polylang_localized_home_url(): void {
		Functions\when( 'sanitize_key' )->alias( static fn( string $k ): string => strtolower( trim( $k ) ) );
		Functions\expect( 'pll_home_url' )
			->once()
			->with( 'fa' )
			->andReturn( 'https://neorastudio.ir/fa/' );

		$module  = new PolylangModule();
		$request = new WP_REST_Request( [ 'lang' => 'fa' ], '/neora/v1/auth/verify-otp' );

		$url = $module->filter_login_redirect( 'https://neorastudio.ir/', 42, $request );
		$this->assertSame( 'https://neorastudio.ir/fa/', $url );
	}

	public function test_nested_rest_locale_switching_restores_at_correct_depth(): void {
		Functions\when( 'sanitize_key' )->alias( static fn( string $k ): string => strtolower( trim( $k ) ) );

		Functions\expect( 'switch_to_locale' )
			->twice()
			->andReturn( true );

		Functions\expect( 'restore_previous_locale' )
			->twice()
			->andReturn( true );

		$module  = new PolylangModule();
		$request = new WP_REST_Request( [ 'lang' => 'fa' ], '/neora/v1/auth/send-otp' );

		$module->maybe_switch_rest_locale( null, null, $request );
		$module->maybe_switch_rest_locale( null, null, $request );
		$module->maybe_restore_rest_locale( [ 'ok' => true ], null, $request );
		$module->maybe_restore_rest_locale( [ 'ok' => true ], null, $request );
		$module->maybe_restore_rest_locale( [ 'ok' => true ], null, $request ); // Extra restore must be ignored.

		$this->addToAssertionCount( 1 );
	}

	public function test_register_dynamic_strings_uses_active_currency_from_currency_service(): void {
		Functions\when( 'get_bloginfo' )->justReturn( 'Neora Studio' );
		Functions\when( 'get_option' )->justReturn(
			[
				'default_currency'          => 'USD',
				'sync_woocommerce_currency' => false,
			]
		);

		$registered = [];
		Functions\when( 'pll_register_string' )->alias(
			static function ( string $name, string $string, string $group, bool $multiline ) use ( &$registered ): void {
				$registered[ $name ] = $string;
			}
		);

		$module = new PolylangModule();
		$module->register_dynamic_strings();

		$this->assertSame( 'Neora Studio', $registered['site_brand_name'] );
		$this->assertSame( '$', $registered['currency_label'] );
		$this->assertSame( 'tomans', $registered['currency_symbol_irt'] );
		$this->assertSame( 'rials', $registered['currency_symbol_irr'] );
		$this->assertSame( 'AED', $registered['currency_symbol_aed'] );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rest_locale_switch_syncs_current_language_and_rtl_state(): void {
		Functions\when( 'sanitize_key' )->alias( static fn( string $k ): string => strtolower( trim( $k ) ) );
		Functions\when( 'switch_to_locale' )->justReturn( true );
		Functions\when( 'restore_previous_locale' )->justReturn( true );
		Functions\when( 'pll_current_language' )->justReturn( 'fa' );

		$module  = new PolylangModule();
		$request = new WP_REST_Request( [], '/neora/v1/account/settings', [ 'X-Neora-Lang' => 'en' ] );

		$module->maybe_switch_rest_locale( null, null, $request );
		$this->assertSame( 'en', PolylangModule::current_language( 'slug' ) );
		$this->assertSame( 'en_US', PolylangModule::current_language( 'locale' ) );
		$this->assertFalse( PolylangModule::current_is_rtl() );

		$module->maybe_restore_rest_locale( [ 'ok' => true ], null, $request );
		$this->assertSame( 'fa', PolylangModule::current_language( 'slug' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_filter_account_url_and_language_switch_url_resolve_translated_pages(): void {
		Functions\when( 'pll_current_language' )->alias(
			static fn( string $field = 'slug' ) => 'locale' === $field ? 'en_US' : 'en'
		);
		Functions\when( 'home_url' )->alias(
			static fn( string $path = '' ): string => 'https://example.test/' . ltrim( $path, '/' )
		);
		Functions\when( 'url_to_postid' )->alias(
			static function ( string $url ): int {
				if ( str_contains( $url, '/en/my-account/' ) ) {
					return 202;
				}
				if ( str_contains( $url, '/account/' ) ) {
					return 101;
				}
				return 0;
			}
		);
		Functions\when( 'pll_get_post' )->alias(
			static function ( int $post_id, string $slug ): int {
				if ( 101 === $post_id && 'en' === $slug ) {
					return 202;
				}
				if ( 202 === $post_id && 'fa' === $slug ) {
					return 101;
				}
				return 0;
			}
		);
		Functions\when( 'get_permalink' )->alias(
			static fn( int $post_id ): string => 202 === $post_id
				? 'https://example.test/en/my-account/'
				: 'https://example.test/account/'
		);
		Functions\when( 'pll_home_url' )->alias(
			static fn( string $slug = '' ): string => 'en' === $slug ? 'https://example.test/en/' : 'https://example.test/'
		);

		$module = new PolylangModule();
		$this->assertSame(
			'https://example.test/en/my-account/?neora_tab=support',
			$module->filter_account_url( 'https://example.test/account/?neora_tab=support' )
		);

		$this->assertSame(
			'https://example.test/account/?neora_tab=settings',
			PolylangModule::resolve_language_switch_url( 'fa_IR', 'https://example.test/en/my-account/?neora_tab=settings' )
		);

		$this->assertSame(
			'https://example.test/',
			PolylangModule::resolve_language_switch_url( 'fa_IR', 'https://evil.test/en/my-account/' )
		);
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_user_panel_does_not_override_polylang_locale_on_english_frontend(): void {
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\when( 'get_current_user_id' )->justReturn( 15 );
		Functions\when( 'get_user_meta' )->alias(
			static fn( int $uid, string $key ): string => 'locale' === $key ? 'fa_IR' : ''
		);

		$panel = new UserPanelModule();

		// Single-language site (no Polylang): saved user locale applies on frontend.
		$this->assertSame( 'fa_IR', $panel->filter_frontend_locale( 'en_US' ) );

		// Polylang active: UserPanel must yield to Polylang's active frontend locale.
		Functions\when( 'pll_current_language' )->alias(
			static fn( string $field = 'slug' ) => 'locale' === $field ? 'en_US' : 'en'
		);
		$this->assertSame( 'en_US', $panel->filter_frontend_locale( 'en_US' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_handle_save_settings_returns_polylang_redirect_only_when_language_changes(): void {
		Functions\stubEscapeFunctions();
		Functions\when( 'sanitize_text_field' )->alias(
			static fn( string $text ): string => trim( strip_tags( $text ) )
		);
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'get_current_user_id' )->justReturn( 22 );
		Functions\when( 'get_userdata' )->justReturn( (object) [ 'ID' => 22, 'user_email' => 'u22@example.test' ] );
		Functions\when( 'update_user_meta' )->justReturn( true );
		Functions\when( 'get_user_meta' )->justReturn( '' );
		Functions\when( 'home_url' )->alias(
			static fn( string $path = '' ): string => 'https://example.test/' . ltrim( $path, '/' )
		);
		Functions\when( 'pll_current_language' )->alias(
			static fn( string $field = 'slug' ) => 'locale' === $field ? 'en_US' : 'en'
		);
		Functions\when( 'pll_languages_list' )->justReturn(
			[
				(object) [ 'slug' => 'fa', 'locale' => 'fa_IR', 'name' => 'فارسی', 'is_rtl' => 1 ],
				(object) [ 'slug' => 'en', 'locale' => 'en_US', 'name' => 'English', 'is_rtl' => 0 ],
			]
		);
		Functions\when( 'pll_home_url' )->alias(
			static fn( string $slug = '' ): string => 'fa' === $slug ? 'https://example.test/' : 'https://example.test/en/'
		);

		$panel = new UserPanelModule();

		// Saving same language (only changing theme) must not trigger a redirect.
		$same_req = new WP_REST_Request(
			[
				'locale'      => 'en_US',
				'theme'       => 'dark',
				'current_url' => 'https://example.test/en/account/?neora_tab=settings',
			],
			'/neora/v1/account/settings'
		);
		$same_res = $panel->handle_save_settings( $same_req );
		$this->assertSame( 200, $same_res->get_status() );
		$this->assertSame( '', $same_res->get_data()['redirect_url'] );

		// Switching from en_US to fa_IR returns localized redirect URL.
		$switch_req = new WP_REST_Request(
			[
				'locale'      => 'fa_IR',
				'theme'       => 'dark',
				'current_url' => 'https://example.test/en/account/?neora_tab=settings',
			],
			'/neora/v1/account/settings'
		);
		$switch_res = $panel->handle_save_settings( $switch_req );
		$this->assertSame( 200, $switch_res->get_status() );
		$this->assertSame( 'https://example.test/', $switch_res->get_data()['redirect_url'] );
	}
}
