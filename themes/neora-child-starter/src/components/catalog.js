/**
 * Neora Studio — Progressive Store API Catalog Quick-Add & Sort Controller.
 *
 * Strictly uses safe DOM APIs (textContent / classList), rotates Store API
 * Nonces cleanly on 403, and dispatches `added_to_cart` for Phase 1 mini-cart sync.
 */

const DEFAULT_CATALOG_I18N = {
	adding: 'Adding…',
	added: 'Added to Bag',
	addError: 'Could not add item. Redirecting to product…',
};

function getCatalogConfig(overrideConfig = null) {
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
	merged.catalogI18n = {
		...DEFAULT_CATALOG_I18N,
		...(commerce.catalogI18n && typeof commerce.catalogI18n === 'object' ? commerce.catalogI18n : {}),
		...(overrideConfig?.catalogI18n && typeof overrideConfig.catalogI18n === 'object'
			? overrideConfig.catalogI18n
			: {}),
	};

	return merged;
}

export function initCatalog(options = {}) {
	const doc = options.document || (typeof document !== 'undefined' ? document : null);
	const win = options.window || (typeof window !== 'undefined' ? window : globalThis);
	const fetchImpl = options.fetch || (typeof fetch === 'function' ? fetch.bind(globalThis) : null);

	if (!doc || typeof doc.querySelector !== 'function') {
		return null;
	}

	const grid = doc.querySelector('[data-neora-product-grid="1"]');
	const sortSelect = doc.querySelector('[data-neora-catalog-sort="1"]');
	if (!grid && !sortSelect) {
		return null;
	}

	const statusEl = doc.querySelector('[data-neora-catalog-status="1"]');
	const config = getCatalogConfig(options.config);
	let currentNonce = String(config.nonce || '');

	const announce = (message) => {
		if (statusEl) {
			statusEl.textContent = String(message || '');
		}
	};

	const captureNonce = (response) => {
		const nextNonce = response?.headers?.get?.('Nonce') || response?.headers?.get?.('nonce');
		if (nextNonce) {
			currentNonce = String(nextNonce);
		}
	};

	const addItemViaStoreApi = async (productId, allowRetry = true) => {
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
				id: Number(productId),
				quantity: 1,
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
			return addItemViaStoreApi(productId, false);
		}

		if (!response.ok) {
			throw new Error(`Store API add-item failed (${response.status})`);
		}

		return response.json();
	};

	const handleQuickAdd = async (triggerEl) => {
		const productId = Number(triggerEl.getAttribute('data-product-id') || '0');
		if (productId <= 0 || triggerEl.getAttribute('aria-busy') === 'true') {
			return false;
		}

		const labelEl = triggerEl.querySelector('[data-neora-add-label="1"]') || triggerEl;
		const originalLabel = labelEl.textContent;
		const productName = triggerEl.getAttribute('data-product-name') || '';

		triggerEl.setAttribute('aria-busy', 'true');
		labelEl.textContent = config.catalogI18n.adding;

		try {
			const cart = await addItemViaStoreApi(productId);
			labelEl.textContent = config.catalogI18n.added;
			announce(productName ? `${productName}: ${config.catalogI18n.added}` : config.catalogI18n.added);

			if (typeof doc.dispatchEvent === 'function' && typeof win.CustomEvent === 'function') {
				doc.dispatchEvent(
					new win.CustomEvent('added_to_cart', {
						bubbles: true,
						detail: { productId, cart },
					})
				);
			}

			if (typeof win.setTimeout === 'function') {
				win.setTimeout(() => {
					labelEl.textContent = originalLabel;
				}, 1600);
			}
			return true;
		} catch {
			labelEl.textContent = originalLabel;
			announce(config.catalogI18n.addError);
			const fallbackHref = triggerEl.getAttribute('href');
			if (fallbackHref && win?.location && typeof win.location.assign === 'function') {
				win.location.assign(fallbackHref);
			}
			return false;
		} finally {
			triggerEl.removeAttribute('aria-busy');
		}
	};

	const onGridClick = (event) => {
		const addTrigger = event.target?.closest?.('[data-neora-add-to-cart="1"]');
		if (!addTrigger) {
			return;
		}
		event.preventDefault();
		handleQuickAdd(addTrigger);
	};

	const onSortChange = (event) => {
		const form = event.currentTarget?.form || event.currentTarget?.closest?.('form');
		if (form && typeof form.submit === 'function') {
			form.submit();
		}
	};

	grid?.addEventListener('click', onGridClick);
	sortSelect?.addEventListener('change', onSortChange);

	return {
		handleQuickAdd,
		getNonce: () => currentNonce,
		destroy: () => {
			grid?.removeEventListener('click', onGridClick);
			sortSelect?.removeEventListener('change', onSortChange);
		},
	};
}

if (typeof document !== 'undefined') {
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', () => initCatalog());
	} else {
		initCatalog();
	}
}
