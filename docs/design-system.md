# Neora Custom Design System Engine (Phase 3)

Neora Theme provides a client-independent **Design System Engine** (`NeoraTheme\DesignSystem\DesignSystemEngine`) rather than a hardcoded visual theme.

## Token Hierarchy

1. **Primitive (`primitive`)**: Raw palette scales, font families, type ramp, spacing scale, radii, shadows, z-index, and motion primitives.
2. **Semantic (`semantic`)**: Intent-driven mappings (`color-surface`, `color-text`, `color-primary`, `focus-ring-color`, `container-max`, `gutter`).
3. **Component (`component`)**: Component-scoped tokens (`header-bg`, `footer-bg`, `card-radius`, `button-bg`, `input-border`).
4. **Responsive (`responsive` + `breakpoints`)**: Viewport overrides compiled into `@media (width >= <breakpoint>) { :root { ... } }`.
5. **Direction (`directions.ltr` / `directions.rtl`)**: Direction-scoped custom properties compiled into `:root[dir="rtl"]` and `:root[dir="ltr"]`.

## Client Customization (Without Editing `neora-theme`)

Clients override visual identity using any combination of:

1. **Child JSON Manifest**: Place `design-system/tokens.json` in the active child theme.
2. **Programmatic PHP Registration**: Call `neora_theme_register_tokens( $tokens, $priority )` during `after_setup_theme` or `wp_enqueue_scripts` (priority `< 20`).
3. **WordPress Filter**: Hook `neora_theme_design_tokens` to dynamically adapt tokens per locale, post type, or user context.

## Security & Compilation

- Keys normalize strictly to `--neora-[a-z0-9-]+`.
- `{tier.token}` references compile into `var(--neora-token)`.
- Values reject CSS injection vectors (`;`, `{`, `}`, `</style>`, `expression()`, `javascript:`).
- Compiled CSS is scoped inside `@layer neora.tokens` and attached inline via `AssetManager`.
