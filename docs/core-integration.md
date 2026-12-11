# Neora Core Integration & WooCommerce Boundary (Phase 6)

- `NeoraTheme\Integration\CorePresentationAdapter` implements Core's `PresentationAdapterInterface` (`v1.0`) lazily on `neora_core_register_presentation_adapter`.
- `NeoraTheme\Core\ThemeKernel` runs with zero fatal dependencies when `Neora Core` is deactivated.
- By default, `supports()` returns `false` and `should_enqueue_core_styles()` / `should_enqueue_core_scripts()` return `true` so Neora Core renders its full-featured Authentication (`[neora_auth]`, `[neora_auth_panel]`) and 9-tab User Panel (`[neora_account]`, `[neora_user_panel]`) across `neora-theme` and all child themes.
- Child themes or extensions wanting bespoke theme PHP templates can opt in via `add_filter( 'neora_theme_use_theme_core_templates', '__return_true' )` and override `components/core/auth.php`, `components/core/account.php`, and `components/core/account-tab.php`.
- WooCommerce My Account presentation stays untouched (`overrides_woocommerce_account() === false`) unless explicitly filtered via `neora_theme_override_woocommerce_account`.
