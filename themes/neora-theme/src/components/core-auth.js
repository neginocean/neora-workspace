/**
 * Neora Theme — Core Auth & Account Frontend Bridge.
 *
 * Connects opt-in Theme-rendered auth surfaces via stable `data-neora-*`
 * hooks to `window.NeoraCoreSDK` without Core CSS or unescaped HTML injection.
 */

export function setAuthStatus(statusEl, message, isError = false) {
	if (!statusEl) {
		return;
	}
	statusEl.textContent = String(message || '');
	statusEl.setAttribute('data-neora-status-type', isError ? 'error' : 'info');
	if (!message) {
		statusEl.setAttribute('hidden', '');
	} else if (typeof statusEl.removeAttribute === 'function') {
		statusEl.removeAttribute('hidden');
	}
}

export function initCoreAuthSurfaces(root = document, sdk = null, options = {}) {
	if (!root || typeof root.querySelectorAll !== 'function') {
		return null;
	}

	const bridge = sdk || (typeof window !== 'undefined' && window.NeoraCoreSDK) || null;
	const cfgAuthLabels =
		(typeof window !== 'undefined' && window.NeoraThemeConfig && window.NeoraThemeConfig.auth && window.NeoraThemeConfig.auth.labels)
		|| (globalThis.NeoraThemeConfig && globalThis.NeoraThemeConfig.auth && globalThis.NeoraThemeConfig.auth.labels)
		|| {};
	const labels = {
		verificationSent: 'Verification code sent.',
		signedInSuccess: 'Signed in successfully.',
		authFailed: 'Authentication request failed.',
		...cfgAuthLabels,
		...(options && options.labels ? options.labels : {}),
	};
	const surfaces = Array.from(root.querySelectorAll('[data-neora-auth-surface]'));
	const cleanups = [];

	for (const surface of surfaces) {
		const statusEl = surface.querySelector('[data-neora-auth-status]');
		const otpVerifyForm = surface.querySelector('[data-neora-auth-form="otp-verify"]');
		let lastMobile = '';
		let lastCountry = 'IR';

		const onOtpComplete = (event) => {
			const code = event && event.detail && event.detail.code ? String(event.detail.code) : '';
			const hidden = surface.querySelector('[data-neora-otp-value]');
			if (hidden && code) {
				hidden.value = code;
			}
		};

		const onSubmit = async (event) => {
			const form = event && event.target;
			if (!form || typeof form.getAttribute !== 'function') {
				return;
			}
			const kind = form.getAttribute('data-neora-auth-form');
			if (!kind || !bridge || typeof bridge.requestJson !== 'function') {
				return;
			}
			event.preventDefault();

			const cfg = typeof bridge.getConfig === 'function' ? bridge.getConfig() : {};
			const restBase = cfg.restBase ? String(cfg.restBase).replace(/\/+$/, '') : '';
			if (!restBase) {
				return;
			}

			try {
				if (kind === 'otp-request') {
					const mobileInput = form.querySelector('input[name="mobile"]');
					const rawMobile = mobileInput ? mobileInput.value : '';
					const mobile = typeof bridge.normalizeDigits === 'function' ? bridge.normalizeDigits(rawMobile) : rawMobile;
					const country = mobileInput && typeof mobileInput.getAttribute === 'function'
						? String(mobileInput.getAttribute('data-neora-country') || 'IR')
						: 'IR';
					lastMobile = mobile;
					lastCountry = country;
					await bridge.requestJson(`${restBase}/auth/otp/request`, { body: { mobile, country } });
					if (otpVerifyForm && typeof otpVerifyForm.removeAttribute === 'function') {
						otpVerifyForm.removeAttribute('hidden');
					}
					setAuthStatus(statusEl, labels.verificationSent, false);
				} else if (kind === 'otp-verify') {
					const codeInput = form.querySelector('[data-neora-otp-value]');
					const code = codeInput ? codeInput.value : '';
					const response = await bridge.requestJson(`${restBase}/auth/otp/verify`, {
						body: {
							mobile: lastMobile,
							country: lastCountry,
							code,
						},
					});
					setAuthStatus(statusEl, labels.signedInSuccess, false);
					if (typeof bridge.emit === 'function') {
						bridge.emit(surface, 'neora:auth-success', { response });
					}
					const redirectUrl = (response && response.redirect_url)
						|| (typeof surface.getAttribute === 'function' ? surface.getAttribute('data-neora-redirect') : '');
					if (typeof window !== 'undefined' && window.location) {
						if (redirectUrl && typeof window.location.assign === 'function') {
							window.location.assign(String(redirectUrl));
						} else if (typeof window.location.reload === 'function') {
							window.location.reload();
						}
					}
				}
			} catch (err) {
				setAuthStatus(statusEl, err && err.message ? err.message : labels.authFailed, true);
			}
		};

		if (typeof surface.addEventListener === 'function') {
			surface.addEventListener('neora:otp-complete', onOtpComplete);
			surface.addEventListener('submit', onSubmit);
			cleanups.push(() => {
				if (typeof surface.removeEventListener === 'function') {
					surface.removeEventListener('neora:otp-complete', onOtpComplete);
					surface.removeEventListener('submit', onSubmit);
				}
			});
		}
	}

	return {
		destroy: () => {
			for (const fn of cleanups) {
				fn();
			}
		},
	};
}

if (typeof document !== 'undefined') {
	initCoreAuthSurfaces(document);
}
