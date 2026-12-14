/**
 * Neora Studio — Single Product Gallery, Quantity Stepper, Tier Sync & Store API Actions.
 *
 * Strictly uses safe DOM APIs (createElement + textContent), preserves native
 * WooCommerce variation/add-on forms, and syncs simple quick-add with mini-cart.
 */

const DEFAULT_PRODUCT_I18N = {
	adding: 'Adding to Bag…',
	added: 'Added to Bag',
	addError: 'Submitting standard bag request…',
	qtyDecrease: 'Decrease quantity',
	qtyIncrease: 'Increase quantity',
	tierSelected: 'Selected tier:',
	imageSelected: 'Preview image updated.',
};

function getProductConfig(overrideConfig = null) {
	const commerce =
		(typeof globalThis !== 'undefined' &&
			globalThis.NeoraThemeConfig &&
			typeof globalThis.NeoraThemeConfig.commerce === 'object' &&
			globalThis.NeoraThemeConfig.commerce) ||
		{};

	const merged = {
		...commerce,
		...(overrideConfig && typeof overrideConfig === 'object' ? overrideConfig : {}),
	};

	const storeCartUrl = String(merged.storeCartUrl || '/wp-json/wc/store/v1/cart').replace(/\/$/, '');
	merged.storeCartUrl = storeCartUrl;
	merged.storeAddItemUrl = String(merged.storeAddItemUrl || `${storeCartUrl}/add-item`);
	merged.productI18n = {
		...DEFAULT_PRODUCT_I18N,
		...(commerce.productI18n && typeof commerce.productI18n === 'object' ? commerce.productI18n : {}),
		...(overrideConfig?.productI18n && typeof overrideConfig.productI18n === 'object'
			? overrideConfig.productI18n
			: {}),
	};

	return merged;
}

export function hasThirdPartyFormInputs(formEl) {
	if (!formEl || typeof formEl.querySelectorAll !== 'function') {
		return false;
	}
	const controls = Array.from(formEl.querySelectorAll('input, select, textarea'));
	const allowedNames = new Set(['add-to-cart', 'quantity', 'product_id', 'variation_id']);
	for (const ctrl of controls) {
		const type = String(ctrl.type || '').toLowerCase();
		if (type === 'submit' || type === 'button') {
			continue;
		}
		const name = String(ctrl.name || '');
		if (!name) {
			continue;
		}
		if (!allowedNames.has(name) && !name.startsWith('attribute_')) {
			return true;
		}
	}
	return false;
}

export function initProductActions(options = {}) {
	const doc = options.document || (typeof document !== 'undefined' ? document : null);
	const win = options.window || (typeof window !== 'undefined' ? window : globalThis);
	const fetchImpl = options.fetch || (typeof fetch === 'function' ? fetch.bind(globalThis) : null);

	if (!doc || typeof doc.querySelector !== 'function') {
		return null;
	}

	const purchaseBox = doc.querySelector('[data-neora-product-purchase="1"]');
	const galleryBox = doc.querySelector('[data-neora-product-gallery="1"]');
	const tierGrid = doc.querySelector('[data-neora-tier-grid="1"]');
	if (!purchaseBox && !galleryBox && !tierGrid) {
		return null;
	}

	const config = getProductConfig(options.config);
	const statusEl = doc.querySelector('[data-neora-product-status="1"]');
	const mainImage = galleryBox?.querySelector('[data-neora-main-image="1"]') || null;
	const thumbs = galleryBox ? Array.from(galleryBox.querySelectorAll('[data-neora-gallery-thumb="1"]')) : [];
	const cartForm = purchaseBox?.querySelector('form.cart') || null;
	const productId = Number(purchaseBox?.getAttribute('data-product-id') || '0');
	const productType = String(purchaseBox?.getAttribute('data-product-type') || 'simple');

	let currentNonce = String(config.nonce || '');
	const cleanups = [];

	const announce = (msg) => {
		if (statusEl) {
			statusEl.textContent = String(msg || '');
		}
	};

	const captureNonce = (response) => {
		const nextNonce = response?.headers?.get?.('Nonce') || response?.headers?.get?.('nonce');
		if (nextNonce) {
			currentNonce = String(nextNonce);
		}
	};

	// 1. Gallery thumbnail switcher
	for (const thumb of thumbs) {
		const onThumbClick = () => {
			const nextSrc = thumb.getAttribute('data-large-src') || '';
			const nextAlt = thumb.getAttribute('data-large-alt') || '';
			if (mainImage && nextSrc) {
				mainImage.src = nextSrc;
				if (typeof mainImage.removeAttribute === 'function') {
					mainImage.removeAttribute('srcset');
				}
				if (nextAlt) {
					mainImage.alt = nextAlt;
				}
			}
			for (const item of thumbs) {
				const active = item === thumb;
				item.classList?.toggle?.('is-active', active);
				item.setAttribute('aria-pressed', active ? 'true' : 'false');
			}
			announce(config.productI18n.imageSelected);
		};
		thumb.addEventListener('click', onThumbClick);
		cleanups.push(() => thumb.removeEventListener('click', onThumbClick));
	}

	// 2. Quantity stepper enhancement inside .quantity
	const qtyContainers = purchaseBox ? Array.from(purchaseBox.querySelectorAll('.quantity')) : [];
	for (const qtyBox of qtyContainers) {
		const input = qtyBox.querySelector('input.qty');
		if (!input || String(input.type || '').toLowerCase() === 'hidden') {
			continue;
		}
		if (qtyBox.getAttribute('data-neora-stepper-ready') === '1') {
			continue;
		}
		qtyBox.setAttribute('data-neora-stepper-ready', '1');

		const decBtn = doc.createElement('button');
		decBtn.type = 'button';
		decBtn.className = 'ns-qty-stepper-btn ns-qty-stepper-btn--dec';
		decBtn.textContent = '−';
		decBtn.setAttribute('aria-label', config.productI18n.qtyDecrease);

		const incBtn = doc.createElement('button');
		incBtn.type = 'button';
		incBtn.className = 'ns-qty-stepper-btn ns-qty-stepper-btn--inc';
		incBtn.textContent = '+';
		incBtn.setAttribute('aria-label', config.productI18n.qtyIncrease);

		const adjustQty = (direction) => {
			const step = Math.max(1, Number(input.getAttribute('step') || input.step || 1) || 1);
			const min = Number(input.getAttribute('min') || input.min || 1) || 1;
			const rawMax = input.getAttribute('max') || input.max;
			const max = rawMax !== '' && rawMax !== null && Number.isFinite(Number(rawMax)) ? Number(rawMax) : Infinity;
			const current = Number(input.value || min) || min;
			const next = Math.min(max, Math.max(min, current + direction * step));
			input.value = String(next);
			if (typeof win.Event === 'function' && typeof input.dispatchEvent === 'function') {
				input.dispatchEvent(new win.Event('change', { bubbles: true }));
			}
		};

		const onDec = () => adjustQty(-1);
		const onInc = () => adjustQty(1);
		decBtn.addEventListener('click', onDec);
		incBtn.addEventListener('click', onInc);
		cleanups.push(() => {
			decBtn.removeEventListener('click', onDec);
			incBtn.removeEventListener('click', onInc);
		});

		if (typeof qtyBox.prepend === 'function') {
			qtyBox.prepend(decBtn);
		} else {
			qtyBox.insertBefore(decBtn, input);
		}
		qtyBox.appendChild(incBtn);
	}

	// 3. Pricing Tier selection sync with WooCommerce variation selects
	const tierButtons = tierGrid ? Array.from(tierGrid.querySelectorAll('[data-neora-select-variation="1"]')) : [];
	for (const btn of tierButtons) {
		const onTierClick = () => {
			let attrs;
			try {
				attrs = JSON.parse(btn.getAttribute('data-attributes') || '{}') || {};
			} catch {
				attrs = {};
			}

			if (cartForm && typeof cartForm.querySelector === 'function') {
				for (const [attrName, attrVal] of Object.entries(attrs)) {
					const select = cartForm.querySelector(`select[name="${attrName}"]`);
					if (select) {
						select.value = String(attrVal || '');
						if (typeof win.Event === 'function' && typeof select.dispatchEvent === 'function') {
							select.dispatchEvent(new win.Event('change', { bubbles: true }));
						}
					}
				}
				if (win?.jQuery && typeof win.jQuery === 'function') {
					win.jQuery(cartForm).trigger('check_variations');
				}
			}

			for (const item of tierButtons) {
				const selected = item === btn;
				item.setAttribute('aria-pressed', selected ? 'true' : 'false');
				const card = item.closest?.('.ns-tier-card');
				card?.classList?.toggle?.('is-selected', selected);
			}

			const tierLabel = btn.getAttribute('data-tier-label') || '';
			announce(`${config.productI18n.tierSelected} ${tierLabel}`.trim());
			purchaseBox?.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
		};

		btn.addEventListener('click', onTierClick);
		cleanups.push(() => btn.removeEventListener('click', onTierClick));
	}

	// 4. Progressive Store API submit on clean simple-product forms
	const addViaStoreApi = async (id, qty, allowRetry = true) => {
		if (!fetchImpl) {
			throw new Error('Fetch API unavailable');
		}
		const headers = {
			Accept: 'application/json',
			'Content-Type': 'application/json',
		};
		if (currentNonce) {
			headers.Nonce = currentNonce;
		}

		const response = await fetchImpl(config.storeAddItemUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers,
			body: JSON.stringify({
				id: Number(id),
				quantity: Math.max(1, Number(qty) || 1),
			}),
		});

		captureNonce(response);

		if (response.status === 403 && allowRetry) {
			const refreshRes = await fetchImpl(config.storeCartUrl, {
				method: 'GET',
				credentials: 'same-origin',
				headers: { Accept: 'application/json' },
			});
			captureNonce(refreshRes);
			return addViaStoreApi(id, qty, false);
		}

		if (!response.ok) {
			throw new Error(`Store API add-item failed (${response.status})`);
		}
		return response.json();
	};

	const submitSimplePurchase = async () => {
		if (!cartForm || productId <= 0) {
			return false;
		}
		const qtyInput = cartForm.querySelector('input.qty');
		const qty = qtyInput ? Math.max(1, Number(qtyInput.value || 1) || 1) : 1;
		const submitBtn = cartForm.querySelector('.single_add_to_cart_button');
		const originalText = submitBtn ? submitBtn.textContent : '';

		if (submitBtn) {
			submitBtn.disabled = true;
			submitBtn.textContent = config.productI18n.adding;
		}
		announce(config.productI18n.adding);

		try {
			const cart = await addViaStoreApi(productId, qty);
			if (submitBtn) {
				submitBtn.textContent = config.productI18n.added;
			}
			announce(config.productI18n.added);

			if (typeof doc.dispatchEvent === 'function' && typeof win.CustomEvent === 'function') {
				doc.dispatchEvent(
					new win.CustomEvent('added_to_cart', {
						bubbles: true,
						detail: { productId, cart },
					})
				);
			}
			if (submitBtn && typeof win.setTimeout === 'function') {
				win.setTimeout(() => {
					submitBtn.textContent = originalText;
					submitBtn.disabled = false;
				}, 1600);
			} else if (submitBtn) {
				submitBtn.disabled = false;
			}
			return true;
		} catch {
			announce(config.productI18n.addError);
			if (submitBtn) {
				submitBtn.textContent = originalText;
				submitBtn.disabled = false;
			}
			return false;
		}
	};

	if (cartForm && productType === 'simple' && !hasThirdPartyFormInputs(cartForm)) {
		const onSubmit = async (event) => {
			if (cartForm.getAttribute('data-neora-native-submit') === '1') {
				return;
			}
			event.preventDefault();
			const ok = await submitSimplePurchase();
			if (!ok && typeof cartForm.submit === 'function') {
				cartForm.setAttribute('data-neora-native-submit', '1');
				cartForm.submit();
			}
		};
		cartForm.addEventListener('submit', onSubmit);
		cleanups.push(() => cartForm.removeEventListener('submit', onSubmit));
	}

	return {
		submitSimplePurchase,
		getNonce: () => currentNonce,
		destroy: () => {
			for (const fn of cleanups) {
				fn();
			}
		},
	};
}

if (typeof document !== 'undefined') {
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', () => initProductActions());
	} else {
		initProductActions();
	}
}
