import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { NEORA_THEME_VERSION, bootNeoraTheme } from '../../src/main.js';
import { initNavigation } from '../../src/modules/navigation.js';
import { initModals } from '../../src/components/modal.js';
import { initCoreAuthSurfaces, setAuthStatus } from '../../src/components/core-auth.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const themeRoot = path.resolve(__dirname, '../..');

function createFakeDom({ reducedMotion = false } = {}) {
	const docAttrs = new Map();
	const toggleAttrs = new Map([
		['aria-expanded', 'false'],
		['aria-controls', 'neora-primary-nav'],
	]);
	const navAttrs = new Map();
	const listeners = new Map();
	const toggleListeners = new Map();
	let toggleFocused = false;

	const navEl = {
		id: 'neora-primary-nav',
		setAttribute(name, value) {
			navAttrs.set(name, value);
		},
		removeAttribute(name) {
			navAttrs.delete(name);
		},
		getAttribute(name) {
			return navAttrs.get(name) ?? null;
		},
		contains(target) {
			return target === navEl;
		},
	};

	const toggleEl = {
		setAttribute(name, value) {
			toggleAttrs.set(name, value);
		},
		getAttribute(name) {
			return toggleAttrs.get(name) ?? null;
		},
		contains(target) {
			return target === toggleEl;
		},
		focus() {
			toggleFocused = true;
		},
		addEventListener(type, fn) {
			toggleListeners.set(type, fn);
		},
		removeEventListener(type) {
			toggleListeners.delete(type);
		},
	};

	const root = {
		documentElement: {
			setAttribute(name, value) {
				docAttrs.set(name, value);
			},
		},
		defaultView: {
			matchMedia() {
				return { matches: reducedMotion };
			},
		},
		querySelector(selector) {
			if (selector === '[data-neora-nav-toggle]') {
				return toggleEl;
			}
			if (selector === '[data-neora-nav]') {
				return navEl;
			}
			return null;
		},
		getElementById(id) {
			return id === 'neora-primary-nav' ? navEl : null;
		},
		addEventListener(type, fn) {
			listeners.set(type, fn);
		},
		removeEventListener(type) {
			listeners.delete(type);
		},
	};

	return {
		root,
		docAttrs,
		toggleAttrs,
		navAttrs,
		navEl,
		toggleEl,
		listeners,
		toggleListeners,
		wasToggleFocused: () => toggleFocused,
	};
}

test('Phase 2 theme JS entry exports version, sets motion state, and boots cleanly', () => {
	assert.equal(NEORA_THEME_VERSION, '0.1.0');
	const dom = createFakeDom({ reducedMotion: true });
	assert.equal(bootNeoraTheme(dom.root), true);
	assert.equal(dom.docAttrs.get('data-neora-theme-ready'), '1');
	assert.equal(dom.docAttrs.get('data-neora-motion'), 'reduced');
});

test('Phase 2 navigation controller manages aria-expanded, Escape restore focus, and outside clicks', () => {
	const dom = createFakeDom();
	const nav = initNavigation(dom.root);
	assert.ok(nav);
	assert.equal(nav.isOpen(), false);

	// Toggle open via click handler
	dom.toggleListeners.get('click')();
	assert.equal(nav.isOpen(), true);
	assert.equal(dom.toggleAttrs.get('aria-expanded'), 'true');
	assert.equal(dom.navAttrs.get('data-neora-nav-open'), '1');

	// Escape closes navigation and restores focus to toggle button
	dom.listeners.get('keydown')({ key: 'Escape' });
	assert.equal(nav.isOpen(), false);
	assert.equal(dom.toggleAttrs.get('aria-expanded'), 'false');
	assert.equal(dom.navAttrs.has('data-neora-nav-open'), false);
	assert.equal(dom.wasToggleFocused(), true);

	// Outside click closes open menu
	nav.open();
	assert.equal(nav.isOpen(), true);
	dom.listeners.get('click')({ target: {} });
	assert.equal(nav.isOpen(), false);

	nav.destroy();
});

test('Theme provides classic templates, PHP kernel infrastructure, and ordered CSS cascade layers', () => {
	for (const rel of [
		'index.php',
		'header.php',
		'footer.php',
		'template-parts/site-header.php',
		'template-parts/site-footer.php',
		'template-parts/content-none.php',
		'inc/Core/ThemeKernel.php',
		'inc/Assets/AssetManager.php',
		'inc/Templates/TemplateLocator.php',
		'inc/Compat/SeoCompat.php',
		'inc/Compat/LocaleContext.php',
		'inc/helpers.php',
		'inc/DesignSystem/DesignSystemEngine.php',
		'inc/DesignSystem/TokenCompiler.php',
		'inc/DesignSystem/TokenSanitizer.php',
		'design-system/tokens.default.json',
		'src/styles/layers/tokens.css',
		'inc/Composition/PageComposer.php',
		'inc/Composition/ShortcodeRegistry.php',
		'page.php',
		'single.php',
		'archive.php',
		'page-templates/template-landing.php',
		'page-templates/template-canvas.php',
		'inc/Integration/CorePresentationAdapter.php',
		'inc/Integration/CoreSurfaceRenderer.php',
		'components/core/auth.php',
		'components/core/account.php',
		'src/components/core-auth.js',
	]) {
		assert.equal(fs.existsSync(path.join(themeRoot, rel)), true, `Missing ${rel}`);
	}

	const css = fs.readFileSync(path.join(themeRoot, 'src/styles/main.css'), 'utf8');
	assert.match(
		css,
		/@layer\s+neora\.reset,\s*neora\.tokens,\s*neora\.primitives,\s*neora\.components,\s*neora\.sections,\s*neora\.utilities,\s*neora\.overrides;/
	);
});

test('Phase 3 design-system tokens.default.json defines 4-tier schema and CSS layer import', () => {
	const schema = JSON.parse(
		fs.readFileSync(path.join(themeRoot, 'design-system/tokens.default.json'), 'utf8')
	);
	for (const tier of ['primitive', 'semantic', 'component', 'breakpoints', 'responsive', 'directions']) {
		assert.equal(typeof schema[tier], 'object', `Missing token tier: ${tier}`);
	}

	const css = fs.readFileSync(path.join(themeRoot, 'src/styles/main.css'), 'utf8');
	assert.match(css, /@import\s+url\(["']\.\/layers\/tokens\.css["']\)\s+layer\(neora\.tokens\);/);
});

test('Phase 4 conditional modal controller opens, closes on Escape, and restores focus', () => {
	const modalAttrs = new Map([['aria-hidden', 'true'], ['hidden', '']]);
	let closeFocused = false;
	let triggerFocused = false;
	const listeners = new Map();

	const closeBtn = {
		getAttribute: (name) => (name === 'data-neora-modal-close' ? 'demo-modal' : null),
		closest: (sel) => (sel === '[data-neora-modal-close]' ? closeBtn : null),
		focus: () => { closeFocused = true; },
	};
	const triggerBtn = {
		getAttribute: (name) => (name === 'data-neora-modal-open' ? 'demo-modal' : null),
		closest: (sel) => (sel === '[data-neora-modal-open]' ? triggerBtn : null),
		focus: () => { triggerFocused = true; },
	};
	const modalEl = {
		id: 'demo-modal',
		setAttribute: (k, v) => modalAttrs.set(k, v),
		removeAttribute: (k) => modalAttrs.delete(k),
		querySelector: () => closeBtn,
	};

	const fakeDoc = {
		querySelectorAll: () => [],
		getElementById: (id) => (id === 'demo-modal' ? modalEl : null),
		addEventListener: (type, fn) => listeners.set(type, fn),
		removeEventListener: (type) => listeners.delete(type),
	};

	const controller = initModals(fakeDoc);
	assert.ok(controller);

	listeners.get('click')({ target: triggerBtn });
	assert.equal(modalAttrs.get('aria-hidden'), 'false');
	assert.equal(modalAttrs.has('hidden'), false);
	assert.equal(closeFocused, true);

	listeners.get('keydown')({ key: 'Escape' });
	assert.equal(modalAttrs.get('aria-hidden'), 'true');
	assert.equal(modalAttrs.has('hidden'), true);
	assert.equal(triggerFocused, true);

	controller.destroy();
});

test('Phase 4 imports primitives, components, and sections CSS cascade layers', () => {
	const css = fs.readFileSync(path.join(themeRoot, 'src/styles/main.css'), 'utf8');
	assert.match(css, /layer\(neora\.primitives\)/);
	assert.match(css, /layer\(neora\.components\)/);
	assert.match(css, /layer\(neora\.sections\)/);
});

test('Phase 6 Core auth JS bridge handles OTP completion and safe status announcements', () => {
	const statusAttrs = new Map([['hidden', '']]);
	const statusEl = {
		textContent: '',
		setAttribute: (k, v) => statusAttrs.set(k, v),
		removeAttribute: (k) => statusAttrs.delete(k),
	};
	setAuthStatus(statusEl, 'Verification code sent.', false);
	assert.equal(statusEl.textContent, 'Verification code sent.');
	assert.equal(statusAttrs.get('data-neora-status-type'), 'info');
	assert.equal(statusAttrs.has('hidden'), false);

	const hiddenInput = { value: '' };
	const listeners = new Map();
	const surface = {
		querySelector: (sel) => {
			if (sel === '[data-neora-auth-status]') return statusEl;
			if (sel === '[data-neora-otp-value]') return hiddenInput;
			return null;
		},
		addEventListener: (type, fn) => listeners.set(type, fn),
		removeEventListener: (type) => listeners.delete(type),
	};
	const fakeDoc = { querySelectorAll: () => [surface] };
	const ctrl = initCoreAuthSurfaces(fakeDoc, {});
	assert.ok(ctrl);
	listeners.get('neora:otp-complete')({ detail: { code: '654321' } });
	assert.equal(hiddenInput.value, '654321');
	ctrl.destroy();
});

test('Core auth JS bridge forwards country on OTP request and emits auth success on verify', async () => {
	const calls = [];
	const emitted = [];
	const attrs = new Map([['hidden', '']]);
	const statusAttrs = new Map([['hidden', '']]);
	const statusEl = {
		textContent: '',
		setAttribute: (k, v) => statusAttrs.set(k, v),
		removeAttribute: (k) => statusAttrs.delete(k),
	};
	const mobileInput = {
		value: '۰۹۱۲۳۴۵۶۷۸۹',
		getAttribute: (name) => (name === 'data-neora-country' ? 'IR' : ''),
	};
	const codeInput = { value: '123456' };
	const otpVerifyForm = {
		getAttribute: (name) => (name === 'data-neora-auth-form' ? 'otp-verify' : ''),
		querySelector: (sel) => (sel === '[data-neora-otp-value]' ? codeInput : null),
		removeAttribute: (k) => attrs.delete(k),
	};
	const otpRequestForm = {
		getAttribute: (name) => (name === 'data-neora-auth-form' ? 'otp-request' : ''),
		querySelector: (sel) => (sel === 'input[name="mobile"]' ? mobileInput : null),
	};
	const listeners = new Map();
	const surface = {
		getAttribute: (name) => (name === 'data-neora-redirect' ? '' : ''),
		querySelector: (sel) => {
			if (sel === '[data-neora-auth-status]') return statusEl;
			if (sel === '[data-neora-auth-form="otp-verify"]') return otpVerifyForm;
			return null;
		},
		addEventListener: (type, fn) => listeners.set(type, fn),
		removeEventListener: (type) => listeners.delete(type),
	};
	const sdk = {
		getConfig: () => ({ restBase: 'https://example.test/wp-json/neora/v1' }),
		normalizeDigits: (v) => String(v).replace(/[۰-۹]/g, (d) => String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d))),
		requestJson: async (url, opts) => {
			calls.push({ url, opts });
			return { ok: true };
		},
		emit: (_target, name, detail) => emitted.push({ name, detail }),
	};
	const ctrl = initCoreAuthSurfaces({ querySelectorAll: () => [surface] }, sdk);
	await listeners.get('submit')({ target: otpRequestForm, preventDefault() {} });
	await listeners.get('submit')({ target: otpVerifyForm, preventDefault() {} });
	assert.equal(calls.length, 2);
	assert.deepEqual(calls[0].opts.body, { mobile: '09123456789', country: 'IR' });
	assert.deepEqual(calls[1].opts.body, { mobile: '09123456789', country: 'IR', code: '123456' });
	assert.equal(emitted.length, 1);
	assert.equal(emitted[0].name, 'neora:auth-success');
	ctrl.destroy();
});
