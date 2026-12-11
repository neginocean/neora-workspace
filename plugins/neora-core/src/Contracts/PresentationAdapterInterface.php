<?php
/**
 * Neora Core — Presentation Adapter Contract.
 *
 * Defines the versioned presentation contract implemented by WordPress themes
 * (such as Neora Theme) to take ownership of frontend markup and styling while
 * Core retains business logic, data, authentication, security, and REST APIs.
 *
 * @package NeoraStudio\NeoraCore\Contracts
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Contracts;

use NeoraStudio\NeoraCore\Contracts\ViewModels\AccountViewModel;
use NeoraStudio\NeoraCore\Contracts\ViewModels\AuthViewModel;

interface PresentationAdapterInterface {

	public const API_VERSION = '1.0';

	/**
	 * Return the adapter contract version implemented by this adapter (e.g. '1.0').
	 */
	public function get_api_version(): string;

	/**
	 * Return the unique theme/adapter slug (e.g. 'neora-theme').
	 */
	public function get_slug(): string;

	/**
	 * Determine whether this adapter handles presentation for the given surface.
	 *
	 * Standard surfaces include 'auth' and 'account'.
	 */
	public function supports( string $surface ): bool;

	/**
	 * Whether Core should still enqueue its legacy visual stylesheets.
	 *
	 * Custom themes typically return false to avoid Core CSS collisions.
	 */
	public function should_enqueue_core_styles(): bool;

	/**
	 * Whether Core should still enqueue its legacy UI behavior scripts.
	 *
	 * Even when false, Core registers and enqueues the headless neora-core-sdk.
	 */
	public function should_enqueue_core_scripts(): bool;

	/**
	 * Whether this adapter overrides WooCommerce's native My Account page.
	 *
	 * Must default to false so WooCommerce account presentation stays intact
	 * unless explicitly opted in.
	 */
	public function overrides_woocommerce_account(): bool;

	/**
	 * Render the authentication surface (card, modal, or signed-in state).
	 */
	public function render_auth( AuthViewModel $model ): string;

	/**
	 * Render the user account surface (guest fallback or authenticated dashboard).
	 */
	public function render_account( AccountViewModel $model ): string;
}
