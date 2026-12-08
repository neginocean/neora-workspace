<?php
/**
 * Neora Core — Reusable Frontend Glassmorphism UI Primitives.
 *
 * Pure, strictly escaped HTML component builders shared by Phase 2 Auth/User
 * Panel views and future ecosystem feature modules.
 *
 * @package NeoraStudio\NeoraCore\Services\Frontend
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Services\Frontend;

use NeoraStudio\NeoraCore\Services\Sms\PhoneNumber;

final class UiComponents {

	/**
	 * Render a button or link styled with `.neora-ui-btn`.
	 *
	 * @param array{
	 *     label?: string,
	 *     variant?: string,
	 *     size?: string,
	 *     type?: string,
	 *     href?: string,
	 *     block?: bool,
	 *     disabled?: bool,
	 *     id?: string,
	 *     class?: string,
	 *     attrs?: array<string, string>
	 * } $args
	 */
	public static function button( array $args ): string {
		$label   = (string) ( $args['label'] ?? '' );
		$variant = in_array( $args['variant'] ?? '', [ 'primary', 'glass', 'ghost', 'danger' ], true )
			? (string) $args['variant']
			: 'primary';
		$size    = in_array( $args['size'] ?? '', [ 'sm', 'lg' ], true )
			? (string) $args['size']
			: '';

		$classes = [ 'neora-ui-btn', 'neora-ui-btn--' . $variant ];
		if ( '' !== $size ) {
			$classes[] = 'neora-ui-btn--' . $size;
		}
		if ( ! empty( $args['block'] ) ) {
			$classes[] = 'neora-ui-btn--block';
		}
		if ( ! empty( $args['class'] ) && is_string( $args['class'] ) ) {
			$extra_cls = self::escape_classes( $args['class'] );
			if ( '' !== $extra_cls ) {
				$classes[] = $extra_cls;
			}
		}

		$extra_attrs = self::render_extra_attrs( $args['attrs'] ?? [] );
		$id_attr     = ! empty( $args['id'] ) ? ' id="' . esc_attr( (string) $args['id'] ) . '"' : '';
		$class_attr  = ' class="' . esc_attr( trim( implode( ' ', $classes ) ) ) . '"';

		if ( ! empty( $args['href'] ) ) {
			$disabled_attr = ! empty( $args['disabled'] ) ? ' aria-disabled="true"' : '';
			return '<a href="' . esc_url( (string) $args['href'] ) . '"' . $id_attr . $class_attr . $disabled_attr . $extra_attrs . '>'
				. esc_html( $label )
				. '</a>';
		}

		$type          = in_array( $args['type'] ?? '', [ 'button', 'submit', 'reset' ], true )
			? (string) $args['type']
			: 'button';
		$disabled_attr = ! empty( $args['disabled'] ) ? ' disabled="disabled"' : '';

		return '<button type="' . esc_attr( $type ) . '"' . $id_attr . $class_attr . $disabled_attr . $extra_attrs . '>'
			. esc_html( $label )
			. '</button>';
	}

	public static function badge( string $label, string $variant = 'neutral' ): string {
		$safe_variant = in_array( $variant, [ 'primary', 'success', 'warning', 'danger', 'neutral' ], true )
			? $variant
			: 'neutral';

		return '<span class="' . esc_attr( 'neora-ui-badge neora-ui-badge--' . $safe_variant ) . '">'
			. esc_html( $label )
			. '</span>';
	}

	/**
	 * Render an accessible inline alert banner.
	 *
	 * @param array{title?: string, role?: string, hidden?: bool, id?: string} $args
	 */
	public static function alert( string $message, string $variant = 'info', array $args = [] ): string {
		$safe_variant = in_array( $variant, [ 'info', 'success', 'warning', 'danger' ], true )
			? $variant
			: 'info';
		$role         = ! empty( $args['role'] ) ? (string) $args['role'] : ( 'danger' === $safe_variant ? 'alert' : 'status' );
		$id_attr      = ! empty( $args['id'] ) ? ' id="' . esc_attr( (string) $args['id'] ) . '"' : '';
		$hidden_attr  = ! empty( $args['hidden'] ) ? ' hidden="hidden"' : '';
		$title_html   = ! empty( $args['title'] )
			? '<strong class="neora-ui-alert__title">' . esc_html( (string) $args['title'] ) . '</strong>'
			: '';

		return '<div' . $id_attr . ' class="' . esc_attr( 'neora-ui-alert neora-ui-alert--' . $safe_variant ) . '" role="' . esc_attr( $role ) . '"' . $hidden_attr . '>'
			. '<div>' . $title_html . '<p class="neora-ui-alert__message">' . esc_html( $message ) . '</p></div>'
			. '</div>';
	}

	/**
	 * Render an empty state card block.
	 *
	 * @param array{title?: string, description?: string, action_label?: string, action_href?: string} $args
	 */
	public static function empty_state( array $args ): string {
		$title = (string) ( $args['title'] ?? '' );
		$desc  = (string) ( $args['description'] ?? '' );
		$cta   = '';

		if ( ! empty( $args['action_label'] ) && ! empty( $args['action_href'] ) ) {
			$cta = self::button(
				[
					'label'   => (string) $args['action_label'],
					'href'    => (string) $args['action_href'],
					'variant' => 'glass',
					'size'    => 'sm',
				]
			);
		}

		return '<div class="neora-ui-empty">'
			. ( '' !== $title ? '<h3 class="neora-ui-empty__title">' . esc_html( $title ) . '</h3>' : '' )
			. ( '' !== $desc ? '<p class="neora-ui-empty__desc">' . esc_html( $desc ) . '</p>' : '' )
			. $cta
			. '</div>';
	}

	/**
	 * Render a combined Country Selector + LTR mobile input inside `.neora-ui-phone-group`.
	 *
	 * @param array{
	 *     id?: string,
	 *     mobile_name?: string,
	 *     country_name?: string,
	 *     label?: string,
	 *     placeholder?: string,
	 *     value?: string,
	 *     country?: string,
	 *     countries?: array<string, string>,
	 *     hint?: string
	 * } $args
	 */
	public static function phone_field( array $args = [] ): string {
		$id           = (string) ( $args['id'] ?? 'neora-mobile' );
		$mobile_name  = (string) ( $args['mobile_name'] ?? 'mobile' );
		$country_name = (string) ( $args['country_name'] ?? 'country' );
		$label        = (string) ( $args['label'] ?? __( 'Mobile Number', 'neora-core' ) );
		$placeholder  = (string) ( $args['placeholder'] ?? '09123456789' );
		$value        = (string) ( $args['value'] ?? '' );
		$selected     = strtoupper( (string) ( $args['country'] ?? PhoneNumber::get_default_country() ) );
		$countries    = isset( $args['countries'] ) && is_array( $args['countries'] )
			? $args['countries']
			: PhoneNumber::get_country_calling_codes();
		$hint         = (string) ( $args['hint'] ?? '' );

		$options_html = '';
		foreach ( $countries as $iso => $dial ) {
			$iso_str       = strtoupper( (string) $iso );
			$dial_str      = ltrim( (string) $dial, '+' );
			$sel_attr      = $iso_str === $selected ? ' selected="selected"' : '';
			$options_html .= '<option value="' . esc_attr( $iso_str ) . '"' . $sel_attr . '>'
				. esc_html( sprintf( '%s (+%s)', $iso_str, $dial_str ) )
				. '</option>';
		}

		$hint_html = '' !== $hint ? '<p class="neora-ui-hint">' . esc_html( $hint ) . '</p>' : '';

		return '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>'
			. '<div class="neora-ui-phone-group" dir="ltr">'
			. '<select class="neora-ui-phone-group__country" name="' . esc_attr( $country_name ) . '" aria-label="' . esc_attr__( 'Country Code', 'neora-core' ) . '">'
			. $options_html
			. '</select>'
			. '<input type="tel" inputmode="tel" autocomplete="tel" id="' . esc_attr( $id ) . '" name="' . esc_attr( $mobile_name ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr( $placeholder ) . '" class="neora-ui-phone-group__input" dir="ltr" />'
			. '</div>'
			. $hint_html
			. '</div>';
	}

	/**
	 * Render a 5-slot LTR OTP verification digit group wired to `neora-ui.js`.
	 *
	 * @param array{
	 *     id?: string,
	 *     name?: string,
	 *     label?: string,
	 *     length?: int,
	 *     hint?: string
	 * } $args
	 */
	public static function otp_field( array $args = [] ): string {
		$id     = (string) ( $args['id'] ?? 'neora-otp' );
		$name   = (string) ( $args['name'] ?? 'code' );
		$label  = (string) ( $args['label'] ?? __( 'Verification Code', 'neora-core' ) );
		$length = max( 4, min( 6, (int) ( $args['length'] ?? 5 ) ) );
		$hint   = (string) ( $args['hint'] ?? '' );

		$slots = '';
		for ( $i = 1; $i <= $length; $i++ ) {
			$digit_label = sprintf(
				/* translators: %d: OTP digit position number */
				__( 'Digit %d', 'neora-core' ),
				$i
			);
			$auto_attr = 1 === $i ? ' autocomplete="one-time-code"' : '';
			$slots    .= '<input type="text" inputmode="numeric" maxlength="' . ( 1 === $i ? $length : 1 ) . '" class="neora-ui-otp-digit" aria-label="' . esc_attr( $digit_label ) . '"' . $auto_attr . ' />';
		}

		$hint_html = '' !== $hint ? '<p class="neora-ui-hint">' . esc_html( $hint ) . '</p>' : '';

		return '<div class="neora-ui-field">'
			. '<label class="neora-ui-label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>'
			. '<div class="neora-ui-otp-group" data-neora-otp-group="1" dir="ltr">'
			. $slots
			. '<input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="" data-neora-otp-value="1" />'
			. '</div>'
			. $hint_html
			. '</div>';
	}

	/**
	 * Render a monochrome inline SVG icon wrapped in `.neora-ui-icon`.
	 *
	 * @param array{class?: string, flip_rtl?: bool} $args
	 */
	public static function icon( string $name, array $args = [] ): string {
		$icons = [
			'menu'          => '<line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/>',
			'close'         => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
			'dashboard'     => '<rect width="7" height="9" x="3" y="3" rx="1.5"/><rect width="7" height="5" x="14" y="3" rx="1.5"/><rect width="7" height="9" x="14" y="12" rx="1.5"/><rect width="7" height="5" x="3" y="16" rx="1.5"/>',
			'user'          => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
			'shield'        => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
			'orders'        => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
			'map-pin'       => '<path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
			'bell'          => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
			'layers'        => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
			'support'       => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
			'settings'      => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
			'logout'        => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
			'chevron-start' => '<path d="m9 18 6-6-6-6"/>',
			'package'       => '<path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>',
			'upload'        => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
			'check'         => '<polyline points="20 6 9 17 4 12"/>',
			'plus'          => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
			'grid'          => '<rect width="7" height="7" x="3" y="3" rx="1"/><rect width="7" height="7" x="14" y="3" rx="1"/><rect width="7" height="7" x="14" y="14" rx="1"/><rect width="7" height="7" x="3" y="14" rx="1"/>',
		];
		$key   = isset( $icons[ $name ] ) ? $name : 'grid';
		$paths = $icons[ $key ];
		$cls   = [ 'neora-ui-icon' ];
		if ( ! empty( $args['flip_rtl'] ) || 'chevron-start' === $key || 'logout' === $key ) {
			$cls[] = 'neora-ui-icon--flip-rtl';
		}
		if ( ! empty( $args['class'] ) && is_string( $args['class'] ) ) {
			$extra = self::escape_classes( $args['class'] );
			if ( '' !== $extra ) {
				$cls[] = $extra;
			}
		}
		return '<span class="' . esc_attr( implode( ' ', $cls ) ) . '" aria-hidden="true">'
			. '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">'
			. $paths
			. '</svg>'
			. '</span>';
	}

	/**
	 * Render an accessible toggle switch field using `.neora-ui-switch`.
	 *
	 * @param array{
	 *     id?: string,
	 *     name?: string,
	 *     value?: string,
	 *     checked?: bool,
	 *     disabled?: bool,
	 *     label?: string,
	 *     description?: string,
	 *     class?: string,
	 *     attrs?: array<string, string>
	 * } $args
	 */
	public static function switch_field( array $args ): string {
		$id          = (string) ( $args['id'] ?? '' );
		$name        = (string) ( $args['name'] ?? '' );
		$value       = (string) ( $args['value'] ?? '1' );
		$label       = (string) ( $args['label'] ?? '' );
		$description = (string) ( $args['description'] ?? '' );
		$checked     = ! empty( $args['checked'] ) ? ' checked="checked"' : '';
		$disabled    = ! empty( $args['disabled'] ) ? ' disabled="disabled"' : '';
		$classes     = [ 'neora-ui-switch' ];
		if ( ! empty( $args['class'] ) && is_string( $args['class'] ) ) {
			$extra = self::escape_classes( $args['class'] );
			if ( '' !== $extra ) {
				$classes[] = $extra;
			}
		}
		$id_attr     = '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '';
		$for_attr    = '' !== $id ? ' for="' . esc_attr( $id ) . '"' : '';
		$name_attr   = '' !== $name ? ' name="' . esc_attr( $name ) . '"' : '';
		$extra_attrs = self::render_extra_attrs( $args['attrs'] ?? [] );
		$desc_html   = '' !== $description
			? '<span class="neora-ui-switch__desc">' . esc_html( $description ) . '</span>'
			: '';

		return '<label' . $for_attr . ' class="' . esc_attr( implode( ' ', $classes ) ) . '">'
			. '<span class="neora-ui-switch__content">'
			. '<span class="neora-ui-switch__label">' . esc_html( $label ) . '</span>'
			. $desc_html
			. '</span>'
			. '<input type="checkbox" role="switch" class="neora-ui-switch__input"' . $id_attr . $name_attr . ' value="' . esc_attr( $value ) . '"' . $checked . $disabled . $extra_attrs . ' />'
			. '<span class="neora-ui-switch__track" aria-hidden="true"><span class="neora-ui-switch__thumb"></span></span>'
			. '</label>';
	}

	/**
	 * Render a Minimal Premium file picker/dropzone field using `.neora-ui-file`.
	 *
	 * @param array{
	 *     id?: string,
	 *     name?: string,
	 *     label?: string,
	 *     button_label?: string,
	 *     placeholder?: string,
	 *     accept?: string,
	 *     multiple?: bool,
	 *     disabled?: bool,
	 *     hint?: string,
	 *     class?: string,
	 *     attrs?: array<string, string>
	 * } $args
	 */
	public static function file_field( array $args ): string {
		$id           = (string) ( $args['id'] ?? '' );
		$name         = (string) ( $args['name'] ?? 'file' );
		$label        = (string) ( $args['label'] ?? '' );
		$button_label = (string) ( $args['button_label'] ?? __( 'Choose File', 'neora-core' ) );
		$placeholder  = (string) ( $args['placeholder'] ?? __( 'No file selected', 'neora-core' ) );
		$accept       = (string) ( $args['accept'] ?? '' );
		$hint         = (string) ( $args['hint'] ?? '' );
		$multiple     = ! empty( $args['multiple'] ) ? ' multiple="multiple"' : '';
		$disabled     = ! empty( $args['disabled'] ) ? ' disabled="disabled"' : '';
		$classes      = [ 'neora-ui-file' ];
		if ( ! empty( $args['class'] ) && is_string( $args['class'] ) ) {
			$extra = self::escape_classes( $args['class'] );
			if ( '' !== $extra ) {
				$classes[] = $extra;
			}
		}
		$id_attr     = '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '';
		$for_attr    = '' !== $id ? ' for="' . esc_attr( $id ) . '"' : '';
		$accept_attr = '' !== $accept ? ' accept="' . esc_attr( $accept ) . '"' : '';
		$extra_attrs = self::render_extra_attrs( $args['attrs'] ?? [] );
		$label_html  = '' !== $label
			? '<label' . $for_attr . ' class="neora-ui-label">' . esc_html( $label ) . '</label>'
			: '';
		$hint_html   = '' !== $hint
			? '<p class="neora-ui-hint">' . esc_html( $hint ) . '</p>'
			: '';

		return '<div class="neora-ui-field">'
			. $label_html
			. '<div class="' . esc_attr( implode( ' ', $classes ) ) . '">'
			. '<span class="neora-ui-file__trigger">' . self::icon( 'upload' ) . '<span>' . esc_html( $button_label ) . '</span></span>'
			. '<span class="neora-ui-file__name" data-neora-file-label="1" data-neora-file-default="' . esc_attr( $placeholder ) . '">' . esc_html( $placeholder ) . '</span>'
			. '<input type="file" class="neora-ui-file__input"' . $id_attr . ' name="' . esc_attr( $name ) . '"' . $accept_attr . $multiple . $disabled . $extra_attrs . ' />'
			. '</div>'
			. $hint_html
			. '</div>';
	}

	/**
	 * Render an accessible modal shell using `.neora-ui-modal`.
	 *
	 * @param array{
	 *     id: string,
	 *     title?: string,
	 *     subtitle?: string,
	 *     size?: string,
	 *     body?: string,
	 *     header_actions?: string,
	 *     title_id?: string,
	 *     class?: string
	 * } $args
	 */
	public static function modal( array $args ): string {
		$id             = (string) ( $args['id'] ?? '' );
		$title          = (string) ( $args['title'] ?? '' );
		$subtitle       = (string) ( $args['subtitle'] ?? '' );
		$size           = in_array( $args['size'] ?? '', [ 'lg', 'wide' ], true ) ? (string) $args['size'] : '';
		$body           = (string) ( $args['body'] ?? '' );
		$header_actions = (string) ( $args['header_actions'] ?? '' );
		$title_id       = (string) ( $args['title_id'] ?? ( '' !== $id ? $id . '-title' : '' ) );
		$dialog_cls     = 'neora-ui-modal__dialog' . ( '' !== $size ? ' neora-ui-modal__dialog--' . $size : '' );
		$modal_cls      = [ 'neora-ui-modal' ];
		if ( ! empty( $args['class'] ) && is_string( $args['class'] ) ) {
			$extra = self::escape_classes( $args['class'] );
			if ( '' !== $extra ) {
				$modal_cls[] = $extra;
			}
		}
		$id_attr         = '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '';
		$labelled_attr   = '' !== $title_id ? ' aria-labelledby="' . esc_attr( $title_id ) . '"' : '';
		$title_id_attr   = '' !== $title_id ? ' id="' . esc_attr( $title_id ) . '"' : '';
		$sub_hidden_attr = '' === $subtitle ? ' hidden="hidden"' : '';

		return '<div' . $id_attr . ' class="' . esc_attr( implode( ' ', $modal_cls ) ) . '" role="dialog" aria-modal="true" aria-hidden="true"' . $labelled_attr . ' hidden="hidden">'
			. '<div class="neora-ui-modal__backdrop" data-neora-modal-close="1"></div>'
			. '<div class="' . esc_attr( $dialog_cls ) . '">'
			. '<div class="neora-ui-card neora-ui-card--elevated">'
			. '<header class="neora-ui-modal__header">'
			. '<div class="neora-ui-modal__heading">'
			. '<h3' . $title_id_attr . ' class="neora-ui-modal__title" data-neora-modal-title="1">' . esc_html( $title ) . '</h3>'
			. '<p class="neora-ui-modal__subtitle" data-neora-modal-subtitle="1"' . $sub_hidden_attr . '>' . esc_html( $subtitle ) . '</p>'
			. '</div>'
			. '<div class="neora-ui-modal__header-actions">'
			. '<span class="neora-ui-badge neora-ui-badge--neutral" data-neora-modal-status="1" hidden="hidden"></span>'
			. $header_actions
			. '<button type="button" class="neora-ui-btn neora-ui-btn--ghost neora-ui-modal__close" data-neora-modal-close="1" aria-label="' . esc_attr__( 'Close', 'neora-core' ) . '">&times;</button>'
			. '</div>'
			. '</header>'
			. '<div class="neora-ui-modal__body">' . $body . '</div>'
			. '</div>'
			. '</div>'
			. '</div>';
	}

	private static function escape_classes( string $classes ): string {
		$clean = [];
		foreach ( preg_split( '/\s+/', trim( $classes ) ) ?: [] as $cls ) {
			$sanitized = function_exists( 'sanitize_html_class' )
				? sanitize_html_class( $cls )
				: (string) ( preg_replace( '/[^A-Za-z0-9_-]/', '', $cls ) ?? '' );
			if ( '' !== $sanitized ) {
				$clean[] = $sanitized;
			}
		}

		return implode( ' ', $clean );
	}

	/**
	 * @param mixed $attrs
	 */
	private static function render_extra_attrs( mixed $attrs ): string {
		if ( ! is_array( $attrs ) || empty( $attrs ) ) {
			return '';
		}

		$out = '';
		foreach ( $attrs as $name => $val ) {
			if ( ! is_string( $name ) || ! is_scalar( $val ) ) {
				continue;
			}
			$safe_name = preg_replace( '/[^a-zA-Z0-9_\-:]/', '', $name );
			if ( '' === $safe_name || null === $safe_name ) {
				continue;
			}
			$out .= ' ' . $safe_name . '="' . esc_attr( (string) $val ) . '"';
		}

		return $out;
	}
}
