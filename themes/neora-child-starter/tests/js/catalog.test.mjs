import test from 'node:test';
import assert from 'node:assert/strict';
import { initCatalog } from '../../src/components/catalog.js';

function createCatalogFixture() {
	const docListeners = new Map();
	const dispatched = [];
	const assignedUrls = [];

	class FakeEl {
		constructor(tagName = 'div') {
			this.tagName = tagName.toUpperCase();
			this.attributes = new Map();
			this.listeners = new Map();
			this._textContent = '';
			this.form = null;
		}
		get textContent() { return this._textContent; }
		set textContent(v) { this._textContent = String(v ?? ''); }
		setAttribute(k, v) { this.attributes.set(k, String(v)); }
		getAttribute(k) { return this.attributes.has(k) ? this.attributes.get(k) : null; }
		removeAttribute(k) { this.attributes.delete(k); }
		addEventListener(type, fn) {
			if (!this.listeners.has(type)) this.listeners.set(type, new Set());
			this.listeners.get(type).add(fn);
		}
		removeEventListener(type, fn) {
			this.listeners.get(type)?.delete(fn);
		}
		querySelector() { return null; }
	}

	const labelSpan = new FakeEl('span');
	labelSpan.setAttribute('data-neora-add-label', '1');
	labelSpan.textContent = 'Add to Bag';

	const addTrigger = new FakeEl('a');
	addTrigger.setAttribute('data-neora-add-to-cart', '1');
	addTrigger.setAttribute('data-product-id', '42');
	addTrigger.setAttribute('data-product-name', 'Neora UI Kit');
	addTrigger.setAttribute('href', 'https://example.test/shop/?add-to-cart=42');
	addTrigger.querySelector = (sel) => (sel === '[data-neora-add-label="1"]' ? labelSpan : null);

	const grid = new FakeEl('ul');
	grid.setAttribute('data-neora-product-grid', '1');

	const statusEl = new FakeEl('p');
	statusEl.setAttribute('data-neora-catalog-status', '1');

	let submitted = 0;
	const sortForm = { submit: () => { submitted += 1; } };
	const sortSelect = new FakeEl('select');
	sortSelect.setAttribute('data-neora-catalog-sort', '1');
	sortSelect.form = sortForm;

	const fakeDoc = {
		readyState: 'complete',
		querySelector: (sel) => {
			if (sel === '[data-neora-product-grid="1"]') return grid;
			if (sel === '[data-neora-catalog-sort="1"]') return sortSelect;
			if (sel === '[data-neora-catalog-status="1"]') return statusEl;
			return null;
		},
		addEventListener: (t, fn) => {
			if (!docListeners.has(t)) docListeners.set(t, new Set());
			docListeners.get(t).add(fn);
		},
		removeEventListener: (t, fn) => docListeners.get(t)?.delete(fn),
		dispatchEvent: (ev) => { dispatched.push(ev); return true; },
	};

	class FakeCustomEvent {
		constructor(type, init = {}) {
			this.type = type;
			this.detail = init.detail || null;
		}
	}

	const fakeWin = {
		CustomEvent: FakeCustomEvent,
		location: { assign: (url) => assignedUrls.push(url) },
	};

	return {
		fakeDoc,
		fakeWin,
		addTrigger,
		labelSpan,
		statusEl,
		sortSelect,
		dispatched,
		assignedUrls,
		getSubmitted: () => submitted,
	};
}

test('initCatalog performs Store API quick-add with 403 Nonce retry and dispatches added_to_cart', async () => {
	const { fakeDoc, fakeWin, addTrigger, labelSpan, statusEl, dispatched } = createCatalogFixture();
	let addAttempts = 0;
	const requests = [];

	const controller = initCatalog({
		document: fakeDoc,
		window: fakeWin,
		config: {
			storeCartUrl: 'https://example.test/wp-json/wc/store/v1/cart',
			storeAddItemUrl: 'https://example.test/wp-json/wc/store/v1/cart/add-item',
			nonce: 'old-nonce',
		},
		fetch: async (url, init) => {
			requests.push({ url, method: init.method, nonce: init.headers?.Nonce });
			if (url.endsWith('/add-item')) {
				addAttempts += 1;
				if (addAttempts === 1) {
					return { ok: false, status: 403, headers: new Headers(), json: async () => ({}) };
				}
				return {
					ok: true,
					status: 200,
					headers: new Headers({ Nonce: 'fresh-nonce-2' }),
					json: async () => ({ items_count: 1 }),
				};
			}
			return {
				ok: true,
				status: 200,
				headers: new Headers({ Nonce: 'fresh-nonce-1' }),
				json: async () => ({ items_count: 0 }),
			};
		},
	});

	const ok = await controller.handleQuickAdd(addTrigger);
	assert.equal(ok, true);
	assert.equal(addAttempts, 2);
	assert.equal(controller.getNonce(), 'fresh-nonce-2');
	assert.equal(labelSpan.textContent, 'Added to Bag');
	assert.equal(addTrigger.getAttribute('aria-busy'), null);
	assert.match(statusEl.textContent, /Neora UI Kit/);
	assert.equal(dispatched.length, 1);
	assert.equal(dispatched[0].type, 'added_to_cart');
	assert.equal(dispatched[0].detail.productId, 42);
	assert.equal(requests.some((r) => r.nonce === 'fresh-nonce-1'), true);
	controller.destroy();
});

test('initCatalog falls back to add-to-cart URL when Store API fails and auto-submits sort select', async () => {
	const { fakeDoc, fakeWin, addTrigger, sortSelect, assignedUrls, getSubmitted } = createCatalogFixture();

	const controller = initCatalog({
		document: fakeDoc,
		window: fakeWin,
		config: {
			storeCartUrl: 'https://example.test/wp-json/wc/store/v1/cart',
			storeAddItemUrl: 'https://example.test/wp-json/wc/store/v1/cart/add-item',
			nonce: 'n1',
		},
		fetch: async () => ({ ok: false, status: 500, headers: new Headers(), json: async () => ({}) }),
	});

	const ok = await controller.handleQuickAdd(addTrigger);
	assert.equal(ok, false);
	assert.deepEqual(assignedUrls, ['https://example.test/shop/?add-to-cart=42']);

	for (const fn of sortSelect.listeners.get('change') || []) {
		fn({ currentTarget: sortSelect });
	}
	assert.equal(getSubmitted(), 1);
	controller.destroy();
});
