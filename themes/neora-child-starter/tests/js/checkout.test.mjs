import test from 'node:test';
import assert from 'node:assert/strict';
import { initCheckoutExperience } from '../../src/components/checkout.js';

function createCheckoutFixture() {
	const dispatched = [];
	const jqHandlers = new Map();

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
			this.name = '';
			this.type = '';
			this.value = '';
			this.checked = false;
			this.disabled = false;
			this._text = '';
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
		querySelector() { return null; }
		querySelectorAll() { return []; }
		dispatchEvent(ev) {
			for (const fn of this.listeners.get(ev.type) || []) fn(ev);
			return true;
		}
	}

	const qtyInput = new FakeEl('input');
	qtyInput.type = 'number';
	qtyInput.value = '1';
	qtyInput.setAttribute('min', '0');
	qtyInput.setAttribute('max', '2');
	qtyInput.setAttribute('step', '1');

	const qtyBox = new FakeEl('div');
	qtyBox.children.push(qtyInput);
	qtyBox.querySelector = (sel) => (sel === 'input.qty' ? qtyInput : null);

	const updateBtn = new FakeEl('button');
	updateBtn.name = 'update_cart';
	updateBtn.disabled = true;

	const radioA = new FakeEl('input');
	radioA.name = 'payment_method';
	radioA.checked = true;
	const liA = new FakeEl('li');
	liA.querySelector = (sel) => (sel === 'input[name="payment_method"]' ? radioA : null);

	const radioB = new FakeEl('input');
	radioB.name = 'payment_method';
	radioB.checked = false;
	const liB = new FakeEl('li');
	liB.querySelector = (sel) => (sel === 'input[name="payment_method"]' ? radioB : null);

	const shell = new FakeEl('div');
	shell.querySelector = (sel) => (sel === 'button[name="update_cart"]' ? updateBtn : null);
	shell.querySelectorAll = (sel) => {
		if (sel === '.woocommerce-cart-form .quantity') return [qtyBox];
		if (sel === 'li.wc_payment_method') return [liA, liB];
		return [];
	};

	const fakeDoc = {
		readyState: 'complete',
		body: new FakeEl('body'),
		createElement: (tag) => new FakeEl(tag),
		querySelector: (sel) => (sel === '[data-neora-commerce-shell="1"]' ? shell : null),
		dispatchEvent: (ev) => { dispatched.push(ev); return true; },
	};

	class FakeEvent {
		constructor(type) { this.type = type; }
	}
	class FakeCustomEvent {
		constructor(type) { this.type = type; }
	}

	const fakeJQuery = () => ({
		on: (events, fn) => jqHandlers.set(events, fn),
		off: () => jqHandlers.clear(),
	});

	const fakeWin = {
		Event: FakeEvent,
		CustomEvent: FakeCustomEvent,
		jQuery: fakeJQuery,
	};

	return {
		fakeDoc,
		fakeWin,
		shell,
		qtyBox,
		qtyInput,
		updateBtn,
		radioA,
		radioB,
		liA,
		liB,
		dispatched,
		jqHandlers,
	};
}

test('initCheckoutExperience adds cart quantity steppers, enables update_cart, highlights payment methods, and syncs mini-cart', () => {
	const { fakeDoc, fakeWin, shell, qtyBox, qtyInput, updateBtn, radioA, radioB, liA, liB, dispatched } = createCheckoutFixture();

	const controller = initCheckoutExperience({ document: fakeDoc, window: fakeWin });
	assert.equal(qtyBox.children.length, 3);
	assert.equal(liA.classList.contains('is-selected-method'), true);
	assert.equal(liB.classList.contains('is-selected-method'), false);

	// Click + stepper twice (clamps at max 2 and enables update_cart)
	const incBtn = qtyBox.children[2];
	for (const fn of incBtn.listeners.get('click') || []) fn({});
	for (const fn of incBtn.listeners.get('click') || []) fn({});
	assert.equal(qtyInput.value, '2');
	assert.equal(updateBtn.disabled, false);

	// Switch selected payment method
	radioA.checked = false;
	radioB.checked = true;
	for (const fn of shell.listeners.get('change') || []) fn({ target: radioB });
	assert.equal(liA.classList.contains('is-selected-method'), false);
	assert.equal(liB.classList.contains('is-selected-method'), true);

	// WooCommerce fragment refresh dispatches neora:cart:refresh for Phase 1 mini-cart
	controller.triggerCartFragmentRefresh();
	assert.equal(dispatched.some((e) => e.type === 'neora:cart:refresh'), true);

	controller.destroy();
});
