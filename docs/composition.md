# Neora Hybrid Page Composition (Phase 5)

All composition surfaces share the same `ComponentRegistry` + `TemplateLocator` pipeline:

1. **WordPress Pages & Templates**: `page.php`, `single.php`, `archive.php`, `template-landing.php`, and `template-canvas.php`.
2. **Declarative Sections**: `neora_theme_render_sections( $sections, $context, true )` with `neora_theme_compose_sections` filter for child-theme or client-plugin overrides.
3. **Allowlisted Shortcodes**: `[neora_component slug="..." ...]`, `[neora_hero]`, `[neora_button]`, `[neora_badge]`, `[neora_card]`, `[neora_modal]`, `[neora_tabs]` + `[neora_tab]`, and `[neora_container]`.
