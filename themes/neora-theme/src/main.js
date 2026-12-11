/**
 * Neora Theme — Modular Frontend Entry (Phase 2).
 */

import { initNavigation } from './modules/navigation.js';
import { initThemeMode } from './modules/theme.js';

export const NEORA_THEME_VERSION = '0.1.0';

function resolveMotionPreference(root) {
	const view = (root && root.defaultView) || (typeof window !== 'undefined' ? window : null);
	if (!view || typeof view.matchMedia !== 'function') {
		return 'normal';
	}
	return view.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'reduced' : 'normal';
}

export function bootNeoraTheme(root = document) {
	if (!root || !root.documentElement) {
		return false;
	}

	root.documentElement.setAttribute('data-neora-theme-ready', '1');
	root.documentElement.setAttribute('data-neora-motion', resolveMotionPreference(root));
	initNavigation(root);
	const themeController = initThemeMode(root);
	if (typeof globalThis !== 'undefined' && themeController) {
		globalThis.NeoraTheme = {
			...(globalThis.NeoraTheme || {}),
			theme: themeController,
		};
	}

	return true;
}

if (typeof document !== 'undefined') {
	bootNeoraTheme(document);
}
