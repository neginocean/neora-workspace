<?php
/**
 * Neora Core — CPT-Backed User Support Ticket Service.
 *
 * Stores customer support conversations in a private `neora_ticket` post type
 * (`public => false`, `rewrite => false`) with strict ownership checks,
 * replies (`neora_ticket_reply` comments), and status transitions.
 *
 * @package NeoraStudio\NeoraCore\Modules\Account
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Account;

use WP_Error;

final class SupportTicketService {

	public const POST_TYPE          = 'neora_ticket';
	public const COMMENT_TYPE       = 'neora_ticket_reply';
	public const CAP_MANAGE_TICKETS = 'manage_neora_tickets';
	public const CAPS_OPTION_KEY    = 'neora_ticket_caps_version';
	public const CAPS_VERSION       = '1';

	private const META_CATEGORY = '_neora_ticket_category';
	private const META_PRIORITY = '_neora_ticket_priority';
	private const META_STATUS   = '_neora_ticket_status';

	private bool $reading_authorized_thread = false;

	/**
	 * Dedicated CPT capabilities mapped to `neora_ticket` / `neora_tickets`.
	 *
	 * @return array<string, string>
	 */
	public static function get_post_type_capabilities(): array {
		return [
			'edit_post'              => 'edit_neora_ticket',
			'read_post'              => 'read_neora_ticket',
			'delete_post'            => 'delete_neora_ticket',
			'edit_posts'             => 'edit_neora_tickets',
			'edit_others_posts'      => 'edit_others_neora_tickets',
			'publish_posts'          => 'publish_neora_tickets',
			'read_private_posts'     => 'read_private_neora_tickets',
			'delete_posts'           => 'delete_neora_tickets',
			'delete_private_posts'   => 'delete_private_neora_tickets',
			'delete_published_posts' => 'delete_published_neora_tickets',
			'delete_others_posts'    => 'delete_others_neora_tickets',
			'edit_private_posts'     => 'edit_private_neora_tickets',
			'edit_published_posts'   => 'edit_published_neora_tickets',
			'create_posts'           => 'create_neora_tickets',
		];
	}

	/**
	 * All dedicated support ticket capabilities granted to authorized staff roles.
	 *
	 * @return list<string>
	 */
	public static function get_staff_capabilities(): array {
		return array_values(
			array_unique(
				array_merge(
					[ self::CAP_MANAGE_TICKETS ],
					array_values( self::get_post_type_capabilities() )
				)
			)
		);
	}

	public function register_post_type(): void {
		if ( ! function_exists( 'register_post_type' ) ) {
			return;
		}

		register_post_type(
			self::POST_TYPE,
			[
				'labels'              => [
					'name'          => __( 'Support Tickets', 'neora-core' ),
					'singular_name' => __( 'Support Ticket', 'neora-core' ),
				],
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'users.php',
				'show_in_rest'        => false,
				'exclude_from_search' => true,
				'publicly_queryable'  => false,
				'rewrite'             => false,
				'query_var'           => false,
				'capability_type'     => [ 'neora_ticket', 'neora_tickets' ],
				'map_meta_cap'        => true,
				'capabilities'        => self::get_post_type_capabilities(),
				'supports'            => [ 'title', 'editor', 'author', 'comments' ],
			]
		);

		$this->ensure_capabilities();
	}

	/**
	 * Idempotently provision dedicated support ticket capabilities to staff roles.
	 */
	public function ensure_capabilities( bool $force = false ): void {
		if ( ! $force && function_exists( 'get_option' ) && self::CAPS_VERSION === (string) get_option( self::CAPS_OPTION_KEY, '' ) ) {
			return;
		}

		if ( ! function_exists( 'get_role' ) ) {
			return;
		}

		$roles = [ 'administrator' ];
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_ticket_staff_roles', $roles );
			if ( is_array( $filtered ) ) {
				$roles = array_values(
					array_filter(
						$filtered,
						static fn( mixed $r ): bool => is_string( $r ) && '' !== trim( $r )
					)
				);
			}
		}

		$caps = self::get_staff_capabilities();
		foreach ( $roles as $role_slug ) {
			$role = get_role( $role_slug );
			if ( ! is_object( $role ) || ! method_exists( $role, 'add_cap' ) ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				if ( ! method_exists( $role, 'has_cap' ) || ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}

		if ( function_exists( 'update_option' ) ) {
			update_option( self::CAPS_OPTION_KEY, self::CAPS_VERSION, true );
		}
	}

	/**
	 * Determine whether a user holds dedicated support ticket staff capabilities.
	 */
	public function is_ticket_staff( int $user_id ): bool {
		if ( $user_id <= 0 || ! function_exists( 'user_can' ) ) {
			return false;
		}

		return (bool) user_can( $user_id, self::CAP_MANAGE_TICKETS );
	}

	/**
	 * Verify ticket access permission for REST or service guards.
	 *
	 * @return true|WP_Error
	 */
	public function can_access_ticket( int $user_id, int $ticket_id ): bool|WP_Error {
		$authorized = $this->get_authorized_ticket( $user_id, $ticket_id );
		return is_wp_error( $authorized ) ? $authorized : true;
	}

	/**
	 * Prevent internal ticket reply comments from leaking via public comment queries/feeds/REST.
	 */
	public function exclude_ticket_comments( mixed $query ): void {
		if (
			$this->reading_authorized_thread
			|| ! is_object( $query )
			|| ! isset( $query->query_vars )
			|| ! is_array( $query->query_vars )
		) {
			return;
		}

		$current_uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$post_id     = isset( $query->query_vars['post_id'] ) ? (int) $query->query_vars['post_id'] : 0;
		$req_type    = $query->query_vars['type'] ?? '';
		$req_post    = $post_id > 0 && function_exists( 'get_post' ) ? get_post( $post_id ) : null;
		$is_ticket   = is_object( $req_post ) && self::POST_TYPE === (string) ( $req_post->post_type ?? '' );

		if ( $is_ticket && $this->is_ticket_staff( $current_uid ) ) {
			return;
		}

		if ( $is_ticket || self::COMMENT_TYPE === $req_type ) {
			$query->query_vars['post__in'] = [ 0 ];
		}

		$not_in = isset( $query->query_vars['type__not_in'] ) && is_array( $query->query_vars['type__not_in'] )
			? $query->query_vars['type__not_in']
			: [];

		if ( ! in_array( self::COMMENT_TYPE, $not_in, true ) ) {
			$not_in[]                          = self::COMMENT_TYPE;
			$query->query_vars['type__not_in'] = $not_in;
		}
	}

	/**
	 * @return array<string, string>
	 */
	public function get_categories(): array {
		return [
			'general'   => __( 'General Inquiry', 'neora-core' ),
			'technical' => __( 'Technical Support', 'neora-core' ),
			'billing'   => __( 'Orders & Billing', 'neora-core' ),
			'account'   => __( 'Account & Security', 'neora-core' ),
		];
	}

	/**
	 * @return array<string, string>
	 */
	public function get_priorities(): array {
		return [
			'low'    => __( 'Low', 'neora-core' ),
			'normal' => __( 'Normal', 'neora-core' ),
			'high'   => __( 'High', 'neora-core' ),
		];
	}

	/**
	 * @return array<string, string>
	 */
	public function get_statuses(): array {
		return [
			'open'     => __( 'Open', 'neora-core' ),
			'answered' => __( 'Answered', 'neora-core' ),
			'closed'   => __( 'Closed', 'neora-core' ),
		];
	}

	/**
	 * List tickets authored by the specified user.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function get_user_tickets( int $user_id ): array {
		if ( $user_id <= 0 || ! function_exists( 'get_posts' ) ) {
			return [];
		}

		$posts = get_posts(
			[
				'post_type'      => self::POST_TYPE,
				'post_status'    => [ 'private', 'publish' ],
				'author'         => $user_id,
				'posts_per_page' => 25,
				'orderby'        => 'date',
				'order'          => 'DESC',
			]
		);

		$list = [];
		foreach ( (array) $posts as $post ) {
			if ( ! is_object( $post ) ) {
				continue;
			}
			if ( isset( $post->post_type ) && '' !== (string) $post->post_type && self::POST_TYPE !== (string) $post->post_type ) {
				continue;
			}
			if ( (int) ( $post->post_author ?? 0 ) !== $user_id ) {
				continue;
			}
			$list[] = $this->format_ticket_summary( $post );
		}

		return $list;
	}

	/**
	 * Create a new support ticket for the user.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_ticket( int $user_id, string $subject, string $message, string $category = 'general', string $priority = 'normal' ): array|WP_Error {
		if ( $user_id <= 0 ) {
			return new WP_Error(
				'neora_ticket_forbidden',
				__( 'You do not have permission to access this ticket.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		$clean_subject = self::sanitize_text( $subject );
		$clean_message = self::sanitize_textarea( $message );

		if ( '' === $clean_subject || '' === $clean_message ) {
			return new WP_Error(
				'neora_ticket_fields_required',
				__( 'Please enter both a ticket subject and message.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$categories = $this->get_categories();
		$priorities = $this->get_priorities();
		$clean_cat  = array_key_exists( $category, $categories ) ? $category : 'general';
		$clean_pri  = array_key_exists( $priority, $priorities ) ? $priority : 'normal';

		if ( ! function_exists( 'wp_insert_post' ) ) {
			return new WP_Error(
				'neora_ticket_unavailable',
				__( 'Support ticket system is unavailable.', 'neora-core' ),
				[ 'status' => 500 ]
			);
		}

		$post_id = wp_insert_post(
			[
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'private',
				'post_author'  => $user_id,
				'post_title'   => $clean_subject,
				'post_content' => $clean_message,
			],
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		if ( function_exists( 'update_post_meta' ) ) {
			update_post_meta( (int) $post_id, self::META_CATEGORY, $clean_cat );
			update_post_meta( (int) $post_id, self::META_PRIORITY, $clean_pri );
			update_post_meta( (int) $post_id, self::META_STATUS, 'open' );
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_support_ticket_created', (int) $post_id, $user_id );
		}

		$post = function_exists( 'get_post' ) ? get_post( (int) $post_id ) : null;
		return is_object( $post )
			? $this->format_ticket_detail( $post )
			: [
				'id'      => (int) $post_id,
				'subject' => $clean_subject,
				'status'  => 'open',
			];
	}

	/**
	 * Fetch full ticket thread after verifying strict user ownership.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function get_ticket_detail( int $user_id, int $ticket_id ): array|WP_Error {
		$post = $this->get_authorized_ticket( $user_id, $ticket_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		return $this->format_ticket_detail( $post );
	}

	/**
	 * Append a customer or staff reply to a ticket.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function add_reply( int $user_id, int $ticket_id, string $message ): array|WP_Error {
		$post = $this->get_authorized_ticket( $user_id, $ticket_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$clean_message = self::sanitize_textarea( $message );
		if ( '' === $clean_message ) {
			return new WP_Error(
				'neora_ticket_reply_empty',
				__( 'Please enter a reply message.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		if ( ! function_exists( 'wp_insert_comment' ) ) {
			return new WP_Error(
				'neora_ticket_reply_unavailable',
				__( 'Support reply system is unavailable.', 'neora-core' ),
				[ 'status' => 500 ]
			);
		}

		$user        = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
		$author_name = is_object( $user ) && ! empty( $user->display_name ) ? (string) $user->display_name : __( 'Member', 'neora-core' );

		$comment_id = wp_insert_comment(
			[
				'comment_post_ID'  => $ticket_id,
				'user_id'          => $user_id,
				'comment_author'   => $author_name,
				'comment_content'  => $clean_message,
				'comment_type'     => self::COMMENT_TYPE,
				'comment_approved' => 1,
			]
		);

		if ( ! $comment_id ) {
			return new WP_Error(
				'neora_ticket_reply_failed',
				__( 'Could not save your reply.', 'neora-core' ),
				[ 'status' => 500 ]
			);
		}

		$is_staff = $this->is_ticket_staff( $user_id );
		if ( function_exists( 'update_post_meta' ) ) {
			update_post_meta( $ticket_id, self::META_STATUS, $is_staff ? 'answered' : 'open' );
		}

		return $this->format_ticket_detail( $post );
	}

	/**
	 * Update ticket status (`open` or `closed`, plus `answered` for ticket staff) after strict ownership validation.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_status( int $user_id, int $ticket_id, string $status ): array|WP_Error {
		$post = $this->get_authorized_ticket( $user_id, $ticket_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$allowed_statuses = $this->is_ticket_staff( $user_id )
			? [ 'open', 'answered', 'closed' ]
			: [ 'open', 'closed' ];

		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			return new WP_Error(
				'neora_ticket_invalid_status',
				__( 'Invalid support ticket status.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		if ( function_exists( 'update_post_meta' ) ) {
			update_post_meta( $ticket_id, self::META_STATUS, $status );
		}

		return $this->format_ticket_detail( $post );
	}

	/**
	 * @return object|WP_Error
	 */
	private function get_authorized_ticket( int $user_id, int $ticket_id ): object {
		if ( $user_id <= 0 ) {
			return new WP_Error(
				'neora_ticket_forbidden',
				__( 'You do not have permission to access this ticket.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		if ( $ticket_id <= 0 || ! function_exists( 'get_post' ) ) {
			return new WP_Error(
				'neora_ticket_not_found',
				__( 'Support ticket not found.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$post = get_post( $ticket_id );
		if ( ! is_object( $post ) || (string) ( $post->post_type ?? '' ) !== self::POST_TYPE ) {
			return new WP_Error(
				'neora_ticket_not_found',
				__( 'Support ticket not found.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$post_status = (string) ( $post->post_status ?? '' );
		if ( '' !== $post_status && ! in_array( $post_status, [ 'private', 'publish' ], true ) ) {
			return new WP_Error(
				'neora_ticket_not_found',
				__( 'Support ticket not found.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$owner_id = (int) ( $post->post_author ?? 0 );
		$is_staff = $this->is_ticket_staff( $user_id );

		if ( ! $is_staff && ( $owner_id <= 0 || $owner_id !== $user_id ) ) {
			return new WP_Error(
				'neora_ticket_forbidden',
				__( 'You do not have permission to access this ticket.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		return $post;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function format_ticket_summary( object $post ): array {
		$id         = (int) ( $post->ID ?? 0 );
		$category   = $this->get_post_meta_str( $id, self::META_CATEGORY, 'general' );
		$priority   = $this->get_post_meta_str( $id, self::META_PRIORITY, 'normal' );
		$status     = $this->get_post_meta_str( $id, self::META_STATUS, 'open' );
		$categories = $this->get_categories();
		$priorities = $this->get_priorities();
		$statuses   = $this->get_statuses();

		return [
			'id'             => $id,
			'subject'        => (string) ( $post->post_title ?? '' ),
			'category'       => $category,
			'category_label' => $categories[ $category ] ?? $categories['general'],
			'priority'       => $priority,
			'priority_label' => $priorities[ $priority ] ?? $priorities['normal'],
			'status'         => $status,
			'status_label'   => $statuses[ $status ] ?? $statuses['open'],
			'date'           => substr( (string) ( $post->post_date ?? '' ), 0, 16 ),
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function format_ticket_detail( object $post ): array {
		$summary = $this->format_ticket_summary( $post );
		$id      = (int) $summary['id'];
		$author  = function_exists( 'get_userdata' ) ? get_userdata( (int) ( $post->post_author ?? 0 ) ) : null;
		$replies = [];

		if ( function_exists( 'get_comments' ) ) {
			$this->reading_authorized_thread = true;
			try {
				$comments = get_comments(
					[
						'post_id' => $id,
						'type'    => self::COMMENT_TYPE,
						'status'  => 'approve',
						'order'   => 'ASC',
					]
				);
			} finally {
				$this->reading_authorized_thread = false;
			}

			foreach ( (array) $comments as $c ) {
				if ( ! is_object( $c ) ) {
					continue;
				}
				$c_uid     = (int) ( $c->user_id ?? 0 );
				$is_staff  = $c_uid > 0 && $c_uid !== (int) ( $post->post_author ?? 0 ) && $this->is_ticket_staff( $c_uid );
				$replies[] = [
					'id'       => (int) ( $c->comment_ID ?? 0 ),
					'author'   => (string) ( $c->comment_author ?? __( 'Support', 'neora-core' ) ),
					'is_staff' => $is_staff,
					'message'  => (string) ( $c->comment_content ?? '' ),
					'date'     => substr( (string) ( $c->comment_date ?? '' ), 0, 16 ),
				];
			}
		}

		$summary['author']  = is_object( $author ) && ! empty( $author->display_name ) ? (string) $author->display_name : __( 'Member', 'neora-core' );
		$summary['message'] = (string) ( $post->post_content ?? '' );
		$summary['replies'] = $replies;

		return $summary;
	}

	private function get_post_meta_str( int $post_id, string $key, string $default ): string {
		if ( $post_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return $default;
		}
		$val = get_post_meta( $post_id, $key, true );
		return is_scalar( $val ) && '' !== trim( (string) $val ) ? trim( (string) $val ) : $default;
	}

	private static function sanitize_text( mixed $value ): string {
		$raw = is_scalar( $value ) ? (string) $value : '';
		return function_exists( 'sanitize_text_field' )
			? sanitize_text_field( $raw )
			: trim( strip_tags( $raw ) );
	}

	private static function sanitize_textarea( mixed $value ): string {
		$raw = is_scalar( $value ) ? (string) $value : '';
		return function_exists( 'sanitize_textarea_field' )
			? sanitize_textarea_field( $raw )
			: trim( strip_tags( $raw ) );
	}
}
