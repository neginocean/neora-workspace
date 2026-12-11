import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

const ALLOWED_THEMES = ['neora-theme', 'neora-child-starter', 'neora-studio'];

export function createThemeViteConfig(targetTheme = process.env.NEORA_THEME || 'neora-theme') {
  if (!ALLOWED_THEMES.includes(targetTheme)) {
    throw new Error(`[Neora Vite] Unsupported theme target "${targetTheme}". Allowed: ${ALLOWED_THEMES.join(', ')}`);
  }

  const themeRoot = path.resolve(__dirname, 'themes', targetTheme);
  const entries = {
    main: path.resolve(themeRoot, 'src/main.js'),
    styles: path.resolve(themeRoot, 'src/styles/main.css'),
  };

  for (const [key, filePath] of Object.entries(entries)) {
    if (!fs.existsSync(filePath)) {
      throw new Error(`[Neora Vite] Missing required entry "${key}" for "${targetTheme}": ${filePath}`);
    }
  }

  const conditionalDir = path.resolve(themeRoot, 'src/components');
  if (fs.existsSync(conditionalDir) && fs.statSync(conditionalDir).isDirectory()) {
    for (const fileName of fs.readdirSync(conditionalDir).sort()) {
      const ext = path.extname(fileName).toLowerCase();
      if (ext !== '.js' && ext !== '.css') {
        continue;
      }
      const base = path.basename(fileName, ext);
      const key = `component-${base}${ext === '.css' ? '-css' : ''}`;
      entries[key] = path.resolve(conditionalDir, fileName);
    }
  }

  return {
    root: themeRoot,
    base: './',
    build: {
      outDir: path.resolve(themeRoot, 'dist'),
      emptyOutDir: true,
      manifest: '.vite/manifest.json',
      sourcemap: false,
      cssCodeSplit: true,
      rollupOptions: {
        input: entries,
        output: {
          entryFileNames: 'js/[name]-[hash].js',
          chunkFileNames: 'js/chunks/[name]-[hash].js',
          assetFileNames: (assetInfo) => {
            const ext = path.extname(assetInfo.name || '').toLowerCase();
            if (ext === '.css') {
              return 'css/[name]-[hash][extname]';
            }
            return 'assets/[name]-[hash][extname]';
          },
        },
      },
    },
    server: {
      host: '127.0.0.1',
      port: targetTheme === 'neora-studio' ? 5175 : (targetTheme === 'neora-child-starter' ? 5174 : 5173),
      strictPort: true,
      cors: true,
    },
  };
}

export default defineConfig(() => createThemeViteConfig());
