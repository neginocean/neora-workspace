#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

echo "==> 1. Verifying Core & Theme Structure"
for required in \
  "plugins/neora-core/neora-core.php" \
  "plugins/neora-core/src/Modules/Auth/AuthModule.php" \
  "plugins/neora-core/src/Core/Migration/Migrations/M002AuthSecurityTables.php" \
  "plugins/neora-core/tests/Integration/Phase2AuthAndAccountTest.php" \
  "phpunit.theme.xml.dist" \
  "themes/neora-theme/style.css" \
  "themes/neora-theme/index.php" \
  "themes/neora-theme/header.php" \
  "themes/neora-theme/footer.php" \
  "themes/neora-theme/functions.php" \
  "themes/neora-theme/inc/Core/ThemeKernel.php" \
  "themes/neora-theme/inc/Assets/AssetManager.php" \
  "themes/neora-theme/inc/Templates/TemplateLocator.php" \
  "themes/neora-theme/inc/DesignSystem/DesignSystemEngine.php" \
  "themes/neora-theme/inc/Components/ComponentContract.php" \
  "themes/neora-theme/inc/Components/ComponentRegistry.php" \
  "themes/neora-theme/src/components/modal.js" \
  "themes/neora-theme/inc/Composition/PageComposer.php" \
  "themes/neora-theme/inc/Composition/ShortcodeRegistry.php" \
  "themes/neora-theme/page.php" \
  "themes/neora-theme/page-templates/template-landing.php" \
  "themes/neora-theme/inc/Integration/CorePresentationAdapter.php" \
  "themes/neora-theme/inc/Integration/CoreSurfaceRenderer.php" \
  "themes/neora-theme/src/components/core-auth.js" \
  "themes/neora-theme/design-system/tokens.default.json" \
  "themes/neora-theme/src/styles/layers/tokens.css" \
  "themes/neora-child-starter/design-system/tokens.json" \
  "themes/neora-child-starter/style.css" \
  "themes/neora-child-starter/functions.php" \
  "themes/neora-child-starter/components/child/cta-banner.php" \
  "themes/neora-child-starter/page-templates/template-client-showcase.php" \
  "plugins/neora-client-example/neora-client-example.php" \
  "themes/neora-studio/style.css" \
  "themes/neora-studio/functions.php" \
  "themes/neora-studio/design-system/tokens.json" \
  "themes/neora-studio/front-page.php"
do
  if [ ! -f "$required" ]; then
    echo "ERROR: Missing required file: $required" >&2
    exit 1
  fi
done

echo "==> 2. Frontend Linting (Stylelint + ESLint)"
npm run lint

echo "==> 3. Frontend JS Tests"
npm run test:js

echo "==> 4. Vite Production Build (Parent + Child Starter)"
npm run build
test -f "themes/neora-theme/dist/.vite/manifest.json"
test -f "themes/neora-child-starter/dist/.vite/manifest.json"
test -f "themes/neora-studio/dist/.vite/manifest.json"

if command -v composer >/dev/null 2>&1 && command -v php >/dev/null 2>&1; then
  if [ -d "plugins/neora-core/vendor" ]; then
    echo "==> 5. PHPUnit Suite (Neora Core + Neora Theme)"
    composer test
  else
    echo "SKIP: plugins/neora-core/vendor missing. Run 'composer install:core' first."
  fi

  if [ -x "vendor/bin/phpcs" ] || command -v phpcs >/dev/null 2>&1; then
    echo "==> 6. PHPCS (WordPress Coding Standards: Core + Parent + Child)"
    composer phpcs
  else
    echo "SKIP: phpcs binary missing. Run 'composer install' at workspace root first."
  fi
else
  echo "SKIP: php/composer not available in current shell."
fi

echo "==> Verification complete."
