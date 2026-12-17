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

test('initProductActions pages vertical gallery rail and controls accessible lightbox', () => {
	class FakeEl {
		constructor(tagName = 'div') {
			this.tagName = tagName.toUpperCase();
			this.children = [];
			this.attributes = new Map();
			this.listeners = new Map();
			this.classList = {
				set: new Set(),
				toggle: (name, force) => {
					if (force) this.classList.set.add(name);
					else this.classList.set.delete(name);
				},
			};
			this._text = '';
			this.disabled = false;
			this.focused = false;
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
		focus() { this.focused = true; }
		querySelector() { return null; }
		querySelectorAll() { return []; }
	}

	const thumbs = [1, 2, 3, 4, 5].map((n) => {
		const btn = new FakeEl('button');
		btn.setAttribute('data-neora-gallery-thumb', '1');
		btn.setAttribute('data-large-src', `https://example.test/lg-${n}.jpg`);
		btn.setAttribute('data-full-src', `https://example.test/full-${n}.jpg`);
		btn.setAttribute('data-large-alt', `Preview ${n}`);
		btn.setAttribute('aria-pressed', n === 1 ? 'true' : 'false');
		return btn;
	});

	const mainImage = new FakeEl('img');
	mainImage.src = 'https://example.test/lg-1.jpg';
	const railPrev = new FakeEl('button');
	const railNext = new FakeEl('button');
	const lbOpen = new FakeEl('button');
	const lbClose = new FakeEl('button');
	const lbPrev = new FakeEl('button');
	const lbNext = new FakeEl('button');
	const lbImg = new FakeEl('img');
	const lbCounter = new FakeEl('span');

	const lightbox = new FakeEl('div');
	lightbox.setAttribute('hidden', 'hidden');
	lightbox.querySelector = (sel) => {
		if (sel === '[data-neora-lightbox-img="1"]') return lbImg;
		if (sel === '[data-neora-lightbox-counter="1"]') return lbCounter;
		if (sel === '[data-neora-lightbox-prev="1"]') return lbPrev;
		if (sel === '[data-neora-lightbox-next="1"]') return lbNext;
		return null;
	};
	lightbox.querySelectorAll = (sel) => (sel === '[data-neora-lightbox-close="1"]' ? [lbClose] : []);

	const galleryBox = new FakeEl('div');
	galleryBox.querySelector = (sel) => {
		if (sel === '[data-neora-main-image="1"]') return mainImage;
		if (sel === '[data-neora-rail-prev="1"]') return railPrev;
		if (sel === '[data-neora-rail-next="1"]') return railNext;
		if (sel === '[data-neora-lightbox="1"]') return lightbox;
		if (sel === '[data-neora-lightbox-open="1"]') return lbOpen;
		return null;
	};
	galleryBox.querySelectorAll = (sel) => (sel === '[data-neora-gallery-thumb="1"]' ? thumbs : []);

	const docListeners = new Map();
	const fakeDoc = {
		readyState: 'complete',
		activeElement: lbOpen,
		querySelector: (sel) => (sel === '[data-neora-product-gallery="1"]' ? galleryBox : null),
		addEventListener: (type, fn) => {
			if (!docListeners.has(type)) docListeners.set(type, new Set());
			docListeners.get(type).add(fn);
		},
		removeEventListener: (type, fn) => docListeners.get(type)?.delete(fn),
	};

	const controller = initProductActions({ document: fakeDoc, window: {} });

	// Initial window: thumbs 0..3 visible, thumb 4 hidden
	assert.equal(thumbs[4].getAttribute('hidden'), 'hidden');
	assert.equal(railPrev.disabled, true);
	assert.equal(railNext.disabled, false);

	// Advance rail window
	for (const fn of railNext.listeners.get('click') || []) fn({});
	assert.equal(thumbs[0].getAttribute('hidden'), 'hidden');
	assert.equal(thumbs[4].getAttribute('hidden'), null);
	assert.equal(railPrev.disabled, false);
	assert.equal(railNext.disabled, true);

	// Open lightbox and navigate to next image
	for (const fn of lbOpen.listeners.get('click') || []) fn({});
	assert.equal(lightbox.getAttribute('hidden'), null);
	assert.equal(lbImg.src, 'https://example.test/full-1.jpg');
	assert.equal(lbCounter.textContent, '1 / 5');
	assert.equal(lbClose.focused, true);

	for (const fn of lbNext.listeners.get('click') || []) fn({});
	assert.equal(lbImg.src, 'https://example.test/full-2.jpg');
	assert.equal(lbCounter.textContent, '2 / 5');
	assert.equal(mainImage.src, 'https://example.test/lg-2.jpg');

	// Escape closes lightbox and restores focus to trigger
	for (const fn of docListeners.get('keydown') || []) fn({ key: 'Escape', preventDefault() {} });
	assert.equal(lightbox.getAttribute('hidden'), 'hidden');
	assert.equal(lbOpen.focused, true);

	controller.destroy();
});

test('initProductActions switches custom ARIA tabs via click and RTL/LTR keyboard arrows', () => {
	class FakeEl {
		constructor(tagName = 'div') {
			this.tagName = tagName.toUpperCase();
			this.attributes = new Map();
			this.listeners = new Map();
			this.classList = {
				set: new Set(),
				toggle: (name, force) => {
					if (force) this.classList.set.add(name);
					else this.classList.set.delete(name);
				},
			};
			this._text = '';
			this.focused = false;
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
		focus() { this.focused = true; }
	}

	const ids = ['description', 'features', 'technical'];
	const tabBtns = ids.map((id, idx) => {
		const b = new FakeEl('button');
		b.textContent = id;
		b.setAttribute('data-neora-tab-trigger', id);
		b.setAttribute('aria-selected', idx === 0 ? 'true' : 'false');
		b.setAttribute('tabindex', idx === 0 ? '0' : '-1');
		return b;
	});
	const tabPanels = ids.map((id, idx) => {
		const p = new FakeEl('div');
		p.setAttribute('data-neora-tab-panel', id);
		if (idx !== 0) p.setAttribute('hidden', 'hidden');
		return p;
	});

	const tabsRoot = new FakeEl('div');
	tabsRoot.querySelectorAll = (sel) => {
		if (sel === '[data-neora-tab-trigger]') return tabBtns;
		if (sel === '[data-neora-tab-panel]') return tabPanels;
		return [];
	};

	const statusEl = new FakeEl('p');
	const fakeDoc = {
		readyState: 'complete',
		documentElement: { getAttribute: () => 'ltr' },
		querySelector: (sel) => {
			if (sel === '[data-neora-tabs="1"]') return tabsRoot;
			if (sel === '[data-neora-product-status="1"]') return statusEl;
			return null;
		},
	};

	const controller = initProductActions({ document: fakeDoc, window: {} });

	// Click second tab
	for (const fn of tabBtns[1].listeners.get('click') || []) fn({});
	assert.equal(tabBtns[0].getAttribute('aria-selected'), 'false');
	assert.equal(tabBtns[1].getAttribute('aria-selected'), 'true');
	assert.equal(tabBtns[1].getAttribute('tabindex'), '0');
	assert.equal(tabPanels[0].getAttribute('hidden'), 'hidden');
	assert.equal(tabPanels[1].getAttribute('hidden'), null);

	// ArrowRight moves to third tab and focuses it
	for (const fn of tabBtns[1].listeners.get('keydown') || []) fn({ key: 'ArrowRight', preventDefault() {} });
	assert.equal(tabBtns[2].getAttribute('aria-selected'), 'true');
	assert.equal(tabBtns[2].focused, true);
	assert.equal(tabPanels[2].getAttribute('hidden'), null);

	// Home returns to first tab
	for (const fn of tabBtns[2].listeners.get('keydown') || []) fn({ key: 'Home', preventDefault() {} });
	assert.equal(tabBtns[0].getAttribute('aria-selected'), 'true');
	assert.equal(tabPanels[0].getAttribute('hidden'), null);

	controller.destroy();
});

test('initProductActions controls review carousel, related 4-card paging, and mobile sticky CTA sync', async () => {
	class FakeEl {
		constructor(tagName = 'div') {
			this.tagName = tagName.toUpperCase();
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
			this.disabled = false;
			this.scrolled = false;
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
		scrollIntoView() { this.scrolled = true; }
		querySelector() { return null; }
		querySelectorAll() { return []; }
	}

	// Reviews fixture
	const slides = [0, 1].map((idx) => {
		const el = new FakeEl('blockquote');
		el.setAttribute('data-neora-review-slide', String(idx));
		if (idx !== 0) el.setAttribute('hidden', 'hidden');
		return el;
	});
	const dots = [0, 1].map((idx) => {
		const el = new FakeEl('button');
		el.setAttribute('data-neora-review-dot', String(idx));
		el.setAttribute('aria-pressed', idx === 0 ? 'true' : 'false');
		return el;
	});
	const revPrev = new FakeEl('button');
	const revNext = new FakeEl('button');
	const revToggle = new FakeEl('button');
	const revPanel = new FakeEl('div');
	revPanel.setAttribute('hidden', 'hidden');

	const reviewsRoot = new FakeEl('section');
	reviewsRoot.querySelector = (sel) => {
		if (sel === '[data-neora-review-prev="1"]') return revPrev;
		if (sel === '[data-neora-review-next="1"]') return revNext;
		if (sel === '[data-neora-review-toggle="1"]') return revToggle;
		if (sel === '[data-neora-review-panel="1"]') return revPanel;
		return null;
	};
	reviewsRoot.querySelectorAll = (sel) => {
		if (sel === '[data-neora-review-slide]') return slides;
		if (sel === '[data-neora-review-dot]') return dots;
		return [];
	};

	// Related 6 items -> page size 4
	const relItems = [0, 1, 2, 3, 4, 5].map((idx) => {
		const li = new FakeEl('li');
		li.setAttribute('data-neora-related-item', String(idx));
		return li;
	});
	const relPrev = new FakeEl('button');
	const relNext = new FakeEl('button');
	const relatedRoot = new FakeEl('section');
	relatedRoot.querySelector = (sel) => {
		if (sel === '[data-neora-related-prev="1"]') return relPrev;
		if (sel === '[data-neora-related-next="1"]') return relNext;
		return null;
	};
	relatedRoot.querySelectorAll = (sel) => (sel === '[data-neora-related-item]' ? relItems : []);

	// Variable sticky bar sync fixture
	const varInput = new FakeEl('input');
	varInput.value = '';
	const mainSubmit = new FakeEl('button');
	mainSubmit.textContent = 'Add to Bag';
	const cartForm = new FakeEl('form');
	cartForm.querySelector = (sel) => {
		if (sel === '.single_add_to_cart_button') return mainSubmit;
		if (sel === 'input[name="variation_id"]') return varInput;
		return null;
	};
	const purchaseBox = new FakeEl('div');
	purchaseBox.setAttribute('data-product-id', '91');
	purchaseBox.setAttribute('data-product-type', 'variable');
	purchaseBox.querySelector = (sel) => (sel === 'form.cart' ? cartForm : null);

	const stickyCta = new FakeEl('button');
	const stickyCtaLabel = new FakeEl('span');
	const stickyBar = new FakeEl('div');
	stickyBar.querySelector = (sel) => {
		if (sel === '[data-neora-sticky-cta="1"]') return stickyCta;
		if (sel === '[data-neora-sticky-cta-label="1"]') return stickyCtaLabel;
		return null;
	};

	const fakeDoc = {
		readyState: 'complete',
		querySelector: (sel) => {
			if (sel === '[data-neora-reviews="1"]') return reviewsRoot;
			if (sel === '[data-neora-related-carousel="1"]') return relatedRoot;
			if (sel === '[data-neora-product-purchase="1"]') return purchaseBox;
			if (sel === '[data-neora-sticky-bar="1"]') return stickyBar;
			return null;
		},
	};

	const controller = initProductActions({ document: fakeDoc, window: {} });

	// Reviews carousel + composer toggle
	for (const fn of revNext.listeners.get('click') || []) fn({});
	assert.equal(slides[0].getAttribute('hidden'), 'hidden');
	assert.equal(slides[1].getAttribute('hidden'), null);
	assert.equal(dots[1].getAttribute('aria-pressed'), 'true');

	for (const fn of revToggle.listeners.get('click') || []) fn({});
	assert.equal(revPanel.getAttribute('hidden'), null);
	assert.equal(revToggle.getAttribute('aria-expanded'), 'true');

	// Related 4-card window paging
	assert.equal(relItems[3].getAttribute('hidden'), null);
	assert.equal(relItems[4].getAttribute('hidden'), 'hidden');
	assert.equal(relPrev.disabled, true);
	assert.equal(relNext.disabled, false);

	for (const fn of relNext.listeners.get('click') || []) fn({});
	assert.equal(relItems[0].getAttribute('hidden'), 'hidden');
	assert.equal(relItems[4].getAttribute('hidden'), null);
	assert.equal(relItems[5].getAttribute('hidden'), null);
	assert.equal(relPrev.disabled, false);
	assert.equal(relNext.disabled, true);

	// Sticky bar scrolls to variable options when no variation selected
	for (const fn of stickyCta.listeners.get('click') || []) await fn({});
	assert.equal(purchaseBox.scrolled, true);

	// Sticky bar mirrors variation selection label
	varInput.value = '501';
	controller.syncStickyBarState();
	assert.equal(stickyCtaLabel.textContent, 'Add to Bag');

	controller.destroy();
});
