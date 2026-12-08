<?php
/**
 * Neora Core — Shared Cover Image Meta Helper for CPT Cards.
 *
 * Manages dedicated Card Cover attachment ID & display fit metadata without
 * altering existing CPT field_schema() REST privacy contracts.
 *
 * @package NeoraStudio\NeoraCore\Core
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Core;

final class CoverImageHelper {

	public const POST_KEY_ID  = 'neora_cover_image_id';
	public const POST_KEY_FIT = 'neora_cover_image_fit';

	private function __construct() {}

	/**
	 * Register dedicated cover image attachment ID & fit meta on `init`.
	 */
	public static function register_meta( string $post_type, string $meta_key, string $fit_meta_key = '' ): void {
		if ( ! function_exists( 'register_meta' ) ) {
			return;
		}

		$auth_cb = MetaHelper::make_edit_post_auth_cb();

		register_meta(
			'post',
			$meta_key,
			[
				'type'              => 'integer',
				'single'            => true,
				'sanitize_callback' => [ self::class, 'sanitize_attachment_id' ],
				'auth_callback'     => $auth_cb,
				'show_in_rest'      => true,
				'object_subtype'    => $post_type,
			]
		);

		if ( '' !== $fit_meta_key ) {
			register_meta(
				'post',
				$fit_meta_key,
				[
					'type'              => 'string',
					'single'            => true,
					'sanitize_callback' => [ self::class, 'sanitize_fit' ],
					'auth_callback'     => $auth_cb,
					'show_in_rest'      => [
						'schema' => [
							'enum' => [ 'auto', 'cover', 'contain' ],
						],
					],
					'object_subtype'    => $post_type,
				]
			);
		}
	}

	/**
	 * Validate that a submitted ID refers to an existing image attachment.
	 */
	public static function sanitize_attachment_id( mixed $value ): int {
		if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
			return 0;
		}

		$id = (int) $value;
		if ( $id <= 0 ) {
			return 0;
		}

		if ( function_exists( 'get_post' ) ) {
			$post = get_post( $id );
			if ( ! is_object( $post ) || 'attachment' !== (string) ( $post->post_type ?? '' ) ) {
				return 0;
			}
		}

		if ( function_exists( 'wp_attachment_is_image' ) && ! wp_attachment_is_image( $id ) ) {
			return 0;
		}

		return $id;
	}

	public static function sanitize_fit( mixed $value ): string {
		if ( ! is_scalar( $value ) ) {
			return 'auto';
		}

		$fit = strtolower( trim( (string) $value ) );
		return in_array( $fit, [ 'auto', 'cover', 'contain' ], true ) ? $fit : 'auto';
	}

	/**
	 * Resolve a post's cover attachment ID (dedicated cover -> optional Featured Image fallback).
	 */
	public static function get_cover_id( int $post_id, string $meta_key, bool $fallback_to_thumbnail = true ): int {
		if ( $post_id <= 0 ) {
			return 0;
		}

		if ( function_exists( 'get_post_meta' ) ) {
			$cover_id = (int) get_post_meta( $post_id, $meta_key, true );
			if ( $cover_id > 0 ) {
				return $cover_id;
			}
		}

		if ( $fallback_to_thumbnail && function_exists( 'get_post_thumbnail_id' ) ) {
			$thumb_id = (int) get_post_thumbnail_id( $post_id );
			if ( $thumb_id > 0 ) {
				return $thumb_id;
			}
		}

		return 0;
	}

	/**
	 * Resolve the image URL for a post's cover attachment.
	 */
	public static function get_cover_url(
		int $post_id,
		string $meta_key,
		string $size = 'large',
		bool $fallback_to_thumbnail = true
	): string {
		$cover_id = self::get_cover_id( $post_id, $meta_key, $fallback_to_thumbnail );
		if ( $cover_id <= 0 || ! function_exists( 'wp_get_attachment_image_url' ) ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $cover_id, $size );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Render the WordPress Media Library cover uploader inside a CPT meta box.
	 */
	public static function render_field(
		int $post_id,
		string $meta_key,
		string $fit_meta_key = '',
		string $label = '',
		string $description = ''
	): void {
		$cover_id  = $post_id > 0 && function_exists( 'get_post_meta' ) ? (int) get_post_meta( $post_id, $meta_key, true ) : 0;
		$cover_url = $cover_id > 0 && function_exists( 'wp_get_attachment_image_url' )
			? (string) ( wp_get_attachment_image_url( $cover_id, 'medium' ) ?: '' )
			: '';
		$fit_value = '' !== $fit_meta_key && $post_id > 0 && function_exists( 'get_post_meta' )
			? self::sanitize_fit( get_post_meta( $post_id, $fit_meta_key, true ) )
			: 'auto';

		$label_text = '' !== $label ? $label : __( 'Card Cover Image', 'neora-core' );
		?>
		<div class="neora-metabox-field neora-metabox-field--full">
			<label for="<?php echo esc_attr( self::POST_KEY_ID ); ?>">
				<?php echo esc_html( $label_text ); ?>
			</label>
			<div class="neora-logo-field neora-cover-field" data-neora-cover-field="1">
				<div class="neora-logo-field__preview neora-cover-field__preview <?php echo '' !== $cover_url ? 'has-logo' : ''; ?>" data-neora-cover-preview="1">
					<?php if ( '' !== $cover_url ) : ?>
						<img src="<?php echo esc_url( $cover_url ); ?>" alt="<?php esc_attr_e( 'Cover Image Preview', 'neora-core' ); ?>" />
					<?php endif; ?>
				</div>
				<div class="neora-logo-field__controls">
					<input
						type="hidden"
						id="<?php echo esc_attr( self::POST_KEY_ID ); ?>"
						name="<?php echo esc_attr( self::POST_KEY_ID ); ?>"
						value="<?php echo esc_attr( $cover_id > 0 ? (string) $cover_id : '' ); ?>"
						data-neora-cover-input="1"
					/>
					<button type="button" class="neora-btn neora-btn--secondary" data-neora-cover-select="1">
						<?php esc_html_e( 'Select Image', 'neora-core' ); ?>
					</button>
					<button type="button" class="neora-btn neora-btn--secondary" data-neora-cover-remove="1" <?php echo '' === $cover_url ? 'hidden="hidden"' : ''; ?>>
						<?php esc_html_e( 'Remove', 'neora-core' ); ?>
					</button>
				</div>
			</div>
			<?php if ( '' !== $description ) : ?>
				<p class="description"><?php echo esc_html( $description ); ?></p>
			<?php endif; ?>
		</div>
		<?php if ( '' !== $fit_meta_key ) : ?>
			<div class="neora-metabox-field">
				<label for="<?php echo esc_attr( self::POST_KEY_FIT ); ?>">
					<?php esc_html_e( 'Card Image Fit', 'neora-core' ); ?>
				</label>
				<select id="<?php echo esc_attr( self::POST_KEY_FIT ); ?>" name="<?php echo esc_attr( self::POST_KEY_FIT ); ?>">
					<option value="auto" <?php selected( $fit_value, 'auto' ); ?>><?php esc_html_e( 'Auto (Theme Default)', 'neora-core' ); ?></option>
					<option value="cover" <?php selected( $fit_value, 'cover' ); ?>><?php esc_html_e( 'Full-Bleed Photo (Cover)', 'neora-core' ); ?></option>
					<option value="contain" <?php selected( $fit_value, 'contain' ); ?>><?php esc_html_e( 'Centered Icon / 3D Render (Contain)', 'neora-core' ); ?></option>
				</select>
			</div>
		<?php endif;
	}

	/**
	 * Persist cover image ID & fit metadata from the CPT edit form safely.
	 */
	public static function save_field( int $post_id, string $meta_key, string $fit_meta_key = '' ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Early exit when no cover fields were submitted; nonce is verified immediately below before any write.
		if ( ! isset( $_POST[ self::POST_KEY_ID ] ) && ( '' === $fit_meta_key || ! isset( $_POST[ self::POST_KEY_FIT ] ) ) ) {
			return;
		}

		if (
			! isset( $_POST['_neora_meta_nonce'] )
			|| ! is_string( $_POST['_neora_meta_nonce'] )
			|| ! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST['_neora_meta_nonce'] ) ),
				'neora_save_meta_' . $post_id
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

		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( isset( $_POST[ self::POST_KEY_ID ] ) ) {
			$raw_id   = wp_unslash( $_POST[ self::POST_KEY_ID ] );
			$clean_id = self::sanitize_attachment_id( $raw_id );
			if ( $clean_id > 0 ) {
				update_post_meta( $post_id, $meta_key, $clean_id );
			} else {
				delete_post_meta( $post_id, $meta_key );
			}
		}

		if ( '' !== $fit_meta_key && isset( $_POST[ self::POST_KEY_FIT ] ) ) {
			$raw_fit   = wp_unslash( $_POST[ self::POST_KEY_FIT ] );
			$clean_fit = self::sanitize_fit( $raw_fit );
			if ( 'auto' === $clean_fit ) {
				delete_post_meta( $post_id, $fit_meta_key );
			} else {
				update_post_meta( $post_id, $fit_meta_key, $clean_fit );
			}
		}
	}
}