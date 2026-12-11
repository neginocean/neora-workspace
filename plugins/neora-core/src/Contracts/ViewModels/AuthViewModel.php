<?php
/**
 * Neora Core — Authentication View Model.
 *
 * Immutable typed payload passed to PresentationAdapterInterface::render_auth()
 * containing sanitized configuration, branding, methods, tokens, and user data.
 *
 * @package NeoraStudio\NeoraCore\Contracts\ViewModels
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Contracts\ViewModels;

final class AuthViewModel {

	public string $surface;
	public string $mode;
	public string $modal_id;
	public string $theme;
	public string $resolved_theme;
	public string $direction;
	public bool $is_rtl;
	public bool $logged_in;
	public bool $visible;
	public string $title;
	public string $subtitle;
	public string $trigger_label;
	public string $trigger_variant;
	public string $redirect_url;

	/**
	 * @var array{name: string, monogram: string, logo_url: string}
	 */
	public array $brand;

	/**
	 * @var array{id: int, display_name: string, mobile: string, account_url: string, logout_url: string}
	 */
	public array $user;

	/**
	 * @var array{
	 *     mobile_otp: bool,
	 *     email_auth: bool,
	 *     password_login: bool,
	 *     passkeys: bool,
	 *     google: bool,
	 *     google_mode: string,
	 *     google_label: string
	 * }
	 */
	public array $methods;

	/**
	 * @var array{default_country: string, calling_codes: array<string, string>}
	 */
	public array $phone;

	/**
	 * @var array{magic: string, stepup: string, error_slug: string}
	 */
	public array $tokens;

	/**
	 * @var array<string, mixed>
	 */
	public array $config;

	/**
	 * @var array<string, mixed>
	 */
	public array $args;

	/**
	 * @param array<string, mixed> $data View model attributes.
	 */
	private function __construct( array $data ) {
		$this->surface         = (string) ( $data['surface'] ?? 'auth' );
		$this->mode            = (string) ( $data['mode'] ?? 'card' );
		$this->modal_id        = (string) ( $data['modal_id'] ?? 'neora-auth-modal' );
		$this->theme           = (string) ( $data['theme'] ?? '' );
		$this->resolved_theme  = (string) ( $data['resolved_theme'] ?? 'light' );
		$this->direction       = (string) ( $data['direction'] ?? 'ltr' );
		$this->is_rtl          = (bool) ( $data['is_rtl'] ?? false );
		$this->logged_in       = (bool) ( $data['logged_in'] ?? false );
		$this->visible         = (bool) ( $data['visible'] ?? true );
		$this->title           = (string) ( $data['title'] ?? '' );
		$this->subtitle        = (string) ( $data['subtitle'] ?? '' );
		$this->trigger_label   = (string) ( $data['trigger_label'] ?? '' );
		$this->trigger_variant = (string) ( $data['trigger_variant'] ?? 'primary' );
		$this->redirect_url    = (string) ( $data['redirect_url'] ?? '' );
		$brand                 = is_array( $data['brand'] ?? null ) ? $data['brand'] : [];
		$this->brand           = [
			'name'     => (string) ( $brand['name'] ?? '' ),
			'monogram' => (string) ( $brand['monogram'] ?? 'N' ),
			'logo_url' => (string) ( $brand['logo_url'] ?? '' ),
		];
		$user                  = is_array( $data['user'] ?? null ) ? $data['user'] : [];
		$this->user            = [
			'id'           => (int) ( $user['id'] ?? 0 ),
			'display_name' => (string) ( $user['display_name'] ?? '' ),
			'mobile'       => (string) ( $user['mobile'] ?? '' ),
			'account_url'  => (string) ( $user['account_url'] ?? '' ),
			'logout_url'   => (string) ( $user['logout_url'] ?? '' ),
		];
		$methods               = is_array( $data['methods'] ?? null ) ? $data['methods'] : [];
		$this->methods         = [
			'mobile_otp'     => (bool) ( $methods['mobile_otp'] ?? false ),
			'email_auth'     => (bool) ( $methods['email_auth'] ?? false ),
			'password_login' => (bool) ( $methods['password_login'] ?? false ),
			'passkeys'       => (bool) ( $methods['passkeys'] ?? false ),
			'google'         => (bool) ( $methods['google'] ?? false ),
			'google_mode'    => (string) ( $methods['google_mode'] ?? 'gis_popup' ),
			'google_label'   => (string) ( $methods['google_label'] ?? '' ),
		];
		$phone                 = is_array( $data['phone'] ?? null ) ? $data['phone'] : [];
		$this->phone           = [
			'default_country' => (string) ( $phone['default_country'] ?? 'IR' ),
			'calling_codes'   => is_array( $phone['calling_codes'] ?? null ) ? $phone['calling_codes'] : [],
		];
		$tokens                = is_array( $data['tokens'] ?? null ) ? $data['tokens'] : [];
		$this->tokens          = [
			'magic'      => (string) ( $tokens['magic'] ?? '' ),
			'stepup'     => (string) ( $tokens['stepup'] ?? '' ),
			'error_slug' => (string) ( $tokens['error_slug'] ?? '' ),
		];
		$this->config          = is_array( $data['config'] ?? null ) ? $data['config'] : [];
		$this->args            = is_array( $data['args'] ?? null ) ? $data['args'] : [];
	}

	/**
	 * Construct an immutable AuthViewModel from raw data.
	 *
	 * @param array<string, mixed> $data View model attributes.
	 */
	public static function from_array( array $data ): self {
		return new self( $data );
	}

	/**
	 * Export the view model as an associative array for theme templates.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return [
			'surface'         => $this->surface,
			'mode'            => $this->mode,
			'modal_id'        => $this->modal_id,
			'theme'           => $this->theme,
			'resolved_theme'  => $this->resolved_theme,
			'direction'       => $this->direction,
			'is_rtl'          => $this->is_rtl,
			'logged_in'       => $this->logged_in,
			'visible'         => $this->visible,
			'title'           => $this->title,
			'subtitle'        => $this->subtitle,
			'trigger_label'   => $this->trigger_label,
			'trigger_variant' => $this->trigger_variant,
			'redirect_url'    => $this->redirect_url,
			'brand'           => $this->brand,
			'user'            => $this->user,
			'methods'         => $this->methods,
			'phone'           => $this->phone,
			'tokens'          => $this->tokens,
			'config'          => $this->config,
			'args'            => $this->args,
		];
	}
}
