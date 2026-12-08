<?php
/**
 * Neora Core — Modular Admin Settings Tab Contract.
 *
 * @package NeoraStudio\NeoraCore\Admin\Settings
 */

declare(strict_types=1);

namespace NeoraStudio\NeoraCore\Admin\Settings;

interface SettingsTabInterface {

	/**
	 * Unique URL query tab slug (e.g. 'general', 'regional', 'sms').
	 */
	public function get_slug(): string;

	/**
	 * Localized tab button label.
	 */
	public function get_title(): string;

	/**
	 * Short localized summary shown on tab metadata or dashboards.
	 */
	public function get_description(): string;

	/**
	 * Register WordPress setting groups, sections, and fields on admin_init.
	 */
	public function register(): void;

	/**
	 * Render the tab panel body inside the settings shell.
	 */
	public function render( string $active_tab ): void;
}
