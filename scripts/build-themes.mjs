import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { build } from 'vite';
import { createThemeViteConfig } from '../vite.config.mjs';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const targets = ['neora-theme', 'neora-child-starter', 'neora-studio'].filter((theme) =>
  fs.existsSync(path.resolve(__dirname, '../themes', theme, 'src/main.js'))
);

for (const theme of targets) {
  console.log(`[Neora Vite] Building ${theme}...`);
  await build({
    configFile: false,
    ...createThemeViteConfig(theme),
  });
}
