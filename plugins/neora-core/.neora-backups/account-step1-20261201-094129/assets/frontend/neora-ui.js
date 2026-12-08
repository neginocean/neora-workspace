/**
 * Neora Core — Frontend UI Primitives Controller.
 *
 * Provides RTL/LTR-safe OTP digit box navigation, Persian/Arabic digit
 * normalization, accessible modal triggers, and glass toast notifications.
 *
 * @package NeoraStudio\NeoraCore
 */
(function (window, document) {
	'use strict';

	var PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
	var ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

	function normalizeDigits(value) {
		var out = String(value == null ? '' : value);
		var i;
		for (i = 0; i < 10; i++) {
			out = out.split(PERSIAN_DIGITS[i]).join(String(i));
			out = out.split(ARABIC_DIGITS[i]).join(String(i));
		}
		return out;
	}

	function syncOtpComposite(group) {
		var slots = group.querySelectorAll('.neora-ui-otp-digit');
		var hidden = group.querySelector('[data-neora-otp-value]');
		var combined = '';
		var i;

		for (i = 0; i < slots.length; i++) {
			combined += slots[i].value || '';
		}

		if (hidden) {
			hidden.value = combined;
		}

		if (combined.length === slots.length && /^\d+$/.test(combined)) {
			group.dispatchEvent(
				new CustomEvent('neora:otp-complete', {
					bubbles: true,
					detail: { code: combined }
				})
			);
		}
	}

	function initOtpGroup(group) {
		if (!group || group.getAttribute('data-neora-otp-bound') === '1') {
			return;
		}
		group.setAttribute('data-neora-otp-bound', '1');

		var slots = group.querySelectorAll('.neora-ui-otp-digit');
		if (!slots.length) {
			return;
		}

		Array.prototype.forEach.call(slots, function (slot, index) {
			slot.addEventListener('input', function () {
				var digits = normalizeDigits(slot.value).replace(/\D/g, '');

				if (digits.length > 1) {
					var cursor = index;
					var pos = 0;
					while (cursor < slots.length && pos < digits.length) {
						slots[cursor].value = digits.charAt(pos);
						cursor++;
						pos++;
					}
					var nextIndex = Math.min(index + digits.length, slots.length - 1);
					slots[nextIndex].focus();
				} else {
					slot.value = digits;
					if (digits.length === 1 && index < slots.length - 1) {
						slots[index + 1].focus();
					}
				}

				syncOtpComposite(group);
			});

			slot.addEventListener('keydown', function (event) {
				if (event.key === 'Backspace' && slot.value === '' && index > 0) {
					slots[index - 1].value = '';
					slots[index - 1].focus();
					syncOtpComposite(group);
					event.preventDefault();
				} else if (event.key === 'ArrowLeft' && index > 0) {
					slots[index - 1].focus();
					event.preventDefault();
				} else if (event.key === 'ArrowRight' && index < slots.length - 1) {
					slots[index + 1].focus();
					event.preventDefault();
				}
			});

			slot.addEventListener('paste', function (event) {
				var clipboard = event.clipboardData || window.clipboardData;
				if (!clipboard) {
					return;
				}
				var pasted = normalizeDigits(clipboard.getData('text')).replace(/\D/g, '');
				if (!pasted) {
					return;
				}
				event.preventDefault();
				var i;
				for (i = 0; i < slots.length; i++) {
					slots[i].value = i < pasted.length ? pasted.charAt(i) : '';
				}
				var focusIdx = Math.min(pasted.length, slots.length - 1);
				slots[focusIdx].focus();
				syncOtpComposite(group);
			});
		});
	}

	function initOtpInputs(scope) {
		var root = scope || document;
		var groups = root.querySelectorAll('[data-neora-otp-group]');
		Array.prototype.forEach.call(groups, initOtpGroup);
	}

	function getToastStack() {
		var existing = document.querySelector('.neora-ui-toast-stack');
		if (existing) {
			return existing;
		}
		var cfg = window.neoraUiConfig || {};
		var stack = document.createElement('div');
		stack.className = 'neora-ui neora-ui-toast-stack';
		stack.setAttribute('dir', cfg.dir === 'rtl' ? 'rtl' : 'ltr');
		stack.setAttribute('aria-live', 'polite');
		stack.setAttribute('aria-atomic', 'false');
		document.body.appendChild(stack);
		return stack;
	}

	function toast(message, variant, durationMs) {
		if (!message) {
			return null;
		}
		var stack = getToastStack();
		var item = document.createElement('div');
		var safeVariant = ['info', 'success', 'warning', 'danger'].indexOf(variant) !== -1 ? variant : 'info';

		item.className = 'neora-ui-toast neora-ui-toast--' + safeVariant;
		item.setAttribute('role', 'status');
		item.textContent = String(message);
		stack.appendChild(item);

		var timeout = typeof durationMs === 'number' && durationMs > 0 ? durationMs : 4200;
		window.setTimeout(function () {
			if (item.parentNode) {
				item.parentNode.removeChild(item);
			}
		}, timeout);

		return item;
	}

	function resolveTarget(target) {
		if (typeof target === 'string') {
			return document.querySelector(target);
		}
		return target || null;
	}

	function openModal(target) {
		var modal = resolveTarget(target);
		if (!modal) {
			return;
		}
		modal.removeAttribute('hidden');
		modal.setAttribute('aria-hidden', 'false');
		var firstInput = modal.querySelector('input:not([type="hidden"]), button, select, [tabindex="0"]');
		if (firstInput && typeof firstInput.focus === 'function') {
			firstInput.focus();
		}
	}

	function closeModal(target) {
		var modal = resolveTarget(target);
		if (!modal) {
			return;
		}
		modal.setAttribute('hidden', 'hidden');
		modal.setAttribute('aria-hidden', 'true');
	}

	function bindModals() {
		document.addEventListener('click', function (event) {
			var openTrigger = event.target.closest('[data-neora-modal-open]');
			if (openTrigger) {
				event.preventDefault();
				openModal(openTrigger.getAttribute('data-neora-modal-open'));
				return;
			}
			var closeTrigger = event.target.closest('[data-neora-modal-close]');
			if (closeTrigger) {
				event.preventDefault();
				var modal = closeTrigger.closest('.neora-ui-modal');
				if (modal) {
					closeModal(modal);
				}
			}
		});

		document.addEventListener('keydown', function (event) {
			if (event.key !== 'Escape') {
				return;
			}
			var openModals = document.querySelectorAll('.neora-ui-modal:not([hidden])');
			if (openModals.length) {
				closeModal(openModals[openModals.length - 1]);
			}
		});
	}

	function boot() {
		initOtpInputs(document);
		bindModals();
	}

	window.NeoraUI = window.NeoraUI || {
		normalizeDigits: normalizeDigits,
		initOtpInputs: initOtpInputs,
		toast: toast,
		openModal: openModal,
		closeModal: closeModal
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})(window, document);
