<?php
/**
 * Support Ticket Service (Private CPT + Isolated Thread Replies + Attachments + Audit History).
 *
 * @package NeoraStudio\NeoraCore\Modules\Account
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Modules\Account;

use WP_Error;

final class SupportTicketService {

	public const POST_TYPE                   = 'neora_ticket';
	public const COMMENT_TYPE                = 'neora_ticket_reply';
	public const CAP_MANAGE_TICKETS          = 'manage_neora_tickets';
	public const CAPS_OPTION_KEY             = 'neora_ticket_caps_version';
	public const CAPS_VERSION                = '1';
	public const MAX_ATTACHMENT_BYTES        = 5242880;
	public const MAX_ATTACHMENTS_PER_MESSAGE = 3;
	public const MAX_HISTORY_ENTRIES         = 100;

	private const META_CATEGORY          = '_neora_ticket_category';
	private const META_PRIORITY          = '_neora_ticket_priority';
	private const META_STATUS            = '_neora_ticket_status';
	private const META_ATTACHMENTS       = '_neora_ticket_attachments';
	private const META_REPLY_ATTACHMENTS = '_neora_reply_attachments';
	private const META_HISTORY           = '_neora_ticket_history';
	private const META_LAST_REPLY_AT     = '_neora_ticket_last_reply_at';
	private const META_LAST_REPLY_BY     = '_neora_ticket_last_reply_by';
	public const ADMIN_NONCE             = '_neora_admin_ticket_nonce';

	private bool $reading_authorized_thread = false;
	private bool $inserting_via_service     = false;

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

	/**
	 * Allowed MIME map for ticket attachments.
	 *
	 * @return array<string, string>
	 */
	public static function get_allowed_attachment_mimes(): array {
		return [
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
			'gif'          => 'image/gif',
			'pdf'          => 'application/pdf',
			'txt'          => 'text/plain',
			'csv'          => 'text/csv',
			'zip'          => 'application/zip',
		];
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
	 * Ensure ticket posts allow staff comments in wp-admin.
	 */
	public function filter_ticket_comments_open( bool $open, int $post_id ): bool {
		if ( $post_id > 0 && function_exists( 'get_post_type' ) && self::POST_TYPE === get_post_type( $post_id ) ) {
			return true;
		}

		return $open;
	}

	/**
	 * Normalize replies posted from wp-admin on a ticket post to `neora_ticket_reply`.
	 *
	 * @param array<string, mixed> $commentdata
	 * @return array<string, mixed>
	 */
	public function normalize_admin_ticket_comment( array $commentdata ): array {
		$post_id = isset( $commentdata['comment_post_ID'] ) ? (int) $commentdata['comment_post_ID'] : 0;
		if ( $post_id <= 0 || ! function_exists( 'get_post_type' ) || self::POST_TYPE !== get_post_type( $post_id ) ) {
			return $commentdata;
		}

		$commentdata['comment_type'] = self::COMMENT_TYPE;
		$author_id                   = isset( $commentdata['user_id'] ) ? (int) $commentdata['user_id'] : 0;
		if ( $this->is_staff_responder( $author_id ) ) {
			$commentdata['comment_approved'] = 1;
		}

		return $commentdata;
	}

	/**
	 * Sync ticket status, audit history, and notify the customer when an admin posts a comment via wp-admin.
	 */
	public function handle_wp_insert_comment( int $comment_id, mixed $comment ): void {
		if ( $this->inserting_via_service || ! is_object( $comment ) ) {
			return;
		}

		$post_id = isset( $comment->comment_post_ID ) ? (int) $comment->comment_post_ID : 0;
		$post    = $post_id > 0 && function_exists( 'get_post' ) ? get_post( $post_id ) : null;
		if ( ! is_object( $post ) || self::POST_TYPE !== (string) ( $post->post_type ?? '' ) ) {
			return;
		}

		if (
			self::COMMENT_TYPE !== (string) ( $comment->comment_type ?? '' )
			&& function_exists( 'wp_update_comment' )
		) {
			wp_update_comment(
				[
					'comment_ID'   => $comment_id,
					'comment_type' => self::COMMENT_TYPE,
				]
			);
		}

		$author_id = isset( $comment->user_id ) ? (int) $comment->user_id : 0;
		$owner_id  = (int) ( $post->post_author ?? 0 );
		$is_staff  = $author_id > 0 && $author_id !== $owner_id && $this->is_staff_responder( $author_id );
		$now       = gmdate( 'Y-m-d H:i' );

		if ( function_exists( 'update_post_meta' ) ) {
			update_post_meta( $post_id, self::META_LAST_REPLY_AT, $now );
			update_post_meta( $post_id, self::META_LAST_REPLY_BY, $is_staff ? 'staff' : 'customer' );
		}

		$this->append_history_event(
			$post_id,
			'reply',
			$author_id,
			$is_staff
				? __( 'Support staff replied to the ticket', 'neora-core' )
				: __( 'Customer replied to the ticket', 'neora-core' ),
			[ 'comment_id' => $comment_id ]
		);

		if ( $is_staff ) {
			$prev_status = $this->get_post_meta_str( $post_id, self::META_STATUS, 'open' );
			if ( function_exists( 'update_post_meta' ) ) {
				update_post_meta( $post_id, self::META_STATUS, 'answered' );
			}
			if ( 'answered' !== $prev_status ) {
				$this->append_status_history( $post_id, $author_id, $prev_status, 'answered' );
			}
			$this->notify_customer_of_reply( $post );
		}
	}

	/**
	 * Add custom columns to the wp-admin Support Tickets list table.
	 *
	 * @param array<string, string> $columns
	 * @return array<string, string>
	 */
	public function filter_admin_columns( array $columns ): array {
		$new_columns = [];
		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;
			if ( 'title' === $key ) {
				$new_columns['neora_department'] = __( 'Department', 'neora-core' );
				$new_columns['neora_priority']   = __( 'Priority', 'neora-core' );
				$new_columns['neora_status']     = __( 'Status', 'neora-core' );
				$new_columns['neora_last_reply'] = __( 'Last Reply', 'neora-core' );
			}
		}
		return $new_columns;
	}

	public function render_admin_column( string $column, int $post_id ): void {
		if ( 'neora_department' === $column ) {
			$cat        = $this->get_post_meta_str( $post_id, self::META_CATEGORY, 'general' );
			$categories = $this->get_categories();
			echo esc_html( $categories[ $cat ] ?? $categories['general'] );
			return;
		}

		if ( 'neora_priority' === $column ) {
			$pri        = $this->get_post_meta_str( $post_id, self::META_PRIORITY, 'normal' );
			$priorities = $this->get_priorities();
			$cls        = 'high' === $pri ? 'neora-badge--danger' : ( 'low' === $pri ? 'neora-badge--neutral' : 'neora-badge--warning' );
			echo '<span class="neora-badge ' . esc_attr( $cls ) . '">' . esc_html( $priorities[ $pri ] ?? $priorities['normal'] ) . '</span>';
			return;
		}

		if ( 'neora_status' === $column ) {
			$status   = $this->get_post_meta_str( $post_id, self::META_STATUS, 'open' );
			$statuses = $this->get_statuses();
			$cls      = 'closed' === $status ? 'neora-badge--neutral' : ( 'answered' === $status ? 'neora-badge--success' : 'neora-badge--primary' );
			echo '<span class="neora-badge ' . esc_attr( $cls ) . '">' . esc_html( $statuses[ $status ] ?? $statuses['open'] ) . '</span>';
			return;
		}

		if ( 'neora_last_reply' === $column ) {
			$last = $this->get_post_meta_str( $post_id, self::META_LAST_REPLY_AT, '' );
			echo '' !== $last ? '<code>' . esc_html( $last ) . '</code>' : '&mdash;';
		}
	}

	/**
	 * Enable multipart file uploads on the wp-admin edit form for Support Tickets.
	 */
	public function enable_admin_multipart_form( mixed $post = null ): void {
		if ( is_object( $post ) && self::POST_TYPE === (string) ( $post->post_type ?? '' ) ) {
			echo ' enctype="multipart/form-data"';
		}
	}

	/**
	 * Register a dedicated Reply, Thread & History metabox on the wp-admin ticket edit screen.
	 */
	public function add_admin_meta_box(): void {
		if ( ! function_exists( 'add_meta_box' ) ) {
			return;
		}

		add_meta_box(
			'neora_ticket_admin_reply',
			__( 'Support Conversation, Attachments & History', 'neora-core' ),
			[ $this, 'render_admin_meta_box' ],
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	public function render_admin_meta_box( mixed $post ): void {
		if ( ! is_object( $post ) || ! isset( $post->ID ) ) {
			return;
		}

		$ticket_id  = (int) $post->ID;
		$detail     = $this->format_ticket_detail( $post );
		$category   = (string) ( $detail['category'] ?? 'general' );
		$priority   = (string) ( $detail['priority'] ?? 'normal' );
		$status     = (string) ( $detail['status'] ?? 'open' );
		$categories = $this->get_categories();
		$priorities = $this->get_priorities();
		$statuses   = $this->get_statuses();
		$desk_url   = function_exists( 'admin_url' )
			? admin_url( 'admin.php?page=neora-core-tickets&ticket_id=' . $ticket_id )
			: '';

		if ( function_exists( 'wp_nonce_field' ) ) {
			wp_nonce_field( 'neora_admin_ticket_' . $ticket_id, self::ADMIN_NONCE );
		}
		?>
		<div class="neora-metabox-grid">
			<?php if ( '' !== $desk_url ) : ?>
				<div class="neora-metabox-field neora-metabox-field--full">
					<a class="button button-secondary" href="<?php echo esc_url( $desk_url ); ?>">
						<?php esc_html_e( 'Open in Neora Support Desk', 'neora-core' ); ?>
					</a>
				</div>
			<?php endif; ?>
			<div class="neora-metabox-field">
				<label for="neora_admin_ticket_category"><?php esc_html_e( 'Department', 'neora-core' ); ?></label>
				<select id="neora_admin_ticket_category" name="neora_admin_ticket_category">
					<?php foreach ( $categories as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $category, $key ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="neora-metabox-field">
				<label for="neora_admin_ticket_priority"><?php esc_html_e( 'Priority', 'neora-core' ); ?></label>
				<select id="neora_admin_ticket_priority" name="neora_admin_ticket_priority">
					<?php foreach ( $priorities as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $priority, $key ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>
			<div class="neora-metabox-field">
				<label for="neora_admin_ticket_status"><?php esc_html_e( 'Ticket Status', 'neora-core' ); ?></label>
				<select id="neora_admin_ticket_status" name="neora_admin_ticket_status">
					<?php foreach ( $statuses as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $status, $key ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</div>

			<?php if ( ! empty( $detail['attachments'] ) || ! empty( $detail['replies'] ) ) : ?>
				<div class="neora-metabox-field neora-metabox-field--full">
					<label><?php esc_html_e( 'Conversation & Attachments', 'neora-core' ); ?></label>
					<div class="neora-admin-thread-preview">
						<?php if ( ! empty( $detail['attachments'] ) && is_array( $detail['attachments'] ) ) : ?>
							<div class="neora-admin-attachments">
								<?php foreach ( $detail['attachments'] as $att ) : ?>
									<a class="neora-attachment-chip" href="<?php echo esc_url( (string) ( $att['download_url'] ?? '' ) ); ?>" target="_blank" rel="noopener noreferrer">
										<?php echo esc_html( (string) ( $att['filename'] ?? '' ) ); ?> (<?php echo esc_html( (string) ( $att['size_label'] ?? '' ) ); ?>)
									</a>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
						<?php foreach ( (array) ( $detail['replies'] ?? [] ) as $rep ) : ?>
							<div class="neora-admin-thread-msg <?php echo ! empty( $rep['is_staff'] ) ? 'is-staff' : ''; ?>">
								<div class="neora-admin-thread-msg__head">
									<strong><?php echo esc_html( (string) ( $rep['author'] ?? '' ) ); ?></strong>
									<span><?php echo esc_html( (string) ( $rep['date'] ?? '' ) ); ?></span>
								</div>
								<p><?php echo esc_html( (string) ( $rep['message'] ?? '' ) ); ?></p>
								<?php if ( ! empty( $rep['attachments'] ) && is_array( $rep['attachments'] ) ) : ?>
									<div class="neora-admin-attachments">
										<?php foreach ( $rep['attachments'] as $att ) : ?>
											<a class="neora-attachment-chip" href="<?php echo esc_url( (string) ( $att['download_url'] ?? '' ) ); ?>" target="_blank" rel="noopener noreferrer">
												<?php echo esc_html( (string) ( $att['filename'] ?? '' ) ); ?> (<?php echo esc_html( (string) ( $att['size_label'] ?? '' ) ); ?>)
											</a>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="neora-metabox-field neora-metabox-field--full">
				<label for="neora_admin_ticket_reply"><?php esc_html_e( 'Reply to Customer', 'neora-core' ); ?></label>
				<textarea id="neora_admin_ticket_reply" name="neora_admin_ticket_reply" rows="4"></textarea>
				<input type="file" id="neora_admin_ticket_attachments" name="neora_admin_ticket_attachments[]" multiple="multiple" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,.csv,.zip" />
				<p class="description">
					<?php esc_html_e( 'Write a reply (and optionally attach up to 3 files) to send to the customer. Saving the ticket will post this reply and update the ticket status.', 'neora-core' ); ?>
				</p>
			</div>

			<?php if ( ! empty( $detail['history'] ) && is_array( $detail['history'] ) ) : ?>
				<div class="neora-metabox-field neora-metabox-field--full">
					<label><?php esc_html_e( 'Historical Audit Log', 'neora-core' ); ?></label>
					<ul class="neora-history-list">
						<?php foreach ( $detail['history'] as $evt ) : ?>
							<li>
								<span class="neora-history-list__time"><?php echo esc_html( (string) ( $evt['at'] ?? '' ) ); ?></span>
								<strong><?php echo esc_html( (string) ( $evt['actor_name'] ?? '' ) ); ?></strong>
								<span><?php echo esc_html( (string) ( $evt['summary'] ?? '' ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	public function save_admin_meta_box( int $post_id, mixed $post = null ): void {
		if (
			! isset( $_POST[ self::ADMIN_NONCE ] )
			|| ! is_string( $_POST[ self::ADMIN_NONCE ] )
			|| ! function_exists( 'wp_verify_nonce' )
			|| ! wp_verify_nonce(
				self::sanitize_text( self::unslash( $_POST[ self::ADMIN_NONCE ] ) ),
				'neora_admin_ticket_' . $post_id
			)
		) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}

		$current_uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( $current_uid <= 0 || ! $this->is_staff_responder( $current_uid ) ) {
			return;
		}

		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $post_id ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$raw_category = isset( $_POST['neora_admin_ticket_category'] ) && is_scalar( $_POST['neora_admin_ticket_category'] )
			? self::sanitize_text( self::unslash( (string) $_POST['neora_admin_ticket_category'] ) )
			: '';
		$raw_priority = isset( $_POST['neora_admin_ticket_priority'] ) && is_scalar( $_POST['neora_admin_ticket_priority'] )
			? self::sanitize_text( self::unslash( (string) $_POST['neora_admin_ticket_priority'] ) )
			: '';
		$raw_status   = isset( $_POST['neora_admin_ticket_status'] ) && is_scalar( $_POST['neora_admin_ticket_status'] )
			? self::sanitize_text( self::unslash( (string) $_POST['neora_admin_ticket_status'] ) )
			: '';

		$changes = [];
		if ( '' !== $raw_category && array_key_exists( $raw_category, $this->get_categories() ) ) {
			$changes['category'] = $raw_category;
		}
		if ( '' !== $raw_priority && array_key_exists( $raw_priority, $this->get_priorities() ) ) {
			$changes['priority'] = $raw_priority;
		}

		$raw_reply = isset( $_POST['neora_admin_ticket_reply'] ) && is_scalar( $_POST['neora_admin_ticket_reply'] )
			? self::unslash( (string) $_POST['neora_admin_ticket_reply'] )
			: '';

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw_files = isset( $_FILES['neora_admin_ticket_attachments'] ) && is_array( $_FILES['neora_admin_ticket_attachments'] )
			? $_FILES['neora_admin_ticket_attachments']
			: [];

		$has_reply = '' !== trim( $raw_reply ) || ! empty( $this->normalize_uploaded_files( $raw_files ) );

		if ( ! $has_reply && '' !== $raw_status && array_key_exists( $raw_status, $this->get_statuses() ) ) {
			$changes['status'] = $raw_status;
		}

		if ( ! empty( $changes ) ) {
			$this->update_ticket_details( $current_uid, $post_id, $changes );
		}

		if ( $has_reply ) {
			$reply_options = [];
			if ( 'closed' === $raw_status || 'open' === $raw_status ) {
				$reply_options['status'] = $raw_status;
			}
			$this->add_reply( $current_uid, $post_id, $raw_reply, $raw_files, $reply_options );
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
	public function get_user_tickets( int $user_id, int $limit = 25 ): array {
		$limit     = max( 1, min( 100, $limit ) );
		$paginated = $this->get_user_tickets_paginated( $user_id, 1, $limit );
		return $paginated['items'];
	}

	/**
	 * Return accurate count of support tickets authored by `$user_id`.
	 */
	public function get_user_ticket_count( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}

		if ( class_exists( 'WP_Query' ) ) {
			$query = new \WP_Query(
				[
					'post_type'      => self::POST_TYPE,
					'post_status'    => [ 'private', 'publish' ],
					'author'         => $user_id,
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => false,
				]
			);
			return max( 0, (int) $query->found_posts );
		}

		if ( function_exists( 'get_posts' ) ) {
			$posts = get_posts(
				[
					'post_type'      => self::POST_TYPE,
					'post_status'    => [ 'private', 'publish' ],
					'author'         => $user_id,
					'posts_per_page' => 100,
					'fields'         => 'ids',
				]
			);
			return is_array( $posts ) ? count( $posts ) : 0;
		}

		return 0;
	}

	/**
	 * Return aggregate ticket status counts across all tickets for staff dashboard overview.
	 *
	 * @return array{all: int, open: int, answered: int, closed: int}
	 */
	public function get_inbox_stats(): array {
		$counts = [
			'all'      => 0,
			'open'     => 0,
			'answered' => 0,
			'closed'   => 0,
		];

		if ( ! function_exists( 'get_posts' ) ) {
			return $counts;
		}

		$posts = get_posts(
			[
				'post_type'      => self::POST_TYPE,
				'post_status'    => [ 'private', 'publish' ],
				'posts_per_page' => 250,
				'orderby'        => 'date',
				'order'          => 'DESC',
			]
		);

		if ( ! is_array( $posts ) ) {
			return $counts;
		}

		foreach ( $posts as $post ) {
			if ( ! is_object( $post ) ) {
				continue;
			}
			if ( isset( $post->post_type ) && '' !== (string) $post->post_type && self::POST_TYPE !== (string) $post->post_type ) {
				continue;
			}
			if ( (int) ( $post->post_author ?? 0 ) <= 0 ) {
				continue;
			}
			$status = $this->get_post_meta_str( (int) ( $post->ID ?? 0 ), self::META_STATUS, 'open' );
			++$counts['all'];
			if ( isset( $counts[ $status ] ) ) {
				++$counts[ $status ];
			} else {
				++$counts['open'];
			}
		}

		return $counts;
	}

	/**
	 * Fetch paginated support tickets authored by `$user_id`.
	 *
	 * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, pages: int}
	 */
	public function get_user_tickets_paginated( int $user_id, int $page = 1, int $per_page = 15 ): array {
		$page     = max( 1, $page );
		$per_page = max( 1, min( 50, $per_page ) );

		if ( $user_id <= 0 || ! function_exists( 'get_posts' ) ) {
			return [
				'items'    => [],
				'total'    => 0,
				'page'     => $page,
				'per_page' => $per_page,
				'pages'    => 0,
			];
		}

		$posts = get_posts(
			[
				'post_type'      => self::POST_TYPE,
				'post_status'    => [ 'private', 'publish' ],
				'author'         => $user_id,
				'posts_per_page' => $per_page,
				'paged'          => $page,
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

		$total = $this->get_user_ticket_count( $user_id );
		if ( $total < count( $list ) ) {
			$total = count( $list );
		}
		$pages = $total > 0 ? (int) ceil( $total / $per_page ) : 0;

		return [
			'items'    => $list,
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
			'pages'    => $pages,
		];
	}

	/**
	 * Query filtered, paginated support tickets for either a user (`mine`) or staff (`all`).
	 *
	 * @param array{
	 *     scope?: string,
	 *     status?: string,
	 *     category?: string,
	 *     priority?: string,
	 *     search?: string,
	 *     page?: int,
	 *     per_page?: int,
	 * } $filters
	 * @return array{
	 *     items: list<array<string, mixed>>,
	 *     total: int,
	 *     page: int,
	 *     per_page: int,
	 *     pages: int,
	 *     counts: array{all: int, open: int, answered: int, closed: int},
	 *     can_manage_all: bool,
	 * }|WP_Error
	 */
	public function get_tickets_inbox( int $user_id, array $filters = [] ): array|WP_Error {
		if ( $user_id <= 0 ) {
			return new WP_Error(
				'neora_ticket_forbidden',
				__( 'You do not have permission to access this ticket.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		$is_staff = $this->is_ticket_staff( $user_id );
		$scope    = isset( $filters['scope'] ) && 'all' === strtolower( trim( (string) $filters['scope'] ) ) ? 'all' : 'mine';

		if ( 'all' === $scope && ! $is_staff ) {
			return new WP_Error(
				'neora_ticket_forbidden',
				__( 'You do not have permission to view all support tickets.', 'neora-core' ),
				[ 'status' => 403 ]
			);
		}

		$page     = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$per_page = max( 1, min( 50, (int) ( $filters['per_page'] ?? 15 ) ) );
		$status   = strtolower( trim( (string) ( $filters['status'] ?? 'all' ) ) );
		$category = strtolower( trim( (string) ( $filters['category'] ?? '' ) ) );
		$priority = strtolower( trim( (string) ( $filters['priority'] ?? '' ) ) );
		$search   = self::sanitize_text( $filters['search'] ?? '' );

		$counts = [
			'all'      => 0,
			'open'     => 0,
			'answered' => 0,
			'closed'   => 0,
		];

		if ( ! function_exists( 'get_posts' ) ) {
			return [
				'items'          => [],
				'total'          => 0,
				'page'           => $page,
				'per_page'       => $per_page,
				'pages'          => 0,
				'counts'         => $counts,
				'can_manage_all' => $is_staff,
			];
		}

		$query_args = [
			'post_type'      => self::POST_TYPE,
			'post_status'    => [ 'private', 'publish' ],
			'posts_per_page' => 250,
			'orderby'        => 'date',
			'order'          => 'DESC',
		];

		if ( 'mine' === $scope ) {
			$query_args['author'] = $user_id;
		}

		$posts    = get_posts( $query_args );
		$matched  = [];
		$search_l = '' !== $search ? strtolower( $search ) : '';

		foreach ( (array) $posts as $post ) {
			if ( ! is_object( $post ) ) {
				continue;
			}
			if ( isset( $post->post_type ) && '' !== (string) $post->post_type && self::POST_TYPE !== (string) $post->post_type ) {
				continue;
			}
			$owner_id = (int) ( $post->post_author ?? 0 );
			if ( $owner_id <= 0 || ( 'mine' === $scope && $owner_id !== $user_id ) ) {
				continue;
			}

			$summary = $this->format_ticket_summary( $post );
			if ( '' !== $category && 'all' !== $category && $summary['category'] !== $category ) {
				continue;
			}
			if ( '' !== $priority && 'all' !== $priority && $summary['priority'] !== $priority ) {
				continue;
			}
			if ( '' !== $search_l ) {
				$haystack = strtolower(
					'#' . $summary['id'] . ' ' . $summary['subject'] . ' ' . $summary['author'] . ' ' . (string) ( $post->post_content ?? '' )
				);
				if ( ! str_contains( $haystack, $search_l ) ) {
					continue;
				}
			}

			++$counts['all'];
			if ( isset( $counts[ $summary['status'] ] ) ) {
				++$counts[ $summary['status'] ];
			}

			if ( '' !== $status && 'all' !== $status && $summary['status'] !== $status ) {
				continue;
			}

			$matched[] = $summary;
		}

		$total = count( $matched );
		$pages = $total > 0 ? (int) ceil( $total / $per_page ) : 0;
		$items = array_slice( $matched, ( $page - 1 ) * $per_page, $per_page );

		return [
			'items'          => $items,
			'total'          => $total,
			'page'           => $page,
			'per_page'       => $per_page,
			'pages'          => $pages,
			'counts'         => $counts,
			'can_manage_all' => $is_staff,
		];
	}

	/**
	 * Create a new support ticket for the user with optional attachments and initial history log.
	 *
	 * @param array<string, mixed> $files Optional uploaded file(s) from $_FILES or WP_REST_Request::get_file_params().
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_ticket(
		int $user_id,
		string $subject,
		string $message,
		string $category = 'general',
		string $priority = 'normal',
		array $files = []
	): array|WP_Error {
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

		$validated_files = $this->validate_uploaded_files( $files );
		if ( is_wp_error( $validated_files ) ) {
			return $validated_files;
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
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'private',
				'comment_status' => 'open',
				'post_author'    => $user_id,
				'post_title'     => $clean_subject,
				'post_content'   => $clean_message,
			],
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		$attachment_ids = [];
		if ( ! empty( $validated_files ) ) {
			$stored = $this->store_uploaded_files( $user_id, (int) $post_id, $validated_files );
			if ( is_wp_error( $stored ) ) {
				if ( function_exists( 'wp_delete_post' ) ) {
					wp_delete_post( (int) $post_id, true );
				}
				return $stored;
			}
			$attachment_ids = $stored;
		}

		if ( function_exists( 'update_post_meta' ) ) {
			update_post_meta( (int) $post_id, self::META_CATEGORY, $clean_cat );
			update_post_meta( (int) $post_id, self::META_PRIORITY, $clean_pri );
			update_post_meta( (int) $post_id, self::META_STATUS, 'open' );
			update_post_meta( (int) $post_id, self::META_LAST_REPLY_AT, gmdate( 'Y-m-d H:i' ) );
			update_post_meta( (int) $post_id, self::META_LAST_REPLY_BY, 'customer' );
			if ( ! empty( $attachment_ids ) ) {
				update_post_meta( (int) $post_id, self::META_ATTACHMENTS, $attachment_ids );
			}
		}

		$this->append_history_event(
			(int) $post_id,
			'created',
			$user_id,
			sprintf(
				/* translators: 1: department label, 2: priority label */
				__( 'Ticket opened in %1$s (%2$s priority)', 'neora-core' ),
				$categories[ $clean_cat ] ?? $clean_cat,
				$priorities[ $clean_pri ] ?? $clean_pri
			),
			[
				'category'         => $clean_cat,
				'priority'         => $clean_pri,
				'attachment_count' => count( $attachment_ids ),
			]
		);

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
	 * Fetch full ticket thread after verifying strict user ownership or staff capability.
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
	 * Append a customer or staff reply (with optional file attachments and staff status override).
	 *
	 * @param array<string, mixed> $files   Optional uploaded files.
	 * @param array<string, mixed> $options Optional settings such as ['status' => 'closed'|'answered'|'open'].
	 * @return array<string, mixed>|WP_Error
	 */
	public function add_reply( int $user_id, int $ticket_id, string $message, array $files = [], array $options = [] ): array|WP_Error {
		$post = $this->get_authorized_ticket( $user_id, $ticket_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$current_status = function_exists( 'get_post_meta' )
			? strtolower( trim( (string) get_post_meta( $ticket_id, self::META_STATUS, true ) ) )
			: '';
		if ( '' === $current_status ) {
			$current_status = 'open';
		}

		if ( 'closed' === $current_status ) {
			return new WP_Error(
				'neora_ticket_closed',
				__( 'This support ticket is closed. Reopen it before sending a reply.', 'neora-core' ),
				[ 'status' => 400 ]
			);
		}

		$validated_files = $this->validate_uploaded_files( $files );
		if ( is_wp_error( $validated_files ) ) {
			return $validated_files;
		}

		$clean_message = self::sanitize_textarea( $message );
		if ( '' === $clean_message && empty( $validated_files ) ) {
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

		$attachment_ids = [];
		if ( ! empty( $validated_files ) ) {
			$stored = $this->store_uploaded_files( $user_id, $ticket_id, $validated_files );
			if ( is_wp_error( $stored ) ) {
				return $stored;
			}
			$attachment_ids = $stored;
		}

		$user        = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;
		$author_name = is_object( $user ) && ! empty( $user->display_name ) ? (string) $user->display_name : __( 'Member', 'neora-core' );

		$this->inserting_via_service = true;
		try {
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
		} finally {
			$this->inserting_via_service = false;
		}

		if ( ! $comment_id ) {
			$this->cleanup_failed_attachments( $attachment_ids );
			return new WP_Error(
				'neora_ticket_reply_failed',
				__( 'Could not save your reply.', 'neora-core' ),
				[ 'status' => 500 ]
			);
		}

		if ( ! empty( $attachment_ids ) && function_exists( 'update_comment_meta' ) ) {
			update_comment_meta( (int) $comment_id, self::META_REPLY_ATTACHMENTS, $attachment_ids );
		}

		$owner_id = (int) ( $post->post_author ?? 0 );
		$is_staff = $user_id !== $owner_id && $this->is_staff_responder( $user_id );
		$next_status = $is_staff ? 'answered' : 'open';

		if ( $is_staff && ! empty( $options['status'] ) && is_string( $options['status'] ) ) {
			$req_status = strtolower( trim( $options['status'] ) );
			if ( in_array( $req_status, [ 'open', 'answered', 'closed' ], true ) ) {
				$next_status = $req_status;
			}
		}

		if ( function_exists( 'update_post_meta' ) ) {
			update_post_meta( $ticket_id, self::META_STATUS, $next_status );
			update_post_meta( $ticket_id, self::META_LAST_REPLY_AT, gmdate( 'Y-m-d H:i' ) );
			update_post_meta( $ticket_id, self::META_LAST_REPLY_BY, $is_staff ? 'staff' : 'customer' );
		}

		$this->append_history_event(
			$ticket_id,
			'reply',
			$user_id,
			$is_staff
				? __( 'Support staff sent a reply', 'neora-core' )
				: __( 'Customer sent a reply', 'neora-core' ),
			[
				'comment_id'       => (int) $comment_id,
				'attachment_count' => count( $attachment_ids ),
			]
		);

		if ( $next_status !== $current_status ) {
			$this->append_status_history( $ticket_id, $user_id, $current_status, $next_status );
		}

		if ( $is_staff ) {
			$this->notify_customer_of_reply( $post );
		}

		return $this->format_ticket_detail( $post );
	}

	/**
	 * Update ticket status (`open` or `closed`, plus `answered` for ticket staff) after strict ownership validation.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_status( int $user_id, int $ticket_id, string $status ): array|WP_Error {
		return $this->update_ticket_details(
			$user_id,
			$ticket_id,
			[ 'status' => $status ]
		);
	}

	/**
	 * Update ticket status (owner or staff) and department/priority (staff only) with full audit history.
	 *
	 * @param array{status?: string, category?: string, priority?: string} $changes
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_ticket_details( int $user_id, int $ticket_id, array $changes ): array|WP_Error {
		$post = $this->get_authorized_ticket( $user_id, $ticket_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$is_staff = $this->is_staff_responder( $user_id );

		if ( isset( $changes['status'] ) ) {
			$status           = (string) $changes['status'];
			$allowed_statuses = $is_staff ? [ 'open', 'answered', 'closed' ] : [ 'open', 'closed' ];
			if ( ! in_array( $status, $allowed_statuses, true ) ) {
				return new WP_Error(
					'neora_ticket_invalid_status',
					__( 'Invalid support ticket status.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}

			$prev_status = $this->get_post_meta_str( $ticket_id, self::META_STATUS, 'open' );
			if ( function_exists( 'update_post_meta' ) ) {
				update_post_meta( $ticket_id, self::META_STATUS, $status );
			}
			if ( $prev_status !== $status ) {
				$this->append_status_history( $ticket_id, $user_id, $prev_status, $status );
			}
		}

		if ( isset( $changes['category'] ) ) {
			if ( ! $is_staff ) {
				return new WP_Error(
					'neora_ticket_forbidden',
					__( 'Only support staff can reassign ticket departments.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}
			$category   = (string) $changes['category'];
			$categories = $this->get_categories();
			if ( ! array_key_exists( $category, $categories ) ) {
				return new WP_Error(
					'neora_ticket_invalid_category',
					__( 'Invalid support ticket department.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}
			$prev_cat = $this->get_post_meta_str( $ticket_id, self::META_CATEGORY, 'general' );
			if ( $prev_cat !== $category ) {
				if ( function_exists( 'update_post_meta' ) ) {
					update_post_meta( $ticket_id, self::META_CATEGORY, $category );
				}
				$this->append_history_event(
					$ticket_id,
					'department_changed',
					$user_id,
					sprintf(
						/* translators: 1: previous department, 2: new department */
						__( 'Department changed from %1$s to %2$s', 'neora-core' ),
						$categories[ $prev_cat ] ?? $prev_cat,
						$categories[ $category ] ?? $category
					),
					[
						'from' => $prev_cat,
						'to'   => $category,
					]
				);
			}
		}

		if ( isset( $changes['priority'] ) ) {
			if ( ! $is_staff ) {
				return new WP_Error(
					'neora_ticket_forbidden',
					__( 'Only support staff can change ticket priority.', 'neora-core' ),
					[ 'status' => 403 ]
				);
			}
			$priority   = (string) $changes['priority'];
			$priorities = $this->get_priorities();
			if ( ! array_key_exists( $priority, $priorities ) ) {
				return new WP_Error(
					'neora_ticket_invalid_priority',
					__( 'Invalid support ticket priority.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}
			$prev_pri = $this->get_post_meta_str( $ticket_id, self::META_PRIORITY, 'normal' );
			if ( $prev_pri !== $priority ) {
				if ( function_exists( 'update_post_meta' ) ) {
					update_post_meta( $ticket_id, self::META_PRIORITY, $priority );
				}
				$this->append_history_event(
					$ticket_id,
					'priority_changed',
					$user_id,
					sprintf(
						/* translators: 1: previous priority, 2: new priority */
						__( 'Priority changed from %1$s to %2$s', 'neora-core' ),
						$priorities[ $prev_pri ] ?? $prev_pri,
						$priorities[ $priority ] ?? $priority
					),
					[
						'from' => $prev_pri,
						'to'   => $priority,
					]
				);
			}
		}

		return $this->format_ticket_detail( $post );
	}

	/**
	 * Validate ticket ownership/staff capability and attachment membership before serving a ticket file.
	 *
	 * @return array{id: int, path: string, filename: string, mime_type: string, size: int, is_inline_safe: bool}|WP_Error
	 */
	public function get_authorized_attachment_info( int $user_id, int $ticket_id, int $attachment_id ): array|WP_Error {
		$post = $this->get_authorized_ticket( $user_id, $ticket_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( $attachment_id <= 0 || ! $this->attachment_belongs_to_ticket( $ticket_id, $attachment_id ) ) {
			return new WP_Error(
				'neora_ticket_attachment_not_found',
				__( 'Ticket attachment not found.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$att_post = function_exists( 'get_post' ) ? get_post( $attachment_id ) : null;
		if ( ! is_object( $att_post ) || 'attachment' !== (string) ( $att_post->post_type ?? '' ) ) {
			return new WP_Error(
				'neora_ticket_attachment_not_found',
				__( 'Ticket attachment not found.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$file_path = function_exists( 'get_attached_file' ) ? (string) get_attached_file( $attachment_id ) : '';
		if ( '' === $file_path || ! is_file( $file_path ) || ! is_readable( $file_path ) ) {
			return new WP_Error(
				'neora_ticket_attachment_missing',
				__( 'Attachment file could not be read.', 'neora-core' ),
				[ 'status' => 404 ]
			);
		}

		$filename  = basename( $file_path );
		$mime_type = (string) ( $att_post->post_mime_type ?? '' );
		if ( '' === $mime_type ) {
			$mime_type = 'application/octet-stream';
		}

		$size           = (int) ( @filesize( $file_path ) ?: 0 );
		$is_inline_safe = in_array( $mime_type, [ 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf' ], true );

		return [
			'id'             => $attachment_id,
			'path'           => $file_path,
			'filename'       => $filename,
			'mime_type'      => $mime_type,
			'size'           => $size,
			'is_inline_safe' => $is_inline_safe,
		];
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
		$owner_id   = (int) ( $post->post_author ?? 0 );
		$author     = $owner_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $owner_id ) : null;
		$category   = $this->get_post_meta_str( $id, self::META_CATEGORY, 'general' );
		$priority   = $this->get_post_meta_str( $id, self::META_PRIORITY, 'normal' );
		$status     = $this->get_post_meta_str( $id, self::META_STATUS, 'open' );
		$categories = $this->get_categories();
		$priorities = $this->get_priorities();
		$statuses   = $this->get_statuses();

		$last_reply_at = $this->get_post_meta_str( $id, self::META_LAST_REPLY_AT, '' );
		if ( '' === $last_reply_at ) {
			$last_reply_at = substr( (string) ( $post->post_date ?? '' ), 0, 16 );
		}
		$last_reply_by = $this->get_post_meta_str( $id, self::META_LAST_REPLY_BY, 'customer' );

		$raw_att_ids      = function_exists( 'get_post_meta' ) ? get_post_meta( $id, self::META_ATTACHMENTS, true ) : [];
		$attachment_count = is_array( $raw_att_ids ) ? count( $raw_att_ids ) : 0;

		$raw_content = trim( (string) ( $post->post_content ?? '' ) );
		$excerpt     = function_exists( 'wp_html_excerpt' )
			? wp_html_excerpt( $raw_content, 110, '...' )
			: ( strlen( $raw_content ) > 110 ? substr( $raw_content, 0, 110 ) . '...' : $raw_content );

		return [
			'id'               => $id,
			'subject'          => (string) ( $post->post_title ?? '' ),
			'author'           => is_object( $author ) && ! empty( $author->display_name ) ? (string) $author->display_name : __( 'Member', 'neora-core' ),
			'category'         => $category,
			'category_label'   => $categories[ $category ] ?? $categories['general'],
			'priority'         => $priority,
			'priority_label'   => $priorities[ $priority ] ?? $priorities['normal'],
			'status'           => $status,
			'status_label'     => $statuses[ $status ] ?? $statuses['open'],
			'date'             => substr( (string) ( $post->post_date ?? '' ), 0, 16 ),
			'last_reply_at'    => $last_reply_at,
			'last_reply_by'    => $last_reply_by,
			'attachment_count' => $attachment_count,
			'excerpt'          => $excerpt,
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function format_ticket_detail( object $post ): array {
		$summary  = $this->format_ticket_summary( $post );
		$id       = (int) $summary['id'];
		$owner_id = (int) ( $post->post_author ?? 0 );
		$author   = $owner_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $owner_id ) : null;
		$replies  = [];

		$total_attachments = 0;
		$ticket_att_ids    = $this->read_id_list_meta( 'post', $id, self::META_ATTACHMENTS );
		$attachments       = $this->format_attachments_list( $id, $ticket_att_ids );
		$total_attachments += count( $attachments );

		if ( function_exists( 'get_comments' ) ) {
			$this->reading_authorized_thread = true;
			try {
				$comments = get_comments(
					[
						'post_id'  => $id,
						'type__in' => [ self::COMMENT_TYPE, 'comment', '' ],
						'status'   => 'approve',
						'order'    => 'ASC',
					]
				);
			} finally {
				$this->reading_authorized_thread = false;
			}

			foreach ( (array) $comments as $c ) {
				if ( ! is_object( $c ) ) {
					continue;
				}
				$c_type = (string) ( $c->comment_type ?? '' );
				if ( '' !== $c_type && ! in_array( $c_type, [ self::COMMENT_TYPE, 'comment' ], true ) ) {
					continue;
				}
				$c_id       = (int) ( $c->comment_ID ?? 0 );
				$c_uid      = (int) ( $c->user_id ?? 0 );
				$is_staff   = $c_uid > 0 && $c_uid !== $owner_id && $this->is_staff_responder( $c_uid );
				$rep_att    = $c_id > 0 ? $this->format_attachments_list( $id, $this->read_id_list_meta( 'comment', $c_id, self::META_REPLY_ATTACHMENTS ) ) : [];
				$total_attachments += count( $rep_att );

				$replies[] = [
					'id'          => $c_id,
					'author'      => (string) ( $c->comment_author ?? __( 'Support', 'neora-core' ) ),
					'is_staff'    => $is_staff,
					'message'     => (string) ( $c->comment_content ?? '' ),
					'date'        => substr( (string) ( $c->comment_date ?? '' ), 0, 16 ),
					'attachments' => $rep_att,
				];
			}
		}

		$summary['author']           = is_object( $author ) && ! empty( $author->display_name ) ? (string) $author->display_name : __( 'Member', 'neora-core' );
		$summary['author_email']     = is_object( $author ) && ! empty( $author->user_email ) ? (string) $author->user_email : '';
		$summary['message']          = (string) ( $post->post_content ?? '' );
		$summary['attachments']      = $attachments;
		$summary['attachment_count'] = $total_attachments;
		$summary['reply_count']      = count( $replies );
		$summary['replies']          = $replies;
		$summary['history']          = $this->get_ticket_history( $post, $summary, $replies );

		return $summary;
	}

	/**
	 * Return structured chronological ticket audit log (falling back to synthesized creation/reply milestones).
	 *
	 * @param array<string, mixed>        $summary
	 * @param list<array<string, mixed>>  $replies
	 * @return list<array<string, mixed>>
	 */
	private function get_ticket_history( object $post, array $summary, array $replies ): array {
		$id  = (int) ( $post->ID ?? 0 );
		$raw = $id > 0 && function_exists( 'get_post_meta' ) ? get_post_meta( $id, self::META_HISTORY, true ) : [];

		if ( is_array( $raw ) && ! empty( $raw ) ) {
			$clean = [];
			foreach ( $raw as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['summary'] ) ) {
					continue;
				}
				$clean[] = [
					'id'         => (string) ( $entry['id'] ?? '' ),
					'event'      => (string) ( $entry['event'] ?? 'activity' ),
					'actor_id'   => (int) ( $entry['actor_id'] ?? 0 ),
					'actor_name' => (string) ( $entry['actor_name'] ?? __( 'System', 'neora-core' ) ),
					'is_staff'   => ! empty( $entry['is_staff'] ),
					'summary'    => (string) $entry['summary'],
					'meta'       => isset( $entry['meta'] ) && is_array( $entry['meta'] ) ? $entry['meta'] : [],
					'at'         => (string) ( $entry['at'] ?? '' ),
				];
			}
			if ( ! empty( $clean ) ) {
				return $clean;
			}
		}

		$fallback = [
			[
				'id'         => 'evt_init_' . $id,
				'event'      => 'created',
				'actor_id'   => (int) ( $post->post_author ?? 0 ),
				'actor_name' => (string) ( $summary['author'] ?? __( 'Member', 'neora-core' ) ),
				'is_staff'   => false,
				'summary'    => sprintf(
					/* translators: 1: department label, 2: priority label */
					__( 'Ticket opened in %1$s (%2$s priority)', 'neora-core' ),
					(string) ( $summary['category_label'] ?? '' ),
					(string) ( $summary['priority_label'] ?? '' )
				),
				'meta'       => [],
				'at'         => (string) ( $summary['date'] ?? '' ),
			],
		];

		foreach ( $replies as $rep ) {
			$fallback[] = [
				'id'         => 'evt_rep_' . (int) ( $rep['id'] ?? 0 ),
				'event'      => 'reply',
				'actor_id'   => 0,
				'actor_name' => (string) ( $rep['author'] ?? '' ),
				'is_staff'   => ! empty( $rep['is_staff'] ),
				'summary'    => ! empty( $rep['is_staff'] )
					? __( 'Support staff sent a reply', 'neora-core' )
					: __( 'Customer sent a reply', 'neora-core' ),
				'meta'       => [],
				'at'         => (string) ( $rep['date'] ?? '' ),
			];
		}

		return $fallback;
	}

	/**
	 * @param array<string, mixed> $meta
	 */
	private function append_history_event( int $ticket_id, string $event, int $actor_id, string $summary, array $meta = [] ): void {
		if ( $ticket_id <= 0 || ! function_exists( 'update_post_meta' ) ) {
			return;
		}

		$post       = function_exists( 'get_post' ) ? get_post( $ticket_id ) : null;
		$owner_id   = is_object( $post ) ? (int) ( $post->post_author ?? 0 ) : 0;
		$user       = $actor_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $actor_id ) : null;
		$actor_name = is_object( $user ) && ! empty( $user->display_name ) ? (string) $user->display_name : __( 'System', 'neora-core' );

		$existing = function_exists( 'get_post_meta' ) ? get_post_meta( $ticket_id, self::META_HISTORY, true ) : [];
		$history  = is_array( $existing ) ? array_values( $existing ) : [];
		$history[] = [
			'id'         => 'evt_' . substr( md5( $ticket_id . ':' . $event . ':' . microtime( true ) . ':' . $actor_id ), 0, 10 ),
			'event'      => self::sanitize_text( $event ),
			'actor_id'   => $actor_id,
			'actor_name' => self::sanitize_text( $actor_name ),
			'is_staff'   => $actor_id > 0 && $actor_id !== $owner_id && $this->is_staff_responder( $actor_id ),
			'summary'    => self::sanitize_text( $summary ),
			'meta'       => $meta,
			'at'         => gmdate( 'Y-m-d H:i' ),
		];

		if ( count( $history ) > self::MAX_HISTORY_ENTRIES ) {
			$history = array_slice( $history, -self::MAX_HISTORY_ENTRIES );
		}

		update_post_meta( $ticket_id, self::META_HISTORY, $history );
	}

	private function append_status_history( int $ticket_id, int $actor_id, string $from_status, string $to_status ): void {
		$statuses = $this->get_statuses();
		$this->append_history_event(
			$ticket_id,
			'status_changed',
			$actor_id,
			sprintf(
				/* translators: 1: previous status, 2: new status */
				__( 'Status changed from %1$s to %2$s', 'neora-core' ),
				$statuses[ $from_status ] ?? $from_status,
				$statuses[ $to_status ] ?? $to_status
			),
			[
				'from' => $from_status,
				'to'   => $to_status,
			]
		);
	}

	/**
	 * Normalize flat or PHP multi-file $_FILES arrays into a uniform list.
	 *
	 * @param array<string, mixed> $files
	 * @return list<array{name: string, type: string, tmp_name: string, error: int, size: int}>
	 */
	private function normalize_uploaded_files( array $files ): array {
		if ( empty( $files ) ) {
			return [];
		}

		if ( isset( $files['attachments'] ) && is_array( $files['attachments'] ) ) {
			$files = $files['attachments'];
		} elseif ( isset( $files['attachment'] ) && is_array( $files['attachment'] ) ) {
			$files = $files['attachment'];
		}

		$normalized = [];

		if ( isset( $files['name'] ) && is_array( $files['name'] ) ) {
			foreach ( $files['name'] as $idx => $name ) {
				$err = (int) ( $files['error'][ $idx ] ?? 0 );
				if ( 4 === $err ) {
					continue;
				}
				$clean_name = self::sanitize_text( $name );
				$tmp_name   = isset( $files['tmp_name'][ $idx ] ) && is_string( $files['tmp_name'][ $idx ] ) ? $files['tmp_name'][ $idx ] : '';
				if ( '' === $clean_name && '' === $tmp_name ) {
					continue;
				}
				$normalized[] = [
					'name'     => $clean_name,
					'type'     => isset( $files['type'][ $idx ] ) && is_string( $files['type'][ $idx ] ) ? $files['type'][ $idx ] : '',
					'tmp_name' => $tmp_name,
					'error'    => $err,
					'size'     => (int) ( $files['size'][ $idx ] ?? 0 ),
				];
			}
			return $normalized;
		}

		if ( isset( $files['name'] ) ) {
			$err = (int) ( $files['error'] ?? 0 );
			if ( 4 !== $err ) {
				$clean_name = self::sanitize_text( $files['name'] );
				$tmp_name   = isset( $files['tmp_name'] ) && is_string( $files['tmp_name'] ) ? $files['tmp_name'] : '';
				if ( '' !== $clean_name || '' !== $tmp_name ) {
					$normalized[] = [
						'name'     => $clean_name,
						'type'     => isset( $files['type'] ) && is_string( $files['type'] ) ? $files['type'] : '',
						'tmp_name' => $tmp_name,
						'error'    => $err,
						'size'     => (int) ( $files['size'] ?? 0 ),
					];
				}
			}
			return $normalized;
		}

		foreach ( $files as $entry ) {
			if ( is_array( $entry ) && isset( $entry['name'] ) && ! is_array( $entry['name'] ) ) {
				$err = (int) ( $entry['error'] ?? 0 );
				if ( 4 === $err ) {
					continue;
				}
				$normalized[] = [
					'name'     => self::sanitize_text( $entry['name'] ),
					'type'     => isset( $entry['type'] ) && is_string( $entry['type'] ) ? $entry['type'] : '',
					'tmp_name' => isset( $entry['tmp_name'] ) && is_string( $entry['tmp_name'] ) ? $entry['tmp_name'] : '',
					'error'    => $err,
					'size'     => (int) ( $entry['size'] ?? 0 ),
				];
			}
		}

		return $normalized;
	}

	/**
	 * Validate uploaded files for count, size, extension, MIME, and raster/PDF integrity.
	 *
	 * @param array<string, mixed> $files
	 * @return list<array{name: string, type: string, tmp_name: string, error: int, size: int}>|WP_Error
	 */
	private function validate_uploaded_files( array $files ): array|WP_Error {
		$normalized = $this->normalize_uploaded_files( $files );
		if ( empty( $normalized ) ) {
			return [];
		}

		if ( count( $normalized ) > self::MAX_ATTACHMENTS_PER_MESSAGE ) {
			return new WP_Error(
				'neora_ticket_too_many_attachments',
				sprintf(
					/* translators: %d: maximum attachments allowed */
					__( 'You can attach up to %d files per message.', 'neora-core' ),
					self::MAX_ATTACHMENTS_PER_MESSAGE
				),
				[ 'status' => 400 ]
			);
		}

		$allowed_mimes = self::get_allowed_attachment_mimes();
		$allowed_exts  = [ 'jpg', 'jpeg', 'jpe', 'png', 'webp', 'gif', 'pdf', 'txt', 'csv', 'zip' ];
		$image_exts    = [ 'jpg', 'jpeg', 'jpe', 'png', 'webp', 'gif' ];

		foreach ( $normalized as $file ) {
			if ( 0 !== (int) $file['error'] ) {
				return new WP_Error(
					'neora_ticket_attachment_upload_error',
					__( 'An error occurred while uploading one of the attached files.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}

			$size = (int) $file['size'];
			if ( $size <= 0 || $size > self::MAX_ATTACHMENT_BYTES ) {
				return new WP_Error(
					'neora_ticket_attachment_too_large',
					__( 'Each attached file must be 5 MB or smaller.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}

			$filename = (string) $file['name'];
			$tmp_name = (string) $file['tmp_name'];
			$ext      = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

			if ( function_exists( 'wp_check_filetype_and_ext' ) && '' !== $tmp_name && is_file( $tmp_name ) ) {
				$checked = wp_check_filetype_and_ext( $tmp_name, $filename, $allowed_mimes );
				if ( empty( $checked['ext'] ) || empty( $checked['type'] ) ) {
					return new WP_Error(
						'neora_ticket_attachment_invalid_type',
						__( 'Allowed attachment types: JPG, PNG, WebP, GIF, PDF, TXT, CSV, and ZIP.', 'neora-core' ),
						[ 'status' => 400 ]
					);
				}
				$ext = strtolower( (string) $checked['ext'] );
			} elseif ( ! in_array( $ext, $allowed_exts, true ) ) {
				return new WP_Error(
					'neora_ticket_attachment_invalid_type',
					__( 'Allowed attachment types: JPG, PNG, WebP, GIF, PDF, TXT, CSV, and ZIP.', 'neora-core' ),
					[ 'status' => 400 ]
				);
			}

			if ( '' !== $tmp_name && is_file( $tmp_name ) ) {
				if ( in_array( $ext, $image_exts, true ) && function_exists( 'getimagesize' ) ) {
					$image_info    = @getimagesize( $tmp_name );
					$allowed_types = array_filter(
						[
							defined( 'IMAGETYPE_JPEG' ) ? IMAGETYPE_JPEG : null,
							defined( 'IMAGETYPE_PNG' ) ? IMAGETYPE_PNG : null,
							defined( 'IMAGETYPE_WEBP' ) ? IMAGETYPE_WEBP : null,
							defined( 'IMAGETYPE_GIF' ) ? IMAGETYPE_GIF : null,
						],
						static fn( mixed $t ): bool => is_int( $t )
					);
					$width  = is_array( $image_info ) ? (int) ( $image_info[0] ?? 0 ) : 0;
					$height = is_array( $image_info ) ? (int) ( $image_info[1] ?? 0 ) : 0;
					$itype  = is_array( $image_info ) ? (int) ( $image_info[2] ?? 0 ) : 0;

					if (
						! is_array( $image_info )
						|| $width <= 0
						|| $height <= 0
						|| $width > 8192
						|| $height > 8192
						|| ! in_array( $itype, $allowed_types, true )
					) {
						return new WP_Error(
							'neora_ticket_attachment_invalid_type',
							__( 'Uploaded image attachment is invalid or corrupted.', 'neora-core' ),
							[ 'status' => 400 ]
						);
					}
				} elseif ( 'pdf' === $ext ) {
					$head = @file_get_contents( $tmp_name, false, null, 0, 1024 );
					if ( ! is_string( $head ) || ! str_contains( $head, '%PDF-' ) ) {
						return new WP_Error(
							'neora_ticket_attachment_invalid_type',
							__( 'Uploaded PDF attachment is invalid.', 'neora-core' ),
							[ 'status' => 400 ]
						);
					}
				}
			}
		}

		return $normalized;
	}

	/**
	 * Persist validated ticket attachments inside a protected `neora-tickets` upload directory.
	 *
	 * @param list<array{name: string, type: string, tmp_name: string, error: int, size: int}> $files
	 * @return list<int>|WP_Error
	 */
	private function store_uploaded_files( int $user_id, int $ticket_id, array $files ): array|WP_Error {
		if ( empty( $files ) ) {
			return [];
		}

		if ( ! function_exists( 'wp_handle_upload' ) || ! function_exists( 'wp_insert_attachment' ) ) {
			return new WP_Error(
				'neora_ticket_attachment_unavailable',
				__( 'File upload handler is unavailable.', 'neora-core' ),
				[ 'status' => 500 ]
			);
		}

		if ( defined( 'ABSPATH' ) && ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			$admin_img = ABSPATH . 'wp-admin/includes/image.php';
			if ( is_file( $admin_img ) ) {
				require_once $admin_img;
			}
		}
		if ( defined( 'ABSPATH' ) && ! function_exists( 'wp_handle_upload' ) ) {
			$admin_file = ABSPATH . 'wp-admin/includes/file.php';
			if ( is_file( $admin_file ) ) {
				require_once $admin_file;
			}
		}

		$allowed_mimes = self::get_allowed_attachment_mimes();
		$created_ids   = [];

		$upload_dir_filter = static function ( array $dirs ): array {
			$subdir = '/neora-tickets' . ( (string) ( $dirs['subdir'] ?? '' ) );
			$base_dir = (string) ( $dirs['basedir'] ?? '' );
			$base_url = (string) ( $dirs['baseurl'] ?? '' );

			if ( '' !== $base_dir ) {
				$root_dir = rtrim( $base_dir, '/\\' ) . '/neora-tickets';
				if ( ! is_dir( $root_dir ) && function_exists( 'wp_mkdir_p' ) ) {
					wp_mkdir_p( $root_dir );
				}
				if ( is_dir( $root_dir ) ) {
					$htaccess = $root_dir . '/.htaccess';
					if ( ! is_file( $htaccess ) ) {
						@file_put_contents( $htaccess, "Order deny,allow\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n" );
					}
					$index_php = $root_dir . '/index.php';
					if ( ! is_file( $index_php ) ) {
						@file_put_contents( $index_php, "<?php\n// Silence is golden.\n" );
					}
				}
			}

			$dirs['subdir'] = $subdir;
			$dirs['path']   = rtrim( $base_dir, '/\\' ) . $subdir;
			$dirs['url']    = rtrim( $base_url, '/' ) . $subdir;
			return $dirs;
		};

		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'upload_dir', $upload_dir_filter, 20 );
		}

		try {
			foreach ( $files as $file ) {
				$upload = wp_handle_upload(
					$file,
					[
						'test_form' => false,
						'mimes'     => $allowed_mimes,
					]
				);

				if ( ! is_array( $upload ) || ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
					$this->cleanup_failed_attachments( $created_ids );
					return new WP_Error(
						'neora_ticket_attachment_upload_failed',
						is_array( $upload ) && ! empty( $upload['error'] )
							? (string) $upload['error']
							: __( 'Failed to save ticket attachment.', 'neora-core' ),
						[ 'status' => 400 ]
					);
				}

				$safe_title = function_exists( 'sanitize_file_name' )
					? sanitize_file_name( (string) $file['name'] )
					: (string) ( preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $file['name'] ) ?? 'attachment' );

				$attach_id = wp_insert_attachment(
					[
						'post_mime_type' => (string) ( $upload['type'] ?? 'application/octet-stream' ),
						'post_title'     => $safe_title,
						'post_content'   => '',
						'post_status'    => 'inherit',
						'post_author'    => $user_id,
						'post_parent'    => $ticket_id,
					],
					(string) $upload['file'],
					$ticket_id
				);

				if ( is_wp_error( $attach_id ) || ! is_numeric( $attach_id ) || (int) $attach_id <= 0 ) {
					if ( is_string( $upload['file'] ) && is_file( $upload['file'] ) ) {
						@unlink( $upload['file'] );
					}
					$this->cleanup_failed_attachments( $created_ids );
					return new WP_Error(
						'neora_ticket_attachment_upload_failed',
						__( 'Failed to save ticket attachment.', 'neora-core' ),
						[ 'status' => 500 ]
					);
				}

				$int_id        = (int) $attach_id;
				$created_ids[] = $int_id;

				if ( function_exists( 'wp_generate_attachment_metadata' ) && function_exists( 'wp_update_attachment_metadata' ) ) {
					$meta = wp_generate_attachment_metadata( $int_id, (string) $upload['file'] );
					if ( is_array( $meta ) && ! empty( $meta ) ) {
						wp_update_attachment_metadata( $int_id, $meta );
					}
				}
			}
		} finally {
			if ( function_exists( 'remove_filter' ) ) {
				remove_filter( 'upload_dir', $upload_dir_filter, 20 );
			}
		}

		return $created_ids;
	}

	/**
	 * @param list<int> $attachment_ids
	 */
	private function cleanup_failed_attachments( array $attachment_ids ): void {
		if ( ! function_exists( 'wp_delete_attachment' ) ) {
			return;
		}
		foreach ( $attachment_ids as $att_id ) {
			if ( $att_id > 0 ) {
				wp_delete_attachment( $att_id, true );
			}
		}
	}

	/**
	 * @param list<int> $attachment_ids
	 * @return list<array<string, mixed>>
	 */
	private function format_attachments_list( int $ticket_id, array $attachment_ids ): array {
		if ( empty( $attachment_ids ) || ! function_exists( 'get_post' ) ) {
			return [];
		}

		$list = [];
		foreach ( $attachment_ids as $att_id ) {
			if ( $att_id <= 0 ) {
				continue;
			}
			$att = get_post( $att_id );
			if ( ! is_object( $att ) || 'attachment' !== (string) ( $att->post_type ?? '' ) ) {
				continue;
			}
			$file_path = function_exists( 'get_attached_file' ) ? (string) get_attached_file( $att_id ) : '';
			$filename  = '' !== $file_path ? basename( $file_path ) : (string) ( $att->post_title ?? ( 'attachment-' . $att_id ) );
			$mime_type = (string) ( $att->post_mime_type ?? 'application/octet-stream' );
			$size      = ( '' !== $file_path && is_file( $file_path ) ) ? (int) ( @filesize( $file_path ) ?: 0 ) : 0;
			$is_image  = str_starts_with( $mime_type, 'image/' );

			$base_route   = '/neora/v1/account/tickets/' . $ticket_id . '/attachments/' . $att_id;
			$download_url = function_exists( 'rest_url' ) ? (string) rest_url( ltrim( $base_route, '/' ) ) : $base_route;
			$preview_url  = $is_image
				? ( function_exists( 'add_query_arg' ) ? (string) add_query_arg( 'disposition', 'inline', $download_url ) : $download_url . '?disposition=inline' )
				: '';

			$list[] = [
				'id'           => $att_id,
				'filename'     => $filename,
				'mime_type'    => $mime_type,
				'size'         => $size,
				'size_label'   => self::format_file_size( $size ),
				'is_image'     => $is_image,
				'download_url' => $download_url,
				'preview_url'  => $preview_url,
			];
		}

		return $list;
	}

	private function attachment_belongs_to_ticket( int $ticket_id, int $attachment_id ): bool {
		if ( $ticket_id <= 0 || $attachment_id <= 0 ) {
			return false;
		}

		if ( in_array( $attachment_id, $this->read_id_list_meta( 'post', $ticket_id, self::META_ATTACHMENTS ), true ) ) {
			return true;
		}

		if ( function_exists( 'get_comments' ) ) {
			$this->reading_authorized_thread = true;
			try {
				$comments = get_comments(
					[
						'post_id'  => $ticket_id,
						'type__in' => [ self::COMMENT_TYPE, 'comment', '' ],
						'status'   => 'approve',
					]
				);
			} finally {
				$this->reading_authorized_thread = false;
			}

			foreach ( (array) $comments as $c ) {
				if ( ! is_object( $c ) ) {
					continue;
				}
				$c_id = (int) ( $c->comment_ID ?? 0 );
				if ( $c_id > 0 && in_array( $attachment_id, $this->read_id_list_meta( 'comment', $c_id, self::META_REPLY_ATTACHMENTS ), true ) ) {
					return true;
				}
			}
		}

		$att = function_exists( 'get_post' ) ? get_post( $attachment_id ) : null;
		return is_object( $att )
			&& 'attachment' === (string) ( $att->post_type ?? '' )
			&& (int) ( $att->post_parent ?? 0 ) === $ticket_id;
	}

	/**
	 * @return list<int>
	 */
	private function read_id_list_meta( string $object_type, int $object_id, string $meta_key ): array {
		if ( $object_id <= 0 ) {
			return [];
		}
		$raw = 'comment' === $object_type
			? ( function_exists( 'get_comment_meta' ) ? get_comment_meta( $object_id, $meta_key, true ) : [] )
			: ( function_exists( 'get_post_meta' ) ? get_post_meta( $object_id, $meta_key, true ) : [] );

		if ( ! is_array( $raw ) ) {
			return [];
		}

		$ids = [];
		foreach ( $raw as $val ) {
			$int_val = (int) $val;
			if ( $int_val > 0 ) {
				$ids[] = $int_val;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	private static function format_file_size( int $bytes ): string {
		if ( $bytes >= 1048576 ) {
			return number_format( $bytes / 1048576, 1 ) . ' MB';
		}
		if ( $bytes >= 1024 ) {
			return number_format( max( 1, (int) round( $bytes / 1024 ) ) ) . ' KB';
		}
		return max( 0, $bytes ) . ' B';
	}

	private function is_staff_responder( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		if ( $this->is_ticket_staff( $user_id ) ) {
			return true;
		}

		return function_exists( 'user_can' ) && (bool) user_can( $user_id, 'manage_options' );
	}

	private function notify_customer_of_reply( object $post ): void {
		$owner_id = (int) ( $post->post_author ?? 0 );
		if ( $owner_id <= 0 ) {
			return;
		}

		$ticket_id = (int) ( $post->ID ?? 0 );
		$subject   = (string) ( $post->post_title ?? '' );

		( new AccountService() )->add_notification(
			$owner_id,
			sprintf(
				/* translators: %d: support ticket ID */
				__( 'New reply on ticket #%d', 'neora-core' ),
				$ticket_id
			),
			sprintf(
				/* translators: %s: support ticket subject */
				__( 'Support team replied to your ticket: %s', 'neora-core' ),
				$subject
			),
			'support'
		);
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

	private static function unslash( string $value ): string {
		return function_exists( 'wp_unslash' ) ? (string) wp_unslash( $value ) : $value;
	}
}
