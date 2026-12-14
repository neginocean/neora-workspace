import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const childRoot = resolve(__dirname, '../..');
const repoRoot = resolve(childRoot, '../..');

test('Phase 5 commerce-account.php aligns WC endpoints with existing [neora_account] tabs without duplicating sections', () => {
	const src = readFileSync(resolve(childRoot, 'inc/commerce-account.php'), 'utf8');
	assert.match(src, /'orders'\s*=>\s*'orders'/);
	assert.match(src, /'view-order'\s*=>\s*'orders'/);
	assert.match(src, /'downloads'\s*=>\s*'services'/);
	assert.match(src, /'subscriptions'\s*=>\s*'services'/);
	assert.match(src, /'edit-address'\s*=>\s*'addresses'/);
	assert.match(src, /'edit-account'\s*=>\s*'profile'/);
	assert.match(src, /add_filter\(\s*'neora_account_url'/);
	assert.match(src, /add_filter\(\s*'woocommerce_get_endpoint_url'/);
	assert.match(src, /add_filter\(\s*'neora_account_service_items'/);
	assert.equal(src.includes('woocommerce_my_account'), false);
});

test('thankyou.php uses canonical neora_account_url() and deep-links order and downloads tabs', () => {
	const src = readFileSync(resolve(childRoot, 'woocommerce/checkout/thankyou.php'), 'utf8');
	assert.equal(src.includes('neora_get_account_url'), false);
	assert.match(src, /function_exists\(\s*'neora_account_url'\s*\)/);
	assert.match(src, /'neora_tab'\s*=>\s*'orders'/);
	assert.match(src, /'neora_order'\s*=>\s*\$order_id/);
	assert.match(src, /add_query_arg\(\s*'neora_tab',\s*'services'/);
});

test('Neora Core services.php renders both status badge and action button side by side', () => {
	const tpl = readFileSync(resolve(repoRoot, 'plugins/neora-core/views/frontend/account/tabs/services.php'), 'utf8');
	assert.match(tpl, /class="neora-account-order__end"/);
	assert.match(tpl, /UiComponents::badge/);
	assert.match(tpl, /UiComponents::button/);
});

test('account.css stays scoped to .ns-account-shell .neora-ui and supports dark theme', () => {
	const css = readFileSync(resolve(childRoot, 'src/components/account.css'), 'utf8');
	assert.match(css, /\.ns-account-shell \.neora-ui\[data-neora-surface="account"\]/);
	assert.match(css, /:root\[data-neora-theme="dark"\]/);
});
