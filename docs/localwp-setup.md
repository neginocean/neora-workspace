# LocalWP & Client Starter Workflow (Phase 7)

## 1. Install Dependencies & Build Themes

```bash
composer install:all
npm install
npm run build
```

## 2. Link Into LocalWP `wp-content`

On Windows (PowerShell/CMD with Developer Mode or Admin):

```cmd
mklink /J "<LOCALWP_SITE>\app\public\wp-content\plugins\neora-core" "C:\Neora-Workspace\plugins\neora-core"
mklink /J "<LOCALWP_SITE>\app\public\wp-content\plugins\neora-client-example" "C:\Neora-Workspace\plugins\neora-client-example"
mklink /J "<LOCALWP_SITE>\app\public\wp-content\themes\neora-theme" "C:\Neora-Workspace\themes\neora-theme"
mklink /J "<LOCALWP_SITE>\app\public\wp-content\themes\neora-child-starter" "C:\Neora-Workspace\themes\neora-child-starter"
```

## 3. Activate & Verify

1. Activate **Neora Core** (and optionally **Neora Client Example Extension**).
2. Activate **Neora Child Starter** under Appearance -> Themes.
3. Create a Page using **Neora Client Showcase** template or `[neora_auth_panel]` / `[neora_user_panel]` / `[neora_hero]`.
4. For Vite HMR in local development, run `npm run dev` and add `define( 'NEORA_VITE_DEV', true );` in `wp-config.php`.
