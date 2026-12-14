import test from 'node:test';
import assert from 'node:assert/strict';
import {
	formatStoreMinorAmount,
	hasActiveCartCookie,
	initMiniCart,
	isRtlLocale,
	toPersianDigits,
} from '../../src/components/mini-cart.js';

function createFakeDom({ dir = 'ltr', lang = 'en-US', cookie = '' } = {}) {
	const docListeners = new Map();
	let activeEl = null;

	class FakeNode {
		constructor(tagName = 'div') {
			this.tagName = tagName.toUpperCase();
			this.className = '';
			this.children = [];
			this.attributes = new Map();
			this.listeners = new Map();
			this._textContent = '';
			this.disabled = false;
			this.focused = false;
		}

		get textContent() {
			return this._textContent;
		}

		set textContent(val) {
			this._textContent = String(val ?? '');
		}

		setAttribute(name, value) {
			this.attributes.set(name, String(value));
		}

		getAttribute(name) {
			return this.attributes.has(name) ? this.attributes.get(name) : null;
		}

		hasAttribute(name) {
			return this.attributes.has(name);
		}

		removeAttribute(name) {
			this.attributes.delete(name);
		}

		appendChild(child) {
			if (child && child.isFragment) {
				for (const c of child.children) {
					this.children.push(c);
				}
			} else if (child) {
				this.children.push(child);
			}
			return child;
		}

		replaceChildren(...nodes) {
			this.children = [];
			for (const node of nodes) {
				this.appendChild(node);
			}
		}

		addEventListener(type, fn) {
			if (!this.listeners.has(type)) {
				this.listeners.set(type, new Set());
			}
			this.listeners.get(type).add(fn);
		}

		removeEventListener(type, fn) {
			this.listeners.get(type)?.delete(fn);
		}

		focus() {
			this.focused = true;
			activeEl = this;
		}

		querySelectorAll() {
			return [];
		}
	}

	const trigger = new FakeNode('a');
	trigger.setAttribute('data-neora-cart-trigger', '1');
	trigger.setAttribute('aria-expanded', 'false');

	const countBadge = new FakeNode('span');
	countBadge.setAttribute('data-neora-cart-count', '1');
	countBadge.textContent = '0';

	const panel = new FakeNode('div');
	panel.setAttribute('data-neora-mini-cart-panel', '1');

	const statusEl = new FakeNode('p');
	statusEl.setAttribute('data-neora-mini-cart-status', '1');

	const noticeEl = new FakeNode('div');
	noticeEl.setAttribute('data-neora-mini-cart-notice', '1');
	noticeEl.setAttribute('hidden', '');

	const emptyEl = new FakeNode('div');
	emptyEl.setAttribute('data-neora-mini-cart-empty', '1');

	const itemsListEl = new FakeNode('ul');
	itemsListEl.setAttribute('data-neora-mini-cart-items', '1');
	itemsListEl.setAttribute('hidden', '');

	const footerEl = new FakeNode('footer');
	footerEl.setAttribute('data-neora-mini-cart-footer', '1');
	footerEl.setAttribute('hidden', '');

	const subtotalEl = new FakeNode('strong');
	subtotalEl.setAttribute('data-neora-mini-cart-subtotal', '1');

	const closeBtn = new FakeNode('button');
	closeBtn.setAttribute('data-neora-mini-cart-close', '1');

	const drawer = new FakeNode('div');
	drawer.setAttribute('data-neora-mini-cart', '1');
	drawer.setAttribute('hidden', '');
	drawer.setAttribute('aria-hidden', 'true');
	drawer.querySelector = (sel) => {
		const map = {
			'[data-neora-mini-cart-panel="1"]': panel,
			'[data-neora-mini-cart-status="1"]': statusEl,
			'[data-neora-mini-cart-notice="1"]': noticeEl,
			'[data-neora-mini-cart-empty="1"]': emptyEl,
			'[data-neora-mini-cart-items="1"]': itemsListEl,
			'[data-neora-mini-cart-footer="1"]': footerEl,
			'[data-neora-mini-cart-subtotal="1"]': subtotalEl,
		};
		return map[sel] || null;
	};
	drawer.querySelectorAll = (sel) => (sel === '[data-neora-mini-cart-close="1"]' ? [closeBtn] : []);
	panel.querySelectorAll = () => [closeBtn];

	const fakeDoc = {
		readyState: 'complete',
		cookie,
		get activeElement() {
			return activeEl;
		},
		documentElement: { dir, lang },
		body: new FakeNode('body'),
		createElement: (tag) => new FakeNode(tag),
		createDocumentFragment: () => ({
			isFragment: true,
			children: [],
			appendChild(c) {
				this.children.push(c);
				return c;
			},
		}),
		querySelector: (sel) => (sel === '[data-neora-mini-cart="1"]' ? drawer : null),
		querySelectorAll: (sel) => {
			if (sel === '[data-neora-cart-trigger="1"]') return [trigger];
			if (sel === '[data-neora-cart-count="1"]') return [countBadge];
			return [];
		},
		addEventListener: (type, fn) => {
			if (!docListeners.has(type)) docListeners.set(type, new Set());
			docListeners.get(type).add(fn);
		},
		removeEventListener: (type, fn) => {
			docListeners.get(type)?.delete(fn);
		},
		dispatchKeyDown: (key) => {
			const event = { key, shiftKey: false, preventDefault() {} };
			for (const fn of docListeners.get('keydown') || []) {
				fn(event);
			}
		},
	};

	return {
		fakeDoc,
		drawer,
		panel,
		trigger,
		countBadge,
		itemsListEl,
		emptyEl,
		footerEl,
		subtotalEl,
		noticeEl,
		statusEl,
	};
}

test('formatStoreMinorAmount formats LTR USD and RTL Persian Toman currencies', () => {
	assert.equal(
		formatStoreMinorAmount('14900', {
			currency_minor_unit: 2,
			currency_prefix: '$',
			currency_suffix: '',
			currency_thousand_separator: ',',
			currency_decimal_separator: '.',
		}, { documentElement: { dir: 'ltr', lang: 'en-US' } }),
		'$149.00'
	);

	const rtlDoc = { documentElement: { dir: 'rtl', lang: 'fa-IR' } };
	assert.equal(isRtlLocale(rtlDoc), true);
	assert.equal(toPersianDigits('250000'), '۲۵۰۰۰۰');
	assert.equal(
		formatStoreMinorAmount('250000', {
			currency_minor_unit: 0,
			currency_prefix: '',
			currency_suffix: ' تومان',
			currency_thousand_separator: '٬',
		}, rtlDoc),
		'۲۵۰٬۰۰۰ تومان'
	);
});

test('hasActiveCartCookie gates initial Store API hydration on woocommerce_items_in_cart=1', async () => {
	assert.equal(hasActiveCartCookie(''), false);
	assert.equal(hasActiveCartCookie('wordpress_test_cookie=WP%20Cookie%20check'), false);
	assert.equal(hasActiveCartCookie('foo=bar; woocommerce_items_in_cart=1; baz=qux'), true);

	let fetchCalls = 0;
	const { fakeDoc } = createFakeDom({ cookie: '' });
	const controller = initMiniCart({
		document: fakeDoc,
		window: {},
		config: { storeCartUrl: 'https://example.test/wp-json/wc/store/v1/cart', nonce: 'n1' },
		fetch: async () => {
			fetchCalls += 1;
			return { ok: true, status: 200, headers: new Headers(), json: async () => ({ items: [], items_count: 0 }) };
		},
	});

	assert.equal(fetchCalls, 0);
	assert.equal(controller.getState().hasHydrated, false);
	controller.destroy();
});

test('initMiniCart hydrates on open, renders safe nodes, retries 403 nonce once, and closes on Escape', async () => {
	const { fakeDoc, drawer, trigger, countBadge, itemsListEl, emptyEl, footerEl, subtotalEl } = createFakeDom({
		cookie: 'woocommerce_items_in_cart=1',
	});

	const requests = [];
	let updateAttempts = 0;

	const sampleCart = (qty = 1) => ({
		items_count: qty,
		totals: {
			total_items: String(qty * 9900),
			currency_minor_unit: 2,
			currency_prefix: '$',
			currency_suffix: '',
		},
		items: [
			{
				key: 'abc123',
				name: 'Neora Brand Kit <script>',
				permalink: 'https://example.test/product/brand-kit/',
				quantity: qty,
				quantity_limits: { minimum: 1, maximum: 10, multiple_of: 1, editable: true },
				totals: { line_subtotal: String(qty * 9900), currency_minor_unit: 2, currency_prefix: '$' },
				images: [],
			},
		],
	});

	const controller = initMiniCart({
		document: fakeDoc,
		window: {},
		config: { storeCartUrl: 'https://example.test/wp-json/wc/store/v1/cart', nonce: 'stale-nonce' },
		fetch: async (url, init) => {
			requests.push({ url, method: init.method, nonce: init.headers?.Nonce });
			if (url.endsWith('/update-item')) {
				updateAttempts += 1;
				if (updateAttempts === 1) {
					return {
						ok: false,
						status: 403,
						headers: new Headers(),
						json: async () => ({ message: 'Invalid nonce' }),
					};
				}
				return {
					ok: true,
					status: 200,
					headers: new Headers({ Nonce: 'fresh-nonce-2' }),
					json: async () => sampleCart(2),
				};
			}
			return {
				ok: true,
				status: 200,
				headers: new Headers({ Nonce: 'fresh-nonce-1' }),
				json: async () => sampleCart(1),
			};
		},
	});

	// Wait for initial cookie-gated hydration microtask
	await new Promise((r) => setTimeout(r, 10));
	assert.equal(controller.getState().hasHydrated, true);
	assert.equal(countBadge.textContent, '1');
	assert.equal(trigger.getAttribute('data-neora-cart-has-items'), '1');
	assert.equal(itemsListEl.children.length, 1);
	assert.equal(emptyEl.hasAttribute('hidden'), true);
	assert.equal(footerEl.hasAttribute('hidden'), false);
	assert.equal(subtotalEl.textContent, '$99.00');

	// Open drawer via trigger & verify accessibility state
	trigger.focus();
	await controller.openDrawer(trigger);
	assert.equal(drawer.hasAttribute('hidden'), false);
	assert.equal(drawer.getAttribute('aria-hidden'), 'false');
	assert.equal(trigger.getAttribute('aria-expanded'), 'true');

	// Update item hits 403 once, refreshes nonce via GET, and succeeds on retry
	await controller.updateItemQuantity('abc123', 2);
	assert.equal(updateAttempts, 2);
	assert.equal(controller.getState().currentNonce, 'fresh-nonce-2');
	assert.equal(countBadge.textContent, '2');
	assert.equal(subtotalEl.textContent, '$198.00');
	assert.equal(requests.some((r) => r.nonce === 'fresh-nonce-1'), true);

	// Escape closes drawer and restores focus to trigger
	fakeDoc.dispatchKeyDown('Escape');
	assert.equal(drawer.hasAttribute('hidden'), true);
	assert.equal(trigger.getAttribute('aria-expanded'), 'false');
	assert.equal(fakeDoc.activeElement, trigger);

	controller.destroy();
});

test('initMiniCart displays inline notice and resets busy state on Store API error', async () => {
	const { fakeDoc, noticeEl, panel } = createFakeDom();
	const controller = initMiniCart({
		document: fakeDoc,
		window: {},
		config: { storeCartUrl: 'https://example.test/wp-json/wc/store/v1/cart', nonce: 'n1' },
		fetch: async () => ({
			ok: false,
			status: 400,
			headers: new Headers(),
			json: async () => ({ message: 'Item is out of stock.' }),
		}),
	});

	await controller.updateItemQuantity('missing-key', 1);
	assert.equal(noticeEl.hasAttribute('hidden'), false);
	assert.equal(noticeEl.textContent, 'Item is out of stock.');
	assert.equal(panel.getAttribute('aria-busy'), 'false');
	controller.destroy();
});
