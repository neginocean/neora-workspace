/**
 * Neora Theme — Accessible Light/Dark Theme Controller.
 *
 * Manages persisted user theme preference, OS color-scheme sync when set to auto,
 * header toggle controls, and Neora Core surface/account preference synchronization.
 */

const VALID_MODES = new Set(['auto', 'light', 'dark']);
const DEFAULT_STORAGE_KEY = 'neora-theme-preference';

function resolveSystemDark(root) {
	const view = (root && root.defaultView) || (typeof window !== 'undefined' ? window : null);
	if (!view || typeof view.matchMedia !== 'function') {
		return false;
	}
	return Boolean(view.matchMedia('(prefers-color-scheme: dark)').matches);
}

function getStorage(root) {
	const view = (root && root.defaultView) || (typeof window !== 'undefined' ? window : null);
	try {
		return view && view.localStorage ? view.localStorage : null;
	} catch {
		return null;
	}
}

export function resolveEffectiveTheme(mode, root = typeof document !== 'undefined' ? document : null) {
	if (mode === 'dark') return 'dark';
	if (mode === 'light') return 'light';
	return resolveSystemDark(root) ? 'dark' : 'light';
}

export function initThemeMode(root = document, options = {}) {
	if (!root || !root.documentElement) {
		return null;
	}

	const globalConfig = (typeof globalThis !== 'undefined' && globalThis.NeoraThemeConfig && globalThis.NeoraThemeConfig.theme) || {};
	const storageKey = options.storageKey || globalConfig.storageKey || DEFAULT_STORAGE_KEY;
	const initialMode = VALID_MODES.has(options.initialMode)
		? options.initialMode
		: (VALID_MODES.has(globalConfig.initialMode) ? globalConfig.initialMode : 'auto');
	const labels = {
		switchToDark: 'Switch to dark mode',
		switchToLight: 'Switch to light mode',
		darkLabel: 'Dark',
		lightLabel: 'Light',
		...(globalConfig.labels || {}),
		...(options.labels || {}),
	};

	const storage = options.storage || getStorage(root);
	const view = (root && root.defaultView) || (typeof window !== 'undefined' ? window : null);

	let currentMode = initialMode;
	if (storage && typeof storage.getItem === 'function') {
		try {
			const saved = storage.getItem(storageKey);
			if (VALID_MODES.has(saved)) {
				currentMode = saved;
			}
		} catch {
			// Ignore storage restrictions.
		}
	}

	const toggles = typeof root.querySelectorAll === 'function'
		? Array.from(root.querySelectorAll('[data-neora-theme-toggle]'))
		: [];

	const syncCoreSurfaces = (effective) => {
		if (typeof root.querySelectorAll !== 'function') return;
		const surfaces = root.querySelectorAll('[data-neora-surface][data-neora-theme], [data-neora-promoted-modal="1"], [data-neora-promoted-drawer="1"]');
		for (const el of surfaces) {
			if (el.getAttribute('data-neora-theme') !== effective) {
				el.setAttribute('data-neora-theme', effective);
			}
		}
	};

	const syncToggleControls = (effective, mode) => {
		const isDark = effective === 'dark';
		for (const btn of toggles) {
			btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
			btn.setAttribute('data-neora-theme-state', effective);
			btn.setAttribute('data-neora-theme-mode', mode);
			btn.setAttribute('aria-label', isDark ? labels.switchToLight : labels.switchToDark);
			const textTarget = typeof btn.querySelector === 'function'
				? btn.querySelector('[data-neora-theme-label]')
				: null;
			if (textTarget) {
				textTarget.textContent = isDark ? labels.lightLabel : labels.darkLabel;
			}
		}
	};

	const apply = (mode) => {
		currentMode = VALID_MODES.has(mode) ? mode : 'auto';
		const effective = resolveEffectiveTheme(currentMode, root);
		root.documentElement.setAttribute('data-neora-theme', effective);
		root.documentElement.setAttribute('data-neora-theme-mode', currentMode);
		if (root.documentElement.style) {
			root.documentElement.style.colorScheme = effective;
		}
		syncCoreSurfaces(effective);
		syncToggleControls(effective, currentMode);
		return effective;
	};

	const persistRemote = (mode) => {
		const settingsUrl = options.accountSettingsUrl || globalConfig.accountSettingsUrl || '';
		const nonce = options.restNonce || globalConfig.restNonce || '';
		const fetcher = options.fetchImpl || (typeof fetch === 'function' ? fetch : null);
		if (!settingsUrl || !nonce || !fetcher) return;

		try {
			const payload = { theme: mode };
			fetcher(settingsUrl, {
				method: 'POST',
				credentials: 'same-origin',
				keepalive: true,
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': nonce,
				},
				body: JSON.stringify(payload),
			}).catch(() => {});
		} catch {
			// Ignore background sync failures.
		}
	};

	const setMode = (nextMode, { persist = true, syncRemote = false } = {}) => {
		const normalized = VALID_MODES.has(nextMode) ? nextMode : 'auto';
		if (persist && storage && typeof storage.setItem === 'function') {
			try {
				storage.setItem(storageKey, normalized);
			} catch {
				// Ignore storage errors.
			}
		}
		const effective = apply(normalized);
		if (syncRemote) {
			persistRemote(normalized);
		}
		if (typeof root.dispatchEvent === 'function' && typeof CustomEvent === 'function') {
			root.dispatchEvent(new CustomEvent('neora:theme-changed', {
				detail: { mode: normalized, theme: effective },
			}));
		}
		return effective;
	};

	const toggle = () => {
		const currentEffective = resolveEffectiveTheme(currentMode, root);
		const nextMode = currentEffective === 'dark' ? 'light' : 'dark';
		return setMode(nextMode, { persist: true, syncRemote: true });
	};

	const cleanups = [];
	for (const btn of toggles) {
		if (typeof btn.getAttribute === 'function' && btn.getAttribute('data-neora-theme-bound') === '1') {
			continue;
		}
		btn.setAttribute('data-neora-theme-bound', '1');
		const onClick = () => {
			toggle();
		};
		btn.addEventListener?.('click', onClick);
		cleanups.push(() => {
			btn.removeAttribute?.('data-neora-theme-bound');
			btn.removeEventListener?.('click', onClick);
		});
	}

	let mediaQuery = null;
	const onMediaChange = () => {
		if (currentMode === 'auto') {
			apply('auto');
		}
	};
	if (view && typeof view.matchMedia === 'function') {
		mediaQuery = view.matchMedia('(prefers-color-scheme: dark)');
		if (mediaQuery && typeof mediaQuery.addEventListener === 'function') {
			mediaQuery.addEventListener('change', onMediaChange);
			cleanups.push(() => mediaQuery.removeEventListener('change', onMediaChange));
		}
	}

	let observer = null;
	if (typeof MutationObserver === 'function' && typeof root.querySelector === 'function') {
		const accountWrap = root.querySelector('[data-neora-surface="account"][data-neora-theme]');
		if (accountWrap) {
			observer = new MutationObserver(() => {
				const panelTheme = accountWrap.getAttribute('data-neora-theme');
				if (panelTheme === 'light' || panelTheme === 'dark') {
					const activeTheme = root.documentElement.getAttribute('data-neora-theme');
					if (panelTheme !== activeTheme) {
						setMode(panelTheme, { persist: true, syncRemote: false });
					}
				}
			});
			observer.observe(accountWrap, { attributes: true, attributeFilter: ['data-neora-theme'] });
			cleanups.push(() => observer.disconnect());
		}
	}

	apply(currentMode);

	return {
		getMode: () => currentMode,
		getTheme: () => resolveEffectiveTheme(currentMode, root),
		setMode,
		toggle,
		destroy: () => {
			for (const cleanup of cleanups) {
				cleanup();
			}
		},
	};
}
