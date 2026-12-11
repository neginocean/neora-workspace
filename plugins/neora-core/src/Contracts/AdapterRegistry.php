<?php
/**
 * Neora Core — Presentation Adapter Registry.
 *
 * Discovers, validates API compatibility, and stores the active theme's
 * PresentationAdapterInterface while preserving standalone Core fallback.
 *
 * @package NeoraStudio\NeoraCore\Contracts
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Contracts;

final class AdapterRegistry {

	public const MIN_SUPPORTED_MAJOR = 1;
	public const MAX_SUPPORTED_MAJOR = 1;

	private static ?self $fallback_instance = null;

	private ?PresentationAdapterInterface $active_adapter = null;
	private bool $discovered                              = false;

	/**
	 * Return a shared fallback instance when Bootstrap::app() is not booted.
	 */
	public static function fallback_instance(): self {
		if ( null === self::$fallback_instance ) {
			self::$fallback_instance = new self();
		}
		return self::$fallback_instance;
	}

	/**
	 * Reset the unbooted fallback instance (primarily for isolated tests).
	 */
	public static function reset_fallback(): void {
		if ( null !== self::$fallback_instance ) {
			self::$fallback_instance->reset();
			self::$fallback_instance = null;
		}
	}

	/**
	 * Register a theme presentation adapter after validating contract compatibility.
	 */
	public function register( PresentationAdapterInterface $adapter ): bool {
		$slug = trim( $adapter->get_slug() );
		if ( '' === $slug ) {
			if ( function_exists( 'do_action' ) ) {
				do_action( 'neora_core_adapter_rejected', $adapter, 'empty_slug' );
			}
			return false;
		}

		$version = trim( $adapter->get_api_version() );
		if ( ! self::is_compatible_version( $version ) ) {
			if ( function_exists( 'do_action' ) ) {
				do_action( 'neora_core_adapter_rejected', $adapter, 'incompatible_api_version' );
			}
			return false;
		}

		$this->active_adapter = $adapter;
		$this->discovered     = true;

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_core_adapter_registered', $adapter );
		}

		return true;
	}

	/**
	 * Discover an adapter via WordPress hooks on after_setup_theme.
	 */
	public function discover(): ?PresentationAdapterInterface {
		$this->discovered = true;

		if ( function_exists( 'do_action' ) ) {
			do_action( 'neora_core_register_presentation_adapter', $this );
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'neora_core_presentation_adapter', $this->active_adapter, $this );
			if ( $filtered instanceof PresentationAdapterInterface && $filtered !== $this->active_adapter ) {
				$this->register( $filtered );
			}
		}

		return $this->active_adapter;
	}

	/**
	 * Return the validated active presentation adapter, or null for Core fallback.
	 */
	public function get(): ?PresentationAdapterInterface {
		if ( null === $this->active_adapter && ! $this->discovered && function_exists( 'did_action' ) && did_action( 'after_setup_theme' ) > 0 ) {
			$this->discover();
		}
		return $this->active_adapter;
	}

	/**
	 * Check whether a compatible adapter is active (optionally for a given surface).
	 */
	public function has_active( ?string $surface = null ): bool {
		$adapter = $this->get();
		if ( null === $adapter ) {
			return false;
		}
		if ( null !== $surface && '' !== $surface ) {
			return $adapter->supports( $surface );
		}
		return true;
	}

	/**
	 * Whether Core should enqueue its legacy visual stylesheets.
	 */
	public function should_enqueue_core_styles(): bool {
		$adapter = $this->get();
		if ( null === $adapter ) {
			return true;
		}
		return $adapter->should_enqueue_core_styles();
	}

	/**
	 * Whether Core should enqueue its legacy frontend UI scripts.
	 */
	public function should_enqueue_core_scripts(): bool {
		$adapter = $this->get();
		if ( null === $adapter ) {
			return true;
		}
		return $adapter->should_enqueue_core_scripts();
	}

	/**
	 * Whether an active adapter explicitly requests overriding WooCommerce My Account.
	 */
	public function overrides_woocommerce_account(): bool {
		$adapter = $this->get();
		if ( null === $adapter ) {
			return false;
		}
		return $adapter->overrides_woocommerce_account();
	}

	/**
	 * Clear registered adapter and discovery state (primarily for isolated tests).
	 */
	public function reset(): void {
		$this->active_adapter = null;
		$this->discovered     = false;
	}

	/**
	 * Validate major.minor API compatibility against supported Core range.
	 */
	public static function is_compatible_version( string $version ): bool {
		if ( 1 !== preg_match( '/^(\d+)(?:\.(\d+))?(?:\.(\d+))?$/', trim( $version ), $matches ) ) {
			return false;
		}
		$major = (int) $matches[1];
		return $major >= self::MIN_SUPPORTED_MAJOR && $major <= self::MAX_SUPPORTED_MAJOR;
	}
}
