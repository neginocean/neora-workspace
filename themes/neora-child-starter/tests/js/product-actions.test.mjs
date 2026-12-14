import test from 'node:test';
import assert from 'node:assert/strict';
import { hasThirdPartyFormInputs, initProductActions } from '../../src/components/product-actions.js';

function createProductFixture({ productType = 'simple', extraInputs = [] } = {}) {
	const dispatched = [];

	class FakeEl {
		constructor(tagName = 'div') {
			this.tagName = tagName.toUpperCase();
			this.className = '';
			this.children = [];
			this.attributes = new Map();
			this.listeners = new Map();
			this.classList = {
				set: new Set(),
				toggle: (name, force) => {
					if (force) this.classList.set.add(name);
					else this.classList.set.delete(name);
				},
				contains: (name) => this.classList.set.has(name),
			};
			this._text = '';
			this.value = '';
			this.name = '';
			this.type = '';
			this.disabled = false;
			this.src = '';
			this.alt = '';
		}
		get textContent() { return this._text; }
		set textContent(v) { this._text = String(v ?? ''); }
		setAttribute(k, v) { this.attributes.set(k, String(v)); }
		getAttribute(k) { return this.attributes.has(k) ? this.attributes.get(k) : null; }
		removeAttribute(k) { this.attributes.delete(k); }
		addEventListener(type, fn) {
			if (!this.listeners.has(type)) this.listeners.set(type, new Set());
			this.listeners.get(type).add(fn);
		}
		removeEventListener(type, fn) { this.listeners.get(type)?.delete(fn); }
		prepend(node) { this.children.unshift(node); }
		appendChild(node) { this.children.push(node); return node; }
		closest() { return null; }
		querySelector() { return null; }
		querySelectorAll() { return []; }
		dispatchEvent(ev) {
			for (const fn of this.listeners.get(ev.type) || []) fn(ev);
			return true;
		}
	}

	const mainImage = new FakeEl('img');
	mainImage.src = 'https://example.test/main.jpg';

	const thumb1 = new FakeEl('button');
	thumb1.setAttribute('data-neora-gallery-thumb', '1');
	thumb1.setAttribute('data-large-src', 'https://example.test/main.jpg');
	thumb1.setAttribute('data-large-alt', 'Main View');
	thumb1.setAttribute('aria-pressed', 'true');

	const thumb2 = new FakeEl('button');
	thumb2.setAttribute('data-neora-gallery-thumb', '1');
	thumb2.setAttribute('data-large-src', 'https://example.test/second.jpg');
	thumb2.setAttribute('data-large-alt', 'Second View');
	thumb2.setAttribute('aria-pressed', 'false');

	const galleryBox = new FakeEl('div');
	galleryBox.querySelector = (sel) => (sel === '[data-neora-main-image="1"]' ? mainImage : null);
	galleryBox.querySelectorAll = (sel) => (sel === '[data-neora-gallery-thumb="1"]' ? [thumb1, thumb2] : []);

	const qtyInput = new FakeEl('input');
	qtyInput.name = 'quantity';
	qtyInput.type = 'number';
	qtyInput.value = '1';
	qtyInput.setAttribute('min', '1');
	qtyInput.setAttribute('max', '3');
	qtyInput.setAttribute('step', '1');

	const qtyBox = new FakeEl('div');
	qtyBox.children.push(qtyInput);
	qtyBox.querySelector = (sel) => (sel === 'input.qty' ? qtyInput : null);

	const submitBtn = new FakeEl('button');
	submitBtn.type = 'submit';
	submitBtn.textContent = 'Add to bag';

	const selectAttr = new FakeEl('select');
	selectAttr.name = 'attribute_pa_license';

	const cartForm = new FakeEl('form');
	const formControls = [qtyInput, selectAttr, ...extraInputs];
	cartForm.querySelectorAll = (sel) => (sel === 'input, select, textarea' ? formControls : []);
	cartForm.querySelector = (sel) => {
		if (sel === 'input.qty') return qtyInput;
		if (sel === '.single_add_to_cart_button') return submitBtn;
		if (sel === 'select[name="attribute_pa_license"]') return selectAttr;
		return null;
	};

	const purchaseBox = new FakeEl('div');
	purchaseBox.setAttribute('data-product-id', '77');
	purchaseBox.setAttribute('data-product-type', productType);
	purchaseBox.querySelector = (sel) => (sel === 'form.cart' ? cartForm : null);
	purchaseBox.querySelectorAll = (sel) => (sel === '.quantity' ? [qtyBox] : []);

	const tierBtn = new FakeEl('button');
	tierBtn.setAttribute('data-neora-select-variation', '1');
	tierBtn.setAttribute('data-tier-label', 'Enterprise');
	tierBtn.setAttribute('data-attributes', JSON.stringify({ attribute_pa_license: 'enterprise' }));
	tierBtn.setAttribute('aria-pressed', 'false');

	const tierGrid = new FakeEl('div');
	tierGrid.querySelectorAll = (sel) => (sel === '[data-neora-select-variation="1"]' ? [tierBtn] : []);

	const statusEl = new FakeEl('p');

	const fakeDoc = {
		readyState: 'complete',
		createElement: (tag) => new FakeEl(tag),
		querySelector: (sel) => {
			if (sel === '[data-neora-product-purchase="1"]') return purchaseBox;
			if (sel === '[data-neora-product-gallery="1"]') return galleryBox;
			if (sel === '[data-neora-tier-grid="1"]') return tierGrid;
			if (sel === '[data-neora-product-status="1"]') return statusEl;
			return null;
		},
		dispatchEvent: (ev) => { dispatched.push(ev); return true; },
	};

	class FakeEvent {
		constructor(type) { this.type = type; }
	}
	class FakeCustomEvent {
		constructor(type, init = {}) { this.type = type; this.detail = init.detail || null; }
	}

	const fakeWin = { Event: FakeEvent, CustomEvent: FakeCustomEvent };

	return {
		fakeDoc,
		fakeWin,
		mainImage,
		thumb1,
		thumb2,
		qtyBox,
		qtyInput,
		selectAttr,
		tierBtn,
		cartForm,
		submitBtn,
		statusEl,
		dispatched,
	};
}

test('initProductActions switches gallery thumbnails, clamps quantity stepper, and syncs pricing tiers', () => {
	const { fakeDoc, fakeWin, mainImage, thumb1, thumb2, qtyBox, qtyInput, selectAttr, tierBtn } = createProductFixture({ productType: 'variable' });
	const controller = initProductActions({ document: fakeDoc, window: fakeWin });

	// Gallery thumbnail switch
	for (const fn of thumb2.listeners.get('click') || []) fn({});
	assert.equal(mainImage.src, 'https://example.test/second.jpg');
	assert.equal(mainImage.alt, 'Second View');
	assert.equal(thumb2.getAttribute('aria-pressed'), 'true');
	assert.equal(thumb1.getAttribute('aria-pressed'), 'false');

	// Quantity stepper buttons added and clamped at max 3
	const decBtn = qtyBox.children[0];
	const incBtn = qtyBox.children[2];
	for (const fn of incBtn.listeners.get('click') || []) fn({});
	for (const fn of incBtn.listeners.get('click') || []) fn({});
	for (const fn of incBtn.listeners.get('click') || []) fn({});
	assert.equal(qtyInput.value, '3');
	for (const fn of decBtn.listeners.get('click') || []) fn({});
	assert.equal(qtyInput.value, '2');

	// Tier click updates variation select
	let selectChanges = 0;
	selectAttr.addEventListener('change', () => { selectChanges += 1; });
	for (const fn of tierBtn.listeners.get('click') || []) fn({});
	assert.equal(selectAttr.value, 'enterprise');
	assert.equal(selectChanges, 1);
	assert.equal(tierBtn.getAttribute('aria-pressed'), 'true');

	controller.destroy();
});

test('initProductActions submits simple products via Store API with 403 Nonce retry and bypasses forms with custom inputs', async () => {
	const customField = { name: 'neora_brief_notes', type: 'text' };
	const fixtureWithCustom = createProductFixture({ productType: 'simple', extraInputs: [customField] });
	assert.equal(hasThirdPartyFormInputs(fixtureWithCustom.cartForm), true);

	const fixture = createProductFixture({ productType: 'simple' });
	assert.equal(hasThirdPartyFormInputs(fixture.cartForm), false);

	let attempts = 0;
	const controller = initProductActions({
		document: fixture.fakeDoc,
		window: fixture.fakeWin,
		config: {
			storeCartUrl: 'https://example.test/wp-json/wc/store/v1/cart',
			storeAddItemUrl: 'https://example.test/wp-json/wc/store/v1/cart/add-item',
			nonce: 'old-n',
		},
		fetch: async (url) => {
			if (url.endsWith('/add-item')) {
				attempts += 1;
				if (attempts === 1) {
					return { ok: false, status: 403, headers: new Headers(), json: async () => ({}) };
				}
				return {
					ok: true,
					status: 200,
					headers: new Headers({ Nonce: 'fresh-n2' }),
					json: async () => ({ items_count: 1 }),
				};
			}
			return {
				ok: true,
				status: 200,
				headers: new Headers({ Nonce: 'fresh-n1' }),
				json: async () => ({ items_count: 0 }),
			};
		},
	});

	const ok = await controller.submitSimplePurchase();
	assert.equal(ok, true);
	assert.equal(attempts, 2);
	assert.equal(controller.getNonce(), 'fresh-n2');
	assert.equal(fixture.dispatched.length, 1);
	assert.equal(fixture.dispatched[0].type, 'added_to_cart');
	assert.equal(fixture.dispatched[0].detail.productId, 77);
	controller.destroy();
});
