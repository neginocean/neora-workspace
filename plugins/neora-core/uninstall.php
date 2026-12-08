<?php
/**
 * Neora Core — Uninstall handler.
 *
 * WordPress calls this file when the plugin is deleted from the admin.
 * It must never be executed directly.
 *
 * Future milestones will add real cleanup here (custom tables, options, etc.)
 * as each piece of data is introduced. Every removal will be documented
 * alongside the migration that created the data.
 */

declare(strict_types=1);

// WordPress sets this constant before including this file.
// If it is not set, someone is accessing the file directly — bail out.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

// -------------------------------------------------------------------
// Placeholder — no persistent data exists yet.
//
// When data is added in later milestones, removals will follow this
// pattern to keep cleanup readable:
//
//   // Remove plugin options.
//   delete_option( 'neora_core_settings' );
//
//   // Drop custom tables (example — not added yet).
//   global $wpdb;
//   $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}neora_leads" );
//
// -------------------------------------------------------------------
delete_option( 'neora_sms_settings' );
delete_option( 'neora_auth_settings' );
delete_option( 'neora_core_general_settings' );
delete_option( 'neora_core_regional_settings' );
delete_option( 'neora_active_modules' );
delete_option( 'neora_flush_rewrite_rules' );
delete_option( 'neora_wc_settings' );
delete_option( 'neora_core_db_version' );
delete_option( 'neora_core_migrations' );
delete_transient( 'neora_core_migration_lock' );
delete_option( 'neora_sms_queue' );
delete_transient( 'neora_sms_queue_lock' );
delete_option( 'neora_ticket_caps_version' );
if ( function_exists( 'wp_roles' ) ) {
	$neora_roles = wp_roles();
	if ( is_object( $neora_roles ) && isset( $neora_roles->role_objects ) && is_array( $neora_roles->role_objects ) ) {
		$neora_ticket_caps = [
			'manage_neora_tickets',
			'edit_neora_ticket',
			'read_neora_ticket',
			'delete_neora_ticket',
			'edit_neora_tickets',
			'edit_others_neora_tickets',
			'publish_neora_tickets',
			'read_private_neora_tickets',
			'delete_neora_tickets',
			'delete_private_neora_tickets',
			'delete_published_neora_tickets',
			'delete_others_neora_tickets',
			'edit_private_neora_tickets',
			'edit_published_neora_tickets',
			'create_neora_tickets',
		];
		foreach ( $neora_roles->role_objects as $neora_role ) {
			if ( is_object( $neora_role ) && method_exists( $neora_role, 'remove_cap' ) ) {
				foreach ( $neora_ticket_caps as $neora_cap ) {
					$neora_role->remove_cap( $neora_cap );
				}
			}
		}
	}
}
if ( function_exists( 'wp_unschedule_hook' ) ) {
	wp_unschedule_hook( 'neora_sms_process_queue' );
	wp_unschedule_hook( 'neora_sms_process_queue_job' );
} elseif ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	wp_clear_scheduled_hook( 'neora_sms_process_queue' );
	wp_clear_scheduled_hook( 'neora_sms_process_queue_job' );
}

$neora_user_meta_keys = [
	'_neora_mobile',
	'_neora_mobile_local',
	'_neora_mobile_country',
	'_neora_password_initialized',
	'_neora_pending_email',
	'_neora_avatar_id',
	'_neora_avatar_url',
	'_neora_activity_log',
	'_neora_notifications',
	'_neora_notification_prefs',
	'_neora_last_login',
	'_neora_login_count',
	'_neora_theme_preference',
	'_neora_deletion_request',
	'_neora_google_sub',
	'_neora_trusted_devices',
	'_neora_risk_events',
];

if ( function_exists( 'delete_metadata' ) ) {
	foreach ( $neora_user_meta_keys as $neora_meta_key ) {
		delete_metadata( 'user', 0, $neora_meta_key, '', true );
	}
}

global $wpdb;
if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'prepare' ) && method_exists( $wpdb, 'query' ) ) {
	if ( isset( $wpdb->options ) && is_string( $wpdb->options ) && '' !== $wpdb->options ) {
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				'_transient_neora_otp_%',
				'_transient_timeout_neora_otp_%',
				'_transient_neora_google_%',
				'_transient_timeout_neora_google_%',
				'_transient_neora_auth_%',
				'_transient_timeout_neora_auth_%',
				'neora_lock_%'
			)
		);
	}

	if ( isset( $wpdb->sitemeta ) && is_string( $wpdb->sitemeta ) && '' !== $wpdb->sitemeta ) {
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s OR meta_key LIKE %s",
				'_site_transient_neora_otp_%',
				'_site_transient_timeout_neora_otp_%',
				'neora_lock_%'
			)
		);
	}

	if ( isset( $wpdb->usermeta ) && is_string( $wpdb->usermeta ) && '' !== $wpdb->usermeta ) {
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
				'\_neora\_%'
			)
		);
	}
}

$neora_purge_content = function_exists( 'apply_filters' )
	? (bool) apply_filters( 'neora_core_uninstall_purge_content', false )
	: false;

if ( $neora_purge_content && function_exists( 'get_posts' ) && function_exists( 'wp_delete_post' ) ) {
	$neora_post_ids = get_posts(
		[
			'post_type'      => [ 'neora_ticket', 'service', 'neora_portfolio' ],
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		]
	);
	foreach ( (array) $neora_post_ids as $neora_post_id ) {
		if ( (int) $neora_post_id > 0 ) {
			wp_delete_post( (int) $neora_post_id, true );
		}
	}
}

if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) && ! empty( $wpdb->prefix ) ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}neora_webauthn_credentials" );
}
