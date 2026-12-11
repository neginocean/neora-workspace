/**
 * Neora Core — Frontend UI Primitives Controller.
 *
 * Provides RTL/LTR-safe OTP digit box navigation, Persian/Arabic digit
 * normalization, accessible modal & drawer triggers with focus trapping,
 * file input label updates, and glass toast notifications.
 *
 * @package NeoraStudio\NeoraCore
 */
(function (window, document) {
	'use strict';

	var PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
	var ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
	var FOCUSABLE_SELECTOR = [
		'a[href]',
		'button:not([disabled])',
		'input:not([disabled]):not([type="hidden"])',
		'select:not([disabled])',
		'textarea:not([disabled])',
		'[tabindex]:not([tabindex="-1"])'
	].join(',');

	var overlayStack = [];
	var previousFocusMap = typeof window.WeakMap === 'function' ? new window.WeakMap() : null;
	var drawerRestoreMap = typeof window.WeakMap === 'function' ? new window.WeakMap() : null;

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

	function initFileInputs(scope) {
		var root = scope || document;
		var wraps = root.querySelectorAll('.neora-ui-file');
		Array.prototype.forEach.call(wraps, function (wrap) {
			if (wrap.getAttribute('data-neora-file-bound') === '1') {
				return;
			}
			wrap.setAttribute('data-neora-file-bound', '1');
			var input = wrap.querySelector('.neora-ui-file__input');
			var label = wrap.querySelector('[data-neora-file-label]');
			if (!input || !label) {
				return;
			}
			var defaultText = label.getAttribute('data-neora-file-default') || label.textContent || '';
			input.addEventListener('change', function () {
				var files = input.files;
				if (!files || !files.length) {
					label.textContent = defaultText;
					return;
				}
				if (files.length === 1) {
					label.textContent = files[0].name;
					return;
				}
				label.textContent = String(files.length) + ' files';
			});
		});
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
			var selector = target.trim();
			if (!selector) {
				return null;
			}
			if (/^[A-Za-z][A-Za-z0-9_-]*$/.test(selector)) {
				var byId = document.getElementById(selector);
				if (byId) {
					return byId;
				}
			}
			try {
				return document.querySelector(selector);
			} catch (e) {
				return null;
			}
		}
		return target || null;
	}

	function syncScrollLock() {
		var rootEl = document.documentElement;
		if (!rootEl) {
			return;
		}
		if (overlayStack.length > 0) {
			rootEl.classList.add('neora-ui-scroll-locked');
		} else {
			rootEl.classList.remove('neora-ui-scroll-locked');
		}
	}

	function pushOverlay(el, type, triggerEl) {
		if (!el) {
			return;
		}
		var prev = triggerEl || document.activeElement;
		if (previousFocusMap && prev && typeof prev.focus === 'function') {
			previousFocusMap.set(el, prev);
		}
		overlayStack = overlayStack.filter(function (entry) {
			return entry.el !== el;
		});
		overlayStack.push({ el: el, type: type });
		syncScrollLock();
	}

	function popOverlay(el) {
		if (!el) {
			return;
		}
		overlayStack = overlayStack.filter(function (entry) {
			return entry.el !== el;
		});
		syncScrollLock();
		if (previousFocusMap && previousFocusMap.has(el)) {
			var opener = previousFocusMap.get(el);
			previousFocusMap.delete(el);
			if (opener && typeof opener.focus === 'function' && document.contains(opener)) {
				opener.focus();
			}
		}
	}

	function getFocusableElements(container) {
		if (!container) {
			return [];
		}
		var nodes = container.querySelectorAll(FOCUSABLE_SELECTOR);
		return Array.prototype.filter.call(nodes, function (node) {
			if (node.offsetParent === null && window.getComputedStyle(node).position !== 'fixed') {
				return false;
			}
			return !node.closest('[hidden]');
		});
	}

	function handleFocusTrap(event) {
		if (event.key !== 'Tab' || !overlayStack.length) {
			return;
		}
		var top = overlayStack[overlayStack.length - 1];
		var container = top && top.el ? top.el : null;
		if (!container) {
			return;
		}
		var focusables = getFocusableElements(container);
		if (!focusables.length) {
			return;
		}
		var first = focusables[0];
		var last = focusables[focusables.length - 1];
		var active = document.activeElement;
		if (event.shiftKey) {
			if (active === first || !container.contains(active)) {
				event.preventDefault();
				last.focus();
			}
		} else if (active === last || !container.contains(active)) {
			event.preventDefault();
			first.focus();
		}
	}

	function copyNeoraContext(sourceRoot, target) {
		if (!sourceRoot || !target || sourceRoot === target) {
			return;
		}
		var computed = window.getComputedStyle(sourceRoot);
		for (var i = 0; i < computed.length; i++) {
			var property = computed[i];
			if (property.indexOf('--neora-') === 0) {
				target.style.setProperty(property, computed.getPropertyValue(property));
			}
		}
		var direction = sourceRoot.getAttribute('dir');
		if (direction) {
			target.setAttribute('dir', direction);
		}
		var theme = sourceRoot.getAttribute('data-neora-theme');
		if (theme) {
			target.setAttribute('data-neora-theme', theme);
		}
	}

	function promoteModal(modal) {
		if (!modal) {
			return;
		}
		var sourceRoot = modal.closest('.neora-ui');
		copyNeoraContext(sourceRoot, modal);
		modal.classList.add('neora-ui');
		modal.setAttribute('data-neora-promoted-modal', '1');
		if (modal.parentNode !== document.body && document.body) {
			document.body.appendChild(modal);
		}
	}

	function openModal(target, triggerEl) {
		var modal = resolveTarget(target);
		if (!modal) {
			return;
		}
		promoteModal(modal);
		modal.removeAttribute('hidden');
		modal.setAttribute('aria-hidden', 'false');
		pushOverlay(modal, 'modal', triggerEl);

		var firstInput = modal.querySelector('input:not([type="hidden"]), button:not([data-neora-modal-close]), select, textarea, [tabindex="0"]');
		var fallbackClose = modal.querySelector('[data-neora-modal-close]');
		var targetFocus = firstInput || fallbackClose;
		if (targetFocus && typeof targetFocus.focus === 'function') {
			targetFocus.focus();
		}
	}

	function closeModal(target) {
		var modal = resolveTarget(target);
		if (!modal) {
			return;
		}
		modal.setAttribute('hidden', 'hidden');
		modal.setAttribute('aria-hidden', 'true');
		popOverlay(modal);
	}

	function resolveDrawerBackdrop(drawer) {
		if (!drawer) {
			return null;
		}
		if (drawerRestoreMap && drawerRestoreMap.has(drawer)) {
			var saved = drawerRestoreMap.get(drawer);
			if (saved && saved.backdrop) {
				return saved.backdrop;
			}
		}
		var scope = drawer.closest('.neora-ui') || drawer.parentNode || document;
		return scope.querySelector('[data-neora-drawer-backdrop]') || document.querySelector('[data-neora-drawer-backdrop]');
	}

	function promoteDrawer(drawer, backdrop) {
		if (!drawer || !document.body) {
			return;
		}
		var state = drawerRestoreMap && drawerRestoreMap.has(drawer) ? drawerRestoreMap.get(drawer) : null;
		if (state && state.restoreTimer) {
			window.clearTimeout(state.restoreTimer);
			state.restoreTimer = null;
		}
		var existingPortal = drawer.closest('[data-neora-promoted-drawer="1"]');
		if (existingPortal) {
			if (state && state.sourceRoot) {
				copyNeoraContext(state.sourceRoot, existingPortal);
			}
			return;
		}
		var parent = drawer.parentNode;
		if (!parent) {
			return;
		}
		var sourceRoot = drawer.closest('.neora-ui');
		var anchor = document.createComment('neora-drawer-anchor');
		parent.insertBefore(anchor, drawer);

		var portal = document.createElement('div');
		portal.className = 'neora-ui neora-ui-drawer-portal';
		portal.setAttribute('data-neora-promoted-drawer', '1');
		copyNeoraContext(sourceRoot, portal);

		if (backdrop) {
			portal.appendChild(backdrop);
		}
		portal.appendChild(drawer);
		document.body.appendChild(portal);

		if (drawerRestoreMap) {
			drawerRestoreMap.set(drawer, {
				anchor: anchor,
				parent: parent,
				backdrop: backdrop || null,
				sourceRoot: sourceRoot || null,
				portal: portal,
				restoreTimer: null
			});
		}

		void drawer.offsetWidth;
	}

	function restoreDrawer(drawer) {
		if (!drawer || !drawerRestoreMap || !drawerRestoreMap.has(drawer)) {
			return;
		}
		var state = drawerRestoreMap.get(drawer);
		if (!state || !state.parent || !state.anchor || state.anchor.parentNode !== state.parent) {
			return;
		}
		if (drawer.classList.contains('is-open')) {
			return;
		}
		if (state.backdrop) {
			state.parent.insertBefore(state.backdrop, state.anchor);
		}
		state.parent.insertBefore(drawer, state.anchor);
		state.parent.removeChild(state.anchor);
		if (state.portal && state.portal.parentNode) {
			state.portal.parentNode.removeChild(state.portal);
		}
		drawerRestoreMap.delete(drawer);
	}

	function syncDrawerTriggers(drawer, expanded) {
		if (!drawer) {
			return;
		}
		var id = drawer.getAttribute('id') || '';
		var triggers = document.querySelectorAll('[data-neora-drawer-open]');
		Array.prototype.forEach.call(triggers, function (btn) {
			var targetAttr = btn.getAttribute('data-neora-drawer-open') || '';
			var controls = btn.getAttribute('aria-controls') || '';
			if (!id || targetAttr === id || targetAttr === ('#' + id) || controls === id || targetAttr === '1') {
				btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
			}
		});
	}

	function openDrawer(target, triggerEl) {
		var drawer = resolveTarget(target || '[data-neora-drawer]');
		if (!drawer) {
			return;
		}
		var backdrop = resolveDrawerBackdrop(drawer);
		promoteDrawer(drawer, backdrop);
		if (backdrop) {
			backdrop.removeAttribute('hidden');
		}
		drawer.classList.add('is-open');
		drawer.setAttribute('aria-hidden', 'false');
		syncDrawerTriggers(drawer, true);
		pushOverlay(drawer, 'drawer', triggerEl);

		var focusables = getFocusableElements(drawer);
		if (focusables.length && typeof focusables[0].focus === 'function') {
			focusables[0].focus();
		}
	}

	function closeDrawer(target) {
		var drawer = resolveTarget(target || '.neora-ui-drawer.is-open, [data-neora-drawer]');
		if (!drawer) {
			return;
		}
		var wasOpen = drawer.classList.contains('is-open');
		drawer.classList.remove('is-open');
		var isDesktop = Boolean(window.matchMedia && window.matchMedia('(min-width: 900px)').matches);
		if (isDesktop) {
			drawer.removeAttribute('aria-hidden');
		} else {
			drawer.setAttribute('aria-hidden', 'true');
		}
		var backdrop = resolveDrawerBackdrop(drawer);
		if (backdrop) {
			backdrop.setAttribute('hidden', 'hidden');
		}
		syncDrawerTriggers(drawer, false);
		if (wasOpen) {
			popOverlay(drawer);
		}
		if (drawerRestoreMap && drawerRestoreMap.has(drawer)) {
			var state = drawerRestoreMap.get(drawer);
			var reducedMotion = Boolean(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
			if (isDesktop || reducedMotion || !wasOpen) {
				restoreDrawer(drawer);
			} else if (state) {
				state.restoreTimer = window.setTimeout(function () {
					state.restoreTimer = null;
					restoreDrawer(drawer);
				}, 210);
			}
		}
	}

	function toggleDrawer(target, triggerEl) {
		var drawer = resolveTarget(target || '[data-neora-drawer]');
		if (!drawer) {
			return;
		}
		if (drawer.classList.contains('is-open')) {
			closeDrawer(drawer);
		} else {
			openDrawer(drawer, triggerEl);
		}
	}

	function bindDrawerSwipe() {
		var startX = 0;
		var startY = 0;
		var activeDrawer = null;

		document.addEventListener('touchstart', function (event) {
			var drawer = event.target && event.target.closest ? event.target.closest('[data-neora-drawer].is-open') : null;
			if (!drawer || !event.touches || event.touches.length !== 1) {
				activeDrawer = null;
				return;
			}
			activeDrawer = drawer;
			startX = event.touches[0].clientX;
			startY = event.touches[0].clientY;
		}, { passive: true });

		document.addEventListener('touchend', function (event) {
			if (!activeDrawer || !event.changedTouches || !event.changedTouches.length) {
				activeDrawer = null;
				return;
			}
			var dx = event.changedTouches[0].clientX - startX;
			var dy = Math.abs(event.changedTouches[0].clientY - startY);
			var root = activeDrawer.closest('.neora-ui');
			var isRtl = (root ? root.getAttribute('dir') : document.documentElement.getAttribute('dir')) === 'rtl';
			if (dy < 48 && ((isRtl && dx > 56) || (!isRtl && dx < -56))) {
				closeDrawer(activeDrawer);
			}
			activeDrawer = null;
		}, { passive: true });
	}

	function confirm(options) {
		var opts = options || {};
		var modal = resolveTarget(opts.modal || '#neora-confirm-modal');
		if (!modal) {
			return Promise.resolve(false);
		}
		var titleEl = modal.querySelector('[data-neora-modal-title]');
		var msgEl = modal.querySelector('[data-neora-confirm-message]');
		var acceptBtn = modal.querySelector('[data-neora-confirm-accept]');
		if (titleEl && opts.title) {
			titleEl.textContent = String(opts.title);
		}
		if (msgEl && opts.message) {
			msgEl.textContent = String(opts.message);
		}
		if (acceptBtn) {
			if (opts.confirmLabel) {
				acceptBtn.textContent = String(opts.confirmLabel);
			}
			if (opts.confirmVariant) {
				acceptBtn.className = 'neora-ui-btn neora-ui-btn--' + opts.confirmVariant;
			}
		}

		return new Promise(function (resolve) {
			var settled = false;
			function cleanup() {
				if (acceptBtn) {
					acceptBtn.removeEventListener('click', onAccept);
				}
				modal.removeEventListener('click', onDismissClick);
				document.removeEventListener('keydown', onEscape);
			}
			function finish(result) {
				if (settled) {
					return;
				}
				settled = true;
				cleanup();
				closeModal(modal);
				resolve(result);
			}
			function onAccept(e) {
				e.preventDefault();
				finish(true);
			}
			function onDismissClick(e) {
				if (e.target && e.target.closest && e.target.closest('[data-neora-modal-close]')) {
					finish(false);
				}
			}
			function onEscape(e) {
				if (e.key === 'Escape') {
					finish(false);
				}
			}
			if (acceptBtn) {
				acceptBtn.addEventListener('click', onAccept);
			}
			modal.addEventListener('click', onDismissClick);
			document.addEventListener('keydown', onEscape);
			openModal(modal, opts.triggerEl || null);
		});
	}

	function bindOverlays() {
		document.addEventListener('click', function (event) {
			var openTrigger = event.target.closest('[data-neora-modal-open]');
			if (openTrigger) {
				event.preventDefault();
				openModal(openTrigger.getAttribute('data-neora-modal-open'), openTrigger);
				return;
			}
			var closeTrigger = event.target.closest('[data-neora-modal-close]');
			if (closeTrigger) {
				event.preventDefault();
				var modal = closeTrigger.closest('.neora-ui-modal');
				if (modal) {
					closeModal(modal);
				}
				return;
			}
			var drawerOpen = event.target.closest('[data-neora-drawer-open]');
			if (drawerOpen) {
				event.preventDefault();
				toggleDrawer(drawerOpen.getAttribute('data-neora-drawer-open'), drawerOpen);
				return;
			}
			var drawerClose = event.target.closest('[data-neora-drawer-close], [data-neora-drawer-backdrop]');
			if (drawerClose) {
				event.preventDefault();
				closeDrawer();
			}
		});

		document.addEventListener('keydown', function (event) {
			if (event.key === 'Tab') {
				handleFocusTrap(event);
				return;
			}
			if (event.key !== 'Escape') {
				return;
			}
			if (overlayStack.length) {
				var top = overlayStack[overlayStack.length - 1];
				if (top.type === 'modal') {
					closeModal(top.el);
				} else if (top.type === 'drawer') {
					closeDrawer(top.el);
				}
				return;
			}
			var openModals = document.querySelectorAll('.neora-ui-modal:not([hidden])');
			if (openModals.length) {
				closeModal(openModals[openModals.length - 1]);
			}
		});

		if (window.matchMedia) {
			var desktopMql = window.matchMedia('(min-width: 900px)');
			var onViewportChange = function (e) {
				if (e.matches) {
					closeDrawer();
				}
			};
			if (typeof desktopMql.addEventListener === 'function') {
				desktopMql.addEventListener('change', onViewportChange);
			} else if (typeof desktopMql.addListener === 'function') {
				desktopMql.addListener(onViewportChange);
			}
		}

		bindDrawerSwipe();
	}

	function boot() {
		initOtpInputs(document);
		initFileInputs(document);
		bindOverlays();
	}

	window.NeoraUI = window.NeoraUI || {
		normalizeDigits: normalizeDigits,
		initOtpInputs: initOtpInputs,
		initFileInputs: initFileInputs,
		toast: toast,
		openModal: openModal,
		closeModal: closeModal,
		promoteModal: promoteModal,
		openDrawer: openDrawer,
		closeDrawer: closeDrawer,
		promoteDrawer: promoteDrawer,
		toggleDrawer: toggleDrawer,
		confirm: confirm
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})(window, document);
