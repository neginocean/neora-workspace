<?php
/**
 * Neora Core — Account Panel View Model.
 *
 * Immutable typed payload passed to PresentationAdapterInterface::render_account()
 * containing user identity, navigation tabs, active tab structured data, and config.
 *
 * @package NeoraStudio\NeoraCore\Contracts\ViewModels
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Contracts\ViewModels;

final class AccountViewModel {

	public string $surface;
	public bool $logged_in;
	public bool $visible;
	public string $guest_mode;
	public ?AuthViewModel $auth_model;
	public string $theme;
	public string $default_theme;
	public string $resolved_theme;
	public string $direction;
	public bool $is_rtl;
	public int $user_id;

	/**
	 * @var array<string, mixed>
	 */
	public array $profile;

	/**
	 * @var array<string, mixed>
	 */
	public array $settings;

	/**
	 * @var array{name: string, monogram: string, logo_url: string}
	 */
	public array $brand;

	public string $base_url;
	public string $logout_url;

	/**
	 * @var array<string, array<string, mixed>>
	 */
	public array $tabs;

	public string $active_tab;

	/**
	 * @var array<string, mixed>
	 */
	public array $active_tab_meta;

	public string $tab_title;
	public string $tab_subtitle;

	/**
	 * @var array<string, mixed>
	 */
	public array $tab_data;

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
		$this->surface         = (string) ( $data['surface'] ?? 'account' );
		$this->logged_in       = (bool) ( $data['logged_in'] ?? false );
		$this->visible         = (bool) ( $data['visible'] ?? true );
		$this->guest_mode      = (string) ( $data['guest_mode'] ?? 'none' );
		$this->auth_model      = ( $data['auth_model'] ?? null ) instanceof AuthViewModel ? $data['auth_model'] : null;
		$this->theme           = (string) ( $data['theme'] ?? '' );
		$this->default_theme   = (string) ( $data['default_theme'] ?? 'light' );
		$this->resolved_theme  = (string) ( $data['resolved_theme'] ?? $this->default_theme );
		$this->direction       = (string) ( $data['direction'] ?? 'ltr' );
		$this->is_rtl          = (bool) ( $data['is_rtl'] ?? false );
		$this->user_id         = (int) ( $data['user_id'] ?? 0 );
		$this->profile         = is_array( $data['profile'] ?? null ) ? $data['profile'] : [];
		$this->settings        = is_array( $data['settings'] ?? null ) ? $data['settings'] : [];
		$brand                 = is_array( $data['brand'] ?? null ) ? $data['brand'] : [];
		$this->brand           = [
			'name'     => (string) ( $brand['name'] ?? '' ),
			'monogram' => (string) ( $brand['monogram'] ?? 'N' ),
			'logo_url' => (string) ( $brand['logo_url'] ?? '' ),
		];
		$this->base_url        = (string) ( $data['base_url'] ?? '' );
		$this->logout_url      = (string) ( $data['logout_url'] ?? '' );
		$this->tabs            = is_array( $data['tabs'] ?? null ) ? $data['tabs'] : [];
		$this->active_tab      = (string) ( $data['active_tab'] ?? 'dashboard' );
		$this->active_tab_meta = is_array( $data['active_tab_meta'] ?? null ) ? $data['active_tab_meta'] : [];
		$this->tab_title       = (string) ( $data['tab_title'] ?? '' );
		$this->tab_subtitle    = (string) ( $data['tab_subtitle'] ?? '' );
		$this->tab_data        = is_array( $data['tab_data'] ?? null ) ? $data['tab_data'] : [];
		$this->config          = is_array( $data['config'] ?? null ) ? $data['config'] : [];
		$this->args            = is_array( $data['args'] ?? null ) ? $data['args'] : [];
	}

	/**
	 * Construct an immutable AccountViewModel from raw data.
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
			'logged_in'       => $this->logged_in,
			'visible'         => $this->visible,
			'guest_mode'      => $this->guest_mode,
			'auth_model'      => $this->auth_model ? $this->auth_model->to_array() : null,
			'theme'           => $this->theme,
			'default_theme'   => $this->default_theme,
			'resolved_theme'  => $this->resolved_theme,
			'direction'       => $this->direction,
			'is_rtl'          => $this->is_rtl,
			'user_id'         => $this->user_id,
			'profile'         => $this->profile,
			'settings'        => $this->settings,
			'brand'           => $this->brand,
			'base_url'        => $this->base_url,
			'logout_url'      => $this->logout_url,
			'tabs'            => $this->tabs,
			'active_tab'      => $this->active_tab,
			'active_tab_meta' => $this->active_tab_meta,
			'tab_title'       => $this->tab_title,
			'tab_subtitle'    => $this->tab_subtitle,
			'tab_data'        => $this->tab_data,
			'config'          => $this->config,
			'args'            => $this->args,
		];
	}
}
