import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { NEORA_CHILD_VERSION, bootNeoraChild, initContactFormValidation, initHeaderEnhancements, initPortfolioFilters } from '../../src/main.js';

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
  btnAll.closest = () => btnAll;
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
  assert.equal(statusEl.textContent, '1 item shown');
  clickHandler({ target: btnAll });
  assert.equal(statusEl.textContent, '2 items shown');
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

test('Phase 1 child starter defines dark theme tokens, stylesheet layer, and header theme toggle', () => {
  const tokens = JSON.parse(fs.readFileSync(path.join(childRoot, 'design-system/tokens.json'), 'utf8'));
  assert.equal(typeof tokens.themes?.dark, 'object');
  assert.equal(tokens.themes.dark['color-surface'], '#0a111e');

  assert.equal(fs.existsSync(path.join(childRoot, 'src/styles/dark-mode.css')), true);
  const darkCss = fs.readFileSync(path.join(childRoot, 'src/styles/dark-mode.css'), 'utf8');
  assert.match(darkCss, /:root\[data-neora-theme="dark"\]/);

  const mainCss = fs.readFileSync(path.join(childRoot, 'src/styles/main.css'), 'utf8');
  assert.match(mainCss, /@import\s+url\(["']\.\/dark-mode\.css["']\)\s+layer\(neora\.overrides\);/);

  const headerPhp = fs.readFileSync(path.join(childRoot, 'template-parts/site-header.php'), 'utf8');
  assert.match(headerPhp, /data-neora-theme-toggle="1"/);
});

test('Phase 2 header navigation upgrade, un-trapped account shell, and Core drawer portal exist', () => {
  const headerPhp = fs.readFileSync(path.join(childRoot, 'template-parts/site-header.php'), 'utf8');
  assert.match(headerPhp, /data-ns-nav-backdrop="1"/);
  assert.match(headerPhp, /data-neora-nav-close="1"/);
  assert.match(headerPhp, /pll_the_languages/);
  assert.match(headerPhp, /ns-lang-switch/);

  const accountPhp = fs.readFileSync(path.join(childRoot, 'page-templates/template-neora-account.php'), 'utf8');
  assert.doesNotMatch(accountPhp, /class="ns-glass-panel ns-account-shell"/);
  assert.match(accountPhp, /data-neora-account-shell="1"/);
  assert.match(accountPhp, /\$ns_logged_in\s*=/);

  const navCss = fs.readFileSync(path.join(childRoot, 'src/styles/navigation-account.css'), 'utf8');
  assert.match(navCss, /\.ns-account-shell/);
  assert.match(navCss, /backdrop-filter:\s*none/);
  assert.match(navCss, /\.ns-home\.ns-page-account/);

  const coreRoot = path.resolve(childRoot, '../../plugins/neora-core');
  const coreUiJs = fs.readFileSync(path.join(coreRoot, 'assets/frontend/neora-ui.js'), 'utf8');
  assert.match(coreUiJs, /promoteDrawer/);
  assert.match(coreUiJs, /data-neora-promoted-drawer/);
  assert.match(coreUiJs, /restoreDrawer/);

  // Test initHeaderEnhancements scroll elevation and close button interaction.
  const docAttrs = new Map();
  const headerAttrs = new Map();
  const navAttrs = new Map([['data-neora-nav-open', '1']]);
  const toggleAttrs = new Map([['aria-expanded', 'true']]);
  const backdropAttrs = new Map([['hidden', 'hidden']]);
  let toggleFocused = false;
  let scrollHandler = null;
  let closeHandler = null;

  const fakeRoot = {
    documentElement: {
      setAttribute: (k, v) => docAttrs.set(k, v),
      removeAttribute: (k) => docAttrs.delete(k),
    },
    defaultView: {
      scrollY: 40,
      addEventListener: (t, fn) => { if (t === 'scroll') scrollHandler = fn; },
      removeEventListener: () => {},
      matchMedia: () => ({ addEventListener: () => {}, removeEventListener: () => {} }),
    },
    querySelector: (sel) => {
      if (sel === '[data-neora-header]') return { setAttribute: (k, v) => headerAttrs.set(k, v), removeAttribute: (k) => headerAttrs.delete(k) };
      if (sel === '[data-neora-nav]') return { getAttribute: (k) => navAttrs.get(k) || '', removeAttribute: (k) => navAttrs.delete(k), addEventListener: () => {}, removeEventListener: () => {} };
      if (sel === '[data-neora-nav-toggle]') return { setAttribute: (k, v) => toggleAttrs.set(k, v), focus: () => { toggleFocused = true; } };
      if (sel === '[data-ns-nav-backdrop]') return { setAttribute: (k, v) => backdropAttrs.set(k, v), removeAttribute: (k) => backdropAttrs.delete(k), addEventListener: () => {}, removeEventListener: () => {} };
      if (sel === '[data-neora-nav-close]') return { addEventListener: (_t, fn) => { closeHandler = fn; }, removeEventListener: () => {} };
      return null;
    },
  };

  initHeaderEnhancements(fakeRoot);
  assert.equal(headerAttrs.get('data-ns-scrolled'), '1');
  assert.equal(docAttrs.get('data-ns-mobile-nav-open'), '1');
  assert.equal(backdropAttrs.has('hidden'), false);
  assert.equal(typeof scrollHandler, 'function');

  closeHandler();
  assert.equal(navAttrs.has('data-neora-nav-open'), false);
  assert.equal(toggleAttrs.get('aria-expanded'), 'false');
  assert.equal(docAttrs.has('data-ns-mobile-nav-open'), false);
  assert.equal(backdropAttrs.get('hidden'), 'hidden');
  assert.equal(toggleFocused, true);
});

test('Phase 3 Core Services & Portfolio CPT templates, CoverImageHelper wiring, and styles exist', () => {
  for (const rel of [
    'archive-service.php',
    'taxonomy-service_category.php',
    'single-service.php',
    'archive-neora_portfolio.php',
    'taxonomy-portfolio_category.php',
    'single-neora_portfolio.php',
    'components/child/services-archive.php',
    'components/child/portfolio-archive.php',
    'components/child/project-single.php',
    'src/styles/services-portfolio.css',
  ]) {
    assert.equal(fs.existsSync(path.join(childRoot, rel)), true, `Missing ${rel}`);
  }

  const studioData = fs.readFileSync(path.join(childRoot, 'inc/studio-data.php'), 'utf8');
  assert.match(studioData, /neora_child_get_services/);
  assert.match(studioData, /neora_child_get_service_context/);
  assert.match(studioData, /'neora_portfolio'/);
  assert.match(studioData, /neora_get_service_cover_id/);
  assert.match(studioData, /neora_get_portfolio_cover_id/);
  assert.match(studioData, /neora_get_portfolio_meta/);
  assert.match(studioData, /neora_get_service_formatted_price/);

  const homePhp = fs.readFileSync(path.join(childRoot, 'page-templates/template-neora-home.php'), 'utf8');
  assert.match(homePhp, /neora_child_get_portfolio_items/);
  assert.match(homePhp, /neora_child_get_services/);
  assert.match(homePhp, /ns-trust-grid/);

  const srvCardPhp = fs.readFileSync(path.join(childRoot, 'components/child/service-card.php'), 'utf8');
  assert.match(srvCardPhp, /ns-media-fit--/);
  assert.match(srvCardPhp, /wp_get_attachment_image/);

  const projCardPhp = fs.readFileSync(path.join(childRoot, 'components/child/project-card.php'), 'utf8');
  assert.match(projCardPhp, /ns-media-fit--/);
  assert.match(projCardPhp, /wp_get_attachment_image/);

  const mainCss = fs.readFileSync(path.join(childRoot, 'src/styles/main.css'), 'utf8');
  assert.match(mainCss, /@import\s+url\(["']\.\/services-portfolio\.css["']\)\s+layer\(neora\.overrides\);/);

  const srvCss = fs.readFileSync(path.join(childRoot, 'src/styles/services-portfolio.css'), 'utf8');
  assert.match(srvCss, /\.ns-media-fit--contain/);
  assert.match(srvCss, /\.ns-services-cards-grid/);
});

test('Phase 4 Persian localization, Polylang sync, and RTL styles exist', () => {
  const coreRoot = path.resolve(childRoot, '../../plugins/neora-core');
  const parentRoot = path.resolve(childRoot, '../neora-theme');

  for (const fullPath of [
    path.join(childRoot, 'languages/neora-studio.pot'),
    path.join(childRoot, 'languages/fa_IR.po'),
    path.join(childRoot, 'languages/fa_IR.mo'),
    path.join(childRoot, 'languages/fa_IR.l10n.php'),
    path.join(parentRoot, 'languages/neora-theme.pot'),
    path.join(parentRoot, 'languages/fa_IR.po'),
    path.join(parentRoot, 'languages/fa_IR.mo'),
    path.join(parentRoot, 'languages/fa_IR.l10n.php'),
    path.join(coreRoot, 'languages/neora-core.pot'),
    path.join(coreRoot, 'languages/neora-core-fa_IR.po'),
    path.join(coreRoot, 'languages/neora-core-fa_IR.mo'),
    path.join(coreRoot, 'languages/neora-core-fa_IR.l10n.php'),
    path.join(childRoot, 'src/styles/rtl-i18n.css'),
  ]) {
    assert.equal(fs.existsSync(fullPath), true, `Missing ${fullPath}`);
  }

  for (const poPath of [
    path.join(childRoot, 'languages/fa_IR.po'),
    path.join(parentRoot, 'languages/fa_IR.po'),
    path.join(coreRoot, 'languages/neora-core-fa_IR.po'),
  ]) {
    const content = fs.readFileSync(poPath, 'utf8');
    const body = content.slice(content.indexOf('\nmsgid '));
    assert.equal(/\nmsgstr ""\n(?!")/m.test(body), false, `Untranslated entry in ${poPath}`);
  }

  const showcasePhp = fs.readFileSync(path.join(childRoot, 'page-templates/template-client-showcase.php'), 'utf8');
  assert.doesNotMatch(showcasePhp, /'neora-child-starter'/);

  const tokens = JSON.parse(fs.readFileSync(path.join(childRoot, 'design-system/tokens.json'), 'utf8'));
  assert.match(tokens.directions?.rtl?.['font-sans'] || '', /Vazirmatn/);
  assert.match(tokens.directions?.rtl?.['font-heading'] || '', /Vazirmatn/);

  const rtlCss = fs.readFileSync(path.join(childRoot, 'src/styles/rtl-i18n.css'), 'utf8');
  assert.match(rtlCss, /letter-spacing:\s*0/);
  assert.match(rtlCss, /\.ns-hero/);
  assert.match(rtlCss, /\.ns-hero__orb-wrap/);
  assert.match(rtlCss, /\.ns-dir-arrow/);

  const darkCss = fs.readFileSync(path.join(childRoot, 'src/styles/dark-mode.css'), 'utf8');
  assert.doesNotMatch(darkCss, /:root\[data-neora-theme="dark"\]\s*\{[\s\S]*?letter-spacing:\s*-0\.025em/);

  const statusEl = { textContent: '' };
  let clickHandler = null;
  const btnBrand = {
    getAttribute: (k) => (k === 'data-ns-filter' ? 'brand' : ''),
    setAttribute: () => {},
    classList: { toggle: () => {} },
    closest: () => btnBrand,
  };
  const group = {
    getAttribute: (k) => (k === 'data-ns-filter-group' ? 'portfolio' : ''),
    querySelectorAll: () => [btnBrand],
    addEventListener: (_t, fn) => { clickHandler = fn; },
    removeEventListener: () => {},
  };
  const itemBrand = {
    getAttribute: () => 'brand',
    removeAttribute: () => {},
    setAttribute: () => {},
  };
  initPortfolioFilters(
    {
      querySelectorAll: (sel) => {
        if (sel === '[data-ns-filter-group]') return [group];
        if (sel === '[data-ns-filter-item]') return [itemBrand];
        return [];
      },
      querySelector: (sel) => (sel === '[data-ns-filter-status="portfolio"]' ? statusEl : null),
    },
    {
      labels: {
        singleItemShown: '%d مورد نمایش داده شد',
        itemsShown: '%d مورد نمایش داده شد',
      },
    }
  );
  clickHandler({ target: btnBrand });
  assert.equal(statusEl.textContent, '1 مورد نمایش داده شد');

  const formStatusClasses = new Set();
  const formStatusAttrs = new Map([['hidden', '']]);
  const formStatusEl = {
    textContent: '',
    classList: {
      add: (c) => formStatusClasses.add(c),
      remove: (c) => formStatusClasses.delete(c),
    },
    removeAttribute: (k) => formStatusAttrs.delete(k),
  };
  let submitHandler = null;
  let prevented = false;
  const formEl = {
    parentElement: {
      querySelector: (sel) => (sel === '[data-ns-contact-status]' ? formStatusEl : null),
    },
    querySelector: () => ({ value: '' }),
    addEventListener: (_t, fn) => { submitHandler = fn; },
    removeEventListener: () => {},
  };
  initContactFormValidation(
    { querySelectorAll: (sel) => (sel === '[data-ns-contact-form]' ? [formEl] : []) },
    { labels: { contactValidationError: 'لطفاً فیلدهای الزامی را تکمیل کنید.' } }
  );
  submitHandler({ preventDefault: () => { prevented = true; } });
  assert.equal(prevented, true);
  assert.equal(formStatusEl.textContent, 'لطفاً فیلدهای الزامی را تکمیل کنید.');
  assert.equal(formStatusClasses.has('is-error'), true);
  assert.equal(formStatusAttrs.has('hidden'), false);
});


