import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const childRoot = path.resolve(__dirname, '../..');

function readRel(relPath) {
	return fs.readFileSync(path.join(childRoot, relPath), 'utf8');
}

test('WooCommerce Cart & Checkout Blocks are styled unlayered without breaking gateway containers', () => {
	const checkoutCss = readRel('src/components/checkout.css');
	const checkoutPhp = readRel('inc/commerce-checkout.php');
	const pagePhp = readRel('page.php');

	const lastLayerIdx = checkoutCss.lastIndexOf('@layer neora.overrides');
	const blocksMarkerIdx = checkoutCss.indexOf('.ns-commerce-checkout-active .wc-block-cart');
	assert.ok(lastLayerIdx !== -1 && blocksMarkerIdx > lastLayerIdx, 'Blocks overrides must follow @layer neora.overrides');

	for (const selector of [
		'.wc-block-components-sidebar-layout',
		'.wc-block-cart__main',
		'.wc-block-checkout__main',
		'.wc-block-cart__sidebar',
		'.wc-block-checkout__sidebar',
		'.wc-block-cart-items',
		'.wc-block-components-product-name',
		'.wc-block-components-quantity-selector',
		'.wc-block-components-sale-badge',
		'.wc-block-components-address-card',
		'.wc-block-components-radio-control__option',
		'.wc-block-components-radio-control-accordion-option',
		'.wc-block-components-text-input',
		'.wc-block-cart__submit-button',
		'.wc-block-components-checkout-place-order-button',
		'.wc-block-components-checkout-return-to-cart-button',
		'.wp-block-woocommerce-empty-cart-block',
	]) {
		assert.equal(checkoutCss.includes(selector), true, `Missing WooCommerce Block selector: ${selector}`);
	}

	assert.match(checkoutCss, /:root\[data-neora-theme="dark"\]\s+\.ns-commerce-checkout-active\s+\.wc-block-cart__main/);
	assert.match(checkoutCss, /\[dir="rtl"\]\s+\.ns-commerce-checkout-active\s+\.wc-block-components-checkout-return-to-cart-button\s+svg/);

	assert.equal(checkoutPhp.includes('Classic WooCommerce Checkout'), false);
	assert.equal(checkoutPhp.includes("'Secure Checkout'"), true);
	assert.match(pagePhp, /neora_child_is_cart_or_checkout_request/);
	assert.match(pagePhp, /data-neora-commerce-shell="1"/);
});

test('Single product breadcrumbs and WooCommerce notices render inside container stage with Neora pill/banner styling', () => {
	const singleProductPhp = readRel('woocommerce/single-product.php');
	const singleProductCss = readRel('src/components/single-product.css');
	const noticesCss = readRel('src/components/commerce-notices.css');
	const hooksPhp = readRel('inc/commerce-hooks.php');

	assert.match(singleProductPhp, /<div class="ns-product-stage">[\s\S]*?<div class="ns-product-topbar">[\s\S]*?ns-container ns-product-topbar__inner[\s\S]*?woocommerce_before_main_content[\s\S]*?woocommerce_output_all_notices/);
	assert.match(singleProductCss, /\.ns-product-stage\b/);
	assert.match(singleProductCss, /\.ns-product-topbar\b/);

	assert.doesNotMatch(noticesCss, /@layer\b/);
	assert.match(hooksPhp, /neora-child-commerce-notices[\s\S]*?src\/components\/commerce-notices\.css/);

	for (const selector of [
		'.woocommerce-breadcrumb',
		'.woocommerce-notices-wrapper',
		'.woocommerce-message',
		'.woocommerce-error',
		'.wc-block-components-notice-banner',
		'.wc-block-components-notice-banner__content a.wc-forward',
		':root[data-neora-theme="dark"] .woocommerce-breadcrumb',
		':root[data-neora-theme="dark"] .wc-block-components-notice-banner',
	]) {
		assert.equal(noticesCss.includes(selector), true, `Missing notice/breadcrumb selector: ${selector}`);
	}
});

test('Persian fa_IR locale pack translates all critical commerce UI strings', () => {
	const l10nPhp = readRel('languages/fa_IR.l10n.php');
	const faPo = readRel('languages/fa_IR.po');

	for (const key of [
		'Bag',
		'SHOPPING BAG',
		'Your Bag',
		'Continue Exploring',
		'CHECKOUT',
		'Complete Your Order',
		'Return to Bag',
		'Secure Checkout',
		'Explore Store',
		'Add to Bag',
		'Order Summary',
		'Proceed to Checkout',
		'View Full Bag',
		'Store',
	]) {
		assert.equal(l10nPhp.includes(`'${key}' =>`), true, `Missing fa_IR.l10n.php translation for "${key}"`);
		assert.equal(faPo.includes(`msgid "${key}"`), true, `Missing fa_IR.po entry for "${key}"`);
	}
});

test('Security & gateway hygiene: no unsafe DOM sinks or unsanitized superglobals across commerce assets', () => {
	const filesToAudit = [
		'inc/commerce-hooks.php',
		'inc/commerce-catalog.php',
		'inc/commerce-product.php',
		'inc/commerce-checkout.php',
		'inc/commerce-account.php',
		'src/components/mini-cart.js',
		'src/components/catalog.js',
		'src/components/product-actions.js',
		'src/components/checkout.js',
	];

	for (const rel of filesToAudit) {
		const content = readRel(rel);
		assert.doesNotMatch(content, /\b(innerHTML|outerHTML|insertAdjacentHTML|eval)\b/, `Unsafe DOM/eval pattern in ${rel}`);
		assert.doesNotMatch(content, /\$_(POST|REQUEST|SERVER)\b/, `Direct superglobal access in ${rel}`);
		for (const line of content.split('\n')) {
			if (/\$_GET\b/.test(line)) {
				assert.match(line, /sanitize_(key|text_field)\(\s*wp_unslash\(/, `Unsanitized $_GET usage in ${rel}: ${line.trim()}`);
			}
		}
	}
});

test('Single product editorial architecture integrates all wireframe sections cleanly without fake wishlist or archive regression', () => {
	const functionsPhp = readRel('functions.php');
	const singleProductPhp = readRel('woocommerce/single-product.php');
	const commerceProductPhp = readRel('inc/commerce-product.php');
	const productHeroPhp = readRel('components/child/product-hero.php');
	const productIntroPhp = readRel('components/child/product-intro.php');
	const productBentoPhp = readRel('components/child/product-info-bento.php');
	const productReviewsPhp = readRel('components/child/product-reviews.php');
	const productStickyPhp = readRel('components/child/product-sticky-bar.php');
	const singleProductCss = readRel('src/components/single-product.css');
	const productActionsJs = readRel('src/components/product-actions.js');

	for (const slug of [
		'child/product-hero',
		'child/product-intro',
		'child/product-info-bento',
		'child/product-reviews',
		'child/product-sticky-bar',
	]) {
		assert.equal(functionsPhp.includes(`'${slug}'`), true, `Missing component registration: ${slug}`);
		assert.equal(singleProductPhp.includes(slug), true, `Missing single-product render: ${slug}`);
	}

	// Wishlist must be strictly filter-gated with zero fake localStorage implementation
	assert.equal(commerceProductPhp.includes('neora_commerce_wishlist_button_html'), true);
	assert.doesNotMatch(productActionsJs, /localStorage/i);
	assert.doesNotMatch(productHeroPhp, /localStorage/i);

	// Real-data-only guards across components
	assert.equal(productIntroPhp.includes('ns-product-intro__benefits'), true);
	assert.equal(productBentoPhp.includes('role="tablist"'), true);
	assert.equal(productReviewsPhp.includes('comments_template'), true);
	assert.equal(productStickyPhp.includes('data-neora-sticky-cta="1"'), true);

	// Responsive desktop 4-col / mobile 2-col related grid & safe-area mobile sticky bar
	assert.equal(singleProductCss.includes('grid-template-columns: repeat(4, minmax(0, 1fr))'), true);
	assert.equal(singleProductCss.includes('grid-template-columns: repeat(2, minmax(0, 1fr))'), true);
	assert.equal(singleProductCss.includes('env(safe-area-inset-bottom)'), true);
});
