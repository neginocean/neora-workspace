<?php

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Tests\Integration;

use Brain\Monkey;
use Brain\Monkey\Functions;
use NeoraStudio\NeoraCore\Core\CoverImageHelper;
use NeoraStudio\NeoraCore\Modules\Portfolio\PortfolioModule;
use NeoraStudio\NeoraCore\Modules\Services\ServicesModule;
use PHPUnit\Framework\TestCase;

final class CoverImageHelperTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\stubs(
			[
				'wp_unslash'          => static fn( mixed $v ): mixed => $v,
				'sanitize_text_field' => static fn( string $v ): string => trim( $v ),
			]
		);
	}

	protected function tearDown(): void {
		$_POST = [];
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_sanitize_attachment_id_requires_valid_image_attachment(): void {
		Functions\when( 'get_post' )->alias(
			static function ( int $id ): ?object {
				if ( 101 === $id ) {
					return (object) [ 'ID' => 101, 'post_type' => 'attachment' ];
				}
				if ( 102 === $id ) {
					return (object) [ 'ID' => 102, 'post_type' => 'neora_ticket' ];
				}
				return null;
			}
		);
		Functions\when( 'wp_attachment_is_image' )->alias( static fn( int $id ): bool => 101 === $id );

		$this->assertSame( 101, CoverImageHelper::sanitize_attachment_id( '101' ) );
		$this->assertSame( 0, CoverImageHelper::sanitize_attachment_id( '102' ) );
		$this->assertSame( 0, CoverImageHelper::sanitize_attachment_id( [ 'bad' ] ) );
		$this->assertSame( 0, CoverImageHelper::sanitize_attachment_id( '-5' ) );
	}

	public function test_get_cover_id_falls_back_to_featured_image_and_helpers_work(): void {
		Functions\when( 'get_post_meta' )->alias(
			static function ( int $post_id, string $key ): mixed {
				if ( 10 === $post_id && ServicesModule::META_COVER_ID === $key ) {
					return 505;
				}
				if ( 10 === $post_id && ServicesModule::META_COVER_FIT === $key ) {
					return 'contain';
				}
				return '';
			}
		);
		Functions\when( 'get_post_thumbnail_id' )->alias(
			static fn( int $post_id ): int => 20 === $post_id ? 606 : 0
		);

		$this->assertSame( 505, neora_get_service_cover_id( 10 ) );
		$this->assertSame( 'contain', neora_get_service_cover_fit( 10 ) );
		$this->assertSame( 606, neora_get_portfolio_cover_id( 20 ) );
		$this->assertSame( 0, neora_get_portfolio_cover_id( 20, false ) );
	}

	public function test_save_field_persists_or_deletes_cover_and_fit_with_nonce_guard(): void {
		Functions\when( 'wp_verify_nonce' )->justReturn( 1 );
		Functions\when( 'wp_is_post_revision' )->justReturn( false );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'get_post' )->justReturn( (object) [ 'ID' => 303, 'post_type' => 'attachment' ] );
		Functions\when( 'wp_attachment_is_image' )->justReturn( true );

		Functions\expect( 'update_post_meta' )->once()->with( 42, ServicesModule::META_COVER_ID, 303 );
		Functions\expect( 'update_post_meta' )->once()->with( 42, ServicesModule::META_COVER_FIT, 'contain' );

		$_POST = [
			'_neora_meta_nonce'   => 'valid',
			'neora_cover_image_id'  => '303',
			'neora_cover_image_fit' => 'contain',
		];

		CoverImageHelper::save_field( 42, ServicesModule::META_COVER_ID, ServicesModule::META_COVER_FIT );

		Functions\expect( 'delete_post_meta' )->once()->with( 42, PortfolioModule::META_COVER_ID );
		Functions\expect( 'delete_post_meta' )->once()->with( 42, PortfolioModule::META_COVER_FIT );

		$_POST = [
			'_neora_meta_nonce'     => 'valid',
			'neora_cover_image_id'  => '',
			'neora_cover_image_fit' => 'auto',
		];

		CoverImageHelper::save_field( 42, PortfolioModule::META_COVER_ID, PortfolioModule::META_COVER_FIT );
		$this->addToAssertionCount( 1 );
	}

	public function test_save_field_rejects_invalid_nonce_and_returns_early_when_absent(): void {
		Functions\expect( 'wp_verify_nonce' )->never();
		Functions\expect( 'update_post_meta' )->never();
		Functions\expect( 'delete_post_meta' )->never();

		$_POST = [ '_neora_meta_nonce' => 'valid' ];
		CoverImageHelper::save_field( 42, ServicesModule::META_COVER_ID, ServicesModule::META_COVER_FIT );

		Functions\expect( 'wp_verify_nonce' )->once()->with( 'bad', 'neora_save_meta_42' )->andReturn( false );
		$_POST = [
			'_neora_meta_nonce'    => 'bad',
			'neora_cover_image_id' => '303',
		];
		CoverImageHelper::save_field( 42, ServicesModule::META_COVER_ID, ServicesModule::META_COVER_FIT );
		$this->addToAssertionCount( 1 );
	}
}
