<?php
/**
 * Migration 002 — Create WebAuthn passkey credentials table.
 *
 * @package NeoraStudio\NeoraCore\Core\Migration\Migrations
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Core\Migration\Migrations;

use NeoraStudio\NeoraCore\Core\Migration\MigrationInterface;

final class M002AuthSecurityTables implements MigrationInterface {

	public function get_id(): string {
		return '002_auth_security_tables';
	}

	public function get_version(): string {
		return '1.1.0';
	}

	public function get_description(): string {
		return 'Create indexed WebAuthn passkey credentials table for FIDO2 authentication.';
	}

	public function up(): void {
		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || empty( $wpdb->prefix ) ) {
			return;
		}

		$table   = $wpdb->prefix . 'neora_webauthn_credentials';
		$charset = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			credential_id text NOT NULL,
			credential_id_hash char(64) NOT NULL,
			public_key_pem text NOT NULL,
			cose_alg int(11) NOT NULL DEFAULT -7,
			sign_count bigint(20) unsigned NOT NULL DEFAULT 0,
			aaguid char(36) NOT NULL DEFAULT '',
			transports varchar(255) NOT NULL DEFAULT '',
			label varchar(120) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			last_used_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY credential_id_hash (credential_id_hash),
			KEY user_id (user_id)
		) {$charset};";

		if ( defined( 'ABSPATH' ) && is_file( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		if ( function_exists( 'dbDelta' ) ) {
			dbDelta( $sql );
		} elseif ( method_exists( $wpdb, 'query' ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( $sql );
		}
	}
}
