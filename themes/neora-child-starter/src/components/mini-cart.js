/**
 * Neora Studio — Accessible Store API Mini-Cart Controller.
 *
 * Strictly uses safe DOM APIs (createElement + textContent), honors WooCommerce
 * Store API Nonce rotation, gates passive hydration via cart session cookies,
 * and supports LTR & Persian RTL formatting.
 */

const DEFAULT_I18N = {
	emptyTitle: 'Your bag is empty.',
	emptyCopy: 'Explore studio services, UI kits, and digital resources.',
	browseShop: 'Explore Store',
	removeItem: 'Remove item',
	decreaseQty: 'Decrease quantity',
	increaseQty: 'Increase quantity',
	loading: 'Updating your bag…',
	error: 'Could not update your bag. Please open the Cart page.',
	itemsUpdated: 'Shopping bag updated.',
};

const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

export function toPersianDigits(value) {
	return String(value).replace(/[0-9]/g, (digit) => PERSIAN_DIGITS[Number(digit)] || digit);
}

export function isRtlLocale(doc = typeof document !== 'undefined' ? document : null) {
	if (!doc || !doc.documentElement) {
		return false;
	}
	const dir = String(doc.documentElement.dir || doc.documentElement.getAttribute?.('dir') || '').toLowerCase();
	const lang = String(doc.documentElement.lang || doc.documentElement.getAttribute?.('lang') || '').toLowerCase();
	return dir === 'rtl' || lang.startsWith('fa');
}

export function formatStoreMinorAmount(rawAmount, currencyInfo = {}, doc = typeof document !== 'undefined' ? document : null) {
	const minorUnit = Number.isFinite(Number(currencyInfo.currency_minor_unit))
		? Math.max(0, Number(currencyInfo.currency_minor_unit))
		: 2;
	const numeric = Number(rawAmount || 0);
	const safeNumeric = Number.isFinite(numeric) ? numeric : 0;
	const divisor = Math.pow(10, minorUnit);
	const value = safeNumeric / divisor;
	const fixed = value.toFixed(minorUnit);
	const [intPart, fracPart] = fixed.split('.');

	const thousandSep = typeof currencyInfo.currency_thousand_separator === 'string'
		? currencyInfo.currency_thousand_separator
		: ',';
	const decimalSep = typeof currencyInfo.currency_decimal_separator === 'string'
		? currencyInfo.currency_decimal_separator
		: '.';
	const groupedInt = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, thousandSep);
	const numberStr = minorUnit > 0 ? `${groupedInt}${decimalSep}${fracPart}` : groupedInt;

	const prefix = typeof currencyInfo.currency_prefix === 'string' ? currencyInfo.currency_prefix : '';
	const suffix = typeof currencyInfo.currency_suffix === 'string' ? currencyInfo.currency_suffix : '';
	const formatted = `${prefix}${numberStr}${suffix}`.trim();

	return isRtlLocale(doc) ? toPersianDigits(formatted) : formatted;
}

export function hasActiveCartCookie(cookieString = typeof document !== 'undefined' ? document.cookie : '') {
	if (typeof cookieString !== 'string' || !cookieString) {
		return false;
	}
	return /(?:^|;\s*)woocommerce_items_in_cart=1(?:;|$)/.test(cookieString);
}

function getCommerceConfig(overrideConfig = null) {
	const globalCfg =
		(typeof globalThis !== 'undefined' &&
			globalThis.NeoraThemeConfig &&
			typeof globalThis.NeoraThemeConfig.commerce === 'object' &&
			globalThis.NeoraThemeConfig.commerce) ||
		{};

	const merged = {
		...globalCfg,
		...(overrideConfig && typeof overrideConfig === 'object' ? overrideConfig : {}),
	};

	merged.i18n = {
		...DEFAULT_I18N,
		...(globalCfg.i18n && typeof globalCfg.i18n === 'object' ? globalCfg.i18n : {}),
		...(overrideConfig?.i18n && typeof overrideConfig.i18n === 'object' ? overrideConfig.i18n : {}),
	};

	return merged;
}

function getFocusableElements(container) {
	if (!container || typeof container.querySelectorAll !== 'function') {
		return [];
	}
	return Array.from(
		container.querySelectorAll(
			'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
		)
	).filter((el) => !el.hasAttribute('hidden') && el.getAttribute('aria-hidden') !== 'true');
}

function createEl(doc, tag, className, text = '') {
	const el = doc.createElement(tag);
	if (className) {
		el.className = className;
	}
	if (text !== '') {
		el.textContent = text;
	}
	return el;
}

export function initMiniCart(options = {}) {
	const doc = options.document || (typeof document !== 'undefined' ? document : null);
	const win = options.window || (typeof window !== 'undefined' ? window : globalThis);
	const fetchImpl = options.fetch || (typeof fetch === 'function' ? fetch.bind(globalThis) : null);

	if (!doc || typeof doc.querySelector !== 'function') {
		return null;
	}

	const drawer = doc.querySelector('[data-neora-mini-cart="1"]');
	if (!drawer) {
		return null;
	}

	const panel = drawer.querySelector('[data-neora-mini-cart-panel="1"]');
	const statusEl = drawer.querySelector('[data-neora-mini-cart-status="1"]');
	const noticeEl = drawer.querySelector('[data-neora-mini-cart-notice="1"]');
	const emptyEl = drawer.querySelector('[data-neora-mini-cart-empty="1"]');
	const itemsListEl = drawer.querySelector('[data-neora-mini-cart-items="1"]');
	const footerEl = drawer.querySelector('[data-neora-mini-cart-footer="1"]');
	const subtotalEl = drawer.querySelector('[data-neora-mini-cart-subtotal="1"]');
	const triggers = Array.from(doc.querySelectorAll('[data-neora-cart-trigger="1"]'));
	const countEls = Array.from(doc.querySelectorAll('[data-neora-cart-count="1"]'));
	const closeEls = Array.from(drawer.querySelectorAll('[data-neora-mini-cart-close="1"]'));

	const config = getCommerceConfig(options.config);
	const storeCartUrl = String(config.storeCartUrl || '/wp-json/wc/store/v1/cart').replace(/\/$/, '');

	let currentNonce = String(config.nonce || '');
	let isOpen = false;
	let isBusy = false;
	let hasHydrated = false;
	let lastTrigger = null;
	let latestCart = null;

	const announce = (message) => {
		if (statusEl) {
			statusEl.textContent = String(message || '');
		}
	};

	const showNotice = (message) => {
		if (!noticeEl) {
			return;
		}
		if (!message) {
			noticeEl.textContent = '';
			noticeEl.setAttribute('hidden', '');
			return;
		}
		noticeEl.textContent = String(message);
		noticeEl.removeAttribute('hidden');
	};

	const setBusy = (busy) => {
		isBusy = Boolean(busy);
		if (panel) {
			panel.setAttribute('aria-busy', isBusy ? 'true' : 'false');
		}
	};

	const updateTriggerCount = (count) => {
		const safeCount = Math.max(0, Number(count) || 0);
		const displayCount = isRtlLocale(doc) ? toPersianDigits(safeCount) : String(safeCount);
		for (const el of countEls) {
			el.textContent = displayCount;
		}
		for (const trigger of triggers) {
			trigger.setAttribute('data-neora-cart-has-items', safeCount > 0 ? '1' : '0');
		}
	};

	const buildItemNode = (item, cartTotals) => {
		const li = createEl(doc, 'li', 'ns-mini-cart__item');
		li.setAttribute('data-neora-cart-key', String(item.key || ''));

		const thumb = createEl(doc, 'div', 'ns-mini-cart__thumb');
		const firstImage = Array.isArray(item.images) && item.images.length > 0 ? item.images[0] : null;
		if (firstImage && firstImage.src) {
			const img = createEl(doc, 'img');
			img.src = String(firstImage.thumbnail || firstImage.src);
			img.alt = String(firstImage.alt || item.name || '');
			img.loading = 'lazy';
			thumb.appendChild(img);
		} else {
			const fallback = createEl(
				doc,
				'span',
				'ns-mini-cart__thumb-fallback',
				String(item.name || 'N').trim().charAt(0).toUpperCase() || 'N'
			);
			fallback.setAttribute('aria-hidden', 'true');
			thumb.appendChild(fallback);
		}

		const info = createEl(doc, 'div', 'ns-mini-cart__item-info');
		const top = createEl(doc, 'div', 'ns-mini-cart__item-top');

		const nameText = String(item.name || '');
		let nameNode;
		if (item.permalink) {
			nameNode = createEl(doc, 'a', 'ns-mini-cart__item-name', nameText);
			nameNode.href = String(item.permalink);
		} else {
			nameNode = createEl(doc, 'span', 'ns-mini-cart__item-name', nameText);
		}

		const removeBtn = createEl(doc, 'button', 'ns-mini-cart__remove', '×');
		removeBtn.type = 'button';
		removeBtn.setAttribute('aria-label', `${config.i18n.removeItem}: ${nameText}`);
		removeBtn.setAttribute('data-neora-cart-remove', String(item.key || ''));

		top.appendChild(nameNode);
		top.appendChild(removeBtn);
		info.appendChild(top);

		if (Array.isArray(item.variation) && item.variation.length > 0) {
			const variationSummary = item.variation
				.map((entry) => [entry.attribute, entry.value].filter(Boolean).join(': '))
				.filter(Boolean)
				.join(' · ');
			if (variationSummary) {
				info.appendChild(createEl(doc, 'p', 'ns-mini-cart__item-meta', variationSummary));
			}
		}

		const foot = createEl(doc, 'div', 'ns-mini-cart__item-foot');
		const qtyWrap = createEl(doc, 'div', 'ns-mini-cart__qty');
		const qty = Math.max(1, Number(item.quantity) || 1);
		const minQty = Number(item.quantity_limits?.minimum || 1);
		const maxQty = Number(item.quantity_limits?.maximum || 9999);
		const stepQty = Math.max(1, Number(item.quantity_limits?.multiple_of || 1));
		const editable = item.quantity_limits?.editable !== false;

		const decBtn = createEl(doc, 'button', 'ns-mini-cart__qty-btn', '−');
		decBtn.type = 'button';
		decBtn.setAttribute('aria-label', `${config.i18n.decreaseQty}: ${nameText}`);
		decBtn.setAttribute('data-neora-cart-qty-key', String(item.key || ''));
		decBtn.setAttribute('data-neora-cart-qty-next', String(Math.max(0, qty - stepQty)));
		decBtn.disabled = !editable || qty <= minQty;

		const qtyLabel = isRtlLocale(doc) ? toPersianDigits(qty) : String(qty);
		const qtyVal = createEl(doc, 'span', 'ns-mini-cart__qty-val', qtyLabel);

		const incBtn = createEl(doc, 'button', 'ns-mini-cart__qty-btn', '+');
		incBtn.type = 'button';
		incBtn.setAttribute('aria-label', `${config.i18n.increaseQty}: ${nameText}`);
		incBtn.setAttribute('data-neora-cart-qty-key', String(item.key || ''));
		incBtn.setAttribute('data-neora-cart-qty-next', String(qty + stepQty));
		incBtn.disabled = !editable || qty + stepQty > maxQty;

		qtyWrap.appendChild(decBtn);
		qtyWrap.appendChild(qtyVal);
		qtyWrap.appendChild(incBtn);

		const currencyCtx = item.totals || item.prices || cartTotals || {};
		const lineRaw = item.totals?.line_subtotal ?? item.totals?.line_total ?? 0;
		const priceNode = createEl(
			doc,
			'span',
			'ns-mini-cart__item-price',
			formatStoreMinorAmount(lineRaw, currencyCtx, doc)
		);

		foot.appendChild(qtyWrap);
		foot.appendChild(priceNode);
		info.appendChild(foot);

		li.appendChild(thumb);
		li.appendChild(info);
		return li;
	};

	const renderCart = (cart) => {
		latestCart = cart || { items: [], items_count: 0, totals: {} };
		const items = Array.isArray(latestCart.items) ? latestCart.items : [];
		const count = Number.isFinite(Number(latestCart.items_count))
			? Number(latestCart.items_count)
			: items.reduce((sum, entry) => sum + (Number(entry.quantity) || 0), 0);

		updateTriggerCount(count);

		if (!itemsListEl || !emptyEl || !footerEl) {
			return;
		}

		if (items.length === 0) {
			itemsListEl.replaceChildren();
			itemsListEl.setAttribute('hidden', '');
			footerEl.setAttribute('hidden', '');
			emptyEl.removeAttribute('hidden');
			return;
		}

		const fragment = doc.createDocumentFragment();
		for (const item of items) {
			fragment.appendChild(buildItemNode(item, latestCart.totals || {}));
		}
		itemsListEl.replaceChildren(fragment);
		emptyEl.setAttribute('hidden', '');
		itemsListEl.removeAttribute('hidden');
		footerEl.removeAttribute('hidden');

		if (subtotalEl) {
			const subtotalRaw = latestCart.totals?.total_items ?? latestCart.totals?.total_price ?? 0;
			subtotalEl.textContent = formatStoreMinorAmount(subtotalRaw, latestCart.totals || {}, doc);
		}
	};

	const captureResponseNonce = (response) => {
		const nextNonce = response?.headers?.get?.('Nonce') || response?.headers?.get?.('nonce');
		if (nextNonce) {
			currentNonce = String(nextNonce);
		}
	};

	const requestStoreApi = async (endpointPath, method = 'GET', payload = null, allowRetry = true) => {
		if (!fetchImpl) {
			throw new Error('Fetch API unavailable');
		}

		const url = endpointPath ? `${storeCartUrl}/${endpointPath.replace(/^\//, '')}` : storeCartUrl;
		const headers = {
			Accept: 'application/json',
		};

		if (method !== 'GET') {
			headers['Content-Type'] = 'application/json';
			if (currentNonce) {
				headers.Nonce = currentNonce;
			}
		}

		const response = await fetchImpl(url, {
			method,
			credentials: 'same-origin',
			headers,
			body: payload ? JSON.stringify(payload) : undefined,
		});

		captureResponseNonce(response);

		if (response.status === 403 && method !== 'GET' && allowRetry) {
			// Refresh Store API nonce via GET cart endpoint and retry the mutation once.
			await requestStoreApi('', 'GET', null, false);
			return requestStoreApi(endpointPath, method, payload, false);
		}

		if (!response.ok) {
			let serverMessage = config.i18n.error;
			try {
				const errorBody = await response.json();
				if (errorBody && typeof errorBody.message === 'string' && errorBody.message) {
					serverMessage = errorBody.message;
				}
			} catch {
				// Preserve fallback localized error message.
			}
			throw new Error(serverMessage);
		}

		return response.json();
	};

	const refreshCart = async ({ quiet = false } = {}) => {
		setBusy(true);
		showNotice('');
		try {
			const cart = await requestStoreApi('', 'GET');
			hasHydrated = true;
			renderCart(cart);
			return cart;
		} catch (err) {
			if (!quiet) {
				showNotice(err?.message || config.i18n.error);
			}
			return null;
		} finally {
			setBusy(false);
		}
	};

	const updateItemQuantity = async (key, quantity) => {
		if (!key || isBusy) {
			return null;
		}
		setBusy(true);
		showNotice('');
		announce(config.i18n.loading);
		try {
			const endpoint = quantity <= 0 ? 'remove-item' : 'update-item';
			const body = quantity <= 0 ? { key } : { key, quantity };
			const cart = await requestStoreApi(endpoint, 'POST', body);
			hasHydrated = true;
			renderCart(cart);
			announce(config.i18n.itemsUpdated);
			return cart;
		} catch (err) {
			showNotice(err?.message || config.i18n.error);
			return null;
		} finally {
			setBusy(false);
		}
	};

	const openDrawer = async (triggerEl = null) => {
		lastTrigger = triggerEl || doc.activeElement || null;
		isOpen = true;
		drawer.removeAttribute('hidden');
		drawer.setAttribute('aria-hidden', 'false');
		for (const trigger of triggers) {
			trigger.setAttribute('aria-expanded', 'true');
		}
		if (panel && typeof panel.focus === 'function') {
			panel.focus();
		}
		if (!hasHydrated) {
			await refreshCart();
		}
	};

	const closeDrawer = () => {
		if (!isOpen) {
			return;
		}
		isOpen = false;
		drawer.setAttribute('hidden', '');
		drawer.setAttribute('aria-hidden', 'true');
		for (const trigger of triggers) {
			trigger.setAttribute('aria-expanded', 'false');
		}
		if (lastTrigger && typeof lastTrigger.focus === 'function') {
			lastTrigger.focus();
		}
	};

	const onTriggerClick = (event) => {
		event.preventDefault();
		openDrawer(event.currentTarget);
	};

	const onCloseClick = () => {
		closeDrawer();
	};

	const onKeyDown = (event) => {
		if (!isOpen) {
			return;
		}
		if (event.key === 'Escape') {
			event.preventDefault();
			closeDrawer();
			return;
		}
		if (event.key === 'Tab' && panel) {
			const focusables = getFocusableElements(panel);
			if (focusables.length === 0) {
				event.preventDefault();
				return;
			}
			const first = focusables[0];
			const last = focusables[focusables.length - 1];
			if (event.shiftKey && (doc.activeElement === first || doc.activeElement === panel)) {
				event.preventDefault();
				last.focus();
			} else if (!event.shiftKey && doc.activeElement === last) {
				event.preventDefault();
				first.focus();
			}
		}
	};

	const onListClick = (event) => {
		const target = event.target?.closest?.('button');
		if (!target) {
			return;
		}
		const removeKey = target.getAttribute('data-neora-cart-remove');
		if (removeKey) {
			updateItemQuantity(removeKey, 0);
			return;
		}
		const qtyKey = target.getAttribute('data-neora-cart-qty-key');
		if (qtyKey) {
			const nextQty = Number(target.getAttribute('data-neora-cart-qty-next') || '0');
			updateItemQuantity(qtyKey, nextQty);
		}
	};

	const onExternalCartRefresh = () => {
		refreshCart({ quiet: true });
	};

	const onAddedToCart = async () => {
		await refreshCart();
		if (!isOpen) {
			openDrawer(triggers[0] || null);
		}
	};

	for (const trigger of triggers) {
		trigger.addEventListener('click', onTriggerClick);
	}
	for (const closeEl of closeEls) {
		closeEl.addEventListener('click', onCloseClick);
	}
	doc.addEventListener('keydown', onKeyDown);
	itemsListEl?.addEventListener('click', onListClick);
	doc.addEventListener('neora:cart:refresh', onExternalCartRefresh);
	doc.addEventListener('wc_cart_emptied', onExternalCartRefresh);
	doc.addEventListener('added_to_cart', onAddedToCart);

	if (win?.jQuery && typeof win.jQuery === 'function') {
		win.jQuery(doc.body).on('added_to_cart.neoraMiniCart', onAddedToCart);
		win.jQuery(doc.body).on('wc_cart_emptied.neoraMiniCart', onExternalCartRefresh);
	}

	// Gate passive initial Store API hydration on WooCommerce's cart cookie.
	if (options.hydrateImmediately || hasActiveCartCookie(doc.cookie)) {
		refreshCart({ quiet: true });
	}

	return {
		openDrawer,
		closeDrawer,
		refreshCart,
		updateItemQuantity,
		getState: () => ({
			isOpen,
			isBusy,
			hasHydrated,
			currentNonce,
			cart: latestCart,
		}),
		destroy: () => {
			for (const trigger of triggers) {
				trigger.removeEventListener('click', onTriggerClick);
			}
			for (const closeEl of closeEls) {
				closeEl.removeEventListener('click', onCloseClick);
			}
			doc.removeEventListener('keydown', onKeyDown);
			itemsListEl?.removeEventListener('click', onListClick);
			doc.removeEventListener('neora:cart:refresh', onExternalCartRefresh);
			doc.removeEventListener('wc_cart_emptied', onExternalCartRefresh);
			doc.removeEventListener('added_to_cart', onAddedToCart);
			if (win?.jQuery && typeof win.jQuery === 'function') {
				win.jQuery(doc.body).off('.neoraMiniCart');
			}
		},
	};
}

if (typeof document !== 'undefined') {
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', () => initMiniCart());
	} else {
		initMiniCart();
	}
}
