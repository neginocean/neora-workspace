import { build } from 'vite';
import { createThemeViteConfig } from '../vite.config.mjs';

const targets = ['neora-theme', 'neora-child-starter', 'neora-studio'];

for (const theme of targets) {
  console.log(`[Neora Vite] Building ${theme}...`);
  await build({
    configFile: false,
    ...createThemeViteConfig(theme),
  });
}
