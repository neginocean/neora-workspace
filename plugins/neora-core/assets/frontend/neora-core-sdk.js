/**
 * Neora Core — Headless Behavioral Frontend SDK (v1.0).
 *
 * Framework-agnostic, zero-style behavioral helpers consumed by theme
 * presentation layers via stable `data-neora-*` attributes and REST config.
 * Never injects unescaped HTML strings and never assumes `.neora-ui-*` CSS classes.
 *
 * @package NeoraStudio\NeoraCore
 */
/* global window, document */
(function (window, document) {
	'use strict';

	const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
	const ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

	function getUiConfig() {
		return window.neoraUiConfig && typeof window.neoraUiConfig === 'object'
			? window.neoraUiConfig
			: {};
	}

	function getConfig() {
		if (window.neoraAuthAccountConfig && typeof window.neoraAuthAccountConfig === 'object') {
			return window.neoraAuthAccountConfig;
		}
		return getUiConfig();
	}

	function normalizeDigits(value) {
		let out = String(value === undefined || value === null ? '' : value);
		for (let i = 0; i < 10; i++) {
			out = out.split(PERSIAN_DIGITS[i]).join(String(i));
			out = out.split(ARABIC_DIGITS[i]).join(String(i));
		}
		return out;
	}

	function emit(target, eventName, detail) {
		const node = target && typeof target.dispatchEvent === 'function' ? target : document;
		const event = new window.CustomEvent(eventName, {
			bubbles: true,
			detail: detail || {},
		});
		return node.dispatchEvent(event);
	}

	function formatSeconds(totalSeconds) {
		const safe = Math.max(0, Math.floor(Number(totalSeconds) || 0));
		const mins = Math.floor(safe / 60);
		const secs = safe % 60;
		return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
	}

	async function requestJson(url, options) {
		const opts = options && typeof options === 'object' ? options : {};
		const cfg = getConfig();
		const headers = Object.assign(
			{ Accept: 'application/json' },
			opts.headers && typeof opts.headers === 'object' ? opts.headers : {}
		);

		if (cfg.restNonce && !headers['X-WP-Nonce']) {
			headers['X-WP-Nonce'] = String(cfg.restNonce);
		}

		let body = opts.body;
		if (body && typeof body === 'object' && !(body instanceof window.FormData) && !headers['Content-Type']) {
			headers['Content-Type'] = 'application/json';
			body = JSON.stringify(body);
		}

		const response = await window.fetch(url, {
			method: opts.method || (body ? 'POST' : 'GET'),
			credentials: 'same-origin',
			headers,
			body,
			signal: opts.signal,
		});

		let payload = null;
		const contentType = response.headers && typeof response.headers.get === 'function'
			? String(response.headers.get('content-type') || '')
			: '';

		if (contentType.indexOf('application/json') !== -1) {
			payload = await response.json().catch(() => null);
		}

		if (!response.ok) {
			const err = new Error(
				(payload && payload.message) ? String(payload.message) : 'Request failed'
			);
			err.status = response.status;
			err.code = payload && payload.code ? String(payload.code) : 'neora_http_error';
			err.data = payload;
			throw err;
		}

		return payload;
	}

	function syncOtpGroup(group) {
		const slots = group.querySelectorAll('[data-neora-otp-digit], .neora-ui-otp-digit');
		const hidden = group.querySelector('[data-neora-otp-value]');
		let combined = '';
		for (let i = 0; i < slots.length; i++) {
			combined += slots[i].value || '';
		}
		if (hidden) {
			hidden.value = combined;
		}
		if (combined.length === slots.length && /^\d+$/.test(combined)) {
			emit(group, 'neora:otp-complete', { code: combined });
		}
	}

	function attachOtpDigits(group) {
		if (!group || group.getAttribute('data-neora-sdk-otp-bound') === '1') {
			return;
		}
		const slots = group.querySelectorAll('[data-neora-otp-digit], .neora-ui-otp-digit');
		if (!slots.length) {
			return;
		}
		group.setAttribute('data-neora-sdk-otp-bound', '1');

		Array.prototype.forEach.call(slots, (slot, index) => {
			slot.addEventListener('input', () => {
				const digits = normalizeDigits(slot.value).replace(/\D/g, '');
				if (digits.length > 1) {
					let cursor = index;
					let pos = 0;
					while (cursor < slots.length && pos < digits.length) {
						slots[cursor].value = digits.charAt(pos);
						cursor++;
						pos++;
					}
					const nextIndex = Math.min(slots.length - 1, cursor);
					if (slots[nextIndex]) {
						slots[nextIndex].focus();
					}
				} else {
					slot.value = digits.slice(0, 1);
					if (slot.value && slots[index + 1]) {
						slots[index + 1].focus();
					}
				}
				syncOtpGroup(group);
			});

			slot.addEventListener('keydown', (event) => {
				if (event.key === 'Backspace' && !slot.value && index > 0 && slots[index - 1]) {
					slots[index - 1].focus();
				}
			});
		});
	}

	function init(root) {
		const scope = root && typeof root.querySelectorAll === 'function' ? root : document;
		const otpGroups = scope.querySelectorAll('[data-neora-otp-group]');
		Array.prototype.forEach.call(otpGroups, attachOtpDigits);
	}

	function ready(fn) {
		if (typeof fn !== 'function') {
			return;
		}
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', fn, { once: true });
		} else {
			fn();
		}
	}

	window.NeoraCoreSDK = {
		VERSION: '1.0',
		getUiConfig,
		getConfig,
		normalizeDigits,
		emit,
		formatSeconds,
		requestJson,
		attachOtpDigits,
		init,
		ready,
	};

	ready(() => {
		init(document);
	});
}(window, document));
