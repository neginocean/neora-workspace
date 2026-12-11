import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { NEORA_CHILD_VERSION, bootNeoraChild, initPortfolioFilters } from '../../src/main.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const childRoot = path.resolve(__dirname, '../..');

test('Phase 0 child starter JS entry exports version and marks root ready', () => {
	assert.equal(NEORA_CHILD_VERSION, '0.2.0');

	const attrs = new Map();
	const fakeDoc = {
		documentElement: {
			setAttribute(name, value) {
				attrs.set(name, value);
			},
		},
	};

	assert.equal(bootNeoraChild(fakeDoc), true);
	assert.equal(attrs.get('data-neora-child-ready'), '1');
});

test('Phase 0 child starter declares Template: neora-theme', () => {
	const style = fs.readFileSync(path.join(childRoot, 'style.css'), 'utf8');
	assert.match(style, /Template:\s*neora-theme/);
});

test('Phase 3 child starter supplies valid design-system/tokens.json override manifest', () => {
	const manifestPath = path.join(childRoot, 'design-system/tokens.json');
	assert.equal(fs.existsSync(manifestPath), true);
	const parsed = JSON.parse(fs.readFileSync(manifestPath, 'utf8'));
	assert.equal(typeof parsed.primitive, 'object');
	assert.equal(typeof parsed.semantic, 'object');
});

test('Phase 7 child starter provides custom component, override, showcase template, and override CSS', () => {
	for (const rel of [
		'functions.php',
		'components/child/cta-banner.php',
		'components/primitives/badge.php',
		'page-templates/template-client-showcase.php',
	]) {
		assert.equal(fs.existsSync(path.join(childRoot, rel)), true, `Missing ${rel}`);
	}

	const css = fs.readFileSync(path.join(childRoot, 'src/styles/main.css'), 'utf8');
	assert.match(css, /@layer\s+neora\.overrides/);
	assert.match(css, /\.neora-child-cta/);
});


test('Neora Studio homepage template and reusable component set are present', () => {
  for (const rel of [
    'page-templates/template-neora-home.php',
    'components/child/home-hero.php',
    'components/child/section-heading.php',
    'components/child/project-card.php',
    'components/child/service-card.php',
    'components/child/feature-item.php',
    'components/child/process-step.php',
    'components/child/final-cta.php',
  ]) {
    assert.equal(fs.existsSync(path.join(childRoot, rel)), true, `Missing ${rel}`);
  }
});

test('Neora Studio multi-page templates, components, and helpers exist while preserving tokens.json', () => {
  for (const rel of [
    'inc/studio-data.php',
    'components/child/page-hero.php',
    'components/child/article-card.php',
    'components/child/service-detail.php',
    'components/child/insights-archive.php',
    'page-templates/template-neora-account.php',
    'page-templates/template-neora-about.php',
    'page-templates/template-neora-services.php',
    'page-templates/template-neora-portfolio.php',
    'page-templates/template-neora-project.php',
    'page-templates/template-neora-contact.php',
    'page-templates/template-neora-insights.php',
    'home.php',
    'archive.php',
    'single.php',
  ]) {
    assert.equal(fs.existsSync(path.join(childRoot, rel)), true, `Missing ${rel}`);
  }

  const tokens = JSON.parse(fs.readFileSync(path.join(childRoot, 'design-system/tokens.json'), 'utf8'));
  assert.equal(tokens.primitive['color-brand-500'], '#4f8df7');
  assert.equal(tokens.primitive['color-ink'], '#14243b');
});

test('initPortfolioFilters toggles active button states and item visibility by category', () => {
  const mkBtn = (key, active = false) => {
    const cls = new Set(active ? ['is-active'] : []);
    const attrs = new Map([['data-ns-filter', key], ['aria-pressed', active ? 'true' : 'false']]);
    return {
      getAttribute: (k) => attrs.get(k) || '',
      setAttribute: (k, v) => attrs.set(k, v),
      classList: { toggle: (c, on) => (on ? cls.add(c) : cls.delete(c)), has: (c) => cls.has(c) },
      closest: () => null,
    };
  };
  const mkItem = (cat) => {
    const attrs = new Map([['data-category', cat]]);
    return {
      getAttribute: (k) => attrs.get(k) || '',
      setAttribute: (k, v) => attrs.set(k, v),
      removeAttribute: (k) => attrs.delete(k),
      isHidden: () => attrs.has('hidden'),
    };
  };

  const btnAll = mkBtn('all', true);
  const btnBrand = mkBtn('brand', false);
  btnBrand.closest = () => btnBrand;
  const itemA = mkItem('digital');
  const itemB = mkItem('brand');
  const statusEl = { textContent: '' };
  let clickHandler = null;
  const group = {
    getAttribute: (k) => (k === 'data-ns-filter-group' ? 'portfolio' : ''),
    querySelectorAll: () => [btnAll, btnBrand],
    addEventListener: (_t, fn) => { clickHandler = fn; },
    removeEventListener: () => {},
  };
  const fakeRoot = {
    querySelectorAll: (sel) => {
      if (sel === '[data-ns-filter-group]') return [group];
      if (sel === '[data-ns-filter-item]') return [itemA, itemB];
      return [];
    },
    querySelector: (sel) => (sel === '[data-ns-filter-status="portfolio"]' ? statusEl : null),
  };

  initPortfolioFilters(fakeRoot);
  clickHandler({ target: btnBrand });
  assert.equal(btnBrand.classList.has('is-active'), true);
  assert.equal(btnAll.classList.has('is-active'), false);
  assert.equal(itemA.isHidden(), true);
  assert.equal(itemB.isHidden(), false);
  assert.equal(statusEl.textContent, '1 items shown');
});


test('Neora Studio custom site header, footer, and logo size constraints exist', () => {
  for (const rel of [
    'template-parts/site-header.php',
    'template-parts/site-footer.php',
  ]) {
    assert.equal(fs.existsSync(path.join(childRoot, rel)), true, `Missing ${rel}`);
  }
  const headerPhp = fs.readFileSync(path.join(childRoot, 'template-parts/site-header.php'), 'utf8');
  assert.match(headerPhp, /data-neora-header="1"/);
  assert.match(headerPhp, /data-neora-nav-toggle="1"/);
  assert.match(headerPhp, /data-neora-nav="1"/);
  const css = fs.readFileSync(path.join(childRoot, 'src/styles/main.css'), 'utf8');
  assert.match(css, /\.ns-brand\s+\.custom-logo/);
  assert.match(css, /max-block-size:\s*34px/);
  assert.match(css, /\.ns-footer__grid/);
});
