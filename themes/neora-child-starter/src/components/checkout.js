/**
 * Neora Studio — Progressive Classic Cart & Checkout Enhancement Controller.
 *
 * Strictly uses safe DOM APIs (createElement + textContent + classList),
 * keeps WooCommerce's native cart/checkout/gateway JS intact, syncs Cart
 * fragment updates with Phase 1 mini-cart, and adds accessible quantity steppers.
 */

const DEFAULT_CHECKOUT_I18N = {
	qtyDecrease: 'Decrease quantity',
	qtyIncrease: 'Increase quantity',
	paymentMethod: 'Selected payment method:',
};

function getCheckoutConfig(overrideConfig = null) {
	const commerce =
		(typeof globalThis !== 'undefined' &&
			globalThis.NeoraThemeConfig &&
			typeof globalThis.NeoraThemeConfig.commerce === 'object' &&
			globalThis.NeoraThemeConfig.commerce) ||
		{};

	return {
		...DEFAULT_CHECKOUT_I18N,
		...(commerce.checkoutI18n && typeof commerce.checkoutI18n === 'object' ? commerce.checkoutI18n : {}),
		...(overrideConfig && typeof overrideConfig === 'object' ? overrideConfig : {}),
	};
}

export function enhanceCartQuantitySteppers(root, doc, win, labels) {
	if (!root || !doc || typeof root.querySelectorAll !== 'function') {
		return [];
	}

	const cleanups = [];
	const qtyBoxes = Array.from(root.querySelectorAll('.woocommerce-cart-form .quantity'));

	for (const box of qtyBoxes) {
		const input = box.querySelector('input.qty');
		if (!input || String(input.type || '').toLowerCase() === 'hidden') {
			continue;
		}
		if (box.getAttribute('data-neora-cart-stepper') === '1') {
			continue;
		}
		box.setAttribute('data-neora-cart-stepper', '1');

		const decBtn = doc.createElement('button');
		decBtn.type = 'button';
		decBtn.className = 'ns-cart-qty-btn ns-cart-qty-btn--dec';
		decBtn.textContent = '−';
		decBtn.setAttribute('aria-label', labels.qtyDecrease);

		const incBtn = doc.createElement('button');
		incBtn.type = 'button';
		incBtn.className = 'ns-cart-qty-btn ns-cart-qty-btn--inc';
		incBtn.textContent = '+';
		incBtn.setAttribute('aria-label', labels.qtyIncrease);

		const adjust = (delta) => {
			const step = Math.max(1, Number(input.getAttribute('step') || input.step || 1) || 1);
			const rawMin = input.getAttribute('min') ?? input.min;
			const min = rawMin !== '' && rawMin !== null && Number.isFinite(Number(rawMin)) ? Number(rawMin) : 0;
			const rawMax = input.getAttribute('max') ?? input.max;
			const max = rawMax !== '' && rawMax !== null && Number.isFinite(Number(rawMax)) ? Number(rawMax) : Infinity;
			const cur = Number(input.value ?? min);
			const safeCur = Number.isFinite(cur) ? cur : min;
			const next = Math.min(max, Math.max(min, safeCur + delta * step));
			input.value = String(next);

			const updateBtn = root.querySelector('button[name="update_cart"]');
			if (updateBtn) {
				updateBtn.disabled = false;
				updateBtn.removeAttribute?.('aria-disabled');
			}

			if (typeof win.Event === 'function' && typeof input.dispatchEvent === 'function') {
				input.dispatchEvent(new win.Event('change', { bubbles: true }));
			}
		};

		const onDec = () => adjust(-1);
		const onInc = () => adjust(1);
		decBtn.addEventListener('click', onDec);
		incBtn.addEventListener('click', onInc);
		cleanups.push(() => {
			decBtn.removeEventListener('click', onDec);
			incBtn.removeEventListener('click', onInc);
		});

		if (typeof box.prepend === 'function') {
			box.prepend(decBtn);
		} else {
			box.insertBefore(decBtn, input);
		}
		box.appendChild(incBtn);
	}

	return cleanups;
}

export function syncPaymentMethodSelection(root) {
	if (!root || typeof root.querySelectorAll !== 'function') {
		return;
	}
	const items = Array.from(root.querySelectorAll('li.wc_payment_method'));
	for (const item of items) {
		const radio = item.querySelector('input[name="payment_method"]');
		const isChecked = Boolean(radio && radio.checked);
		item.classList?.toggle?.('is-selected-method', isChecked);
	}
}

export function initCheckoutExperience(options = {}) {
	const doc = options.document || (typeof document !== 'undefined' ? document : null);
	const win = options.window || (typeof window !== 'undefined' ? window : globalThis);

	if (!doc || typeof doc.querySelector !== 'function') {
		return null;
	}

	const shell = doc.querySelector('[data-neora-commerce-shell="1"]');
	if (!shell) {
		return null;
	}

	const labels = getCheckoutConfig(options.config);
	let stepperCleanups = enhanceCartQuantitySteppers(shell, doc, win, labels);
	syncPaymentMethodSelection(shell);

	const onShellChange = (event) => {
		const target = event?.target;
		if (target && target.name === 'payment_method') {
			syncPaymentMethodSelection(shell);
		}
	};
	shell.addEventListener('change', onShellChange);

	const onCartUpdated = () => {
		for (const fn of stepperCleanups) {
			fn();
		}
		stepperCleanups = enhanceCartQuantitySteppers(shell, doc, win, labels);
		syncPaymentMethodSelection(shell);

		if (typeof doc.dispatchEvent === 'function' && typeof win.CustomEvent === 'function') {
			doc.dispatchEvent(new win.CustomEvent('neora:cart:refresh', { bubbles: true }));
		}
	};

	if (win?.jQuery && typeof win.jQuery === 'function') {
		win.jQuery(doc.body).on('updated_wc_div.neoraCheckout updated_cart_totals.neoraCheckout updated_checkout.neoraCheckout', onCartUpdated);
	}

	return {
		syncPaymentMethodSelection: () => syncPaymentMethodSelection(shell),
		triggerCartFragmentRefresh: onCartUpdated,
		destroy: () => {
			shell.removeEventListener('change', onShellChange);
			for (const fn of stepperCleanups) {
				fn();
			}
			if (win?.jQuery && typeof win.jQuery === 'function') {
				win.jQuery(doc.body).off('.neoraCheckout');
			}
		},
	};
}

if (typeof document !== 'undefined') {
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', () => initCheckoutExperience());
	} else {
		initCheckoutExperience();
	}
}
