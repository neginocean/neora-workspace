# Neora Component Infrastructure (Phase 4)

The Component Registry (`NeoraTheme\Components\ComponentRegistry`) unifies reusable UI rendering across templates, shortcodes, and client extensions.

## Built-In Components

- **Primitives**: `primitives/button`, `primitives/badge`, `primitives/heading`
- **UI**: `ui/card`, `ui/modal` *(conditional `src/components/modal.js`)*, `ui/tabs` *(conditional `src/components/tabs.js`)*
- **Sections**: `sections/hero`, `sections/feature-grid`
- **Layouts**: `layouts/container`, `layouts/grid`

## Child Theme & Plugin Extensibility

- **Override Markup**: Create `themes/<child>/components/<slug>.php` — `TemplateLocator` resolves child overrides before parent templates or callbacks.
- **Custom Components**: Implement `ComponentContract` or register a config array via `neora_theme_register_component( $slug, $definition )` or the `neora_theme_register_components` hook.
- **Conditional Assets**: Scripts/styles declared under `assets` are queued on `AssetManager` **only when** the component renders.
