<?php
/**
 * Plugin Name: Neora Client Example Extension
 * Description: Reference client business plugin registering custom post types and account tabs independently of the active theme.
 * Version: 0.1.0
 * Requires PHP: 8.1
 * Text Domain: neora-client-example
 *
 * @package NeoraClientExample
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'neora_client_register_project_cpt' ) ) {
	/**
	 * Register client domain CPT inside client plugin (never inside themes).
	 */
	function neora_client_register_project_cpt(): void {
		if ( ! function_exists( 'register_post_type' ) ) {
			return;
		}

		register_post_type(
			'neora_project',
			[
				'label'        => __( 'Client Projects', 'neora-client-example' ),
				'public'       => true,
				'has_archive'  => true,
				'show_in_rest' => true,
				'supports'     => [ 'title', 'editor', 'thumbnail', 'excerpt' ],
			]
		);
	}
}

if ( ! function_exists( 'neora_client_extend_account_tabs' ) ) {
	/**
	 * Extend Neora Core's user account panel with domain-specific business data.
	 *
	 * @param array<string, array<string, mixed>> $tabs Existing account tabs.
	 * @return array<string, array<string, mixed>>
	 */
	function neora_client_extend_account_tabs( array $tabs ): array {
		$tabs['projects'] = [
			'label'   => __( 'Projects', 'neora-client-example' ),
			'content' => '<div data-neora-client-projects="1"><p>' . esc_html__( 'Active client project deliverables appear here.', 'neora-client-example' ) . '</p></div>',
		];

		return $tabs;
	}
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'init', 'neora_client_register_project_cpt', 10 );
}

if ( function_exists( 'add_filter' ) ) {
	add_filter( 'neora_account_tabs', 'neora_client_extend_account_tabs', 10 );
}
